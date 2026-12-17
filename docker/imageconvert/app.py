"""
Image Convert Service

A single REST endpoint that accepts one source image (base64 encoded, any
format Pillow/pillow-heif/pillow-avif-plugin can decode - including
HEIC/HEIF and AVIF) and an array of desired outputs. Each output spec may
set a target format, an optional width and/or height, an optional fit mode
governing how width+height are applied, and an optional quality. Omitting
width/height just re-encodes the source at its original size in the
requested format.

Fit modes (only relevant when both width and height are given):
    contain (default) - scale down/up to fit entirely within the box,
                         preserving aspect ratio (may be smaller than the box
                         on one axis)
    stretch            - resize to exactly width x height, ignoring aspect
                         ratio (may distort the image)
    cover              - scale to fully cover the box, preserving aspect
                         ratio, then center-crop the overflow

POST /convert
{
    "image": "<base64, with or without a data:image/...;base64, prefix>",
    "outputs": [
        {"format": "jpg", "width": 800, "height": 600, "quality": 85, "fit": "cover"},
        {"format": "jpg", "width": 200, "height": 300, "fit": "stretch"},
        {"format": "jpg"}
    ]
}

-> 200
{
    "source": {"width": 4032, "height": 3024},
    "results": [
        {"index": 0, "format": "jpg", "width": 800, "height": 600, "quality": 85,
         "mimeType": "image/jpeg", "data": "<base64>"},
        ...
    ]
}

Any output spec that fails (unknown format, bad width/height, ...) is
reported as an item with an "error" field instead of failing the whole
request.

POST /images
{
    "file": "<base64 of a pdf>",
    "minSize": 80
}

-> 200
{
    "images": [
        {"page": 1, "width": 413, "height": 531, "mimeType": "image/jpeg", "data": "<base64>"},
        ...
    ]
}

Returns every picture embedded in the pages of a PDF, whatever its encoding,
as JPEG, largest first; pictures smaller than minSize pixels (default 80) on
either side, e.g. icons, are left out.
"""

import base64
import io
import os
import re

from flask import Flask, jsonify, request
from PIL import Image, ImageOps
import pillow_heif
import pypdfium2
import pypdfium2.raw as pdfium_c
import pillow_avif  # noqa: F401  (import registers the AVIF plugin with Pillow)

pillow_heif.register_heif_opener()

app = Flask(__name__)
app.config['MAX_CONTENT_LENGTH'] = int(os.environ.get('MAX_CONTENT_LENGTH_MB', '25')) * 1024 * 1024

FORMAT_ALIASES = {
    'jpg': 'JPEG', 'jpeg': 'JPEG',
    'png': 'PNG',
    'webp': 'WEBP',
    'gif': 'GIF',
    'bmp': 'BMP',
    'tiff': 'TIFF', 'tif': 'TIFF',
    'heic': 'HEIF', 'heif': 'HEIF',
    'avif': 'AVIF',
}

MIME_TYPES = {
    'JPEG': 'image/jpeg', 'PNG': 'image/png', 'WEBP': 'image/webp',
    'GIF': 'image/gif', 'BMP': 'image/bmp', 'TIFF': 'image/tiff',
    'HEIF': 'image/heif', 'AVIF': 'image/avif',
}

FIT_MODES = {'contain', 'stretch', 'cover'}

DATA_URI_RE = re.compile(r'^data:image/[a-zA-Z0-9.+-]+;base64,', re.IGNORECASE)


def decode_source_image(raw_base64: str) -> Image.Image:
    cleaned = DATA_URI_RE.sub('', raw_base64.strip())
    binary = base64.b64decode(cleaned, validate=False)
    image = Image.open(io.BytesIO(binary))
    image.load()
    # normalize orientation from EXIF before any resizing/encoding happens
    return ImageOps.exif_transpose(image)


def resize_image(image: Image.Image, width, height, fit_mode=None) -> Image.Image:
    if not width and not height:
        return image

    fit_mode = (fit_mode or 'contain').lower()
    if fit_mode not in FIT_MODES:
        raise ValueError(f"Unsupported fit mode '{fit_mode}'. Expected one of: {', '.join(sorted(FIT_MODES))}.")

    src_width, src_height = image.size
    width = int(width) if width else None
    height = int(height) if height else None

    if width and height:
        if fit_mode == 'stretch':
            # resize to exactly width x height, ignoring aspect ratio
            return image.resize((width, height))
        if fit_mode == 'cover':
            # scale to fully cover the box, preserving aspect ratio, then center-crop the overflow
            return ImageOps.fit(image, (width, height), method=Image.LANCZOS)
        # contain: fit entirely within the box, preserving aspect ratio
        return ImageOps.contain(image, (width, height))
    if width:
        ratio = width / src_width
        return image.resize((width, max(1, round(src_height * ratio))))
    ratio = height / src_height
    return image.resize((max(1, round(src_width * ratio)), height))


