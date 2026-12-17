<?php

namespace SpiceCRM\includes\authentication\SpiceCRMAuthenticate;

use DateInterval;
use Exception;
use libphonenumber\PhoneNumberUtil;
use SpiceCRM\extensions\modules\TextMessages\TextMessage;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\authentication\TOTPAuthentication\TOTPAuthentication;
use SpiceCRM\includes\ErrorHandlers\Exception as SpiceException;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\UnauthorizedException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceGateway\SpiceGatewayClientHandler;
use SpiceCRM\includes\SpicePhoneNumberParser\SpicePhoneNumberParser;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\Emails\Email;
use SpiceCRM\modules\SystemTenants\SystemTenant;
use SpiceCRM\modules\Users\User;

/***** SPICE-SUGAR-HEADER-SPACEHOLDER *****/

/**
 * user two-factor authentication utils
 */
class SpiceCRM2FAUtils
{
    /**
     * @param User $user
     * @param object|null $authData
     * @return void
     * @throws UnauthorizedException | Exception
     */
    public static function handle2FAFlow(User $user, ?object $authData)
    {
        $sys2FAConfig = self::get2FAConfig();
        $requireOn = $sys2FAConfig->require_on;
        $method = $sys2FAConfig->method;

        # exclude api users from system-wide 2FA
        if ($user->is_api_user && $requireOn) return;

        # if the system-wide 2FA is inactive then check for the user 2FA method
        if (!$requireOn && !empty($user->user_2fa_method)) {
            $requireOn = 'device_change';
            $method = $user->user_2fa_method;
        }

        if (!$requireOn) return;

        $userId = $user->id;

        if ($method == 'user_defined') {
            $method = $user->user_2fa_method;
        }

        # throw an exception and send the 2FA code if the code was not provided and the device is not trusted or the 2FA check is always on
        if (empty($authData->code2fa) && ($requireOn == 'always' || ($requireOn == 'device_change' && !self::isTrustedDevice($userId, $authData->deviceID)))) {
            self::handleRequire2FAException($user, $method);
        }

        if (!empty($authData->code2fa)) {
            self::check2FACode($user, $method, $authData->code2fa);
        }

        if ($requireOn != 'always' && $authData->rememberDevice) {
            self::saveDeviceID($userId, $authData->deviceID);
        }
    }

    /**
     * check the 2FA code of a re-authentication, sends a new code and throws the 2FA required error as forbidden if no code was provided
     * @param User $user
     * @param string|null $code2fa
     * @return void
     * @throws ForbiddenException | SpiceException | Exception
     */
    public static function handleReAuth2FA(User $user, ?string $code2fa): void
    {
        $config2FA = self::get2FAConfig();

        if ($user->system_generated_password == 1 || (empty($user->user_2fa_method) && !in_array($config2FA->require_on, ['always', 'device_change']))) {
            return;
        }

        $method = $user->user_2fa_method ?: $config2FA->method;

        if (!empty($code2fa)) {
            try {
                self::check2FACode($user, $method, $code2fa);
            } catch (UnauthorizedException $e) {
                throw new SpiceException('Invalid token', 'invalid2FACode');
            }
            return;
        }

        try {

            self::handleRequire2FAException($user, $method);

        } catch (UnauthorizedException $e) {
            # keep the generated code although the request fails
            DBManagerFactory::getInstance()->transactionCommit();

            # forbidden instead of unauthorized, the session itself is still valid
            throw (new ForbiddenException($e->getMessage(), $e->getErrorCode()))->setDetails($e->getDetails());
        }
    }

    /**
     * throw exception and send code by sms
     * @param User $user
     * @param string $method
     * @throws UnauthorizedException | Exception
     */
    private static function handleRequire2FAException(User $user, string $method)
    {
        $message = '';

        # the method is empty when it equals 'user_defined' but the user did not select a method yet
        if (empty($method)) {
            throw (new UnauthorizedException('No 2FA method selected', UnauthorizedException::NO_2FA_METHOD_SELECTED))
                ->setDetails(['methods' => self::getAvailableMethods($user)]);
        }

        switch ($method) {
            case 'email':
                $message = 'Enter the code sent to your email';
                self::send2FACodeByEmail($user);
                break;
            case 'sms':
                $message = 'Enter the sms code sent to your mobile device';
                self::send2FACodeBySMS($user);
                break;
            case 'one_time_password':
                self::checkActiveOneTimePassword($user);
                $message = 'Enter the one-time password code displayed on the authenticator app in your mobile device';
                break;
        }

        throw (new UnauthorizedException($message, 4))->setDetails([
            'optional2FAMethods' => self::getAvailableMethods($user, true)]);
    }

