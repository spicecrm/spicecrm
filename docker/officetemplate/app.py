"""
Office Template Service

Fills placeholders such as {{bean.name}} or {{bean.assigned_user.name}} in a
Microsoft Office file and renders the result as a PDF with headless
LibreOffice. Any text between {{ and the next }} is a placeholder - spaces,
umlauts, filters like {{bean.date | date:"d.m.Y"}} and single braces
included; the whitespace just inside the braces is not part of the name.

Supported files (the format is detected from the content, the file name is
only a hint for the exact extension):

    Word        .docx .docm .dotx .dotm  and legacy .doc .dot .rtf
    Excel       .xlsx .xlsm .xltx .xltm  and legacy .xls .xlt
    PowerPoint  .pptx .pptm .potx .potm .ppsx .ppsm  and legacy .ppt .pot .pps

Legacy binary files are converted to their Office Open XML twin first, so
placeholders are found and replaced the same way in every format.

POST /variables
    The file as a multipart 'file' field, as {"file": "<base64>",
    "filename": "offer.docx"} in a JSON body, or as the raw request body
    (file name in an X-Filename header).

-> 200
{
    "filename": "offer.docx",
    "format": "docx",
    "type": "word",
    "variables": [
        {"variable": "bean.name", "placeholders": ["{{bean.name}}"],
         "count": 2, "parts": ["word/document.xml", "word/header1.xml"]},
        ...
    ]
}

POST /render
    The same file, plus the values to set:
        multipart: 'file' + 'values' (a JSON string)
        json:      {"file": "<base64>", "filename": "...", "values": ...}
    'values' is either the 'variables' array of /variables with a 'value'
    added to each entry, any array of {"variable": "...", "value": ...}
    (also accepted: "name" or "placeholder" instead of "variable"), or a
    plain object {"bean.name": "ACME", ...}.

    Options (query string, form field or json field):
        output   = pdf (default) | office | ooxml
                   pdf    the filled file rendered as PDF
                   office the filled file itself, in the format it was sent
                          in: docx stays docx, xlsm stays xlsm, a legacy
                          doc/dot/rtf/xls/xlt/ppt/pot/pps file is written
                          back in that format
                   ooxml  the filled file as Office Open XML: a legacy file
                          comes back as docx/xlsx/pptx
        unmapped = keep (default) | empty  - what happens to placeholders
                   without a value

-> 200 the PDF or the filled file with its content type, with the headers
   X-Unmapped-Variables  the placeholders that had no value (JSON array)
   X-Output-Format       the extension of the returned file, e.g. pdf or doc

Repeated table rows (Word and PowerPoint): a placeholder whose variable
contains [] is a list placeholder, e.g. {{bean.changeHistory[].revision}}.
Its value is an array; the table row holding it is repeated once per entry,
entry n filling copy n (a shorter array leaves its cells of the further
copies empty). An empty array removes the row, a list without value leaves
the row as it is (unmapped=empty removes it).

Excel: a placeholder that fills a whole cell on its own and gets a JSON
number as value becomes a numeric cell, so the cell's number format applies
and formulas referencing it calculate. The PDF holds the print areas of the
visible sheets (the whole used range for a sheet without one).

Errors are returned as {"error": "..."} with status 400 (nothing or invalid
input sent), 413 (too large), 415 (not an Office file), 422 (the file cannot
be processed, e.g. password protected) or 500 (the PDF conversion failed).
"""

import base64
import binascii
import copy
import io
import json
import logging
import os
import re
import shutil
import signal
import subprocess
import tempfile
import zipfile
from dataclasses import dataclass

import olefile
from flask import Flask, jsonify, request, send_file
from lxml import etree

logging.basicConfig(level=logging.INFO)
log = logging.getLogger('officetemplate')

app = Flask(__name__)
app.config['MAX_CONTENT_LENGTH'] = int(os.environ.get('MAX_CONTENT_LENGTH_MB', '50')) * 1024 * 1024

# everything between {{ and the next }} - single braces included, surrounding whitespace not, at least one
# non-blank character; with {{{x}}} the innermost {{x}} counts. The first capture group is the variable name,
# a custom pattern without a group uses the whole match.
DEFAULT_PLACEHOLDER_PATTERN = r'(?s)\{\{(?!\{)\s*((?:(?!\}\})\S)(?:(?!\}\}).)*?)\s*\}\}'
PLACEHOLDER_PATTERN = re.compile(os.environ.get('PLACEHOLDER_PATTERN') or DEFAULT_PLACEHOLDER_PATTERN)
CONVERT_TIMEOUT = int(os.environ.get('CONVERT_TIMEOUT', '120'))
SOFFICE_BINARY = os.environ.get('SOFFICE_BINARY', 'soffice')