def encode_image(image: Image.Image, pillow_format: str, quality) -> bytes:
    if pillow_format == 'JPEG' and image.mode in ('RGBA', 'P', 'LA'):
        image = image.convert('RGB')

    save_kwargs = {}
    if pillow_format in ('JPEG', 'WEBP', 'HEIF', 'AVIF'):
        save_kwargs['quality'] = int(quality) if quality is not None else 85

    buffer = io.BytesIO()
    image.save(buffer, format=pillow_format, **save_kwargs)
    return buffer.getvalue()


@app.route('/health', methods=['GET'])
def health():
    return jsonify({'status': 'ok'})


@app.route('/convert', methods=['POST'])
def convert():
    payload = request.get_json(silent=True, force=True)
    if not payload or not payload.get('image'):
        return jsonify({'error': "Request body must be JSON with an 'image' (base64) field."}), 400

    outputs = payload.get('outputs')
    if not isinstance(outputs, list) or not outputs:
        return jsonify({'error': "'outputs' must be a non-empty array of output specs."}), 400

    try:
        source_image = decode_source_image(payload['image'])
    except Exception as exc:
        return jsonify({'error': f'Could not decode source image: {exc}'}), 400

    results = []
    for index, spec in enumerate(outputs):
        spec = spec or {}
        requested_format = str(spec.get('format', '')).lower().lstrip('.')
        pillow_format = FORMAT_ALIASES.get(requested_format)

        if not pillow_format:
            results.append({
                'index': index,
                'format': spec.get('format'),
                'error': f"Unsupported/unknown format '{spec.get('format')}'.",
            })
            continue

        try:
            resized = resize_image(source_image, spec.get('width'), spec.get('height'), spec.get('fit'))
            data = encode_image(resized, pillow_format, spec.get('quality'))

            results.append({
                'index': index,
                'format': requested_format,
                'width': resized.width,
                'height': resized.height,
                'quality': spec.get('quality'),
                'fit': spec.get('fit', 'contain'),
                'mimeType': MIME_TYPES.get(pillow_format, 'application/octet-stream'),
                'data': base64.b64encode(data).decode('ascii'),
            })
        except Exception as exc:
            results.append({
                'index': index,
                'format': requested_format,
                'error': str(exc),
            })

    return jsonify({
        'source': {'width': source_image.width, 'height': source_image.height},
        'results': results,
    })


def embedded_images(binary: bytes, min_size: int) -> list:
    """The pictures embedded in the pages of a PDF as JPEG, largest first."""
    document = pypdfium2.PdfDocument(binary)
    images = []
    try:
        for index in range(len(document)):
            page = document[index]
            for image_object in page.get_objects(filter=[pdfium_c.FPDF_PAGEOBJ_IMAGE], max_depth=5):
                try:
                    image = image_object.get_bitmap(render=False).to_pil()
                except Exception:
                    continue
                if image.width < min_size or image.height < min_size:
                    continue
                data = encode_image(image, 'JPEG', 90)
                images.append({
                    'page': index + 1,
                    'width': image.width,
                    'height': image.height,
                    'mimeType': 'image/jpeg',
                    'data': base64.b64encode(data).decode('ascii'),
                })
    finally:
        document.close()
    return sorted(images, key=lambda item: item['width'] * item['height'], reverse=True)


@app.route('/images', methods=['POST'])
def images():
    payload = request.get_json(silent=True, force=True)
    if not payload or not payload.get('file'):
        return jsonify({'error': "Request body must be JSON with a 'file' (base64 of a pdf) field."}), 400

    try:
        binary = base64.b64decode(DATA_URI_RE.sub('', payload['file'].strip()), validate=False)
    except Exception as exc:
        return jsonify({'error': f'Could not decode the file: {exc}'}), 400
    if not binary.startswith(b'%PDF'):
        return jsonify({'error': 'The file is no PDF.'}), 400

    try:
        return jsonify({'images': embedded_images(binary, int(payload.get('minSize') or 80))})
    except Exception as exc:
        return jsonify({'error': f'Could not read the PDF: {exc}'}), 400


if __name__ == '__main__':
    app.run(host='0.0.0.0', port=int(os.environ.get('PORT', 8080)))
