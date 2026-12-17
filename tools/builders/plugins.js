/**
 * esbuild plugins for the SpiceCRM build.
 *
 * createLazyModulesPlugin: replaces the webpack "context module" (the template-string
 * dynamic import with webpackInclude magic comment previously in metadata.service.ts).
 * It serves two kinds of virtual modules:
 *
 * 1. `virtual:spice-lazy-modules`: a map of
 *    <ngModule file path relative to src, without .ts> -> () => import(<module wrapper>).
 *    The map is rebuilt from the filesystem on every build, so a newly created NgModule
 *    file is picked up automatically without any developer action.
 *
 * 2. one wrapper per ngModule file (namespace 'spice-module'): re-exports the real module
 *    file and additionally exports `spiceComponents`, a map of the classes listed in the
 *    @NgModule declarations keyed by their class name. The metadata service resolves
 *    component types from this map at runtime. The map is required because the esbuild
 *    application builder compiles with supportJitMode=false: ɵɵsetNgModuleScope() is not
 *    emitted anymore, so ngModule.ɵmod.declarations (the previous lookup source under
 *    webpack) is empty, and without the map references the declared components would be
 *    tree-shaken away since metadata driven components are not referenced statically.
 *
 * Module files are inspected with the TypeScript compiler's syntactic parser (no type
 * checker) rather than regular expressions, so comments, multi-line imports and aliasing
 * inside import/declarations statements are handled correctly instead of by pattern-matching.
 *
 * createSpiceOptionsPlugin: mutates the esbuild options the @angular/build application
 * builder does not expose:
 *  - keepNames: parts of the runtime match classes by constructor name (for example the
 *    SystemNavigationCollector check in metadata.addRoutes), so minification must not
 *    lose class names (equivalent of the previous terser keep_classnames setting).
 *  - chunkNames: force '[name]-[hash]' so every lazy ngModule gets its own stable,
 *    recognizable file that the post-build step can rename to '<name>.js'.
 */
'use strict';

const fs = require('node:fs');
const path = require('node:path');
const ts = require('typescript');

const REGISTRY_SPECIFIER = 'virtual:spice-lazy-modules';
// prefix used on the import specifiers the registry emits; our onResolve matches it in source
const WRAPPER_SPECIFIER_PREFIX = 'spice-module:';
// esbuild namespace for the registry and wrapper virtual modules. It intentionally starts with
// 'angular:' so that the @angular/build dev-server watcher treats these virtual modules as internal
// (isInternalAngularFile in tools/esbuild/bundler-context.js) and does NOT add their metafile input
// keys to the file watch set. Otherwise those keys (which have no file on disk) are joined to the
// workspace root, reported as "removed" on the next watch tick, and cause a perpetual rebuild loop
// that also defeats component template HMR. The exact namespace string does not collide with
// Angular's own namespaces (e.g. 'angular:styles/component'); esbuild routes onLoad by exact match.
const WRAPPER_NAMESPACE = 'angular:spice-lazy-module';

/**
 * recursively collects all .ts files (excluding .d.ts) under a directory
 * @param {string} dir absolute directory to scan
 * @param {string[]} files collector for absolute file paths
 * @param {string[]} dirs collector for absolute directory paths
 */
function collectTsFiles(dir, files, dirs) {
    dirs.push(dir);
    for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
        const full = path.join(dir, entry.name);
        if (entry.isDirectory()) {
            collectTsFiles(full, files, dirs);
        } else if (entry.isFile() && entry.name.endsWith('.ts') && !entry.name.endsWith('.d.ts')) {
            files.push(full);
        }
    }
}

/**
 * parses a TypeScript file into a syntactic-only source file (no type checker involved)
 * @param {string} filePath absolute file path
 */
function parseSourceFile(filePath) {
    const text = fs.readFileSync(filePath, 'utf8');
    return ts.createSourceFile(filePath, text, ts.ScriptTarget.Latest, true, ts.ScriptKind.TS);
}

/**
 * finds the top level class declaration decorated with @NgModule in a source file
 * @param {import('typescript').SourceFile} sourceFile
 * @returns {{classNode: import('typescript').ClassDeclaration, decoratorCall: import('typescript').CallExpression}|undefined}
 */
function findNgModuleClass(sourceFile) {
    for (const statement of sourceFile.statements) {
        if (!ts.isClassDeclaration(statement) || !ts.canHaveDecorators(statement)) continue;
        for (const decorator of ts.getDecorators(statement) ?? []) {
            const expr = decorator.expression;
            if (ts.isCallExpression(expr) && ts.isIdentifier(expr.expression) && expr.expression.text === 'NgModule') {
                return { classNode: statement, decoratorCall: expr };
            }
        }
    }
    return undefined;
}