OLE_SIGNATURE = b'\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1'
ZIP_SIGNATURE = b'PK\x03\x04'

NS_W = '{http://schemas.openxmlformats.org/wordprocessingml/2006/main}'
NS_A = '{http://schemas.openxmlformats.org/drawingml/2006/main}'
NS_X = '{http://schemas.openxmlformats.org/spreadsheetml/2006/main}'
NS_MC = '{http://schemas.openxmlformats.org/markup-compatibility/2006}'
NS_REL = '{http://schemas.openxmlformats.org/package/2006/relationships}'
NS_R = '{http://schemas.openxmlformats.org/officeDocument/2006/relationships}'
HYPERLINK_TYPE = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink'
# a value given as {"text": ..., "hyperlink": ...} is put into the text between these marks, then turned into a link
LINK_START, LINK_SEPARATOR, LINK_END = '\ue000', '\ue001', '\ue002'
LINK_MARK = re.compile(LINK_START + r'(\d+)' + LINK_SEPARATOR + '(.*?)' + LINK_END, re.S)
XML_SPACE = '{http://www.w3.org/XML/1998/namespace}space'

# Excel page header / footer elements hold their text directly, with & as control character
HEADER_FOOTER_TAGS = {NS_X + tag for tag in ('oddHeader', 'oddFooter', 'evenHeader', 'evenFooter', 'firstHeader', 'firstFooter')}
# table rows that are repeated for list placeholders
ROW_TAGS = (NS_W + 'tr', NS_A + 'tr')
LIST_MARK = '[]'
# one placeholder may be split over several text nodes of one of these, never over two of them
CONTAINER_TAGS = {NS_W + 'p', NS_A + 'p', NS_X + 'si', NS_X + 'is'} | HEADER_FOOTER_TAGS
TEXT_TAGS = (NS_W + 't', NS_A + 't', NS_X + 't')
# phonetic hints in Excel strings are not rendered
SKIPPED_ANCESTORS = {NS_X + 'rPh'}

INVALID_XML_CHARS = re.compile('[\x00-\x08\x0b\x0c\x0e-\x1f￾￿]')

FAMILIES = {
    'word': {'folder': 'word', 'default': 'docx', 'legacy': 'doc',
             'extensions': {'docx', 'docm', 'dotx', 'dotm'}, 'legacyExtensions': {'doc', 'dot', 'rtf'}},
    'excel': {'folder': 'xl', 'default': 'xlsx', 'legacy': 'xls',
              'extensions': {'xlsx', 'xlsm', 'xltx', 'xltm'}, 'legacyExtensions': {'xls', 'xlt'}},
    'powerpoint': {'folder': 'ppt', 'default': 'pptx', 'legacy': 'ppt',
                   'extensions': {'pptx', 'pptm', 'potx', 'potm', 'ppsx', 'ppsm'}, 'legacyExtensions': {'ppt', 'pot', 'pps'}},
}

PDF_FILTERS = {'word': 'pdf:writer_pdf_Export', 'excel': 'pdf:calc_pdf_Export', 'powerpoint': 'pdf:impress_pdf_Export'}

# the LibreOffice filters that write a filled file back in the legacy format it was sent in
LEGACY_FILTERS = {
    'doc': 'doc:MS Word 97', 'dot': 'dot:MS Word 97 Vorlage', 'rtf': 'rtf:Rich Text Format',
    'xls': 'xls:MS Excel 97', 'xlt': 'xlt:MS Excel 97 Vorlage/Template',
    'ppt': 'ppt:MS PowerPoint 97', 'pot': 'pot:MS PowerPoint 97 Vorlage', 'pps': 'pps:MS PowerPoint 97 AutoPlay',
}

# the content type of a returned file by its extension
MIME_TYPES = {
    'docx': 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'docm': 'application/vnd.ms-word.document.macroEnabled.12',
    'dotx': 'application/vnd.openxmlformats-officedocument.wordprocessingml.template',
    'dotm': 'application/vnd.ms-word.template.macroEnabled.12',
    'doc': 'application/msword', 'dot': 'application/msword', 'rtf': 'application/rtf',
    'xlsx': 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'xlsm': 'application/vnd.ms-excel.sheet.macroEnabled.12',
    'xltx': 'application/vnd.openxmlformats-officedocument.spreadsheetml.template',
    'xltm': 'application/vnd.ms-excel.template.macroEnabled.12',
    'xls': 'application/vnd.ms-excel', 'xlt': 'application/vnd.ms-excel',
    'pptx': 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'pptm': 'application/vnd.ms-powerpoint.presentation.macroEnabled.12',
    'potx': 'application/vnd.openxmlformats-officedocument.presentationml.template',
    'potm': 'application/vnd.ms-powerpoint.template.macroEnabled.12',
    'ppsx': 'application/vnd.openxmlformats-officedocument.presentationml.slideshow',
    'ppsm': 'application/vnd.ms-powerpoint.slideshow.macroEnabled.12',
    'ppt': 'application/vnd.ms-powerpoint', 'pot': 'application/vnd.ms-powerpoint', 'pps': 'application/vnd.ms-powerpoint',
    'pdf': 'application/pdf',
}

