"""
PDF Diff Service

Compares the text of two PDF files word by word, the way the Compare tool of
Stirling-PDF does it in the browser, and returns the result as a PDF. Words
only in the original are highlighted red, words only in the changed file
green, and a bar in the margin marks every changed line. The pages stay
vector, text remains selectable. Only the text counts - a moved image or a
changed colour is no difference. The whole document is compared as one word
sequence, so text that only moved to another page is no difference either.

Two layouts (option 'mode'):
    full     every page of the original next to the same page of the
             changed file
    changes  only the changed sections: for each change the lines around it
             in the original next to the same lines in the changed file, one
             excerpt per PDF page

Every change is a bookmark pointing to the page showing it. On request
(index=true) the result starts with an index page listing every change with
its pages and text, each entry linked to that page.

POST /diff
    The two files as multipart fields 'original' and 'changed', or as
    {"original": "<base64>", "changed": "<base64>"} in a JSON body.

    Options (query string, form field or json field):
        mode          = full (default) | changes
        output        = pdf (default) | json - json returns the PDF base64
                        encoded together with the change index
        originalLabel = caption above the original (default "Original")
        changedLabel  = caption above the changed file (default "Changed")
        texts         = the other texts of the PDF as JSON object, all
                        optional: index ("Changes"), page ("Page"),
                        removed ("Removed"), added ("Added"),
                        replaced ("Changed"), none ("No differences")
        index         = false (default) | true - start with an index page
        mark          = true (default) | false - bars in the margin
        skip          = false (default) | true - mode full only: leave out
                        the page pairs without differences
        rotated       = false (default) | true - compare rotated text too;
                        left out by default because it is mostly a
                        watermark such as DRAFT across the page

-> 200 application/pdf, with the headers
       X-Pages-Total    the number of page pairs, the page count of the longer file
       X-Pages-Differ   the number of page pairs with differences (0 = same text)
       X-Words-Removed  the number of words only in the original
       X-Words-Added    the number of words only in the changed file
   or with output=json
       {"file": "<base64>", "pagesTotal": 8, "pagesDiffer": 3,
        "wordsRemoved": 12, "wordsAdded": 30,
        "changes": [{"type": "removed|added|replaced",
                     "originalPage": 3, "changedPage": 3,   (1 based, null without words on that side)
                     "originalText": "...", "changedText": "...",
                     "outputPage": 2}, ...]}               (the page of the result showing it, 1 based)
   When nothing is left to show - the same texts with 'skip' or in mode
   changes, without index page - the status is 204 without body (with
   output=json an empty 'file'); with the index page the result is that page
   saying there are no differences.

Errors are returned as {"error": "..."} with status 400 (nothing or invalid
input sent), 413 (too large), 415 (not a PDF), 422 (a PDF cannot be read) or
500 (the comparison failed).
"""

import base64
import binascii
import difflib
import io
import json
import logging
import os
from dataclasses import dataclass, field
from itertools import zip_longest

import pdfplumber
from flask import Flask, jsonify, request, send_file
from pypdf import PageObject, PdfReader, PdfWriter, Transformation
from pypdf.annotations import Link
from pypdf.errors import PdfReadError
from pypdf.generic import RectangleObject
from reportlab.lib.colors import Color
from reportlab.pdfbase.pdfmetrics import stringWidth
from reportlab.pdfgen import canvas

logging.basicConfig(level=logging.INFO)
log = logging.getLogger('pdfdiff')

app = Flask(__name__)
app.config['MAX_CONTENT_LENGTH'] = int(os.environ.get('MAX_CONTENT_LENGTH_MB', '100')) * 1024 * 1024

PDF_SIGNATURE = b'%PDF-'
# room between and around the two columns and for the caption above them, in points
GUTTER = 24
MARGIN = 18
CAPTION_HEIGHT = 22
BAR_WIDTH = 4
# how much of the page above and below a change an excerpt shows, and how close two changes may be to share one
CONTEXT = 36
MERGE_DISTANCE = 12
# the index page: A4 portrait
INDEX_SIZE = (595.0, 842.0)
INDEX_ROW = 15
INDEX_FONT = 'Helvetica'
INDEX_FONT_SIZE = 8.5
TEXT_EXCERPT = 160

