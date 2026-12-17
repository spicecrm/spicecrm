/**
 * pdflib service
 *
 * Exposes each of the SpiceCRM repo's pdf-lib based PDF processor scripts as its own
 * POST endpoint. Each script is copied unmodified into this image at its exact original
 * repo-relative path (see docker/Dockerfile.pdflib), so its own require()-relative paths
 * to pdf-lib.min.js / pdf-lib.js / sRGB.icc keep resolving without any changes.
 *
 *   POST /embed-xml-to-pdf     -> SalesDocs/TemplatePostProcessors/embedXmlToPdf.js
 *   POST /add-watermark-to-pdf -> OutputTemplates/TemplatePostProcessors/addWatermarkToPdf.js
 *   POST /extract-embedded-xml -> IncomingInvoices/PDFProcessors/extractEmbeddedXml.js
 *   POST /pdf-to-images        -> no script of the repo: an image per page of a PDF, the first
 *                                 maxPages of them, rendered with poppler (pdftoppm/pdfinfo),
 *                                 pdf-lib cannot rasterize a page
 *
 * see docker/readme.md for the full request/response contract of each endpoint
 */

const express = require('express');
const { execFile } = require('child_process');
const fs = require('fs/promises');
const os = require('os');
const path = require('path');
const { promisify } = require('util');

const execFileAsync = promisify(execFile);

const PORT = process.env.PORT || 3600;
const API_KEY = process.env.API_KEY || null;
const MAX_BODY_SIZE = process.env.MAX_BODY_SIZE_MB ? `${process.env.MAX_BODY_SIZE_MB}mb` : '25mb';

// how a page is rasterized when the caller asks for no size at all
const DEFAULT_DPI = parseInt(process.env.PDF_TO_IMAGES_DPI || '150', 10);

// how many pages are rendered when the caller asks for no number: rendering a long document
// takes as long as it has pages, and what a caller usually wants is the first few of them
const DEFAULT_MAX_PAGES = parseInt(process.env.PDF_TO_IMAGES_MAX_PAGES || '5', 10);

// what a page image may be rendered as, with the arguments poppler takes for it
const IMAGE_FORMATS = {
    png: { arg: '-png', extension: 'png', mimeType: 'image/png' },
    jpeg: { arg: '-jpeg', extension: 'jpg', mimeType: 'image/jpeg' },
};

const { embedXmlToPdf } = require('./repo/api/extensions/modules/SalesDocs/TemplatePostProcessors/embedXmlToPdf.js');
const { addWatermarkToPdf } = require('./repo/api/extensions/modules/OutputTemplates/TemplatePostProcessors/addWatermarkToPdf.js');
const { extractEmbeddedXml } = require('./repo/api/extensions/modules/IncomingInvoices/PDFProcessors/extractEmbeddedXml.js');

class HttpError extends Error {
    constructor(status, message) {
        super(message);
        this.status = status;
    }
}

const app = express();
app.use(express.json({ limit: MAX_BODY_SIZE }));

function checkApiKey(req, res) {
    if (!API_KEY) return true;
    if (req.get('x-api-key') === API_KEY) return true;
    res.status(401).json({ error: 'Unauthorized' });
    return false;
}

function decodeBase64Field(body, field) {
    const value = body ? body[field] : undefined;
    if (!value || typeof value !== 'string') {
        throw new HttpError(400, `Request body must be JSON with a '${field}' (base64 string) field.`);
    }
    return Buffer.from(value, 'base64');
}

function withOptions(source, keys) {
    const options = {};
    for (const key of keys) {
        if (source[key] !== undefined) options[key] = source[key];
    }
    return options;
}

function wrapHandler(fn) {
    return async (req, res) => {
        if (!checkApiKey(req, res)) return;
        try {
            await fn(req, res);
        } catch (err) {
            const status = err instanceof HttpError ? err.status : 500;
            if (!(err instanceof HttpError)) console.error(err);
            res.status(status).json({ error: err.message });
        }
    };
}