# LibreOffice opens xlsx without recalculating by default - formulas would keep the values cached in the template
LIBREOFFICE_REGISTRY = """<?xml version="1.0" encoding="UTF-8"?>
<oor:items xmlns:oor="http://openoffice.org/2001/registry" xmlns:xs="http://www.w3.org/2001/XMLSchema" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
<item oor:path="/org.openoffice.Office.Calc/Formula/Load"><prop oor:name="OOXMLRecalcMode" oor:op="fuse"><value>0</value></prop></item>
<item oor:path="/org.openoffice.Office.Calc/Formula/Load"><prop oor:name="ODFRecalcMode" oor:op="fuse"><value>0</value></prop></item>
</oor:items>
"""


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
    return jsonify({'error': f"file larger than {app.config['MAX_CONTENT_LENGTH'] // 1024 // 1024} MB"}), 413


@dataclass
class OfficeFile:
    """An uploaded file, always as Office Open XML package, with the format it was sent in."""
    data: bytes
    filename: str
    family: str
    extension: str
    # the extension of the file as sent, e.g. doc for a legacy Word file that is held as docx
    sent_extension: str


# ---------------------------------------------------------------- input

def read_request():
    """The uploaded bytes, the file name and the other fields of the request."""
    if request.mimetype == 'multipart/form-data':
        upload = request.files.get('file')
        if not upload:
            raise ServiceError("missing multipart field 'file'", 400)
        return upload.read(), upload.filename or '', request.form.to_dict()

    # read before anything touches request.form, which would consume a raw body sent as form-urlencoded
    data = request.get_data(cache=True, parse_form_data=False)
    body = request.get_json(silent=True) if request.is_json else None
    if isinstance(body, dict):
        if not body.get('file'):
            raise ServiceError("missing 'file'", 400)
        try:
            data = base64.b64decode(body['file'], validate=False)
        except (binascii.Error, TypeError, ValueError):
            raise ServiceError("'file' is not valid base64", 400)
        return data, body.get('filename') or '', body

    if not data:
        raise ServiceError("no file sent - use a multipart 'file' field, a json body or the raw file", 400)
    return data, request.headers.get('X-Filename', ''), {}


def option(fields: dict, name: str, allowed: tuple) -> str:
    """A request option from the query string or the body, validated against the allowed values."""
    value = str(request.args.get(name) or fields.get(name) or allowed[0]).lower()
    if value not in allowed:
        raise ServiceError(f"'{name}' must be one of {', '.join(allowed)}", 400)
    return value


def file_extension(filename: str) -> str:
    return os.path.splitext(filename or '')[1].lower().lstrip('.')


def detect_family(data: bytes, filename: str):
    """(family, extension, isLegacy) of the uploaded file."""
    extension = file_extension(filename)

    if data.startswith(ZIP_SIGNATURE):
        try:
            with zipfile.ZipFile(io.BytesIO(data)) as package:
                root_rels = etree.fromstring(package.read('_rels/.rels'), secure_parser())
        except (zipfile.BadZipFile, KeyError, etree.XMLSyntaxError):
            raise ServiceError('the file is a zip archive but no Office Open XML document', 415)
        main_part = next((rel.get('Target', '') for rel in root_rels.iter(NS_REL + 'Relationship')
                          if rel.get('Type', '').endswith('/officeDocument')), '')
        folder = main_part.lstrip('/').split('/')[0]
        for family, spec in FAMILIES.items():
            if spec['folder'] == folder:
                return family, extension if extension in spec['extensions'] else spec['default'], False
        raise ServiceError('not a Word, Excel or PowerPoint document', 415)

    if data.startswith(OLE_SIGNATURE):
        try:
            with olefile.OleFileIO(io.BytesIO(data)) as ole:
                streams = {'/'.join(entry) for entry in ole.listdir()}
        except OSError:
            raise ServiceError('damaged OLE compound file', 422)
        if 'EncryptedPackage' in streams:
            raise ServiceError('the file is password protected', 422)
        for family, stream in (('word', 'WordDocument'), ('excel', 'Workbook'), ('excel', 'Book'),
                               ('powerpoint', 'PowerPoint Document')):
            if stream in streams:
                spec = FAMILIES[family]
                return family, extension if extension in spec['legacyExtensions'] else spec['legacy'], True
        raise ServiceError('not a Word, Excel or PowerPoint document', 415)

    if data.startswith(b'{\\rtf'):
        return 'word', 'rtf', True

    raise ServiceError('not a Microsoft Office file', 415)


