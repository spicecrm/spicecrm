<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceMailParse;

/**
 * one attachment of a parsed email
 *
 * the content is kept base64 encoded, the way the mailparse service hands it over and the way
 * SpiceAttachments expects it - getDecodedContent() gives the raw bytes when they are needed
 */
class SpiceMailParseAttachment
{
    public function __construct(
        /** file name as it was announced in the mail, null when it carried none */
        public ?string $name,
        public string  $mimeType,
        /** size of the decoded content in bytes */
        public int     $size,
        /** content id an inline image is referenced by from the html body ("cid:..."), without the angle brackets */
        public ?string $contentId,
        public bool    $inline,
        /** base64 encoded content, null when the attachment could not be extracted */
        public ?string $content = null,
        /** reason why the content is missing, null when there is content */
        public ?string $error = null
    ) {}

    /**
     * the raw bytes of the attachment
     *
     * @return string empty when the attachment could not be extracted
     */
    public function getDecodedContent(): string
    {
        return $this->content === null ? '' : (string) base64_decode($this->content, true);
    }

    /**
     * the attachment in the array shape SpiceAttachments::saveAttachmentHashFiles() takes
     *
     * @return array{filename: string, file: string, filemimetype: string, external_id: string|null}
     */
    public function toAttachmentArray(): array
    {
        return [
            'filename'     => $this->name ?: 'attachment',
            'file'         => (string) $this->content,
            'filemimetype' => $this->mimeType,
            'external_id'  => $this->contentId,
        ];
    }

    public function toArray(): array
    {
        return [
            'name'      => $this->name,
            'mimeType'  => $this->mimeType,
            'size'      => $this->size,
            'contentId' => $this->contentId,
            'inline'    => $this->inline,
            'content'   => $this->content,
            'error'     => $this->error,
        ];
    }
}