REMOVED = Color(0.86, 0.15, 0.15, alpha=0.35)
ADDED = Color(0.10, 0.62, 0.25, alpha=0.35)
REMOVED_BAR = Color(0.86, 0.15, 0.15)
ADDED_BAR = Color(0.10, 0.62, 0.25)
CAPTION = Color(0.25, 0.25, 0.25)
FRAME = Color(0.8, 0.8, 0.8)

DEFAULT_TEXTS = {'index': 'Changes', 'page': 'Page', 'removed': 'Removed', 'added': 'Added', 'replaced': 'Changed',
                 'none': 'No differences'}


class ServiceError(Exception):
    """An error answered with its status and message."""

    def __init__(self, message: str, status: int):
        super().__init__(message)
        self.status = status


@app.errorhandler(ServiceError)
def handle_service_error(error: ServiceError):
    return jsonify({'error': str(error)}), error.status


@app.errorhandler(413)
def handle_too_large(_error):
    return jsonify({'error': f"files larger than {app.config['MAX_CONTENT_LENGTH'] // 1024 // 1024} MB"}), 413


@dataclass
class Word:
    """A word of a page, its box relative to the lower left corner of the page."""
    text: str
    page: int
    x0: float
    y0: float
    x1: float
    y1: float


@dataclass
class Document:
    """The pages and the words of one PDF."""
    reader: PdfReader
    words: list
    highlights: dict = field(default_factory=dict)


@dataclass
class Change:
    """One difference: the words only in the original, the words only in the changed file, and where it sits."""
    removed: list
    added: list
    original_anchor: Word | None
    changed_anchor: Word | None
    output_page: int = 0

    @property
    def type(self) -> str:
        return 'replaced' if self.removed and self.added else 'removed' if self.removed else 'added'

    @property
    def original_page(self) -> int | None:
        words = self.removed or ([self.original_anchor] if self.original_anchor else [])
        return words[0].page if words else None

    @property
    def changed_page(self) -> int | None:
        words = self.added or ([self.changed_anchor] if self.changed_anchor else [])
        return words[0].page if words else None


@dataclass
class Band:
    """A horizontal strip of a page, from y0 up to y1."""
    page: int
    y0: float
    y1: float


@dataclass
class Excerpt:
    """The strips of both files showing one or more neighbouring changes."""
    original: list
    changed: list
    changes: list


@dataclass
class Options:
    """The options of a comparison request."""
    labels: tuple
    texts: dict
    mark: bool
    skip: bool
    index: bool


# ---------------------------------------------------------------- input

def read_request():
    """The original and the changed file and the other fields of the request."""
    if request.mimetype == 'multipart/form-data':
        files = {}
        for name in ('original', 'changed'):
            upload = request.files.get(name)
            if not upload:
                raise ServiceError(f"missing multipart field '{name}'", 400)
            files[name] = upload.read()
        return files['original'], files['changed'], request.form.to_dict()

    body = request.get_json(silent=True)
    if not isinstance(body, dict):
        raise ServiceError("send the files as multipart fields or as json {'original': ..., 'changed': ...}", 400)

    files = {}
    for name in ('original', 'changed'):
        if not body.get(name):
            raise ServiceError(f"missing '{name}'", 400)
        try:
            files[name] = base64.b64decode(body[name], validate=False)
        except (binascii.Error, TypeError, ValueError):
            raise ServiceError(f"'{name}' is not valid base64", 400)
    return files['original'], files['changed'], body


def raw_option(fields: dict, name: str):
    """A request option from the query string or the body, None when it is missing."""
    value = request.args.get(name, fields.get(name))
    return None if value is None or value == '' else value


