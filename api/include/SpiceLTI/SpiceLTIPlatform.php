<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceLTI;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\UnauthorizedException;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlRequest;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlWrapper;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use Throwable;

/**
 * SpiceCRM as LTI 1.3 platform: the key pair and key set, signed messages and the OAuth2 client credentials grant for the registered tool
 */
class SpiceLTIPlatform
{
    /**
     * the config category holding the platform settings and the registration of the tool
     */
    public const CONFIG_CATEGORY = 'lti';

    /**
     * the version claim of every LTI 1.3 message
     */
    public const LTI_VERSION = '1.3.0';

    /**
     * the scopes of the assignment and grade services a tool may request a token for
     */
    public const AGS_SCOPES = [
        'https://purl.imsglobal.org/spec/lti-ags/scope/lineitem',
        'https://purl.imsglobal.org/spec/lti-ags/scope/lineitem.readonly',
        'https://purl.imsglobal.org/spec/lti-ags/scope/result.readonly',
        'https://purl.imsglobal.org/spec/lti-ags/scope/score',
    ];

    /**
     * seconds an id token or an access token is valid
     */
    private const TOKEN_LIFETIME = 3600;

    /**
     * a setting of the platform or the tool registration, empty when not set
     * @param string $name e.g. clientid, deploymentid, platformurl, toolloginurl, toolredirecturl, tooldeeplinkurl, tooljwksurl
     * @return string
     */
    public static function getSetting(string $name): string
    {
        return trim((string)SpiceConfig::getInstance()->get(self::CONFIG_CATEGORY . '.' . $name, ''));
    }

    /**
     * true when the platform url and the tool registration are configured
     * @return bool
     */
    public static function isConfigured(): bool
    {
        foreach (['platformurl', 'clientid', 'deploymentid', 'toolloginurl', 'toolredirecturl', 'tooljwksurl'] as $name) {
            if (empty(self::getSetting($name))) return false;
        }

        return true;
    }

    /**
     * the issuer of the platform: its public api url without a trailing slash
     * @return string
     */
    public static function getIssuer(): string
    {
        return rtrim(self::getSetting('platformurl'), '/');
    }

    /**
     * the public url of a platform route
     * @param string $route the route path, e.g. /lti/jwks
     * @return string
     */
    public static function getUrl(string $route): string
    {
        return self::getIssuer() . $route;
    }

    /**
     * the public key set of the platform, the key pair is created on the first call
     * @return array{keys: array<array{kty: string, alg: string, use: string, kid: string, n: string, e: string}>}
     * @throws DatabaseException when the new key pair cannot be stored
     * @throws Exception when no key pair can be created
     */
    public static function getKeySet(): array
    {
        $details = openssl_pkey_get_details(openssl_pkey_get_private(self::getPrivateKey()));

        return ['keys' => [[
            'kty' => 'RSA',
            'alg' => 'RS256',
            'use' => 'sig',
            'kid' => self::getSetting('keyid'),
            'n'   => self::base64UrlEncode($details['rsa']['n']),
            'e'   => self::base64UrlEncode($details['rsa']['e']),
        ]]];
    }

    /**
     * signs the claims with the private key of the platform
     * @param array $claims
     * @return string the JWT
     * @throws DatabaseException when the new key pair cannot be stored
     * @throws Exception when no key pair can be created
     */
    public static function sign(array $claims): string
    {
        $privateKey = self::getPrivateKey();

        return JWT::encode($claims, $privateKey, 'RS256', self::getSetting('keyid'));
    }

    /**
     * the url of the third party initiated login at the tool, which starts a launch of the target link
     * @param string $loginHint identifies the launch to the authorization endpoint
     * @param string $targetLinkUri the url the tool is launched at, e.g. its launch or deep linking url
     * @return string
     */
    public static function buildLoginUrl(string $loginHint, string $targetLinkUri): string
    {
        $query = http_build_query([
            'iss'               => self::getIssuer(),
            'login_hint'        => $loginHint,
            'target_link_uri'   => $targetLinkUri,
            'client_id'         => self::getSetting('clientid'),
            'lti_deployment_id' => self::getSetting('deploymentid'),
        ]);
        $loginUrl = self::getSetting('toolloginurl');

        return $loginUrl . (str_contains($loginUrl, '?') ? '&' : '?') . $query;
    }