def load_office_file(data: bytes, filename: str, workdir: str) -> OfficeFile:
    """The upload as Office Open XML, converting legacy binary formats first."""
    family, extension, is_legacy = detect_family(data, filename)
    sent_extension = extension
    if is_legacy:
        target = FAMILIES[family]['default']
        source = os.path.join(workdir, f'legacy.{extension}')
        with open(source, 'wb') as handle:
            handle.write(data)
        with open(convert(source, target, os.path.join(workdir, 'legacy-out')), 'rb') as handle:
            data = handle.read()
        extension = target
    return OfficeFile(data, filename or f'document.{extension}', family, extension, sent_extension)


# ---------------------------------------------------------------- xml

def secure_parser() -> etree.XMLParser:
    return etree.XMLParser(resolve_entities=False, no_network=True, huge_tree=True, remove_blank_text=False)


def is_xml_part(name: str, family: str) -> bool:
    return name.startswith(FAMILIES[family]['folder'] + '/') and name.endswith('.xml')


def owning_container(node):
    """The nearest container element of a text node, None when it sits in a skipped element."""
    parent = node.getparent()
    while parent is not None:
        if parent.tag in SKIPPED_ANCESTORS:
            return None
        if parent.tag in CONTAINER_TAGS:
            return parent
        parent = parent.getparent()
    return None


def is_fallback(element) -> bool:
    """Whether the element is the legacy duplicate of an mc:AlternateContent block (e.g. a VML text box)."""
    return any(ancestor.tag == NS_MC + 'Fallback' for ancestor in element.iterancestors())


def text_nodes(container) -> list:
    if container.tag in HEADER_FOOTER_TAGS:
        return [container]
    return [node for node in container.iter(*TEXT_TAGS) if owning_container(node) is container]


def normalize_name(name: str) -> str:
    return ' '.join(str(name).split())


def variable_name(match: re.Match) -> str:
    return normalize_name(match.group(1) if match.re.groups else match.group(0))


def iter_containers(root):
    """Every container with its text nodes and the placeholder matches in their joined text."""
    for container in root.iter(*CONTAINER_TAGS):
        nodes = text_nodes(container)
        if not nodes:
            continue
        text = ''.join(node.text or '' for node in nodes)
        matches = find_placeholders(text)
        if matches:
            yield container, nodes, text, matches


def find_placeholders(text: str) -> list:
    """Every placeholder match in the text that names a non-empty variable."""
    return [match for match in PLACEHOLDER_PATTERN.finditer(text) if variable_name(match)]


# ---------------------------------------------------------------- extraction

def extract_variables(office: OfficeFile) -> list:
    found = {}
    with zipfile.ZipFile(io.BytesIO(office.data)) as package:
        for name in package.namelist():
            if not is_xml_part(name, office.family):
                continue
            try:
                root = etree.fromstring(package.read(name), secure_parser())
            except etree.XMLSyntaxError:
                continue
            for container, _nodes, _text, matches in iter_containers(root):
                if is_fallback(container):
                    continue
                for match in matches:
                    entry = found.setdefault(variable_name(match), {'placeholders': [], 'count': 0, 'parts': []})
                    entry['count'] += 1
                    if match.group(0) not in entry['placeholders']:
                        entry['placeholders'].append(match.group(0))
                    if name not in entry['parts']:
                        entry['parts'].append(name)
    return [{'variable': variable, **entry} for variable, entry in found.items()]


# ---------------------------------------------------------------- replacement

def parse_values(raw) -> dict:
    """The values to set, keyed by normalized variable name, from an array of entries or an object."""
    if raw is None or raw == '':
        raise ServiceError("missing 'values'", 400)
    if isinstance(raw, str):
        try:
            raw = json.loads(raw)
        except json.JSONDecodeError as error:
            raise ServiceError(f"'values' is not valid json: {error}", 400)

    if isinstance(raw, dict):
        pairs = raw.items()
    elif isinstance(raw, list):
        pairs = []
        for entry in raw:
            if not isinstance(entry, dict):
                raise ServiceError("every entry of 'values' must be an object", 400)
            key = entry.get('variable') or entry.get('name') or entry.get('placeholder')
            if not key:
                raise ServiceError("an entry of 'values' has no 'variable'", 400)
            pairs.append((key, entry.get('value')))
    else:
        raise ServiceError("'values' must be an array or an object", 400)

    values = {}
    for key, value in pairs:
        match = PLACEHOLDER_PATTERN.fullmatch(str(key).strip())
        values[variable_name(match) if match else normalize_name(key)] = value
    return values