def flag(fields: dict, name: str, default: bool) -> bool:
    """A boolean request option."""
    value = raw_option(fields, name)
    return default if value is None else str(value).lower() in ('1', 'true', 'yes', 'on')


def choice(fields: dict, name: str, allowed: tuple) -> str:
    """A request option validated against the allowed values, the first one by default."""
    value = str(raw_option(fields, name) or allowed[0]).lower()
    if value not in allowed:
        raise ServiceError(f"'{name}' must be one of {', '.join(allowed)}", 400)
    return value


def text_option(value, default: str) -> str:
    """A caption, at most 120 characters."""
    return str(value)[:120] if value else default


def texts_option(fields: dict) -> dict:
    """The texts of the PDF, the defaults for those not sent."""
    value = raw_option(fields, 'texts')
    if isinstance(value, str):
        try:
            value = json.loads(value)
        except ValueError:
            raise ServiceError("'texts' is not valid JSON", 400)
    if value is not None and not isinstance(value, dict):
        raise ServiceError("'texts' must be a JSON object", 400)
    return {key: text_option((value or {}).get(key), default) for key, default in DEFAULT_TEXTS.items()}


def load(data: bytes, name: str, with_rotated: bool) -> Document:
    """The pages and the words of a PDF, rotated text only on request; refused when it is none or cannot be read."""
    # some writers put a few bytes of garbage before the header, which readers accept within the first kilobyte
    if PDF_SIGNATURE not in data[:1024]:
        raise ServiceError(f"'{name}' is not a PDF", 415)
    try:
        reader = PdfReader(io.BytesIO(data))
        if reader.is_encrypted:
            reader.decrypt('')
        return Document(reader, extract_words(data, with_rotated))
    except ServiceError:
        raise
    except Exception as error:
        log.warning('%s cannot be read: %s', name, error)
        raise ServiceError(f"'{name}' cannot be read", 422)


def extract_words(data: bytes, with_rotated: bool) -> list:
    """Every word of the PDF in reading order, its box relative to the lower left corner of the page."""
    words = []
    with pdfplumber.open(io.BytesIO(data)) as pdf:
        for number, page in enumerate(pdf.pages):
            # pdfplumber measures from the top left of the page, PDF user space from the bottom left
            height = float(page.height)
            if not with_rotated:
                page = page.filter(lambda obj: obj.get('object_type') != 'char' or not is_rotated(obj))
            for word in page.extract_words(use_text_flow=True):
                words.append(Word(word['text'], number, float(word['x0']), height - float(word['bottom']),
                                  float(word['x1']), height - float(word['top'])))
    return words


def is_rotated(char: dict) -> bool:
    """Whether a character is drawn turned against the page - pdfminer's upright flag calls 45 degrees upright."""
    a, b, c, d, _e, _f = char.get('matrix') or (1, 0, 0, 1, 0, 0)
    scale = max(abs(a), abs(d), 1e-9)
    return abs(b) > 0.01 * scale or abs(c) > 0.01 * scale


# ---------------------------------------------------------------- compare

def compare(original: Document, changed: Document) -> list:
    """The differences of both documents in reading order; their words are noted as highlights of their pages."""
    matcher = difflib.SequenceMatcher(None, [word.text for word in original.words], [word.text for word in changed.words],
                                      autojunk=False)
    changes = []
    for operation, a_start, a_end, b_start, b_end in matcher.get_opcodes():
        if operation == 'equal':
            continue
        removed, added = original.words[a_start:a_end], changed.words[b_start:b_end]
        for document, words in ((original, removed), (changed, added)):
            for word in words:
                document.highlights.setdefault(word.page, []).append(word)
        changes.append(Change(removed, added, anchor(original.words, a_start), anchor(changed.words, b_start)))
    return changes


def anchor(words: list, position: int) -> Word | None:
    """The word a change without words on this side sits at: the one before the position, else the one at it."""
    if position > 0:
        return words[position - 1]
    return words[0] if words else None


