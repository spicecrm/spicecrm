<?php

namespace SpiceCRM\includes\ErrorHandlers;

class FTSException extends Exception
{
    protected $errors;
    protected $warnings;

    public function __construct($message = null, $errorCode = null, $errors = [], $warnings = [])
    {
        $this->errors = $errors;
        $this->warnings = $warnings;
        parent::__construct($message, $errorCode);
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getWarnings(): array
    {
        return $this->warnings;
    }
}