    /**
     * get two-factor authentication config
     * @return object
     */
    public static function get2FAConfig(): object
    {
        $userLogin2FAConfig = SpiceConfig::getInstance()->config['user_login_2fa'] ?? [];
        return (object)[
            'require_on' => $userLogin2FAConfig['require_on'] ?? null,
            'sms_mailbox_id' => $userLogin2FAConfig['sms_mailbox_id'] ?? null,
            'email_mailbox_id' => $userLogin2FAConfig['email_mailbox_id'] ?? null,
            'method' => $userLogin2FAConfig['method'] ?? 'one_time_password',
            'trust_device_days' => $userLogin2FAConfig['trust_device_days'] ?? 90,
        ];
    }

    /**
     * get available methods
     * @param User $user
     * @param bool $asObject
     * @return array | object
     */
    public static function getAvailableMethods(User $user, bool $asObject = false)
    {
        $config = self::get2FAConfig();
        $methods = ['one_time_password' => ['value' => 'one_time_password', 'label' => 'LBL_TOTP_AUTHENTICATION']];

        if (!empty($config->sms_mailbox_id) && !empty($user->phone_mobile)) {

            $countryCode = PhoneNumberUtil::getInstance()->getCountryCodeForRegion(
                SpicePhoneNumberParser::determinePhoneCountry($user)
            );
            $address = "+$countryCode*******" . substr($user->phone_mobile, -3);
            $methods['sms'] = ['value' => 'sms', 'label' => 'LBL_SMS', 'address' => "$address"];
        }

        if (!empty($config->email_mailbox_id) && !empty($user->email1)) {
            [$email, $domain] = explode('@', $user->email1);
            $email = substr($email, 0, 1) . "**********" . substr($email,  -1) . "@***" . substr($domain, -2);

            $methods['email'] = ['value' => 'email', 'label' => 'LBL_EMAIL', 'address' => $email];
        }

        return $asObject ? (object) $methods : array_values($methods);
    }

    /**
     * check if the provided 2fa token matches
     * @param User $user
     * @param string $method
     * @param string|null $code2fa
     * @return true
     * @throws UnauthorizedException when the code is empty or does not match
     * @throws Exception
     */
    public static function check2FACode(User $user, string $method, ?string $code2fa): bool
    {
        if (empty($code2fa)) {
            throw new UnauthorizedException("Invalid token", 3);
        }

        $db = DBManagerFactory::getInstance();

        $userId = self::getTOTPUserId($user);
        $tokenMatch = TOTPAuthentication::checkTOTPCode($userId, $code2fa);

        if (!$tokenMatch) {
            $code = $db->getOne("SELECT id FROM user_2fa_codes WHERE id ={$db->quoted($code2fa)} AND user_id = {$db->quoted($user->id)} AND expires_in > {$db->now()}");
            $tokenMatch = (bool) $code;
        }

        if (!$tokenMatch) {
            throw new UnauthorizedException("Invalid token", 3);
        }

        return true;
    }


    /**
     * get the user whose TOTP is checked, the impersonating user when the given user is the impersonated current user
     * @param User $user
     * @return string
     */
    private static function getTOTPUserId(User $user): string
    {
        $authController = AuthenticationController::getInstance();

        if ($authController->isImpersonated() && $user->id === $authController->getCurrentUser()?->id) {
            return $authController->getImpersonatingUserId();
        }

        return $user->id;
    }

    /**
     * throw an exception if the time-based one-time password is required and was not activated
     * @param User $userObj
     * @throws UnauthorizedException
     */
    private static function checkActiveOneTimePassword(User $userObj)
    {
        $userId = self::getTOTPUserId($userObj);
        if (TOTPAuthentication::checkTOTPActive($userId)) {
            return;
        }

        throw (new UnauthorizedException('TOTP.', 12));
    }

    /**
     * generate 2FA code and save it in the db
     * @param string $userId
     * @return string
     * @throws UnauthorizedException | Exception
     */
    private static function generateCode(string $userId): string
    {
        $db = DBManagerFactory::getInstance();
        $expiresInDurationMin = 5;
        $code = random_int(100000, 999999);
        $now = $db->now();

        $db->query("DELETE FROM user_2fa_codes WHERE user_id = {$db->quoted($userId)} AND expires_in < $now");

        $date = TimeDate::getInstance()->getNow();
        $date->add(new DateInterval("PT{$expiresInDurationMin}M"));
        $date = TimeDate::getInstance()->asDb($date);

        $db->query("INSERT INTO user_2fa_codes (id, user_id, expires_in) VALUES ({$db->quoted($code)}, {$db->quoted($userId)}, {$db->quoted($date)})");

        return $code;
    }