    /**
     * checks the authentication request the tool sends back after its login, without the login hint
     * @param array $request the query or form parameters
     * @param string $redirectUri the target link the login was started for
     * @return void
     * @throws BadRequestException when a parameter does not match the registration of the tool
     */
    public static function checkAuthenticationRequest(array $request, string $redirectUri): void
    {
        $expected = [
            'scope'         => 'openid',
            'response_type' => 'id_token',
            'client_id'     => self::getSetting('clientid'),
            'redirect_uri'  => $redirectUri,
        ];
        foreach ($expected as $name => $value) {
            if (($request[$name] ?? '') !== $value) {
                throw new BadRequestException("invalid $name in the authentication request");
            }
        }

        if (empty($request['nonce'])) {
            throw new BadRequestException('the authentication request has no nonce');
        }
    }

    /**
     * the claims every message to the tool carries: issuer, audience, subject, lifetime, nonce, version and deployment
     * @param string $userId the subject of the message
     * @param string $nonce the nonce of the authentication request
     * @return array
     */
    public static function buildMessageClaims(string $userId, string $nonce): array
    {
        $now = time();

        return [
            'iss'   => self::getIssuer(),
            'aud'   => self::getSetting('clientid'),
            'azp'   => self::getSetting('clientid'),
            'sub'   => $userId,
            'iat'   => $now,
            'exp'   => $now + self::TOKEN_LIFETIME,
            'nonce' => $nonce,
            'https://purl.imsglobal.org/spec/lti/claim/version'       => self::LTI_VERSION,
            'https://purl.imsglobal.org/spec/lti/claim/deployment_id' => self::getSetting('deploymentid'),
        ];
    }

    /**
     * the html page that posts the id token to the tool
     * @param string $redirectUri the url of the tool the token is posted to
     * @param string $idToken
     * @param string $state the state of the authentication request, posted back unchanged
     * @return string
     */
    public static function buildFormPost(string $redirectUri, string $idToken, string $state): string
    {
        $action = htmlspecialchars($redirectUri, ENT_QUOTES);
        $idToken = htmlspecialchars($idToken, ENT_QUOTES);
        $state = htmlspecialchars($state, ENT_QUOTES);

        return "<!doctype html><html><head><meta charset=\"utf-8\"><title>LTI</title></head><body onload=\"document.forms[0].submit()\">"
            . "<form method=\"post\" action=\"$action\"><input type=\"hidden\" name=\"id_token\" value=\"$idToken\"/>"
            . "<input type=\"hidden\" name=\"state\" value=\"$state\"/><noscript><button type=\"submit\">Continue</button></noscript></form></body></html>";
    }

    /**
     * the OAuth2 client credentials grant: checks the client assertion the tool signed and issues a platform signed access token
     * @param array $request the form parameters of the token request
     * @return array{access_token: string, token_type: string, expires_in: int, scope: string}
     * @throws BadRequestException when the grant, the assertion or the scope is invalid
     * @throws DatabaseException when the new key pair cannot be stored
     * @throws Exception when no key pair can be created
     */
    public static function issueAccessToken(array $request): array
    {
        if (($request['grant_type'] ?? '') !== 'client_credentials'
            || ($request['client_assertion_type'] ?? '') !== 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer') {
            throw new BadRequestException('unsupported grant');
        }

        self::checkClientAssertion((string)($request['client_assertion'] ?? ''));

        $scopes = array_values(array_intersect(explode(' ', (string)($request['scope'] ?? '')), self::AGS_SCOPES));
        if (empty($scopes)) {
            throw new BadRequestException('none of the requested scopes is offered');
        }

        $now = time();
        $token = self::sign([
            'iss'   => self::getIssuer(),
            'aud'   => self::getIssuer(),
            'sub'   => self::getSetting('clientid'),
            'iat'   => $now,
            'exp'   => $now + self::TOKEN_LIFETIME,
            'scope' => implode(' ', $scopes),
        ]);

        return ['access_token' => $token, 'token_type' => 'Bearer', 'expires_in' => self::TOKEN_LIFETIME, 'scope' => implode(' ', $scopes)];
    }

