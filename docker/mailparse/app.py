"""
Mail Parse Service

A single REST endpoint that accepts one email file - either RFC822/MIME
(.eml) or Outlook's compound file format (.msg) - and returns its parsed
content as JSON: the addresses (from/to/cc/bcc/reply-to), the subject, the
plain text and the html body, plus every attachment with its name, mime type
and its content as a base64 string.

The format is detected from the file's content (OLE compound file signature
-> msg, everything else -> eml), the file name is only used as a hint.

POST /parse
    multipart/form-data with a 'file' field                (preferred)
    or application/json {"file": "<base64>", "filename": "mail.msg"}
    or the raw bytes of the file as the request body

    Optional: ?attachments=false to omit the attachment contents (the
    attachment metadata is still returned).

-> 200
{
    "format": "eml",
    "subject": "Angebot",
    "date": "2026-08-21T09:12:44+02:00",
    "messageId": "<...@example.org>",
    "from":     [{"name": "Jane Doe", "email": "jane@example.org"}],
    "to":       [{"name": null, "email": "john@example.com"}],
    "cc":       [], "bcc": [], "replyTo": [],
    "bodyText": "...",
    "bodyHtml": "<html>...</html>",
    "attachments": [
        {"name": "offer.pdf", "mimeType": "application/pdf", "size": 88123,
         "contentId": null, "inline": false, "content": "<base64>"}
    ],
    "headers": {"Received": "...", ...}
}

Attachments that cannot be extracted are returned as an entry carrying an
"error" field instead of "content", so a single broken attachment never
fails the whole request.
"""

import base64
import binascii
import email.policy
import json
import logging
import mimetypes
import os
import tempfile
from email.header import decode_header, make_header
from email.parser import BytesParser
from email.utils import getaddresses, parsedate_to_datetime

import extract_msg
from flask import Flask, jsonify, request

logging.getLogger('extract_msg').setLevel(logging.ERROR)

app = Flask(__name__)
app.config['MAX_CONTENT_LENGTH'] = int(os.environ.get('MAX_CONTENT_LENGTH_MB', '25')) * 1024 * 1024

# OLE2 compound file signature - every Outlook .msg file starts with it
OLE_SIGNATURE = b'\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1'

# headers that are returned individually anyway, no need to repeat them in 'headers'
SKIPPED_HEADERS = {'subject', 'from', 'to', 'cc', 'bcc', 'reply-to', 'date', 'message-id'}


def decode_text(value, charset=None) -> str:
    """Decode bytes to str, tolerating a wrong/missing charset declaration."""
    if value is None:
        return None
    if isinstance(value, str):
        return value
    for candidate in [charset, 'utf-8', 'cp1252', 'latin-1']:
        if not candidate:
            continue
        try:
            return value.decode(candidate)
        except (UnicodeDecodeError, LookupError):
            continue
    return value.decode('utf-8', errors='replace')


def decode_header_value(value) -> str:
    """Decode RFC2047 encoded words ('=?utf-8?B?...?=') in a raw header value."""
    if value is None:
        return None
    try:
        return str(make_header(decode_header(str(value))))
    except Exception:
        return str(value)


def clean_str(value) -> str:
    """Strip the NUL padding .msg properties are stored with; empty -> None."""
    if value is None:
        return None
    cleaned = str(value).replace('\x00', '').strip()
    return cleaned or None


def split_addresses(raw_value) -> list:
    """Parse a raw address header value into [{'name': ..., 'email': ...}].

    Display names that are neither quoted nor followed by an address (Outlook
    stores plenty of those, e.g. 'Doe, Jane') would be torn apart by
    getaddresses(), so fragments without an '@' are folded into the name of
    the next real address - or returned as a name-only entry.
    """
    raw_value = clean_str(raw_value)
    if not raw_value:
        return []

    # a value without any address at all is a bare display name - getaddresses()
    # would tokenize (and partly swallow) it, so keep it verbatim
    if '@' not in raw_value:
        return [{'name': decode_header_value(raw_value), 'email': None}]

    result = []
    pending = []
    for name, addr in getaddresses([raw_value]):
        name = decode_header_value(name).strip() if name else ''
        addr = (addr or '').strip()
        if '@' not in addr:
            fragment = ' '.join(part for part in (name, addr) if part).strip()
            if fragment:
                pending.append(fragment)
            continue
        if pending:
            name = ', '.join(pending + ([name] if name else []))
            pending = []
        result.append({'name': name or None, 'email': addr})

    if pending:
        result.append({'name': ', '.join(pending), 'email': None})
    return result


