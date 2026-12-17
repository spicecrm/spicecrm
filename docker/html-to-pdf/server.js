/**
 * html-to-pdf service
 *
 * Renders HTML with headless Chromium (puppeteer) and returns it either as a PDF
 * file or as a screenshot image.
 *
 * PDF - matches the contract expected by SpicePDFServiceHandler::getSpicePdf()
 * (api/modules/OutputTemplates/handlers/pdf/SpicePDFServiceHandler.php):
 *
 *   POST /  (or POST /pdf - same handler, whichever path is configured as
 *            `outputtemplates.spice_pdf_service_endpoint`)
 *   {
 *     "html": "<!DOCTYPE html>...",
 *     "options": {
 *       "format": "A4",
 *       "landscape": false,
 *       "margin": {"top": "0mm", "right": "0mm", "bottom": "0mm", "left": "0mm"},
 *       "displayHeaderFooter": true,
 *       "headerTemplate": "...",
 *       "footerTemplate": "..."
 *     }
 *   }
 *
 * -> 200, Content-Type: application/pdf, raw PDF bytes as the response body
 *    (no JSON envelope - the PHP caller only checks the HTTP status code and
 *    otherwise treats the response body as the file content).
 * -> non-200 on failure, with a short plain-text/JSON error message. The PHP
 *    caller only logs this text, it doesn't parse it.
 *
 * `options` is passed straight through to puppeteer's page.pdf(), so any
 * option page.pdf() supports can be used, not just the ones the PHP handler
 * currently sends.
 *
 * Screenshot - the remote equivalent of ChromeLocalPdfHandler::getScreenshot()
 * (api/modules/OutputTemplates/handlers/pdf/ChromeLocalPdfHandler.php):
 *
 *   POST /screenshot
 *   {
 *     "html": "<!DOCTYPE html>...",
 *     "selector": "body > *",     // optional, clips to that element
 *     "format": "png",            // png | jpeg | webp
 *     "encoding": "base64",       // optional, JSON envelope instead of raw bytes
 *     "viewport": {"width": 1280, "height": 800, "deviceScaleFactor": 1},
 *     "options": {...page.screenshot() options...}
 *   }
 *
 * -> 200, Content-Type: image/<format>, raw image bytes - or, with
 *    "encoding": "base64", a {"format", "mimeType", "data"} JSON envelope, which
 *    is what the PHP side needs to build a `data:` URL (see PageBuilderController).
 *
 * Chart - renders a spice chart without a frontend, the remote equivalent of
 * SpiceChartsLocalHandler (api/include/SpiceCharts/handlers/SpiceChartsLocalHandler.php),
 * which runs the same renderer with a locally installed node:
 *
 *   POST /chart
 *   {
 *     "chart": {...the chart description, SpiceChartSpecI in src/include/spicecharts/interfaces...},
 *     "format": "svg"             // svg (default) | png
 *   }
 *
 * -> 200, Content-Type: image/svg+xml with the svg markup, or image/png with the
 *    chart rasterized by Chromium in its own size.
 * -> 400 for a missing chart, 500 when the chart cannot be rendered.
 *
 * spicecharts.js is the bundle of the spice charts library (src/include/spicecharts),
 * built into the image by Dockerfile.html-to-pdf - the frontend draws its charts
 * from the same code.
 */

const express = require('express');
const puppeteer = require('puppeteer-core');
const {renderSpiceChart} = require('./spicecharts.js');

const PORT = process.env.PORT || 3000;
const API_KEY = process.env.API_KEY || null;
const REQUEST_TIMEOUT_MS = parseInt(process.env.REQUEST_TIMEOUT_MS || '30000', 10);
const MAX_BODY_SIZE = process.env.MAX_BODY_SIZE_MB ? `${process.env.MAX_BODY_SIZE_MB}mb` : '25mb';

// screenshots of a page that was never sized render against puppeteer's 800x600
// default, which cuts off most CRM templates - so they get an explicit default
const DEFAULT_VIEWPORT = { width: 1280, height: 800, deviceScaleFactor: 1 };

const IMAGE_MIME_TYPES = {
    png: 'image/png',
    jpeg: 'image/jpeg',
    webp: 'image/webp',
};

const app = express();
app.use(express.json({ limit: MAX_BODY_SIZE }));

// A single browser instance is reused across requests (each request gets its
// own page/tab); it's relaunched lazily if it ever crashes/disconnects.
let browserPromise = null;

function getBrowser() {
    if (!browserPromise) {
        browserPromise = puppeteer.launch({
            executablePath: process.env.PUPPETEER_EXECUTABLE_PATH,
            headless: true,
            args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage'],
        });
        browserPromise.then((browser) => {
            browser.on('disconnected', () => {
                browserPromise = null;
            });
        }).catch(() => {
            browserPromise = null;
        });
    }
    return browserPromise;
}

function checkApiKey(req, res) {
    if (!API_KEY) return true;
    if (req.get('x-api-key') === API_KEY) return true;
    res.status(401).json({ error: 'Unauthorized' });
    return false;
}

function getHtml(req, res) {
    const html = (req.body || {}).html;
    if (!html || typeof html !== 'string') {
        res.status(400).json({ error: "Request body must be JSON with an 'html' (string) field." });
        return null;
    }
    return html;
}