def value_as_text(value) -> str:
    if value is None:
        return ''
    if isinstance(value, bool):
        return 'true' if value else 'false'
    if isinstance(value, (dict, list)):
        value = json.dumps(value, ensure_ascii=False)
    return INVALID_XML_CHARS.sub('', str(value)).replace('\r\n', '\n').replace('\r', '\n')


def is_number(value) -> bool:
    return isinstance(value, (int, float)) and not isinstance(value, bool)


def node_at(starts: list, lengths: list, position: int) -> int:
    """Index of the text node that holds the character at the given position."""
    for index in range(len(starts)):
        if starts[index] <= position < starts[index] + lengths[index]:
            return index
    raise ValueError(position)


def set_node_text(node, text: str):
    node.text = text
    if node.tag in (NS_W + 't', NS_X + 't'):
        node.set(XML_SPACE, 'preserve')


def split_lines(node):
    """Turn line feeds inside a Word or PowerPoint text node into real line breaks."""
    lines = (node.text or '').split('\n')
    if len(lines) == 1:
        return
    run = node.getparent()
    if node.tag == NS_W + 't':
        set_node_text(node, lines[0])
        anchor = node
        for line in lines[1:]:
            line_break = etree.Element(NS_W + 'br')
            anchor.addnext(line_break)
            text = etree.Element(NS_W + 't')
            set_node_text(text, line)
            line_break.addnext(text)
            anchor = text
    elif node.tag == NS_A + 't' and run.tag == NS_A + 'r':
        node.text = lines[0]
        run_properties = run.find(NS_A + 'rPr')
        anchor = run
        for line in lines[1:]:
            line_break = etree.Element(NS_A + 'br')
            if run_properties is not None:
                line_break.append(copy.deepcopy(run_properties))
            anchor.addnext(line_break)
            next_run = copy.deepcopy(run)
            next_run.find(NS_A + 't').text = line
            line_break.addnext(next_run)
            anchor = next_run
    elif node.tag == NS_A + 't':
        node.text = ' '.join(lines)


def replace_in_container(container, nodes, text, matches, resolve) -> bool:
    """Replace the matches in the joined text of the nodes; a placeholder split over nodes ends up in its first node."""
    lengths = [len(node.text or '') for node in nodes]
    starts = [sum(lengths[:index]) for index in range(len(nodes))]
    texts = [node.text or '' for node in nodes]
    is_header = container.tag in HEADER_FOOTER_TAGS
    changed = False

    # back to front, so the offsets of the matches still to do stay valid
    for match in reversed(matches):
        value = resolve(match)
        if value is None:
            continue
        if is_header:
            value = value.replace('&', '&&')
        first, last = node_at(starts, lengths, match.start()), node_at(starts, lengths, match.end() - 1)
        prefix = texts[first][:match.start() - starts[first]]
        suffix = texts[last][match.end() - starts[last]:]
        if first == last:
            texts[first] = prefix + value + suffix
        else:
            texts[first] = prefix + value
            for index in range(first + 1, last):
                texts[index] = ''
            texts[last] = suffix
        changed = True

    if changed:
        for node, new_text in zip(nodes, texts):
            if node.text != new_text:
                set_node_text(node, new_text)
                if not is_header and '\n' in new_text:
                    split_lines(node)
    return changed


def is_link_value(value) -> bool:
    """Whether a value is a text to show as hyperlink: {"text": "...", "hyperlink": "https://..."}."""
    return isinstance(value, dict) and isinstance(value.get('hyperlink'), str) and value['hyperlink'] != ''


def relationships_part(part: str) -> str:
    """The name of the relationships part of a package part, e.g. word/_rels/document.xml.rels."""
    folder, _, file_name = part.rpartition('/')
    return f'{folder}/_rels/{file_name}.rels'


def add_hyperlink_relationship(contents: dict, part: str, url: str) -> str:
    """Add an external hyperlink relationship to the part; its id."""
    rels_name = relationships_part(part)
    if rels_name in contents:
        rels = etree.fromstring(contents[rels_name], secure_parser())
    else:
        rels = etree.Element(NS_REL + 'Relationships', nsmap={None: NS_REL[1:-1]})
    existing = {relation.get('Id') for relation in rels}
    number = 1
    while f'rIdSpiceLink{number}' in existing:
        number += 1
    relation_id = f'rIdSpiceLink{number}'
    etree.SubElement(rels, NS_REL + 'Relationship', Id=relation_id, Type=HYPERLINK_TYPE, Target=url, TargetMode='External')
    contents[rels_name] = etree.tostring(rels, xml_declaration=True, encoding='UTF-8', standalone=True)
    return relation_id