    /**
     * send code by sms
     * @param User $user
     * @return void
     * @throws UnauthorizedException | Exception
     */
    public static function send2FACodeBySMS(User $user): void
    {
        $userId = $user->id;
        $db = DBManagerFactory::getInstance();
        $code = self::generateCode($userId);

        $phoneNumber = (string) $db->getOne("SELECT phone_mobile FROM users WHERE id = {$db->quoted($userId)}");

        if (!$phoneNumber) {
            throw new UnauthorizedException("User mobile phone number missing", 5);
        }

        # send the code in the master system to use its mailbox
        $tenantId = SystemTenant::$currentTenantID;

        if (SystemTenant::multitenancyEnabled()) {
            SystemTenant::switchToMaster();
        }

        $mailboxId = self::get2FAConfig()->sms_mailbox_id;

        if (!$mailboxId) {
            throw new UnauthorizedException("Missing configuration mailbox id", 5);
        }

        if ($mailboxId == 'gateway') {
            SpiceGatewayClientHandler::sendTemplateTypeSMS(
                $phoneNumber, 'twoFactorToken', ['code' => $code], $user->getPreference('language')
            );
        } else {
            /** @var TextMessage $sms */
            $sms = BeanFactory::newBean('TextMessages');
            $sms->mailbox_id = $mailboxId;
            $sms->description = "Your CRM login code is $code";
            $sms->msisdn = $phoneNumber;
            $sms->send();
        }

        if (SystemTenant::multitenancyEnabled()) {
            SystemTenant::switchToTenant($tenantId);
        }
    }

    /**
     * send code by email
     * @param User $user
     * @return void
     * @throws UnauthorizedException | Exception
     */
    public static function send2FACodeByEmail(User $user): void
    {
        $userId = $user->id;
        $db = DBManagerFactory::getInstance();
        $code = self::generateCode($userId);

        $emailAddress = (string) $db->getOne("SELECT user_email FROM users WHERE id ='$userId' AND deleted != 1");

        if (empty($emailAddress)) {
            $emailAddress = (string) $db->getOne("SELECT email_address FROM email_addresses ea, email_addr_bean_rel ear WHERE ear.bean_id='$userId' AND ear.bean_module= 'Users'  AND ear.primary_address = 1 AND ear.deleted != 1 AND ear.email_address_id = ea.id AND ea.deleted != 1");
        }

        if (!$emailAddress) {
            throw new UnauthorizedException("User email address missing", 5);
        }


        # send the code in the master system to use its mailbox
        $tenantId = SystemTenant::$currentTenantID;

        if (SystemTenant::multitenancyEnabled()) {
            SystemTenant::switchToMaster();
        }

        $mailboxId = self::get2FAConfig()->email_mailbox_id;

        if (!$mailboxId) {
            throw new UnauthorizedException("Missing configuration mailbox id", 5);
        }

        if ($mailboxId == 'gateway') {
            SpiceGatewayClientHandler::sendTemplateTypeEmail(
                [['type' => 'to', 'email' => $emailAddress]], 'twoFactorToken', ['code' => $code], $user->getPreference('language')
            );
        } else {
            /** @var Email $email */
            $email = BeanFactory::newBean('Emails');
            $email->mailbox_id = $mailboxId;
            $email->name = 'Verification Code';
            $email->body = "Your CRM login code is $code";
            $email->addEmailAddress('to', $emailAddress);

            $email->sendEmail();
        }

        if (SystemTenant::multitenancyEnabled()) {
            SystemTenant::switchToTenant($tenantId);
        }
    }

    /**
     * save the device id with the user ip to check for 2FA require
     * @param string $userId
     * @param string $deviceID
     * @return void
     * @throws Exception
     */
    public static function saveDeviceID(string $userId, string $deviceID)
    {
        $db = DBManagerFactory::getInstance();

        $db->query("DELETE FROM user_device_ids WHERE user_id = {$db->quoted($userId)} AND expires_in < {$db->now()}");

        $ip = SpiceUtils::getClientIP();
        $date = TimeDate::getInstance()->getNow();
        $expiresInDays = self::get2FAConfig()->trust_device_days;
        $date->add(new DateInterval("P{$expiresInDays}D"));
        $date = TimeDate::getInstance()->asDbDate($date);

        $db->query("REPLACE INTO user_device_ids (id, user_id, user_ip, expires_in) VALUES ({$db->quoted($deviceID)}, {$db->quoted($userId)}, {$db->quoted($ip)}, {$db->quoted($date)})");
    }

    /**
     * check if the given device id is registered
     * @param string $userId
     * @param string|null $deviceID
     * @return bool
     * @throws Exception
     */
    public static function isTrustedDevice(string $userId, ?string $deviceID): bool
    {
        $db = DBManagerFactory::getInstance();
        $userIp = SpiceUtils::getClientIP();

        $deviceID = $db->getOne("SELECT id FROM user_device_ids WHERE id = {$db->quoted($deviceID)} AND user_id = {$db->quoted($userId)} AND user_ip = {$db->quoted($userIp)} AND expires_in > {$db->now()}");

        return (bool)$deviceID;
    }
}
