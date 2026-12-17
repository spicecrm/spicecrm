<?php

namespace SpiceCRM\modules\JourFixeOccurrences;

use SpiceCRM\includes\SpiceBeans\SpiceBean;

class JourFixeOccurrence extends SpiceBean
{

    public function get_summary_text()
    {
        return $this->jourfixe_name . ' ' . $this->date_start;
    }
}