/**
 * the size of a rendered image, read out of the bytes rather than trusted from the request:
 * poppler rounds the target it was given.
 */
function imageSize(buffer, format) {
    if (format === 'png' && buffer.length > 24) {
        return { width: buffer.readUInt32BE(16), height: buffer.readUInt32BE(20) };
    }

    // jpeg: the frame header carries the size, it sits behind a chain of markers
    for (let offset = 2; offset + 9 < buffer.length && buffer[offset] === 0xff;) {
        const marker = buffer[offset + 1];
        const length = buffer.readUInt16BE(offset + 2);

        if (marker >= 0xc0 && marker <= 0xcf && marker !== 0xc4 && marker !== 0xc8 && marker !== 0xcc) {
            return { height: buffer.readUInt16BE(offset + 5), width: buffer.readUInt16BE(offset + 7) };
        }

        offset += 2 + length;
    }

    return { width: null, height: null };
}

/**
 * the pages of a pdf with the size poppler reports for each of them, in pt
 */
async function readPageSizes(pdfPath) {
    let info;
    try {
        info = await execFileAsync('pdfinfo', [pdfPath]);
    } catch (err) {
        // what poppler says about the file names the temp path it was written to, which tells a caller nothing
        throw new HttpError(400, 'The file cannot be read as a PDF.');
    }

    const pageCount = parseInt((info.stdout.match(/^Pages:\s+(\d+)/m) || [])[1] || '0', 10);

    if (pageCount === 0) throw new HttpError(400, 'The file holds no page, it is no readable PDF.');

    // without a page range pdfinfo reports the size of the first page only
    const sizes = await execFileAsync('pdfinfo', ['-f', '1', '-l', String(pageCount), pdfPath], { maxBuffer: 32 * 1024 * 1024 });

    const pages = [];
    const sizePattern = /^Page\s+(\d+) size:\s+([\d.]+) x ([\d.]+) pts/gm;
    let match;
    while ((match = sizePattern.exec(sizes.stdout)) !== null) {
        pages[parseInt(match[1], 10) - 1] = { width: parseFloat(match[2]), height: parseFloat(match[3]) };
    }

    // a pdf poppler reports no per page size for still has its pages, they render at the default scale
    for (let page = 0; page < pageCount; page++) {
        if (!pages[page]) pages[page] = null;
    }

    return pages.slice(0, pageCount);
}

/**
 * the poppler arguments scaling one page into the box the caller asked for. the aspect ratio of the
 * page is kept, so the image fits into the box rather than filling it.
 */
function scaleArguments(pageSize, maxWidth, maxHeight) {
    if (!maxWidth && !maxHeight) return ['-r', String(DEFAULT_DPI)];

    // one dimension only: poppler derives the other from the aspect ratio of the page itself
    if (!maxHeight) return ['-scale-to-x', String(maxWidth), '-scale-to-y', '-1'];
    if (!maxWidth) return ['-scale-to-y', String(maxHeight), '-scale-to-x', '-1'];

    // both: whichever of the two the page hits first decides the scale. at scale 1 a pt renders as a pixel
    if (!pageSize) return ['-scale-to', String(Math.max(maxWidth, maxHeight))];

    const scale = Math.min(maxWidth / pageSize.width, maxHeight / pageSize.height);

    // both sides are computed from that one scale and rounded down: letting poppler derive the second one
    // rounds it up and the image comes back a pixel wider or taller than the box it was asked to fit into
    return [
        '-scale-to-x', String(Math.max(1, Math.floor(pageSize.width * scale))),
        '-scale-to-y', String(Math.max(1, Math.floor(pageSize.height * scale))),
    ];
}

/**
 * reads a positive whole number out of the request, undefined when the caller passed none
 */
function readPositiveNumber(body, field, unit) {
    if (body[field] === undefined || body[field] === null || body[field] === '') return undefined;

    const value = Number(body[field]);
    if (!Number.isFinite(value) || value <= 0) throw new HttpError(400, `'${field}' must be a positive number of ${unit}.`);

    return Math.round(value);
}

