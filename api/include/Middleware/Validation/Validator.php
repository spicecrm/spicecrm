<?php
namespace SpiceCRM\includes\Middleware\Validation;

use SpiceCRM\includes\ErrorHandlers\ValidationException;

abstract class Validator
{
    public $paramName;
    public $paramDisplayName;
    public $paramValue;
    public $paramDefinition;

    protected $validationErrors;

    public function isRequired(): bool {
        //required and null
        if (($this->paramValue === null || $this->paramValue === "") && $this->paramDefinition['required'] === false) {
            return false;
        }

        return true;
    }

    /**
     * tells if the value is empty and the parameter is not explicitly required, so a structured validator has nothing to check
     * @return bool
     */
    protected function isEmptyOptionalValue(): bool
    {
        return ($this->paramValue === null || $this->paramValue === '' || $this->paramValue === []) && ($this->paramDefinition['required'] ?? false) !== true;
    }

    /**
     * decodes an array or object parameter for validation: arrays and objects as they are, strings as JSON
     * @return array|null the structure, null when the value is neither an array, an object nor a JSON array or object
     */
    protected function getStructuredValue(): ?array
    {
        if (is_array($this->paramValue)) return $this->paramValue;
        if (is_object($this->paramValue)) return (array) $this->paramValue;
        if (!is_string($this->paramValue)) return null;

        $decoded = json_decode(html_entity_decode($this->paramValue), true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * runs the validation options of the parameter
     * @return bool
     * @throws ValidationException when an option rejects the value
     */
    public function validate(): bool {
        foreach ($this->paramDefinition['validationOptions'] ?? [] as $optionName => $optionDefinition) {
            if (!is_array($optionDefinition)) {
                $optionDefinition = [$optionName => $optionDefinition];
            }

            $optionValidator = ValidatorFactory::createOptionValidator(
                $this->paramName,
                $this->paramValue,
                $optionDefinition,
                $optionName
            );

            try {
                $optionValidator->validateOption();
            } catch (ValidationException $e) {
                $this->validationErrors[$e->getParamName()] = $e->getValidationErrors();
            }
        }

        if (!empty($this->validationErrors)) {
            throw new ValidationException(
                $this->validationErrors
            );
        }

        return true;
    }
}