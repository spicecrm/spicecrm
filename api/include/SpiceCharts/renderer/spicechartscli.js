#!/usr/bin/env node
/**
 * renders a spice chart on the command line without a frontend: reads the chart description as json from stdin and writes
 * the svg to stdout, the local renderer of the backend (SpiceChartsLocalHandler) calls it with node.
 *
 * usage: node spicechartscli.js < chart.json > chart.svg
 *
 * spicecharts.js is the bundle of the spice charts library (src/include/spicecharts), built with "npm run build:spicecharts".
 */
const {renderSpiceChart} = require('./spicecharts.js');

let input = '';
process.stdin.setEncoding('utf8');
process.stdin.on('data', chunk => input += chunk);
process.stdin.on('end', () => {
    try {
        process.stdout.write(renderSpiceChart(JSON.parse(input)));
    } catch (error) {
        process.stderr.write(`spice chart rendering failed: ${error.message}\n`);
        process.exitCode = 1;
    }
});