/**
 * cheap textual pre-filter before the full syntactic parse: a file cannot declare an
 * @NgModule class without this substring appearing in its source
 * @param {string} filePath absolute file path
 */
function mayDeclareNgModule(filePath) {
    return fs.readFileSync(filePath, 'utf8').includes('@NgModule');
}

/**
 * mtime-keyed cache of the @NgModule check per file so repeated dev-server rebuilds do not
 * re-read and re-parse every source file (filePath -> {mtimeMs, isModule})
 */
const ngModuleCache = new Map();

/**
 * mtime-keyed cache of generated wrapper sources (moduleFile -> {mtimeMs, contents})
 */
const wrapperCache = new Map();

/**
 * checks whether a source file declares an @NgModule class, cached by file mtime
 * @param {string} filePath absolute file path
 */
function isNgModuleFile(filePath) {
    const mtimeMs = fs.statSync(filePath).mtimeMs;
    const cached = ngModuleCache.get(filePath);
    if (cached && cached.mtimeMs === mtimeMs) return cached.isModule;

    const isModule = mayDeclareNgModule(filePath) && !!findNgModuleClass(parseSourceFile(filePath));
    ngModuleCache.set(filePath, { mtimeMs, isModule });
    return isModule;
}

/**
 * scans the source root for files containing an @NgModule declaration and generates
 * the registry source plus the watch lists for incremental rebuilds
 * @param {string} srcRoot absolute path of the src directory
 */
function generateRegistry(srcRoot) {
    const files = [];
    const dirs = [];
    collectTsFiles(srcRoot, files, dirs);

    const moduleFiles = files.filter(file =>
        // root level files (the bootstrap entry) are not lazily loadable, matching the old webpack context
        path.dirname(file) !== srcRoot
        && isNgModuleFile(file));
    moduleFiles.sort();

    const entries = moduleFiles.map(file => {
        const relative = path.relative(srcRoot, file).replace(/\\/g, '/').replace(/\.ts$/, '');
        return `    ${JSON.stringify(relative)}: () => import(${JSON.stringify(WRAPPER_SPECIFIER_PREFIX + relative)})`;
    });

    const contents = `// generated by spice-builders: one entry per @NgModule file under src\n`
        + `export const lazyModules = {\n${entries.join(',\n')}\n};\n`;

    return { contents, watchFiles: files, watchDirs: dirs, count: moduleFiles.length };
}

/**
 * extracts the identifiers listed in the declarations array of an @NgModule decorator call
 * @param {import('typescript').CallExpression} decoratorCall the @NgModule({...}) call expression
 * @param {import('typescript').SourceFile} sourceFile
 * @param {string} relative module path, used for warnings
 * @param {{warn: (msg: string) => void}} logger builder logger
 */
function extractDeclarations(decoratorCall, sourceFile, relative, logger) {
    const [options] = decoratorCall.arguments;
    if (!options || !ts.isObjectLiteralExpression(options)) return [];

    const declarationsProp = options.properties.find(prop =>
        ts.isPropertyAssignment(prop) && ts.isIdentifier(prop.name) && prop.name.text === 'declarations');
    if (!declarationsProp || !ts.isArrayLiteralExpression(declarationsProp.initializer)) return [];

    const identifiers = [];
    for (const element of declarationsProp.initializer.elements) {
        if (ts.isIdentifier(element)) {
            identifiers.push(element.text);
        } else {
            logger?.warn(`spice-builders: skipping non identifier declarations entry '${element.getText(sourceFile)}' in ${relative}`);
        }
    }
    return identifiers;
}

/**
 * maps each locally bound identifier introduced by the source file's top level import
 * declarations to the module specifier it comes from and the name it was exported under
 * @param {import('typescript').SourceFile} sourceFile
 * @returns {Map<string, {specifier: string, importedName: string}>}
 */
function collectImportBindings(sourceFile) {
    const bindings = new Map();
    for (const statement of sourceFile.statements) {
        if (!ts.isImportDeclaration(statement) || !ts.isStringLiteral(statement.moduleSpecifier)) continue;
        const specifier = statement.moduleSpecifier.text;
        const clause = statement.importClause;
        if (!clause) continue;

        if (clause.name) {
            // default import: import Foo from '...'
            bindings.set(clause.name.text, { specifier, importedName: 'default' });
        }

        if (clause.namedBindings && ts.isNamedImports(clause.namedBindings)) {
            for (const element of clause.namedBindings.elements) {
                const localName = element.name.text;
                const importedName = element.propertyName ? element.propertyName.text : localName;
                bindings.set(localName, { specifier, importedName });
            }
        }
    }
    return bindings;
}

/**
 * generates the wrapper source for an ngModule file: re-exports the module file and
 * exports the spiceComponents map of its declarations
 * @param {string} moduleFile absolute path of the ngModule file
 * @param {string} relative module path relative to src without extension
 * @param {{warn: (msg: string) => void}} logger builder logger
 */
