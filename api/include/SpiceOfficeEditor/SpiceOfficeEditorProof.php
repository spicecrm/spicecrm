<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceOfficeEditor;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\ErrorHandlers\UnauthorizedException;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * verifies the WOPI proof Collabora signs every call with, so the WOPI routes only serve Collabora itself: an access
 * token copied out of a browser is of no use without Collabora's private key
 *
 * the proof is required as soon as Collabora's discovery publishes a proof key (docker/Dockerfile.collabora bakes one
 * into the image); without one, calls are accepted on the access token alone
 */
class SpiceOfficeEditorProof
{
    /** config value holding the url of this api as Collabora reaches it */
    const CONFIG_WOPI_HOST = 'CollaboraEditor.wopiHostUrl';

    /** ticks (100 ns since 0001-01-01) of the unix epoch */
    const EPOCH_TICKS = 621355968000000000;

    /** seconds a proof timestamp may lie in the past or the future */
    const MAX_AGE = 1200;

    /**
     * reject the WOPI call unless Collabora signed it, when Collabora signs its calls at all
     * @param Request $req the WOPI call
     * @param string $token the access token of the call
     * @return void
     * @throws UnauthorizedException when the proof is missing, outdated or invalid
     * @throws Exception when Collabora is not configured
     * @throws ServiceUnavailableException when Collabora cannot be reached
     */
    public static function verify(Request $req, string $token): void
    {
        $keys = SpiceOfficeEditorDiscovery::getProofKeys();
        if (empty($keys)) return;

        $proof = base64_decode($req->getHeaderLine('X-WOPI-Proof'));
        $proofOld = base64_decode($req->getHeaderLine('X-WOPI-ProofOld'));
        $timestamp = $req->getHeaderLine('X-WOPI-TimeStamp');
        if ($proof === '' || !ctype_digit($timestamp)) {
            throw new UnauthorizedException('The WOPI call carries no proof.');
        }

        $seconds = intdiv((int) $timestamp - self::EPOCH_TICKS, 10000000);
        if (abs(time() - $seconds) > self::MAX_AGE) {
            throw new UnauthorizedException('The WOPI proof has expired.');
        }

        $signed = self::signedData($token, self::callUrl($req), (int) $timestamp);
        if (self::matches($signed, $proof, $proofOld, $keys)) return;

        # Collabora may have been redeployed with a new key since the discovery was cached
        if (self::matches($signed, $proof, $proofOld, SpiceOfficeEditorDiscovery::getProofKeys(true))) return;

        throw new UnauthorizedException('Invalid WOPI proof.');
    }

    /**
     * whether the proof was signed with the current key, or the old proof with the current key, or the proof with the old key
     * @param string $signed
     * @param string $proof
     * @param string $proofOld
     * @param array{current?: string, old?: string} $keys
     * @return bool
     */
    private static function matches(string $signed, string $proof, string $proofOld, array $keys): bool
    {
        $isValid = fn(string $signature, ?string $key): bool => $signature !== '' && $key && openssl_verify($signed, $signature, $key, OPENSSL_ALGO_SHA256) === 1;

        return $isValid($proof, $keys['current'] ?? null)
            || $isValid($proofOld, $keys['current'] ?? null)
            || $isValid($proof, $keys['old'] ?? null);
    }

    /**
     * the bytes Collabora signs: token, upper case url and timestamp, each preceded by its length
     * @param string $token
     * @param string $url
     * @param int $timestamp
     * @return string
     */
    private static function signedData(string $token, string $url, int $timestamp): string
    {
        $url = strtoupper($url);

        return pack('N', strlen($token)) . $token . pack('N', strlen($url)) . $url . pack('N', 8) . pack('J', $timestamp);
    }

    /**
     * the url Collabora called, as it knows it: the configured wopi host, the route and the query
     * @param Request $req
     * @return string
     */
    private static function callUrl(Request $req): string
    {
        $path = $req->getUri()->getPath();
        $route = substr($path, strpos($path, '/common/officeeditor/wopi/'));
        $query = $req->getUri()->getQuery();

        return rtrim((string) SpiceConfig::getInstance()->get(self::CONFIG_WOPI_HOST), '/') . $route . ($query !== '' ? '?' . $query : '');
    }
}