def split_run_at_links(node, make_link) -> bool:
    """Split the run of a text node holding link marks into runs before, inside and after each link; make_link wraps a link run."""
    text = node.text or ''
    if LINK_START not in text:
        return False
    run = node.getparent()
    pieces = []
    position = 0
    for match in LINK_MARK.finditer(text):
        pieces.append((text[position:match.start()], None))
        pieces.append((match.group(2), int(match.group(1))))
        position = match.end()
    pieces.append((text[position:], None))

    anchor = run
    for index, (piece, link) in enumerate(pieces):
        if index == 0:
            set_node_text(node, piece)
            continue
        if piece == '' and link is None:
            continue
        new_run = copy.deepcopy(run)
        set_node_text(new_run.find('.//' + node.tag), piece)
        element = make_link(new_run, link) if link is not None else new_run
        anchor.addnext(element)
        anchor = element
    return True


def apply_links(root, part: str, family: str, contents: dict, links: list) -> bool:
    """Turn the link marks of a part into hyperlinks (Word, PowerPoint), elsewhere into their plain text."""
    changed = False

    def word_link(run, link):
        hyperlink = etree.Element(NS_W + 'hyperlink')
        hyperlink.set(NS_R + 'id', add_hyperlink_relationship(contents, part, links[link]))
        hyperlink.append(run)
        return hyperlink

    def powerpoint_link(run, link):
        properties = run.find(NS_A + 'rPr')
        if properties is None:
            properties = etree.Element(NS_A + 'rPr')
            run.insert(0, properties)
        for old in properties.findall(NS_A + 'hlinkClick'):
            properties.remove(old)
        click = etree.SubElement(properties, NS_A + 'hlinkClick')
        click.set(NS_R + 'id', add_hyperlink_relationship(contents, part, links[link]))
        return run

    for node in list(root.iter(*TEXT_TAGS)):
        text = node.text or ''
        if LINK_START not in text:
            continue
        parent = node.getparent()
        # a link can only be its own run inside a paragraph; field codes, headers of sheets and cells keep the text
        if family == 'word' and node.tag == NS_W + 't' and parent.tag == NS_W + 'r' and parent.getparent().tag == NS_W + 'p':
            changed = split_run_at_links(node, word_link) or changed
        elif family == 'powerpoint' and node.tag == NS_A + 't' and parent.tag == NS_A + 'r':
            changed = split_run_at_links(node, powerpoint_link) or changed
        else:
            set_node_text(node, LINK_MARK.sub(lambda match: match.group(2), text))
            changed = True
    for node in root.iter(*HEADER_FOOTER_TAGS):
        if node.text and LINK_START in node.text:
            node.text = LINK_MARK.sub(lambda match: match.group(2), node.text)
            changed = True
    return changed


def number_text(value) -> str:
    return str(value) if isinstance(value, int) else repr(float(value))


def inline_string_to_number(container, number) -> bool:
    """Turn an inline string cell holding only a placeholder into a numeric cell."""
    cell = container.getparent()
    if cell is None or cell.tag != NS_X + 'c':
        return False
    cell.remove(container)
    cell.attrib.pop('t', None)
    value = etree.SubElement(cell, NS_X + 'v')
    value.text = number_text(number)
    return True


def is_list_variable(name: str) -> bool:
    """Whether the variable is a list placeholder, e.g. bean.changeHistory[].revision."""
    return LIST_MARK in name


def row_list_variables(row) -> set:
    """The list variables of the placeholders in a table row, without those of a table nested in it."""
    names = set()
    for container, _nodes, _text, matches in iter_containers(row):
        if next(container.iterancestors(*ROW_TAGS), None) is not row:
            continue
        names.update(name for name in map(variable_name, matches) if is_list_variable(name))
    return names


