/**
 * Entry point consumed by @angular-builders/custom-esbuild via the `plugins` build option.
 * It default-exports a factory that returns the SpiceCRM esbuild plugins (lazy NgModule
 * registry + option overrides). custom-esbuild calls this factory with (builderOptions, target)
 * and adds the returned plugins to the Angular application esbuild build (and reuses them for
 * the dev-server).
 */
'use strict';

const path = require('node:path');
const { createLazyModulesPlugin, createSpiceOptionsPlugin } = require(path.join(process.cwd(), 'tools/builders/plugins.js'));

/**
 * builds the SpiceCRM esbuild plugin list
 */
function spicePlugins() {
    return [
        createLazyModulesPlugin(process.cwd(), console),
        createSpiceOptionsPlugin(),
    ];
}

module.exports = spicePlugins;
module.exports.default = spicePlugins;