    /**
     * checks the bearer access token of a service call for one of the given scopes
     * @param string $authorization the Authorization header of the request
     * @param string[] $scopes the scopes of which the call needs one
     * @return void
     * @throws UnauthorizedException when the token is missing, invalid, expired or lacks the scopes
     */
    public static function checkAccessToken(string $authorization, array $scopes): void
    {
        if (!preg_match('/^Bearer\s+(.+)$/i', trim($authorization), $matches)) {
            throw new UnauthorizedException('no bearer token');
        }

        try {
            $details = openssl_pkey_get_details(openssl_pkey_get_private(self::getPrivateKey()));
            $claims = JWT::decode($matches[1], new Key($details['key'], 'RS256'));
        } catch (Throwable $e) {
            throw new UnauthorizedException('invalid access token');
        }

        if (($claims->iss ?? '') !== self::getIssuer() || !array_intersect($scopes, explode(' ', (string)($claims->scope ?? '')))) {
            throw new UnauthorizedException('the access token does not grant ' . implode(' or ', $scopes));
        }
    }

    /**
     * decodes a JWT the tool signed, checked against the key set of the tool and its client id as issuer
     * @param string $jwt
     * @return object the claims
     * @throws BadRequestException when the signature is invalid or the JWT is not issued by the tool
     */
    public static function decodeToolMessage(string $jwt): object
    {
        try {
            $keySet = SpiceCurlWrapper::getRequest(self::getSetting('tooljwksurl'))
                ->setRouteAlias('lti_tool_jwks')
                ->setContentType(SpiceCurlRequest::CONTENT_TYPE_JSON)
                ->setConfiguredProxy()
                ->send()
                ->getJsonResponse(true);
            $claims = JWT::decode($jwt, JWK::parseKeySet($keySet, 'RS256'));
        } catch (Throwable $e) {
            throw new BadRequestException('invalid message of the tool: ' . $e->getMessage());
        }

        if (($claims->iss ?? '') !== self::getSetting('clientid')) {
            throw new BadRequestException('the message is not issued by the tool');
        }

        return $claims;
    }

    /**
     * checks the JWT the tool signed for the token request against the key set of the tool
     * @param string $assertion
     * @return void
     * @throws BadRequestException when the assertion is invalid
     */
    private static function checkClientAssertion(string $assertion): void
    {
        $claims = self::decodeToolMessage($assertion);

        $audiences = (array)($claims->aud ?? []);
        if (($claims->sub ?? '') !== self::getSetting('clientid') || !array_intersect($audiences, [self::getUrl('/lti/token'), self::getIssuer()])) {
            throw new BadRequestException('the client assertion is not issued for this platform');
        }
    }

    /**
     * the private key of the platform in PEM format, created and stored on the first call
     * @return string
     * @throws DatabaseException when the new key pair cannot be stored
     * @throws Exception when no key pair can be created
     */
    private static function getPrivateKey(): string
    {
        $privateKey = self::getSetting('privatekey');
        if (!empty($privateKey)) return $privateKey;

        $keyPair = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if ($keyPair === false || !openssl_pkey_export($keyPair, $privateKey)) {
            throw new Exception('the LTI key pair could not be created');
        }

        SpiceConfig::getInstance()->set(self::CONFIG_CATEGORY, 'privatekey', $privateKey);
        SpiceConfig::getInstance()->set(self::CONFIG_CATEGORY, 'keyid', bin2hex(random_bytes(16)));

        return $privateKey;
    }

    /**
     * base64url encoding without padding, as JWK needs it
     * @param string $value
     * @return string
     */
    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