def fill_package(office: OfficeFile, values: dict, unmapped_mode: str):
    """The filled package bytes and the sorted list of placeholders without value."""
    unmapped = set()
    links = []

    def as_text(value) -> str:
        """The value as text, a link value as marked text that apply_links turns into a hyperlink."""
        if is_link_value(value):
            links.append(value['hyperlink'])
            text = value_as_text(value.get('text') or value['hyperlink']).replace('\n', ' ')
            return f'{LINK_START}{len(links) - 1}{LINK_SEPARATOR}{text}{LINK_END}'
        return value_as_text(value)

    def resolve(match: re.Match):
        name = variable_name(match)
        if name in values:
            return as_text(values[name])
        unmapped.add(name)
        return '' if unmapped_mode == 'empty' else None

    def fill_row(row, names: set, index: int):
        """Fill the list placeholders of a row copy with entry index of their arrays."""
        def resolve_entry(match: re.Match):
            name = variable_name(match)
            if name not in names:
                return None
            entries = values[name]
            return as_text(entries[index]) if index < len(entries) else ''

        for container, nodes, text, matches in list(iter_containers(row)):
            replace_in_container(container, nodes, text, matches, resolve_entry)

    def repeat_rows(root) -> bool:
        """Repeat every table row holding list placeholders once per entry of their arrays."""
        changed = False
        for row in list(root.iter(*ROW_TAGS)):
            names = row_list_variables(row)
            if not names:
                continue
            given = {name for name in names if isinstance(values.get(name), list)}
            unmapped.update(names - given)
            if not given:
                if unmapped_mode == 'empty':
                    row.getparent().remove(row)
                    changed = True
                continue
            anchor = row
            for index in range(max(len(values[name]) for name in given)):
                copy_row = copy.deepcopy(row)
                fill_row(copy_row, given, index)
                anchor.addnext(copy_row)
                anchor = copy_row
            row.getparent().remove(row)
            changed = True
        return changed

    def whole_number(nodes, text, matches):
        """The numeric value when the text is exactly one placeholder with a JSON number as value."""
        if len(matches) == 1 and matches[0].span() == (0, len(text)):
            value = values.get(variable_name(matches[0]))
            if is_number(value):
                return value
        return None

    with zipfile.ZipFile(io.BytesIO(office.data)) as package:
        infos = package.infolist()
        contents = {info.filename: package.read(info.filename) for info in infos}

    trees = {}
    numeric_shared_strings = {}
    # list: a link can add the relationships part of a header that had none
    for name, content in list(contents.items()):
        if not is_xml_part(name, office.family):
            continue
        try:
            tree = etree.ElementTree(etree.fromstring(content, secure_parser()))
        except etree.XMLSyntaxError:
            continue
        root = tree.getroot()
        changed = repeat_rows(root) if office.family in ('word', 'powerpoint') else False

        if root.tag == NS_X + 'sst':
            for index, shared_string in enumerate(root.findall(NS_X + 'si')):
                nodes = text_nodes(shared_string)
                text = ''.join(node.text or '' for node in nodes)
                matches = find_placeholders(text)
                number = whole_number(nodes, text, matches)
                if number is not None:
                    numeric_shared_strings[str(index)] = number

        for container, nodes, text, matches in list(iter_containers(root)):
            number = whole_number(nodes, text, matches) if container.tag == NS_X + 'is' else None
            if number is not None and inline_string_to_number(container, number):
                changed = True
                continue
            changed = replace_in_container(container, nodes, text, matches, resolve) or changed

        if links and changed:
            apply_links(root, name, office.family, contents, links)

        if changed:
            trees[name] = tree

    if office.family == 'excel':
        convert_shared_string_cells(contents, trees, numeric_shared_strings)
        if trees:
            force_recalculation(contents, trees)

    output = io.BytesIO()
    with zipfile.ZipFile(output, 'w', zipfile.ZIP_DEFLATED) as package:
        for info in infos:
            content = contents[info.filename]
            if info.filename in trees:
                tree = trees[info.filename]
                content = etree.tostring(tree, xml_declaration=True, encoding='UTF-8',
                                         standalone=tree.docinfo.standalone)
            package.writestr(info, content, compress_type=zipfile.ZIP_DEFLATED)
        written = {info.filename for info in infos}
        for name in contents.keys() - written:
            package.writestr(name, contents[name], compress_type=zipfile.ZIP_DEFLATED)
    return output.getvalue(), sorted(unmapped)


def convert_shared_string_cells(contents: dict, trees: dict, numeric_shared_strings: dict):
    """Turn the cells referencing a shared string that held only a numeric placeholder into numeric cells."""
    if not numeric_shared_strings:
        return
    for name, content in contents.items():
        if not (name.startswith('xl/worksheets/') and name.endswith('.xml')):
            continue
        tree = trees.get(name) or etree.ElementTree(etree.fromstring(content, secure_parser()))
        changed = False
        for cell in tree.getroot().iter(NS_X + 'c'):
            value = cell.find(NS_X + 'v')
            if cell.get('t') == 's' and value is not None and value.text in numeric_shared_strings:
                del cell.attrib['t']
                value.text = number_text(numeric_shared_strings[value.text])
                changed = True
        if changed:
            trees[name] = tree


def force_recalculation(contents: dict, trees: dict):
    """Make Excel recalculate on open, so formulas never show values cached in the template."""
    name = 'xl/workbook.xml'
    if name not in contents:
        return
    tree = trees.get(name) or etree.ElementTree(etree.fromstring(contents[name], secure_parser()))
    root = tree.getroot()
    calc = root.find(NS_X + 'calcPr')
    if calc is None:
        calc = etree.SubElement(root, NS_X + 'calcPr')
    calc.set('fullCalcOnLoad', '1')
    trees[name] = tree