def page_size(reader: PdfReader, number: int) -> tuple:
    """Width and height of a page, (0, 0) beyond the last page."""
    if number is None or number >= len(reader.pages):
        return 0.0, 0.0
    box = reader.pages[number].mediabox
    return float(box.width), float(box.height)


# ---------------------------------------------------------------- render

def place(target: PageObject, reader: PdfReader, number: int, x: float, y: float, band: Band | None = None):
    """Draw a page of the reader onto the target with its lower left corner at x, y - only the band, if given."""
    page = reader.pages[number]
    box = page.mediabox
    previous_cropbox = page.cropbox
    # pypdf clips a merged page to its crop box, so only the band ends up in the result, no hidden text around it
    page.cropbox = RectangleObject((float(box.left), float(box.bottom) + band.y0, float(box.right), float(box.bottom) + band.y1)) \
        if band else box
    target.merge_transformed_page(page, Transformation().translate(x - float(box.left), y - float(box.bottom)))
    page.cropbox = previous_cropbox


def draw_column(sheet: canvas.Canvas, column: dict, mark: bool, side: str):
    """Caption, frame, highlights and margin bars of one column of a result page."""
    x, y, width, height, caption = column['x'], column['y'], column['width'], column['height'], column['caption']
    sheet.setFillColor(CAPTION)
    sheet.setFont('Helvetica-Bold', 10)
    sheet.drawString(x, column['captionY'], caption)
    if not width:
        return
    sheet.setStrokeColor(FRAME)
    sheet.rect(x, y, width, height, stroke=1, fill=0)

    # word boxes are relative to their page, the page sits lower by the bottom of the band it shows
    offset = column['offset']
    sheet.setFillColor(REMOVED if side == 'original' else ADDED)
    for word in column['words']:
        sheet.rect(x + word.x0 - 1, offset + word.y0 - 1, word.x1 - word.x0 + 2, word.y1 - word.y0 + 2, stroke=0, fill=1)
    if mark and column['words']:
        sheet.setFillColor(REMOVED_BAR if side == 'original' else ADDED_BAR)
        bar_x = x - BAR_WIDTH - 3 if side == 'original' else x + width + 3
        for word in column['words']:
            sheet.rect(bar_x, offset + word.y0 - 1, BAR_WIDTH, word.y1 - word.y0 + 2, stroke=0, fill=1)


def overlay(size: tuple, columns: dict, mark: bool) -> PageObject:
    """A page with the captions, frames and highlights of both columns."""
    buffer = io.BytesIO()
    sheet = canvas.Canvas(buffer, pagesize=size)
    for side, column in columns.items():
        draw_column(sheet, column, mark, side)
    sheet.save()
    return PdfReader(buffer).pages[0]


def words_in(words: list, band: Band | None) -> list:
    """The words lying in the band."""
    if band is None:
        return []
    return [word for word in words if word.page == band.page and word.y1 > band.y0 and word.y0 < band.y1]


def compose(original: Document, changed: Document, bands: tuple, captions: tuple, mark: bool) -> PageObject:
    """A result page with a band (or a whole page) of the original left and of the changed file right."""
    band_a, band_b = bands
    (width_a, height_a), (width_b, height_b) = (page_size(original.reader, band_a.page if band_a else None),
                                                page_size(changed.reader, band_b.page if band_b else None))
    shown_a = band_a.y1 - band_a.y0 if band_a else 0.0
    shown_b = band_b.y1 - band_b.y0 if band_b else 0.0
    height = max(shown_a, shown_b)
    # a missing side keeps the room of its counterpart, so both columns stay where they are
    column_a, column_b = width_a or width_b, width_b or width_a
    size = (MARGIN + column_a + GUTTER + column_b + MARGIN, MARGIN + height + CAPTION_HEIGHT)
    top = MARGIN + height

    target = PageObject.create_blank_page(width=size[0], height=size[1])
    columns = {}
    for side, document, band, x, width, shown, caption in (
            ('original', original, band_a, MARGIN, width_a, shown_a, captions[0]),
            ('changed', changed, band_b, MARGIN + column_a + GUTTER, width_b, shown_b, captions[1])):
        if band:
            place(target, document.reader, band.page, x, top - band.y1, band)
        columns[side] = {'x': x, 'y': top - shown, 'width': width if band else 0, 'height': shown, 'captionY': top + 8,
                         'caption': caption, 'offset': top - band.y1 if band else 0,
                         'words': words_in(document.highlights.get(band.page, []), band) if band else []}
    target.merge_page(overlay(size, columns, mark))
    return target


