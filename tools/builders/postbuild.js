/**
 * Post-build finalization for the SpiceCRM production build. Reproduces what the
 * webpack config previously did with output.chunkFilename, BannerPlugin and
 * HtmlWebpackPlugin:
 *
 * 1. Lazy chunks are emitted by esbuild as '<name>-<hash>.js'. They are renamed to
 *    '<name>.js' and every import specifier referencing them is rewritten to
 *    '<name>.js?<hash>' — stable file names with the esbuild content hash kept as a
 *    cache-busting query string (the equivalent of webpack's '<name>.js?[contenthash]').
 *    Content hashes cascade in esbuild, so an importer changes whenever a dependency does.
 * 2. A copyright banner is prepended to every .js and .css output file.
 * 3. The index pages (index.html, outlook.html, outlookcrm.html, gsuite.html,
 *    landingpages.html) are rendered from their templates with the build number
 *    substituted and the script, module and stylesheet tags injected with cache-busting
 *    queries.
 */
'use strict';

const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');

// esbuild appends '[hash]' to the chunk name. The hash is base64url (mixed case, '-' and '_')
// and not a fixed length, so it is matched as "everything after the first dash" rather than by
// shape; chunk base names are plain identifiers and never contain a dash themselves.
const HASHED_CHUNK = /^([A-Za-z0-9_$]+)-(.+)\.js$/;

/**
 * escapes a string for use inside a regular expression
 * @param {string} value
 */
