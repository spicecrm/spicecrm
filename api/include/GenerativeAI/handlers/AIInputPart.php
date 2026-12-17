<?php

namespace SpiceCRM\includes\GenerativeAI\handlers;

/**
 * DTO for AIInputPart
 */
class AIInputPart
{
    public function __construct(
        public string  $type, # 'text' or 'file'
        public ?string $content = null,
        public ?string $mime = null,
        public ?string $md5 = null,
        public ?string $filename = null,
        public bool $cacheable = false # whether a handler should mark this part cacheable to the AI provider
    )
    {}
}