def whole_page(document: Document, number: int) -> Band | None:
    """The whole page as band, None beyond the last page."""
    if number >= len(document.reader.pages):
        return None
    return Band(number, 0.0, page_size(document.reader, number)[1])


def is_page_different(original: Document, changed: Document, number: int) -> bool:
    """Whether a page pair has differences - a page only one of both files has differs as a whole."""
    return bool(original.highlights.get(number) or changed.highlights.get(number)) \
        or number >= len(original.reader.pages) or number >= len(changed.reader.pages)


def render_full(original: Document, changed: Document, changes: list, options: Options, writer: PdfWriter):
    """Every page pair side by side."""
    output_pages = {}
    for number in range(max(len(original.reader.pages), len(changed.reader.pages))):
        if options.skip and not is_page_different(original, changed, number):
            continue
        captions = tuple(f"{label} · {options.texts['page']} {number + 1}" for label in options.labels)
        writer.add_page(compose(original, changed, (whole_page(original, number), whole_page(changed, number)),
                                captions, options.mark))
        output_pages[number] = len(writer.pages) - 1

    for change in changes:
        number = change.changed_page if change.changed_page is not None else change.original_page
        change.output_page = output_pages.get(number, 0)


def band_around(document: Document, words: list) -> list:
    """The bands showing the words with some context, one per page they are on."""
    bands = {}
    for word in words:
        band = bands.get(word.page)
        bands[word.page] = Band(word.page, min(band.y0, word.y0), max(band.y1, word.y1)) if band else \
            Band(word.page, word.y0, word.y1)
    result = []
    for band in bands.values():
        height = page_size(document.reader, band.page)[1]
        result.append(Band(band.page, max(0.0, band.y0 - CONTEXT), min(height, band.y1 + CONTEXT)))
    return result


def bands_touch(first: list, second: list) -> bool:
    """Whether the last band of one side and the first of the other are on one page and overlap or nearly do."""
    if not first or not second:
        return not first and not second
    a, b = first[-1], second[0]
    return a.page == b.page and b.y1 >= a.y0 - MERGE_DISTANCE and b.y0 <= a.y1 + MERGE_DISTANCE


def merge_bands(first: list, second: list) -> list:
    """The bands of both lists, the touching last and first one joined."""
    if not first or not second:
        return first + second
    joined = Band(first[-1].page, min(first[-1].y0, second[0].y0), max(first[-1].y1, second[0].y1))
    return first[:-1] + [joined] + second[1:]


def excerpts(original: Document, changed: Document, changes: list) -> list:
    """The excerpts showing the changes, neighbouring changes sharing one."""
    result = []
    for change in changes:
        bands_a = band_around(original, change.removed or ([change.original_anchor] if change.original_anchor else []))
        bands_b = band_around(changed, change.added or ([change.changed_anchor] if change.changed_anchor else []))
        last = result[-1] if result else None
        if last and bands_touch(last.original, bands_a) and bands_touch(last.changed, bands_b):
            last.original = merge_bands(last.original, bands_a)
            last.changed = merge_bands(last.changed, bands_b)
            last.changes.append(change)
        else:
            result.append(Excerpt(bands_a, bands_b, [change]))
    return result


