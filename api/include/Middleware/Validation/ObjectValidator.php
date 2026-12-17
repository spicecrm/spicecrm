<?php
namespace SpiceCRM\includes\Middleware\Validation;

use SpiceCRM\includes\ErrorHandlers\ValidationException;

/**
 * Type validator for objects: the value must be an object or array (or a JSON encoded one), and every property is validated against its definition in the parameters.
 */
class ObjectValidator extends Validator
{
    /**
     * validates that the value is an object, and the properties of an array value against their definitions
     * @return bool
     * @throws ValidationException when the value is no object, a property is not defined or does not match its definition
     */
    public function validate(): bool {
        if ($this->isEmptyOptionalValue()) {
            return parent::validate();
        }

        $properties = $this->getStructuredValue();
        if ($properties === null) {
            throw new ValidationException(
                'The following value is not an object: ' . json_encode($this->paramValue),
                null,
                $this->paramDisplayName
            );
        }

        # without a definition of its properties only the structure can be checked; a JSON string (query) was never checked
        # against its property definitions before, which do not match what the clients send (e.g. lowercase sort directions)
        if (!isset($this->paramDefinition['parameters']) || is_string($this->paramValue)) {
            return parent::validate();
        }

        foreach ($properties as $name => $value) {
            if (!isset($this->paramDefinition['parameters'][$name])) {
                $this->validationErrors[$this->paramDisplayName][] = "{$name} is not defined";
                continue;
            }
            $validator = ValidatorFactory::createValidator($name, $value, $this->paramDefinition['parameters'][$name]);
            try {
                $validator->validate();
            } catch (ValidationException $e) {
                $this->validationErrors[$e->getParamName()][] = $e->getValidationErrors();
            }
        }
        if (!empty($this->validationErrors)) {
            throw new ValidationException($this->validationErrors);
        }
        return parent::validate();
    }
}