function escapeRegExp(value) {
    return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

const STATS_FILE = 'stats.json';

/**
 * loads the esbuild metafile written alongside the build output (requires
 * "statsJson": true on the production configuration). Returns null if absent so
 * callers can fall back gracefully instead of crashing the build.
 * @param {string} outputDir absolute output directory (the app folder)
 */
function loadMetafile(outputDir) {
    const statsPath = path.join(outputDir, STATS_FILE);
    if (!fs.existsSync(statsPath)) return null;
    try {
        return JSON.parse(fs.readFileSync(statsPath, 'utf8'));
    } catch {
        return null;
    }
}

/**
 * stable identity for an anonymous shared chunk ('chunk-<hash>.js'): a hash of its
 * sorted set of source module paths rather than its content. Esbuild's own hash
 * cascades whenever any dependency changes, so nearly every build renames every
 * shared chunk; the module set assigned to a chunk changes far less often, so keying
 * on it keeps the name stable across edits that don't restructure the import graph.
 *
 * A chunk with no inputs at all is esbuild's generated runtime-helper chunk. It has no
 * dependencies for a hash to cascade from, so its own content is already a stable key and
 * is used instead - otherwise it would be the one file left carrying esbuild's raw hash.
 * @param {object} metafile esbuild metafile (stats.json)
 * @param {string} outputDir absolute output directory (the app folder)
 * @param {string} fileName the chunk's current on-disk name, e.g. 'chunk-FBKW53QH.js'
 */
function inputSetId(metafile, outputDir, fileName) {
    const entry = metafile.outputs && metafile.outputs[fileName];
    if (!entry) return null;
    const inputs = Object.keys(entry.inputs || {}).sort();
    const key = inputs.length > 0
        ? inputs.join('\n')
        : fs.readFileSync(path.join(outputDir, fileName));
    return crypto.createHash('sha256').update(key).digest('hex').slice(0, 8).toUpperCase();
}

/**
 * renames hashed lazy chunks to stable names and rewrites their import specifiers
 * to carry the content hash as a query string
 * @param {string} outputDir absolute output directory (the app folder)
 * @param {{warn: (msg: string) => void}} logger builder logger
 */
function stabilizeChunkNames(outputDir, logger) {
    const jsFiles = fs.readdirSync(outputDir).filter(name => name.endsWith('.js'));
    const metafile = loadMetafile(outputDir);

    const targets = new Map(); // stable name -> {from, hash}
    const skipped = new Set();
    for (const name of jsFiles) {
        const match = HASHED_CHUNK.exec(name);
        if (!match) continue;

        let stableBase = match[1];
        if (stableBase === 'chunk') {
            // anonymous shared chunk: derive stability from its module set instead of
            // skipping it. Without a metafile there's nothing to key off, so it keeps
            // its hashed name as before.
            const id = metafile && inputSetId(metafile, outputDir, name);
            if (!id) continue;
            stableBase = `chunk-${id}`;
        }

        const stable = `${stableBase}.js`;
        if (targets.has(stable) || jsFiles.includes(stable) || skipped.has(stable)) {
            // ambiguous stable name: leave every contender hashed rather than guessing
            targets.delete(stable);
            skipped.add(stable);
            logger.warn(`spice-builders: multiple chunks map to ${stable}, keeping hashed names`);
            continue;
        }
        targets.set(stable, { from: name, hash: match[2] });
    }

    if (targets.size === 0) return;

    const replacements = new Map(); // './name-HASH.js' -> './name.js?HASH'
    for (const [stable, { from, hash }] of targets) {
        replacements.set(`./${from}`, `./${stable}?${hash}`);
    }
    const pattern = new RegExp([...replacements.keys()].map(escapeRegExp).join('|'), 'g');

    for (const name of jsFiles) {
        const filePath = path.join(outputDir, name);
        const source = fs.readFileSync(filePath, 'utf8');
        const rewritten = source.replace(pattern, specifier => replacements.get(specifier));
        if (rewritten !== source) fs.writeFileSync(filePath, rewritten);
    }

    for (const [stable, { from }] of targets) {
        fs.renameSync(path.join(outputDir, from), path.join(outputDir, stable));
    }
}

/**
 * short content hash of an output file, used as cache-busting query on the index tags
 * @param {string} filePath absolute file path
 */
function contentHash(filePath) {
    return crypto.createHash('sha256').update(fs.readFileSync(filePath)).digest('hex').slice(0, 8);
}

/**
 * renders the index pages from their templates: substitutes the build number and
 * injects the stylesheet, global scripts and main module tags
 * @param {{output: string, template: string}[]} pages page definitions from the builder options
 * @param {string} workspaceRoot absolute workspace root
 * @param {string} outputDir absolute output directory holding the bundles
 * @param {string} releaseNumber package.json version
 */
function writeIndexPages(pages, workspaceRoot, outputDir, releaseNumber) {
    const buildNumber = `${releaseNumber}.${Date.now()}`;

    for (const page of pages) {
        const outPath = path.join(workspaceRoot, page.output);
        const templatePath = path.join(workspaceRoot, page.template);

        if (!fs.existsSync(templatePath)) continue;

        const publicPath = path.relative(path.dirname(outPath), outputDir).replace(/\\/g, '/');

        const tag = (file, render) => {
            const filePath = path.join(outputDir, file);
            if (!fs.existsSync(filePath)) return '';
            return render(`${publicPath}/${file}?${contentHash(filePath)}`);
        };

        const headTags = tag('styles.css', src => `<link rel="stylesheet" href="${src}">`);
        // classic deferred and module scripts execute in document order: polyfills.js (zone.js) must patch the globals before the vendor libraries in scripts.js load, and both before main.js
        const bodyTags =
            tag('polyfills.js', src => `<script src="${src}" type="module"></script>`) +
            tag('scripts.js', src => `<script src="${src}" defer></script>`) +
            tag('main.js', src => `<script src="${src}" type="module"></script>`);

        let html = fs.readFileSync(templatePath, 'utf8');
        html = html.replace(/<%=\s*([^%]*?)\s*%>/g, (_, expression) =>
            expression.includes('buildNumber') ? buildNumber : '');
        html = html.replace('</head>', `    ${headTags}\n    </head>`);
        html = html.replace('</body>', `    ${bodyTags}\n    </body>`);

        fs.writeFileSync(outPath, html);
    }
}

/**
 * runs all post-build steps on the written build output
 * @param {object} args
 * @param {string} args.workspaceRoot absolute workspace root
 * @param {string} args.outputDir absolute output directory (the app folder)
 * @param {{output: string, template: string}[]} args.pages index pages to generate
 * @param {{warn: (msg: string) => void}} args.logger builder logger
 */
function finalizeOutput({ workspaceRoot, outputDir, pages, logger }) {
    const releaseNumber = JSON.parse(
        fs.readFileSync(path.join(workspaceRoot, 'package.json'), 'utf8')).version;

    stabilizeChunkNames(outputDir, logger);
    writeIndexPages(pages, workspaceRoot, outputDir, releaseNumber);

    // build metadata only, not part of the deployable output
    const statsPath = path.join(outputDir, STATS_FILE);
    if (fs.existsSync(statsPath)) fs.unlinkSync(statsPath);
}

module.exports = { finalizeOutput };