# --------------------------------------------------------------------------- eml

def eml_addresses(message, header_name) -> list:
    result = []
    for header in message.get_all(header_name, []):
        parsed = getattr(header, 'addresses', None)
        if parsed is None:
            # compat32 fallback: the header is a plain (possibly encoded) string
            result.extend(split_addresses(header))
            continue
        for address in parsed:
            if not address.addr_spec and not address.display_name:
                continue
            result.append({
                'name': address.display_name or None,
                'email': address.addr_spec or None,
            })
    return result


def eml_bodies(message):
    """Return (text_body, html_body, ids_of_the_parts_used_as_body)."""
    bodies = {}
    body_ids = set()
    for subtype in ('plain', 'html'):
        try:
            part = message.get_body(preferencelist=(subtype,))
        except Exception:
            part = None
        if part is None:
            continue
        body_ids.add(id(part))
        try:
            bodies[subtype] = part.get_content()
        except Exception:
            bodies[subtype] = decode_text(part.get_payload(decode=True), part.get_content_charset())
    return bodies.get('plain'), bodies.get('html'), body_ids


def eml_leaf_parts(part, collected):
    """Flatten the mime tree - an attached message/* stays one single part."""
    if part.get_content_maintype() == 'message':
        collected.append(part)
        return
    if part.is_multipart():
        for subpart in part.get_payload():
            eml_leaf_parts(subpart, collected)
        return
    collected.append(part)


def eml_part_payload(part) -> bytes:
    """The raw content of one leaf part - attached messages are re-serialized."""
    if part.get_content_maintype() == 'message':
        payload = part.get_payload()
        if isinstance(payload, list) and payload:
            return payload[0].as_bytes()
        if isinstance(payload, str):
            return payload.encode('utf-8', errors='replace')
    return part.get_payload(decode=True) or b''


def eml_attachments(message, body_ids, include_content) -> list:
    leaf_parts = []
    eml_leaf_parts(message, leaf_parts)

    attachments = []
    for part in leaf_parts:
        if id(part) in body_ids:
            continue

        disposition = (part.get_content_disposition() or '').lower()
        content_type = part.get_content_type()
        try:
            filename = part.get_filename()
        except Exception:
            filename = None

        # a text part that is neither named nor explicitly dispositioned is an
        # alternative body representation, not an attachment
        if not filename and disposition not in ('attachment', 'inline') and content_type.startswith('text/'):
            continue

        content_id = (part.get('Content-ID') or '').strip().strip('<>') or None
        name = decode_header_value(filename) if filename else None
        if not name and content_type == 'message/rfc822':
            inner = part.get_payload()
            inner_subject = decode_header_value(inner[0].get('Subject')) if isinstance(inner, list) and inner else None
            name = f'{inner_subject}.eml' if inner_subject else 'attached-message.eml'

        entry = {
            'name': name,
            'mimeType': content_type,
            'contentId': content_id,
            'inline': disposition == 'inline' or (disposition == '' and content_id is not None),
        }

        try:
            payload = eml_part_payload(part)
            entry['size'] = len(payload)
            if include_content:
                entry['content'] = base64.b64encode(payload).decode('ascii')
        except Exception as exc:
            entry['error'] = f'Could not decode attachment: {exc}'

        attachments.append(entry)
    return attachments


