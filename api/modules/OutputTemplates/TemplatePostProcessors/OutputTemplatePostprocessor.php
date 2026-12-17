<?php

namespace SpiceCRM\modules\OutputTemplates\TemplatePostProcessors;

abstract class OutputTemplatePostprocessor
{
    const POSTPROCESSOR_DIRECTORY = 'TemplatePostProcessors';

    abstract public function process($file, $bean);
}