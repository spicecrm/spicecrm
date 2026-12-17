#!/usr/bin/env node
/**
 * Standalone post-build finalizer, run after `ng build` (see the npm "build" script).
 * Replaces the former custom builder's post-build phase: it gives lazy chunks stable names
 * with content-hash cache-busting queries and generates the SpiceCRM index pages. The
 * copyright banner is applied natively by esbuild during the build (createSpiceOptionsPlugin),
 * so it is not handled here.
 *
 * Runs only for production builds (the dev server serves index-dev.html from memory and needs
 * neither stable chunk names nor generated pages).
 */
'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { finalizeOutput } = require('./postbuild');

const workspaceRoot = process.cwd();
const outputDir = path.join(workspaceRoot, 'app');

// guard: only meaningful after a production build wrote the output. Running standalone against a
// missing (or non-built) output directory is a no-op rather than a crash. finalizeOutput itself is
// idempotent - re-running finds no hashed chunk files to rename and simply regenerates the pages.
if (!fs.existsSync(path.join(outputDir, 'main.js'))) {
    console.warn('spice-builders: no build output at app/main.js - run `npm run build`; skipping finalize.');
    process.exit(0);
}

finalizeOutput({
    workspaceRoot,
    outputDir,
    pages: [
        { output: 'index.html', template: 'assets/index.html' },
        { output: 'outlook.html', template: 'assets/outlook/outlook.html' },
        { output: 'outlookcrm.html', template: 'assets/outlook/outlookcrm.html' },
        { output: 'gsuite.html', template: 'assets/gsuite/gsuite.html' },
        { output: 'landingpages.html', template: 'assets/landingpages/landingpages.html' },
    ],
    logger: console,
});

console.log('spice-builders: finalize complete');