def parse_eml(raw: bytes, include_content: bool) -> dict:
    message = BytesParser(policy=email.policy.default).parsebytes(raw)

    text_body, html_body, body_ids = eml_bodies(message)

    date_raw = message.get('Date')
    date_iso = None
    if date_raw is not None:
        try:
            date_iso = (getattr(date_raw, 'datetime', None) or parsedate_to_datetime(str(date_raw))).isoformat()
        except Exception:
            date_iso = None

    headers = {}
    for name, value in message.items():
        if name.lower() in SKIPPED_HEADERS:
            continue
        headers.setdefault(name, str(value))

    return {
        'format': 'eml',
        'messageClass': None,
        'subject': decode_header_value(message.get('Subject')),
        'date': date_iso,
        'dateRaw': str(date_raw) if date_raw is not None else None,
        'messageId': str(message.get('Message-ID')) if message.get('Message-ID') else None,
        'from': eml_addresses(message, 'from'),
        'to': eml_addresses(message, 'to'),
        'cc': eml_addresses(message, 'cc'),
        'bcc': eml_addresses(message, 'bcc'),
        'replyTo': eml_addresses(message, 'reply-to'),
        'bodyText': text_body,
        'bodyHtml': html_body,
        'attachments': eml_attachments(message, body_ids, include_content),
        'headers': headers,
    }


# --------------------------------------------------------------------------- msg

def msg_recipients(message) -> dict:
    """Split the .msg recipient table into to/cc/bcc, falling back to the header strings."""
    buckets = {'to': [], 'cc': [], 'bcc': []}
    try:
        recipients = message.recipients or []
    except Exception:
        recipients = []

    for recipient in recipients:
        key = str(getattr(recipient, 'type', '') or '').rsplit('.', 1)[-1].lower()
        if key not in buckets:
            continue
        name = clean_str(getattr(recipient, 'name', None))
        address = clean_str(getattr(recipient, 'email', None) or getattr(recipient, 'smtpAddress', None))
        if not name and not address:
            continue
        buckets[key].append({'name': name or None, 'email': address or None})

    # older/odd .msg files carry no usable recipient table - use the display strings
    for key in buckets:
        if buckets[key]:
            continue
        try:
            raw = getattr(message, key, None)
        except Exception:
            raw = None
        if raw:
            buckets[key] = split_addresses(raw)
    return buckets


def msg_attachment_name(attachment) -> str:
    for attr in ('longFilename', 'shortFilename', 'displayName', 'name'):
        value = clean_str(getattr(attachment, attr, None))
        if value:
            return value
    return None


def msg_attachment_bytes(attachment) -> bytes:
    data = attachment.data
    if isinstance(data, (bytes, bytearray)):
        return bytes(data)
    # embedded messages come back as a parsed message object - re-export them as .msg
    exporter = getattr(data, 'exportBytes', None)
    if callable(exporter):
        return exporter()
    raise ValueError('unsupported attachment type')


def msg_attachments(message, include_content) -> list:
    attachments = []
    for attachment in getattr(message, 'attachments', []) or []:
        name = msg_attachment_name(attachment)
        content_id = clean_str(getattr(attachment, 'cid', None))
        mime_type = clean_str(getattr(attachment, 'mimetype', None))
        if not mime_type and name:
            mime_type = mimetypes.guess_type(name)[0]

        entry = {
            'name': name,
            'mimeType': mime_type or 'application/octet-stream',
            'contentId': content_id,
            'inline': bool(content_id) or bool(getattr(attachment, 'hidden', False)),
        }

        try:
            payload = msg_attachment_bytes(attachment)
            if entry['name'] is None:
                entry['name'] = 'attachment.msg' if not isinstance(attachment.data, (bytes, bytearray)) else 'attachment.bin'
            entry['size'] = len(payload)
            if include_content:
                entry['content'] = base64.b64encode(payload).decode('ascii')
        except Exception as exc:
            entry['error'] = f'Could not extract attachment: {exc}'

        attachments.append(entry)
    return attachments


