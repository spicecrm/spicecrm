/**
 * typing for the virtual lazy ngModule registry generated at build time by the
 * spice-builders esbuild plugin (tools/builders/plugins.js): one entry per file
 * containing an @NgModule declaration under src, keyed by the file path relative
 * to src without the .ts extension
 */
declare module 'virtual:spice-lazy-modules' {
    export const lazyModules: { [path: string]: () => Promise<any> };
}
