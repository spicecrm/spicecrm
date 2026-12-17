<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceMailParse;

use SpiceCRM\modules\Emails\interfaces\ParseEmailObject;

/**
 * the parsed content of an email file, identical in shape no matter whether it was parsed locally
 * or by the mailparse service
 *
 * addresses are arrays of ['name' => ?string, 'email' => ?string] - both can be null on their own,
 * an entry never has both of them empty. an address holding a display name but no email address is
 * what an .msg written by outlook carries for an internal sender that never left the exchange
 * organisation, so it has to survive rather than being dropped
 */
class SpiceMailParseResult
{
    public function __construct(
        /** SpiceMailParse::FORMAT_EML or SpiceMailParse::FORMAT_MSG */
        public string  $format,
        public string  $subject,
        /** @var array<int, array{name: ?string, email: ?string}> */
        public array   $from,
        /** @var array<int, array{name: ?string, email: ?string}> */
        public array   $to,
        /** @var array<int, array{name: ?string, email: ?string}> */
        public array   $cc,
        /** @var array<int, array{name: ?string, email: ?string}> */
        public array   $bcc,
        /** @var array<int, array{name: ?string, email: ?string}> */
        public array   $replyTo,
        public ?string $bodyText,
        public ?string $bodyHtml,
        /** @var SpiceMailParseAttachment[] */
        public array   $attachments = [],
        /** send date as 'Y-m-d H:i:s' in UTC, null when the mail carries none that can be read */
        public ?string $dateSent = null,
        /** the date as it stands in the file, for the rare caller that needs the original */
        public ?string $dateRaw = null,
        public ?string $messageId = null,
        /** outlook item type of an .msg ("IPM.Note", "IPM.Contact", ...), null for an .eml */
        public ?string $messageClass = null,
        /** every header except the ones returned individually; empty for an .msg without a transport header block */
        public array   $headers = []
    ) {}

    /**
     * true when the mail brought an html body, which is then what getBody() hands back
     */
    public function isHtml(): bool
    {
        return $this->bodyHtml !== null && $this->bodyHtml !== '';
    }

    /**
     * the body to display: html when the mail has one, its text body otherwise
     */
    public function getBody(): string
    {
        return $this->isHtml() ? (string) $this->bodyHtml : (string) $this->bodyText;
    }

    /**
     * the sender as a plain email address, empty when the mail carries none
     */
    public function getFromAddress(): string
    {
        return (string) ($this->from[0]['email'] ?? '');
    }

    /**
     * the sender the way a mail header writes it: "Name <address>", or just one of the two when
     * that is all the mail carries
     */
    public function getFromString(): string
    {
        return self::formatAddress($this->from[0] ?? []);
    }

    /**
     * every recipient address of the mail - to, cc and bcc together, without duplicates and
     * without the entries that carry a display name only
     *
     * @return string[]
     */
    public function getRecipientEmails(): array
    {
        $addresses = array_merge($this->to, $this->cc, $this->bcc);

        return array_values(array_unique(array_filter(array_column($addresses, 'email'))));
    }

    /**
     * the attachments that are real file attachments, i.e. without the inline images the html body
     * references
     *
     * @return SpiceMailParseAttachment[]
     */
    public function getFileAttachments(): array
    {
        return array_values(array_filter($this->attachments, fn(SpiceMailParseAttachment $a) => !$a->inline));
    }

    /**
     * the result reduced to the object the AI handlers and the page builder importer already work
     * with (Email::parseEmlContent() / Email::parseMsgFile())
     */
    public function toParseEmailObject(): ParseEmailObject
    {
        return new ParseEmailObject(
            subject:    $this->subject !== '' ? $this->subject : '(No Subject)',
            from:       $this->getFromString() ?: 'Unknown',
            date_sent:  $this->dateSent ?? ($this->dateRaw ?? 'Unknown Date'),
            recipients: $this->getRecipientEmails(),
            body:       $this->getBody(),
            isHtml:     $this->isHtml()
        );
    }

    /**
     * "Name <address>" for one address entry
     */
    public static function formatAddress(array $address): string
    {
        $name  = trim((string) ($address['name'] ?? ''));
        $email = trim((string) ($address['email'] ?? ''));

        if ($name !== '' && $email !== '') return "$name <$email>";

        return $email !== '' ? $email : $name;
    }

    /**
     * the whole result as a plain array, in the same shape the mailparse service returns
     */
    public function toArray(): array
    {
        return [
            'format'       => $this->format,
            'messageClass' => $this->messageClass,
            'subject'      => $this->subject,
            'date'         => $this->dateSent,
            'dateRaw'      => $this->dateRaw,
            'messageId'    => $this->messageId,
            'from'         => $this->from,
            'to'           => $this->to,
            'cc'           => $this->cc,
            'bcc'          => $this->bcc,
            'replyTo'      => $this->replyTo,
            'bodyText'     => $this->bodyText,
            'bodyHtml'     => $this->bodyHtml,
            'attachments'  => array_map(fn(SpiceMailParseAttachment $a) => $a->toArray(), $this->attachments),
            'headers'      => $this->headers,
        ];
    }
}