def parse_msg(raw: bytes, include_content: bool) -> dict:
    # extract_msg works most reliably off a real file, so stage the upload on disk
    with tempfile.NamedTemporaryFile(suffix='.msg') as handle:
        handle.write(raw)
        handle.flush()
        message = extract_msg.openMsg(handle.name)
        try:
            recipients = msg_recipients(message)

            date_value = getattr(message, 'date', None)
            date_iso = date_value.isoformat() if hasattr(date_value, 'isoformat') else None
            if date_iso is None and date_value:
                try:
                    date_iso = parsedate_to_datetime(str(date_value)).isoformat()
                except Exception:
                    date_iso = None

            headers = {}
            transport_headers = getattr(message, 'header', None)
            if transport_headers is not None:
                for name, value in transport_headers.items():
                    if name.lower() in SKIPPED_HEADERS:
                        continue
                    headers.setdefault(name, clean_str(decode_header_value(value)))

            sender = getattr(message, 'sender', None)
            reply_to = getattr(message, 'replyTo', None)

            return {
                'format': 'msg',
                'messageClass': clean_str(getattr(message, 'classType', None)),
                'subject': clean_str(getattr(message, 'subject', None)),
                'date': date_iso,
                'dateRaw': str(date_value) if date_value else None,
                'messageId': clean_str(getattr(message, 'messageId', None)),
                'from': split_addresses(sender) if sender else [],
                'to': recipients['to'],
                'cc': recipients['cc'],
                'bcc': recipients['bcc'],
                'replyTo': split_addresses(reply_to) if reply_to else [],
                'bodyText': clean_str(getattr(message, 'body', None)),
                'bodyHtml': clean_str(decode_text(getattr(message, 'htmlBody', None))),
                'attachments': msg_attachments(message, include_content),
                'headers': headers,
            }
        finally:
            message.close()


# --------------------------------------------------------------------------- http

def read_upload():
    """Return (raw_bytes, filename) from a multipart upload, a json body or a raw body.

    The content type decides which one is tried: touching request.files/form on
    a non-multipart request would consume the stream and leave the raw body
    empty.
    """
    mimetype = (request.mimetype or '').lower()

    if mimetype == 'multipart/form-data':
        uploaded = request.files.get('file') or next(iter(request.files.values()), None)
        if uploaded is None:
            raise ValueError("The multipart request carries no file - expected a 'file' field.")
        return uploaded.read(), uploaded.filename

    raw = request.get_data(cache=False)

    # json either by content type or by a body that obviously is one
    if mimetype == 'application/json' or raw[:1] == b'{':
        try:
            payload = json.loads(raw.decode('utf-8'))
        except Exception as exc:
            raise ValueError(f'Could not read the JSON body: {exc}')
        if not isinstance(payload, dict):
            raise ValueError('The JSON body must be an object.')
        encoded = payload.get('file') or payload.get('content') or payload.get('data')
        if not encoded:
            raise ValueError("JSON body must carry the file as base64 in 'file'.")
        try:
            decoded = base64.b64decode(str(encoded), validate=False)
        except (binascii.Error, ValueError) as exc:
            raise ValueError(f'Could not base64 decode the given file: {exc}')
        if not decoded:
            raise ValueError('Could not base64 decode the given file - the result was empty.')
        return decoded, payload.get('filename')

    if raw:
        return raw, request.headers.get('X-Filename')

    raise ValueError("No file received. Send a multipart 'file' field, a JSON body with a base64 'file', or the raw file as the body.")


def detect_format(raw: bytes, filename) -> str:
    if raw.startswith(OLE_SIGNATURE):
        return 'msg'
    if filename and str(filename).lower().endswith('.msg'):
        return 'msg'
    return 'eml'


@app.errorhandler(413)
def too_large(_error):
    limit = app.config['MAX_CONTENT_LENGTH'] // (1024 * 1024)
    return jsonify({'error': f'The uploaded file exceeds the limit of {limit} MB (MAX_CONTENT_LENGTH_MB).'}), 413


@app.route('/health', methods=['GET'])
def health():
    return jsonify({'status': 'ok'})


@app.route('/parse', methods=['POST'])
def parse():
    include_content = request.args.get('attachments', 'true').lower() not in ('0', 'false', 'no')

    try:
        raw, filename = read_upload()
    except ValueError as exc:
        return jsonify({'error': str(exc)}), 400

    if not raw:
        return jsonify({'error': 'The received file is empty.'}), 400

    detected = detect_format(raw, filename)
    try:
        result = parse_msg(raw, include_content) if detected == 'msg' else parse_eml(raw, include_content)
    except Exception as exc:
        return jsonify({'error': f'Could not parse the {detected} file: {exc}'}), 422

    result['filename'] = filename or None
    result['size'] = len(raw)
    return jsonify(result)


if __name__ == '__main__':
    app.run(host='0.0.0.0', port=int(os.environ.get('PORT', 8080)))
