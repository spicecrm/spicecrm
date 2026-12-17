/**
 * token gate in front of Collabora Online: lets a request through only with an access token SpiceCRM signed
 * (HMAC-SHA256 with the shared GATE_SECRET, see api/include/SpiceOfficeEditor/SpiceOfficeEditor.php), and
 * server to server calls only with the secret itself. Fails closed when GATE_SECRET is not set.
 */
const crypto = require('crypto');

/**
 * the shared secret, empty when not configured
 */
function secret() {
    return process.env.GATE_SECRET || '';
}

/**
 * whether the token is signed with the secret and not expired
 * @param {string} token base64url json payload, a dot and the hex hmac of the payload
 */
function isValidToken(token) {
    if (!secret() || !token) return false;

    const dot = token.indexOf('.');
    if (dot < 1) return false;

    const data = token.slice(0, dot);
    const signature = token.slice(dot + 1);
    if (crypto.createHmac('sha256', secret()).update(data).digest('hex') !== signature) return false;

    try {
        const payload = JSON.parse(Buffer.from(data, 'base64url').toString());
        return Number(payload.e) > Date.now() / 1000;
    } catch (e) {
        return false;
    }
}

/**
 * the access token of the request: a query parameter of the editor page, or part of the WOPI source Collabora
 * repeats in the path of its websocket and download urls
 * @param {object} r the request
 */
function findToken(r) {
    if (r.args.access_token) return r.args.access_token;

    let uri = r.variables.request_uri;
    try {
        uri = decodeURIComponent(uri);
    } catch (e) {
        return '';
    }
    const match = uri.match(/access_token=([A-Za-z0-9_-]+\.[0-9a-f]{64})/);
    return match ? match[1] : '';
}

/**
 * "1" when the request carries a valid access token
 * @param {object} r the request
 */
function tokenOk(r) {
    return isValidToken(findToken(r)) ? '1' : '0';
}

/**
 * "1" when the request carries the shared secret in the X-SpiceCRM-Gate header
 * @param {object} r the request
 */
function secretOk(r) {
    return secret() !== '' && r.headersIn['X-SpiceCRM-Gate'] === secret() ? '1' : '0';
}

export default {tokenOk, secretOk};