function generateModuleWrapper(moduleFile, relative, logger) {
    // return the cached wrapper unchanged when the module file has not been modified. This keeps
    // dev-server rebuilds cheap and, crucially, byte-identical so esbuild does not treat every
    // wrapper as changed on each rebuild (which would defeat incremental builds and template HMR).
    const mtimeMs = fs.statSync(moduleFile).mtimeMs;
    const cached = wrapperCache.get(moduleFile);
    if (cached && cached.mtimeMs === mtimeMs) return cached.contents;

    const sourceFile = parseSourceFile(moduleFile);
    const fileSpecifier = `./${path.basename(moduleFile)}`;

    const ngModule = findNgModuleClass(sourceFile);
    const declarations = ngModule ? extractDeclarations(ngModule.decoratorCall, sourceFile, relative, logger) : [];
    const bindings = collectImportBindings(sourceFile);

    const imports = new Set();
    const mapEntries = [];

    for (const identifier of new Set(declarations)) {
        const binding = bindings.get(identifier);
        if (binding) {
            const importSpecifier = JSON.stringify(binding.specifier);
            imports.add(binding.importedName === 'default'
                ? `import ${identifier} from ${importSpecifier};`
                : binding.importedName === identifier
                    ? `import {${identifier}} from ${importSpecifier};`
                    : `import {${binding.importedName} as ${identifier}} from ${importSpecifier};`);
            mapEntries.push(`    ${identifier}: ${identifier}`);
        } else {
            // declared in the module file itself: reachable only when exported there
            mapEntries.push(`    ${identifier}: __module[${JSON.stringify(identifier)}]`);
        }
    }

    const contents = `export * from ${JSON.stringify(fileSpecifier)};\n`
        + `import * as __module from ${JSON.stringify(fileSpecifier)};\n`
        + `${[...imports].join('\n')}\n`
        + `export const spiceComponents = {\n${mapEntries.join(',\n')}\n};\n`;

    wrapperCache.set(moduleFile, { mtimeMs, contents });
    return contents;
}

/**
 * esbuild plugin serving the virtual lazy module registry and the module wrappers
 * @param {string} workspaceRoot absolute workspace root (contains the src directory)
 * @param {{warn?: (msg: string) => void}} logger optional builder logger
 */
function createLazyModulesPlugin(workspaceRoot, logger) {
    const srcRoot = path.join(workspaceRoot, 'src');

    return {
        name: 'spice-lazy-modules',
        setup(build) {
            build.onResolve({ filter: /^virtual:spice-lazy-modules$/ }, () => ({
                path: REGISTRY_SPECIFIER,
                namespace: WRAPPER_NAMESPACE,
            }));

            // the registry emits imports of 'spice-module:<path>' wrapper specifiers
            build.onResolve({ filter: /^spice-module:/ }, args => ({
                path: args.path.slice(WRAPPER_SPECIFIER_PREFIX.length),
                namespace: WRAPPER_NAMESPACE,
            }));

            build.onLoad({ filter: /./, namespace: WRAPPER_NAMESPACE }, args => {
                if (args.path === REGISTRY_SPECIFIER) {
                    const { contents, watchFiles, watchDirs, count } = generateRegistry(srcRoot);
                    if (count === 0) {
                        logger?.warn('spice-lazy-modules: no @NgModule files found under src');
                    }
                    return { contents, loader: 'js', resolveDir: srcRoot, watchFiles, watchDirs };
                }

                const moduleFile = path.join(srcRoot, args.path + '.ts');
                return {
                    contents: generateModuleWrapper(moduleFile, args.path, logger),
                    loader: 'js',
                    resolveDir: path.dirname(moduleFile),
                    watchFiles: [moduleFile],
                };
            });
        },
    };
}

/**
 * esbuild plugin overriding options of the application bundle context, see file header
 */
function createSpiceOptionsPlugin() {
    return {
        name: 'spice-esbuild-options',
        setup(build) {
            const options = build.initialOptions;
            options.keepNames = true;
            if (options.splitting) {
                options.chunkNames = '[name]-[hash]';
            }
            // copyright banner applied natively by esbuild to every JS/CSS output (replaces the
            // former post-build prepend step)
            const version = JSON.parse(fs.readFileSync(path.join(process.cwd(), 'package.json'), 'utf8')).version;
            const banner = `/*! ©SpiceCRM FlexCo All rights reserved.\n release: ${version} */`;
            options.banner = {
                js: options.banner?.js ? `${banner}\n${options.banner.js}` : banner,
                css: options.banner?.css ? `${banner}\n${options.banner.css}` : banner,
            };
        },
    };
}

module.exports = { createLazyModulesPlugin, createSpiceOptionsPlugin };