async function renderPdf(req, res) {
    if (!checkApiKey(req, res)) return;

    const html = getHtml(req, res);
    if (html === null) return;

    const { options } = req.body;

    const pdfOptions = { ...(options || {}) };
    // most HTML/CSS templates rely on background colors/images to render correctly
    if (pdfOptions.printBackground === undefined) pdfOptions.printBackground = true;

    let page = null;
    try {
        const browser = await getBrowser();
        page = await browser.newPage();
        await page.setContent(html, { waitUntil: 'networkidle0', timeout: REQUEST_TIMEOUT_MS });
        const pdfBuffer = await page.pdf(pdfOptions);

        res.status(200).set('Content-Type', 'application/pdf').send(pdfBuffer);
    } catch (err) {
        console.error('PDF rendering failed:', err);
        res.status(500).json({ error: `PDF rendering failed: ${err.message}` });
    } finally {
        if (page) await page.close().catch(() => {});
    }
}

async function renderScreenshot(req, res) {
    if (!checkApiKey(req, res)) return;

    const html = getHtml(req, res);
    if (html === null) return;

    const { selector, format, encoding, viewport, options } = req.body;

    const imageFormat = format || 'png';
    if (!IMAGE_MIME_TYPES[imageFormat]) {
        res.status(400).json({ error: `Unsupported 'format': ${imageFormat}. Supported: ${Object.keys(IMAGE_MIME_TYPES).join(', ')}.` });
        return;
    }
    if (selector !== undefined && (typeof selector !== 'string' || !selector.trim())) {
        res.status(400).json({ error: "'selector' must be a non-empty CSS selector string." });
        return;
    }

    const screenshotOptions = { ...(options || {}), type: imageFormat };
    // puppeteer rejects `quality` outright for png, even when it is null/undefined
    if (imageFormat === 'png') delete screenshotOptions.quality;
    // the response encoding is this endpoint's own `encoding` field, and writing
    // the image to a file inside the container is never what a caller wants here
    delete screenshotOptions.encoding;
    delete screenshotOptions.path;
    // an element screenshot is already a clip, which puppeteer refuses to combine
    // with fullPage
    if (selector) delete screenshotOptions.fullPage;

    let page = null;
    try {
        const browser = await getBrowser();
        page = await browser.newPage();
        await page.setViewport({ ...DEFAULT_VIEWPORT, ...(viewport || {}) });
        await page.setContent(html, { waitUntil: 'networkidle0', timeout: REQUEST_TIMEOUT_MS });

        // the selector reaches Chromium as a CDP argument, never as interpolated
        // page script, so it needs no escaping/whitelisting of its own
        let target = page;
        if (selector) {
            target = await page.$(selector);
            if (!target) {
                res.status(404).json({ error: `No element matches the selector: ${selector}` });
                return;
            }
        }

        const imageBuffer = await target.screenshot(screenshotOptions);

        if (encoding === 'base64') {
            res.status(200).json({
                format: imageFormat,
                mimeType: IMAGE_MIME_TYPES[imageFormat],
                data: Buffer.from(imageBuffer).toString('base64'),
            });
            return;
        }

        res.status(200).set('Content-Type', IMAGE_MIME_TYPES[imageFormat]).send(Buffer.from(imageBuffer));
    } catch (err) {
        console.error('Screenshot rendering failed:', err);
        res.status(500).json({ error: `Screenshot rendering failed: ${err.message}` });
    } finally {
        if (page) await page.close().catch(() => {});
    }
}

async function renderChart(req, res) {
    if (!checkApiKey(req, res)) return;

    const { chart, format } = req.body || {};
    if (!chart || typeof chart !== 'object') {
        res.status(400).json({ error: "Request body must be JSON with a 'chart' (object) field." });
        return;
    }

    let svg;
    try {
        svg = renderSpiceChart(chart);
    } catch (err) {
        console.error('Chart rendering failed:', err);
        res.status(500).json({ error: `Chart rendering failed: ${err.message}` });
        return;
    }

    if (format !== 'png') {
        res.status(200).set('Content-Type', 'image/svg+xml; charset=utf-8').send(svg);
        return;
    }

    let page = null;
    try {
        const browser = await getBrowser();
        page = await browser.newPage();
        await page.setViewport({ width: Math.ceil(chart.width), height: Math.ceil(chart.height), deviceScaleFactor: 2 });
        await page.setContent(`<!DOCTYPE html><html><body style="margin:0">${svg}</body></html>`, { timeout: REQUEST_TIMEOUT_MS });
        const element = await page.$('svg');
        const png = await element.screenshot({ type: 'png', omitBackground: false });

        res.status(200).set('Content-Type', 'image/png').send(png);
    } catch (err) {
        console.error('Chart rasterizing failed:', err);
        res.status(500).json({ error: `Chart rasterizing failed: ${err.message}` });
    } finally {
        if (page) await page.close().catch(() => {});
    }
}

app.get('/health', (req, res) => res.json({ status: 'ok' }));
app.post('/chart', renderChart);
app.post('/', renderPdf);
app.post('/pdf', renderPdf);
app.post('/screenshot', renderScreenshot);

app.listen(PORT, () => {
    console.log(`html-to-pdf service listening on port ${PORT}`);
});

process.on('SIGTERM', async () => {
    if (browserPromise) {
        const browser = await browserPromise.catch(() => null);
        if (browser) await browser.close().catch(() => {});
    }
    process.exit(0);
});
