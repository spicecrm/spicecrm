<?php

namespace SpiceCRM\includes\SpiceDictionary\validators\logical;

use SpiceCRM\includes\ErrorHandlers\ValidationException;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use TrueBV\Punycode;

class EmailValidator extends LogicalValidator
{
    /**
     * @throws ValidationException
     */
    protected function validate(mixed $value, array $definition): void
    {
        $errorMessage = null;
        $label = null;

        if (empty($value) || !$this->isValidEmail($value)) {
            $errorMessage = 'invalid email address';
            $label = 'ERR_INVALID_EMAIL_ADDRESS';
        }

        if (!$errorMessage && !$this->validateEmailAddressDomain($value)) {
            $errorMessage = 'invalid email address domain';
            $label = 'ERR_INVALID_EMAIL_ADDRESS_DOMAIN';
        }

        if ($errorMessage) {
            $msg = "Parameter " . $this->getName($definition) . " $errorMessage";

            throw (new ValidationException($msg, null, $this->getName($definition),
            ))->setDetails(['fields' => [
                ['msg' => $msg, 'field' => 'email_addresses'],
                ['msg' => $msg, 'field' => 'email1']
            ]])
            ->setLbl($label);
        }
    }

    private function isValidEmail(string $emailAddress): bool
    {
        $options = SpiceConfig::getInstance()->config['international_email_addresses'] ? FILTER_FLAG_EMAIL_UNICODE : 0;

        return (bool) filter_var($emailAddress, FILTER_VALIDATE_EMAIL, $options);
    }

    /**
     * validate email address domain
     * gethostbyname returns the ip address of the domain if valid, otherwise it returns the domain name
     * @param string $emailAddress
     * @return bool
     */
    private function validateEmailAddressDomain(string $emailAddress): bool
    {
        $split = explode('@', $emailAddress);

        if (count($split) !== 2) return false;

        $punycode = new Punycode();
        $asciiDomain = $punycode->encode($split[1]);
        return checkdnsrr($asciiDomain, 'A') || checkdnsrr($asciiDomain) || gethostbyname($asciiDomain) !== $asciiDomain;
    }
}