app.get('/health', (req, res) => res.json({ status: 'ok' }));

app.post('/embed-xml-to-pdf', wrapHandler(async (req, res) => {
    const body = req.body || {};
    const pdfBytes = decodeBase64Field(body, 'pdf');
    const xmlBytes = decodeBase64Field(body, 'xml');

    const options = withOptions(body, ['mimeType', 'description', 'profile', 'zugferdVersion', 'zugferdXmp']);
    if (body.filename !== undefined) options.xmlFilename = body.filename;

    const result = await embedXmlToPdf(pdfBytes, xmlBytes, options);

    res.status(200).set('Content-Type', 'application/pdf').send(Buffer.from(result));
}));

app.post('/add-watermark-to-pdf', wrapHandler(async (req, res) => {
    const body = req.body || {};
    const pdfBytes = decodeBase64Field(body, 'pdf');
    const text = typeof body.text === 'string' && body.text ? body.text : 'DRAFT';

    const options = withOptions(body, ['fontSize', 'opacity', 'rotation', 'color']);

    const result = await addWatermarkToPdf(pdfBytes, text, options);

    res.status(200).set('Content-Type', 'application/pdf').send(Buffer.from(result));
}));

app.post('/extract-embedded-xml', wrapHandler(async (req, res) => {
    const body = req.body || {};
    const pdfBytes = decodeBase64Field(body, 'pdf');

    const result = await extractEmbeddedXml(pdfBytes);

    if (!result) {
        res.status(200).json({ found: false });
        return;
    }

    res.status(200).json({
        found: true,
        filename: result.name,
        xml: Buffer.from(result.bytes).toString('utf8'),
    });
}));

app.post('/pdf-to-images', wrapHandler(async (req, res) => {
    const body = req.body || {};
    const pdfBytes = decodeBase64Field(body, 'pdf');

    const format = IMAGE_FORMATS[body.format || 'png'];
    if (!format) {
        throw new HttpError(400, `Unsupported 'format': ${body.format}. Supported: ${Object.keys(IMAGE_FORMATS).join(', ')}.`);
    }

    const maxWidth = readPositiveNumber(body, 'maxWidth', 'pixels');
    const maxHeight = readPositiveNumber(body, 'maxHeight', 'pixels');
    const maxPages = readPositiveNumber(body, 'maxPages', 'pages') ?? DEFAULT_MAX_PAGES;

    const workingDirectory = await fs.mkdtemp(path.join(os.tmpdir(), 'pdf-to-images-'));

    try {
        const pdfPath = path.join(workingDirectory, 'input.pdf');
        await fs.writeFile(pdfPath, pdfBytes);

        const pageSizes = await readPageSizes(pdfPath);
        const pages = [];

        // the document says how many pages it has, the request how many of them are rendered
        const renderedPages = Math.min(pageSizes.length, maxPages);

        for (let index = 0; index < renderedPages; index++) {
            const pageNumber = index + 1;
            const outputPrefix = path.join(workingDirectory, `page-${pageNumber}`);

            // -singlefile renders exactly one page into exactly that name, without poppler numbering it
            await execFileAsync('pdftoppm', [
                format.arg,
                ...scaleArguments(pageSizes[index], maxWidth, maxHeight),
                '-f', String(pageNumber),
                '-l', String(pageNumber),
                '-singlefile',
                pdfPath,
                outputPrefix,
            ]);

            const image = await fs.readFile(`${outputPrefix}.${format.extension}`);
            const size = imageSize(image, body.format || 'png');

            pages.push({
                page: pageNumber,
                width: size.width,
                height: size.height,
                mimeType: format.mimeType,
                data: image.toString('base64'),
            });
        }

        res.status(200).json({ pageCount: pageSizes.length, pages });
    } finally {
        await fs.rm(workingDirectory, { recursive: true, force: true }).catch(() => {});
    }
}));

app.listen(PORT, () => {
    console.log(`pdflib service listening on port ${PORT}`);
});
