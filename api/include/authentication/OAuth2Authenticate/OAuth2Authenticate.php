<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\authentication\OAuth2Authenticate;

use Exception;
use SpiceCRM\includes\authentication\interfaces\AuthenticatorI;
use SpiceCRM\includes\authentication\interfaces\AuthResponse;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\UnauthorizedException;
use SpiceCRM\includes\Logger\APILogEntryHandler;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\utils\SecurityUtils;
use SpiceCRM\modules\UserAliases\UserAlias;
use SpiceCRM\modules\Users\User;

class OAuth2Authenticate implements AuthenticatorI
{
    private $ssl_verifyhost = false;
    private $ssl_verifypeer = false;
    /**
     * holds the client_id, client_secret, redirect_uri, token_endpoint and userinfo_endpoint columns loaded from sysauthconfig for the current issuer
     */
    private $config;
    /**
     * holds the issuer key
     */
    public $issuer;

    public function __construct($issuer = null)
    {
        $this->issuer = $issuer;
        $this->loadConfig($issuer);
    }

    /**
     * loads the oauth config columns for the given issuer from sysauthconfig, decrypting client_secret
     * @param string|null $issuer
     * @return void
     * @throws Exception
     */
    private function loadConfig($issuer) {

        if (empty($issuer)) return;

        $db = DBManagerFactory::getInstance();
        $service = $db->fetchOne("SELECT client_id, client_secret, redirect_uri, token_endpoint, userinfo_endpoint FROM sysauthconfig WHERE issuer = " . $db->quoted($issuer));

        if (empty($service)) return;

        if (!empty($service['client_secret'])) {
            $service['client_secret'] = SecurityUtils::decrypt($service['client_secret']);
        }

        $this->config = (object) $service;
    }

    /**
     * Fetches the OAuth access token using the authorization code.
     *
     * @param string $authCode
     * @return object|null
     * @throws Exception
     */
    public function fetchAccessToken(string $authCode): ?object
    {
        $payload = http_build_query([
            'grant_type' => 'authorization_code',
            'code' => $authCode,
            'client_secret' => $this->config->client_secret,
            'client_id' => $this->config->client_id,
            'redirect_uri' => $this->config->redirect_uri,
        ]);

        return $this->tokenPostRequest($payload);
    }

    /**
     * refresh the oauth token in the session, the current token is kept if the refresh fails
     * @param string $refreshToken
     * @return void
     * @throws Exception
     */
    public function refreshToken(string $refreshToken)
    {
        $payload = http_build_query([
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_secret' => $this->config->client_secret,
            'client_id' => $this->config->client_id,
            'redirect_uri' => $this->config->redirect_uri,
        ]);

        $token = $this->tokenPostRequest($payload);

        # keep the current token if the refresh failed, so the refresh token is not lost
        if (empty($token->access_token)) return;

        # the refresh token is only returned when it was rotated
        if (empty($token->refresh_token)) {
            $token->refresh_token = $refreshToken;
        }

        $_SESSION['OAuth2TokenObject'] = $token;
    }

    /**
     * set a token post request
     * @param string $params
     * @return null
     * @throws Exception
     */
    private function tokenPostRequest(string $params)
    {
        $curl = curl_init();

        $curlOptions = [
            CURLOPT_URL => $this->config->token_endpoint,
            CURLOPT_POST => 1,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => 1,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_POSTFIELDS => $params,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded',
                'Accept: application/json'
            ]
        ];

        curl_setopt_array($curl, $curlOptions);
        $logEntryHandler = new APILogEntryHandler();
        $logEntryHandler->generateOutgoingLogEntry($curlOptions, 'oauth_fetch_token');

        $result = curl_exec($curl);
        $info = curl_getinfo($curl);

        $logEntryHandler->updateOutgoingLogEntry($curl, $result);
        $logEntryHandler->writeOutogingLogEntry();

        if ($info['http_code'] != 200) {
            return null;
        }

        $body = substr($result, $info['header_size']);
        $body = json_decode($body);
        $body->valid_until = time() + (int) $body->expires_in;
        return $body;
    }

    /**
     * Fetches the user profile from the OAuth server.
     *
     * @param string $accessToken
     * @return array|null
     * @throws Exception
     */
    public function fetchUserProfile(string $accessToken): ?object
    {
        if (empty($this->config->userinfo_endpoint)) return null;

        $curl = curl_init();

        $curlOptions = [
            CURLOPT_URL => $this->config->userinfo_endpoint,
            CURLOPT_CUSTOMREQUEST => 'GET',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => 1,
            CURLOPT_SSL_VERIFYHOST => $this->ssl_verifyhost,
            CURLOPT_SSL_VERIFYPEER => $this->ssl_verifypeer,
            CURLOPT_HTTPHEADER => [
                'User-Agent: curl/7.64.1',
                'Accept: application/json',
                'Content-Type: application/json',
                'Authorization: Bearer ' . $accessToken,
            ]
        ];

        curl_setopt_array($curl, $curlOptions);
        $logEntryHandler = new APILogEntryHandler();
        $logEntryHandler->generateOutgoingLogEntry($curlOptions, 'oauth_fetch_profile');

        $result = curl_exec($curl);
        $info = curl_getinfo($curl);

        $logEntryHandler->updateOutgoingLogEntry($curl, $result);
        $logEntryHandler->writeOutogingLogEntry();

        if ($info['http_code'] == 200) {
            $body = json_decode(
                substr($result, $info['header_size'])
            );

            // the method name must be same as the issuer
            if (method_exists(OAuth2FetchProfileHandlers::class, $this->issuer)) {
                return OAuth2FetchProfileHandlers::{$this->issuer}($body);
            } else {
                return $body;
            }
        }

        return null;
    }

    /**
     * Authenticates the OAuth user with SpiceCRM.
     * The username has to be equal to the email address used for the OAuth authentication.
     * @param object $authData
     * @param string $authType
     * @return AuthResponse
     * @throws NotFoundException | UnauthorizedException | Exception
     */
    public function authenticate(object $authData, string $authType): AuthResponse
    {
        /** @var $user User */
        $user = BeanFactory::getBean('Users');
        $userProfile = $this->fetchUserProfile($authData->token->access_token);
        $user->findByUserName($userProfile->email);

        if (empty($user->id)) {
            // fallback on Aliases
            $user = UserAlias::findUser($userProfile->email);
            if(!$user || empty($user->id)) {
                throw new UnauthorizedException('User not found');
            }
        }

        return new AuthResponse($user->user_name);
    }

    /**
     * save the token to the session after successful authentication and the session was created
     * @return void
     */
    public static function afterSuccessfulAuthentication(object $authData)
    {
        $_SESSION['OAuth2TokenObject'] = $authData->token;
    }
}