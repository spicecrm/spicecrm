<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceOfficeEditor;

use SimpleXMLElement;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlWrapper;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * the WOPI discovery of Collabora Online: the editor urls per file type and the public keys its WOPI calls are signed with
 *
 * the discovery is cached for an hour; a caller that finds the cached keys outdated (Collabora was redeployed with a
 * new proof key) refreshes it once
 */
class SpiceOfficeEditorDiscovery
{
    /** config value holding the url of Collabora Online */
    const CONFIG_EDITOR_URL = 'CollaboraEditor.serviceUrl';

    /** config value holding the secret shared with the token gate in front of Collabora */
    const CONFIG_ACCESS_SECRET = 'CollaboraEditor.accessSecret';

    /** header the token gate expects on server to server calls such as the discovery */
    const GATE_HEADER = 'X-SpiceCRM-Gate';

    /** cache key of the discovery */
    const CACHE_KEY = 'spiceofficeeditor_discovery';

    /** seconds the cached discovery is used */
    const CACHE_LIFETIME = 3600;

    /**
     * the editor url for the file extension, ending in ? or & so parameters can follow
     * @param string $extension
     * @return string
     * @throws Exception when Collabora is not configured
     * @throws ServiceUnavailableException when Collabora cannot be reached or does not edit this file type
     */
    public static function getEditUrl(string $extension): string
    {
        foreach (self::getDiscovery()->xpath("//action[@name='edit'][@ext='$extension']") as $action) {
            # the url template ends in optional <name=VALUE&> parameters the host may fill, none of them are needed
            return preg_replace('/<[^>]*>/', '', (string) $action['urlsrc']);
        }

        throw (new ServiceUnavailableException("The office editor cannot edit .$extension files."))->setFatal(false);
    }

    /**
     * the current and the previous public key of Collabora as PEM, none when it signs nothing
     * @param bool $refresh true fetches the discovery again instead of using the cached one
     * @return array{current?: string, old?: string}
     * @throws Exception when Collabora is not configured
     * @throws ServiceUnavailableException when Collabora cannot be reached
     */
    public static function getProofKeys(bool $refresh = false): array
    {
        $proofKey = self::getDiscovery($refresh)->xpath('//proof-key')[0] ?? null;
        if (!$proofKey) return [];

        $keys = [];
        if (!empty($proofKey['modulus'])) {
            $keys['current'] = self::publicKeyPem((string) $proofKey['modulus'], (string) $proofKey['exponent']);
        }
        if (!empty($proofKey['oldmodulus'])) {
            $keys['old'] = self::publicKeyPem((string) $proofKey['oldmodulus'], (string) $proofKey['oldexponent']);
        }

        return $keys;
    }

    /**
     * the secret shared with the token gate, empty when no gate is configured
     * @return string
     */
    public static function getAccessSecret(): string
    {
        return trim((string) SpiceConfig::getInstance()->get(self::CONFIG_ACCESS_SECRET));
    }

    /**
     * the configured url of Collabora without a trailing slash
     * @return string
     * @throws Exception when the value is not configured
     */
    public static function getEditorUrl(): string
    {
        $url = SpiceConfig::getInstance()->get(self::CONFIG_EDITOR_URL);
        if (!is_string($url) || trim($url) === '') {
            throw new Exception('The office editor is not configured (' . self::CONFIG_EDITOR_URL . ').');
        }

        return rtrim(trim($url), '/');
    }

    /**
     * the parsed discovery, from the cache while it is younger than CACHE_LIFETIME
     * @param bool $refresh true fetches it again
     * @return SimpleXMLElement
     * @throws Exception when Collabora is not configured
     * @throws ServiceUnavailableException when Collabora cannot be reached
     */
    private static function getDiscovery(bool $refresh = false): SimpleXMLElement
    {
        $cached = SpiceCache::get(self::CACHE_KEY);
        if (!$refresh && is_array($cached) && $cached['fetched'] > time() - self::CACHE_LIFETIME) {
            $discovery = @simplexml_load_string($cached['xml']);
            if ($discovery) return $discovery;
        }

        $request = SpiceCurlWrapper::getRequest(self::getEditorUrl() . '/hosting/discovery');
        if (self::getAccessSecret() !== '') {
            $request->setHeaderOption(self::GATE_HEADER, self::getAccessSecret());
        }
        $response = $request->send();

        $xml = (string) $response->getRawResponse();
        $discovery = $response->getHttpCode() === 200 ? @simplexml_load_string($xml) : false;
        if (!$discovery) {
            throw (new ServiceUnavailableException('The office editor is not available. Contact Admin, see CRM log.'))->setFatal(false);
        }

        SpiceCache::set(self::CACHE_KEY, ['fetched' => time(), 'xml' => $xml]);

        return $discovery;
    }

    /**
     * an RSA public key as PEM, built from its base64 modulus and exponent
     * @param string $modulus
     * @param string $exponent
     * @return string
     */
    private static function publicKeyPem(string $modulus, string $exponent): string
    {
        $rsaKey = self::derSequence(self::derInteger(base64_decode($modulus)) . self::derInteger(base64_decode($exponent)));
        # AlgorithmIdentifier rsaEncryption with NULL parameters
        $algorithm = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $bitString = "\x03" . self::derLength(strlen($rsaKey) + 1) . "\x00" . $rsaKey;

        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode(self::derSequence($algorithm . $bitString)), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    /**
     * a DER sequence of the encoded content
     * @param string $content
     * @return string
     */
    private static function derSequence(string $content): string
    {
        return "\x30" . self::derLength(strlen($content)) . $content;
    }

    /**
     * a DER integer of the unsigned big endian bytes
     * @param string $bytes
     * @return string
     */
    private static function derInteger(string $bytes): string
    {
        if (ord($bytes[0]) > 0x7f) $bytes = "\x00" . $bytes;

        return "\x02" . self::derLength(strlen($bytes)) . $bytes;
    }

    /**
     * a DER length
     * @param int $length
     * @return string
     */
    private static function derLength(int $length): string
    {
        if ($length < 128) return chr($length);

        $bytes = ltrim(pack('N', $length), "\x00");

        return chr(0x80 | strlen($bytes)) . $bytes;
    }
}
