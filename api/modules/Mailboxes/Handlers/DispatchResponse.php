<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\Mailboxes\Handlers;

class DispatchResponse
{
    public bool $result = false;

    public function __construct(bool $result, array $optionalParams = [])
    {
        $this->result = $result;

        foreach ($optionalParams as $property => $value) {
            $this->$property = $value;
        }
    }
}