def render_changes(original: Document, changed: Document, changes: list, options: Options, writer: PdfWriter):
    """Only the changed sections: one result page per excerpt (more when an excerpt spans pages)."""
    for excerpt in excerpts(original, changed, changes):
        first_page = len(writer.pages)
        for band_a, band_b in zip_longest(excerpt.original, excerpt.changed):
            captions = tuple(f"{label} · {options.texts['page']} {band.page + 1}" if band else label
                             for label, band in zip(options.labels, (band_a, band_b)))
            writer.add_page(compose(original, changed, (band_a, band_b), captions, options.mark))
        for change in excerpt.changes:
            change.output_page = first_page


def change_text(words: list) -> str:
    """The words of a change as one text, shortened."""
    text = ' '.join(word.text for word in words)
    return text if len(text) <= TEXT_EXCERPT else text[:TEXT_EXCERPT - 1] + '…'


def page_text(number: int | None) -> str:
    """A 1 based page number, a dash for none."""
    return '–' if number is None else str(number + 1)


def fit(text: str, width: float) -> str:
    """The text shortened to the width on the index page."""
    if stringWidth(text, INDEX_FONT, INDEX_FONT_SIZE) <= width:
        return text
    while text and stringWidth(text + '…', INDEX_FONT, INDEX_FONT_SIZE) > width:
        text = text[:-1]
    return text + '…'


def index_rows(change: Change, texts: dict) -> list:
    """The lines of a change on the index page: type, pages and text, a replacement on two lines."""
    rows = []
    if change.removed:
        rows.append((texts['replaced' if change.added else 'removed'], REMOVED_BAR, change_text(change.removed)))
    if change.added:
        rows.append(('' if change.removed else texts['added'], ADDED_BAR, change_text(change.added)))
    return rows


def render_index(changes: list, options: Options) -> list:
    """The index pages, as (page, [(rect, change)]) - the links are set once the result pages are numbered."""
    width, height = INDEX_SIZE
    columns = (MARGIN * 2, MARGIN * 2 + 60, MARGIN * 2 + 110, MARGIN * 2 + 160)
    text_width = width - columns[3] - MARGIN * 2
    pages, links = [], []
    buffer = io.BytesIO()
    sheet = canvas.Canvas(buffer, pagesize=INDEX_SIZE)

    def header() -> float:
        sheet.setFillColor(CAPTION)
        sheet.setFont('Helvetica-Bold', 13)
        sheet.drawString(columns[0], height - MARGIN * 2 - 6, f"{options.texts['index']} ({len(changes)})")
        sheet.setFont('Helvetica-Bold', INDEX_FONT_SIZE)
        top = height - MARGIN * 2 - 30
        for x, text in zip(columns, ('', options.labels[0], options.labels[1], '')):
            sheet.drawString(x, top, fit(text, 46))
        return top - INDEX_ROW

    y = header()
    page_links = []
    if not changes:
        sheet.setFont(INDEX_FONT, INDEX_FONT_SIZE)
        sheet.drawString(columns[0], y, options.texts['none'])
    for change in changes:
        rows = index_rows(change, options.texts)
        if y - INDEX_ROW * (len(rows) - 1) < MARGIN * 2:
            sheet.showPage()
            links.append(page_links)
            page_links = []
            y = header()
        top = y + INDEX_ROW - 4
        for number, (kind, colour, text) in enumerate(rows):
            sheet.setFont(INDEX_FONT, INDEX_FONT_SIZE)
            sheet.setFillColor(CAPTION)
            sheet.drawString(columns[0], y, kind)
            if number == 0:
                sheet.drawString(columns[1], y, page_text(change.original_page))
                sheet.drawString(columns[2], y, page_text(change.changed_page))
            sheet.setFillColor(colour)
            sheet.drawString(columns[3], y, fit(text, text_width))
            y -= INDEX_ROW
        page_links.append(((columns[0] - 4, y + INDEX_ROW - 4, width - MARGIN * 2, top), change))
    links.append(page_links)
    sheet.save()

    reader = PdfReader(buffer)
    for page, page_links in zip(reader.pages, links):
        pages.append((page, page_links))
    return pages