# ---------------------------------------------------------------- libreoffice

def profile_dir() -> str:
    """A LibreOffice profile per worker process - two soffice processes must never share one."""
    path = os.path.join(tempfile.gettempdir(), f'lo-profile-{os.getpid()}')
    registry = os.path.join(path, 'user', 'registrymodifications.xcu')
    if not os.path.exists(registry):
        os.makedirs(os.path.dirname(registry), exist_ok=True)
        with open(registry, 'w', encoding='utf-8') as handle:
            handle.write(LIBREOFFICE_REGISTRY)
    return path


def run_soffice(source: str, target: str, outdir: str):
    command = [SOFFICE_BINARY, f'-env:UserInstallation=file://{profile_dir()}', '--headless', '--invisible',
               '--nologo', '--nodefault', '--nolockcheck', '--norestore', '--nofirststartwizard',
               '--convert-to', target, '--outdir', outdir, source]
    process = subprocess.Popen(command, stdout=subprocess.PIPE, stderr=subprocess.PIPE, start_new_session=True)
    try:
        stdout, stderr = process.communicate(timeout=CONVERT_TIMEOUT)
    except subprocess.TimeoutExpired:
        # soffice is a wrapper script, the real soffice.bin is a child of it
        os.killpg(process.pid, signal.SIGKILL)
        process.communicate()
        raise ServiceError(f'the conversion took longer than {CONVERT_TIMEOUT} seconds', 500)
    return (stdout + stderr).decode('utf-8', 'replace').strip()


def convert(source: str, target: str, outdir: str) -> str:
    """Convert the file with LibreOffice and return the path of the result; retries once on a fresh profile."""
    os.makedirs(outdir, exist_ok=True)
    result = os.path.join(outdir, os.path.splitext(os.path.basename(source))[0] + '.' + target.split(':')[0])
    output = ''
    for attempt in range(2):
        output = run_soffice(source, target, outdir)
        if os.path.exists(result) and os.path.getsize(result) > 0:
            return result
        log.warning('conversion of %s to %s failed (attempt %d): %s', source, target, attempt + 1, output)
        shutil.rmtree(profile_dir(), ignore_errors=True)
    raise ServiceError(f'the conversion with LibreOffice failed: {output or "no output"}', 500)


# ---------------------------------------------------------------- routes

@app.get('/health')
def health():
    return jsonify({'status': 'ok'})


@app.post('/variables')
def variables():
    data, filename, _fields = read_request()
    with tempfile.TemporaryDirectory() as workdir:
        office = load_office_file(data, filename, workdir)
    try:
        found = extract_variables(office)
    except zipfile.BadZipFile:
        raise ServiceError('the file is damaged', 422)
    return jsonify({'filename': office.filename, 'format': office.extension, 'type': office.family, 'variables': found})


@app.post('/render')
def render():
    data, filename, fields = read_request()
    values = parse_values(fields.get('values'))
    output = option(fields, 'output', ('pdf', 'office', 'ooxml'))
    unmapped_mode = option(fields, 'unmapped', ('keep', 'empty'))

    with tempfile.TemporaryDirectory() as workdir:
        office = load_office_file(data, filename, workdir)
        try:
            filled, unmapped = fill_package(office, values, unmapped_mode)
        except zipfile.BadZipFile:
            raise ServiceError('the file is damaged', 422)

        if output == 'pdf':
            content, extension = convert_filled(office, filled, PDF_FILTERS[office.family], workdir), 'pdf'
        elif output == 'office' and office.sent_extension != office.extension:
            # a legacy file goes back in the format it was sent in
            extension = office.sent_extension
            content = convert_filled(office, filled, LEGACY_FILTERS[extension], workdir)
        else:
            content, extension = filled, office.extension

    stem = os.path.splitext(os.path.basename(office.filename))[0] or 'document'
    response = send_file(io.BytesIO(content), download_name=f'{stem}.{extension}',
                         mimetype=MIME_TYPES.get(extension, 'application/octet-stream'), as_attachment=True)
    response.headers['X-Unmapped-Variables'] = json.dumps(unmapped)
    response.headers['X-Output-Format'] = extension
    return response


def convert_filled(office: OfficeFile, filled: bytes, target: str, workdir: str) -> bytes:
    """The filled Office Open XML package converted with LibreOffice to the target (a --convert-to filter)."""
    source = os.path.join(workdir, f'document.{office.extension}')
    with open(source, 'wb') as handle:
        handle.write(filled)
    with open(convert(source, target, os.path.join(workdir, 'out')), 'rb') as handle:
        return handle.read()


if __name__ == '__main__':
    app.run(host='0.0.0.0', port=int(os.environ.get('PORT', '8000')))
