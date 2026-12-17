<?php
namespace SpiceCRM\includes\Middleware\Validation;

use SpiceCRM\includes\ErrorHandlers\ValidationException;

/**
 * Type validator for arrays: the value must be an array (or a JSON encoded array), and every item is validated against the subtype when one is defined.
 */
class ArrayValidator extends Validator
{
    /**
     * validates that the value is an array and validates its items against the subtype
     * @return bool
     * @throws ValidationException when the value is no array or an item does not match the subtype
     */
    public function validate(): bool {
        if ($this->isEmptyOptionalValue()) {
            return parent::validate();
        }

        $items = $this->getStructuredValue();
        # a plain string is sent as a comma separated list by several clients
        if ($items === null && is_string($this->paramValue)) {
            $items = explode(',', $this->paramValue);
        }
        if ($items === null) {
            throw new ValidationException(
                'The following value is not an array: ' . json_encode($this->paramValue),
                null,
                $this->paramDisplayName
            );
        }

        if (isset($this->paramDefinition['subtype'])) {
            # a simple subtype is a type name, a complex one a full parameter definition
            $itemDefinition = is_string($this->paramDefinition['subtype']) ? ['type' => $this->paramDefinition['subtype']] : $this->paramDefinition['subtype'];
            foreach ($items as $item) {
                $validator = ValidatorFactory::createValidator($this->paramDisplayName, $item, $itemDefinition);
                try {
                    $validator->validate();
                } catch (ValidationException $e) {
                    $this->validationErrors[$e->getParamName()][] = $e->getValidationErrors();
                }
            }
            if (!empty($this->validationErrors)) {
                throw new ValidationException($this->validationErrors);
            }
        }

        return parent::validate();
    }
}