def render(original: Document, changed: Document, changes: list, mode: str, options: Options) -> bytes | None:
    """The result PDF, compressed; None when there is nothing to show."""
    content = PdfWriter()
    if mode == 'changes':
        render_changes(original, changed, changes, options, content)
    else:
        render_full(original, changed, changes, options, content)

    writer = PdfWriter()
    index = render_index(changes, options) if options.index else []
    for page, _links in index:
        writer.add_page(page)
    shift = len(index)
    for page in content.pages:
        writer.add_page(page)

    for change in changes:
        change.output_page += shift
    for index_page, (_page, page_links) in enumerate(index):
        for rect, change in page_links:
            writer.add_annotation(index_page, Link(rect=rect, target_page_index=change.output_page))
    for number, change in enumerate(changes):
        title = f"{number + 1}. {options.texts[change.type]}: {change_text(change.added or change.removed)[:60]}"
        writer.add_outline_item(title, change.output_page)

    if not writer.pages:
        return None
    # every result page carries its own copy of the fonts and resources of the pages it shows
    for page in writer.pages:
        page.compress_content_streams()
    writer.compress_identical_objects(remove_duplicates=True, remove_unreferenced=True)
    output = io.BytesIO()
    writer.write(output)
    return output.getvalue()


def change_index(changes: list) -> list:
    """The changes as JSON, pages 1 based."""
    return [{
        'type': change.type,
        'originalPage': None if change.original_page is None else change.original_page + 1,
        'changedPage': None if change.changed_page is None else change.changed_page + 1,
        'originalText': change_text(change.removed),
        'changedText': change_text(change.added),
        'outputPage': change.output_page + 1,
    } for change in changes]


# ---------------------------------------------------------------- routes

@app.get('/health')
def health():
    return jsonify({'status': 'ok'})


@app.post('/diff')
def diff():
    original_data, changed_data, fields = read_request()
    mode = choice(fields, 'mode', ('full', 'changes'))
    output = choice(fields, 'output', ('pdf', 'json'))
    options = Options(
        labels=(text_option(raw_option(fields, 'originalLabel'), 'Original'), text_option(raw_option(fields, 'changedLabel'), 'Changed')),
        texts=texts_option(fields),
        mark=flag(fields, 'mark', True),
        skip=flag(fields, 'skip', False),
        index=flag(fields, 'index', False),
    )

    with_rotated = flag(fields, 'rotated', False)
    original = load(original_data, 'original', with_rotated)
    changed = load(changed_data, 'changed', with_rotated)

    try:
        changes = compare(original, changed)
        pdf = render(original, changed, changes, mode, options)
    except PdfReadError as error:
        log.warning('comparison failed: %s', error)
        raise ServiceError('a PDF cannot be read', 422)

    total = max(len(original.reader.pages), len(changed.reader.pages))
    differ = sum(is_page_different(original, changed, number) for number in range(total))
    removed = sum(len(change.removed) for change in changes)
    added = sum(len(change.added) for change in changes)

    if output == 'json':
        return jsonify({'file': base64.b64encode(pdf).decode() if pdf else '', 'pagesTotal': total, 'pagesDiffer': differ,
                        'wordsRemoved': removed, 'wordsAdded': added, 'changes': change_index(changes)})

    if pdf is None:
        response = app.response_class(status=204)
    else:
        response = send_file(io.BytesIO(pdf), download_name='diff.pdf', mimetype='application/pdf', as_attachment=True)
    response.headers['X-Pages-Total'] = str(total)
    response.headers['X-Pages-Differ'] = str(differ)
    response.headers['X-Words-Removed'] = str(removed)
    response.headers['X-Words-Added'] = str(added)
    return response


if __name__ == '__main__':
    app.run(host='0.0.0.0', port=int(os.environ.get('PORT', '8000')))
