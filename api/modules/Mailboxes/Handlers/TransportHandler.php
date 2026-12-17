<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\Mailboxes\Handlers;

use DOMDocument;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\extensions\modules\TextMessageTemplates\TextMessageTemplate;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\modules\Emails\Email;
use SpiceCRM\includes\TimeDate;
use Exception;
use SpiceCRM\includes\Logger\SpiceLogger;
use SpiceCRM\modules\EmailTemplates\EmailTemplate;
use SpiceCRM\modules\EmailTrackingActions\EmailTracking;
use SpiceCRM\modules\Mailboxes\MailboxLogTrait;
use SpiceCRM\modules\Mailboxes\Mailbox;
use SpiceCRM\extensions\modules\TextMessages\TextMessage;

abstract class TransportHandler
{
    use MailboxLogTrait;

    protected $mailbox;
    protected $transport_handler;
    protected $logger;
    protected $incoming_settings = [];
    protected $outgoing_settings = [];

    public $canSendScheduled = false;

    public function __construct(Mailbox $mailbox)
    {
        $this->mailbox = $mailbox;

        $this->initTransportHandler();

        $this->logger = new SpiceLogger();
    }

    /**
     * Initializes the transport handler.
     * It usually involves setting various credentials, urls, api keys, etc needed to communicate.
     * In some cases it also initializes additional classes from libraries that handle the communication.
     *
     * @return mixed
     */
    abstract protected function initTransportHandler();

    /**
     * Gets username (email address) defined in the mailbox
     * @return string|null
     */
    abstract public function getUsername(): ?string;

    /**
     * Performs a check on the connection to the message (email/text message) server.
     * It usually involves sending a test message.
     * Some APIs may have other possibilities to check if the connection can be established.
     *
     * @param $testEmail
     * @return mixed
     */
    abstract public function testConnection($testEmail);

    public function sendMail(Email|TextMessage $email, $noSecurityCheck = false )
    {
        try{
        $timedate = TimeDate::getInstance();

        if ($this->mailbox->active == false) {
            return [
                'result'  => false,
                'message' => 'Message not sent. Mailbox inactive.',
            ];
        }

        /** @var EmailTemplate $emailTemplate */
        $emailTemplate = BeanFactory::newBean('EmailTemplates');

        // html parts
        $style ='';
        $header = '';
        $bodyParts = [];
        $bodySource = $email->body;
        $footer = '';

        # add the header to the email content
        if (!empty($this->mailbox->mailbox_header)) {

//            $parsedHtml = $this->parseTemplateBodyOnly($emailTemplate, $email, $this->mailbox->mailbox_header);
//            if (strpos($parsedHtml, "\n")) {
//                $parsedHtml = str_replace("\n", "", $parsedHtml);
//            }
//            if (strpos($email->body, '<body>')) {
//                $email->body = str_replace('<body>', "<body><header>{$parsedHtml}</header>", $email->body);
//            } else {
//                $email->body = "<header>{$parsedHtml}</header>" . $email->body;
//            }
            $header = "<header>{$this->mailbox->mailbox_header}</header>";
        }

        # add the footer to the email content
        if (!empty($this->mailbox->mailbox_footer)) {

//            $parsedHtml = $this->parseTemplateBodyOnly($emailTemplate, $email, $this->mailbox->mailbox_footer);
//            if (strpos($parsedHtml, "\n")) {
//                $parsedHtml = str_replace("\n", "", $parsedHtml);
//            }
//            if (empty($this->mailbox->mailbox_header) && strpos($email->body, '</body>')) {
//                $email->body = str_replace('</body>', "<footer>{$parsedHtml}</footer></body>", $email->body);
//            } else {
//                $email->body = $email->body."<footer>{$parsedHtml}</footer>";
//            }
            $footer = "<footer>{$this->mailbox->mailbox_footer}</footer>";

        }

        if ($this->mailbox->stylesheet != '') {
//            $email->addStylesheet($this->mailbox->stylesheet);
            $style = '<style>'.$email->getStylesheet($this->mailbox->stylesheet).'</style>';
        }

        // Check if downloadlink_attachments is enabled
        $downloadLink = "";
        $downloadLinkPosition = "";
        if ($email->downloadlink_attachments) {
            $downloadLink = $this->parseDownloadLink($email);
            $downloadLinkPosition = "beforemailboxfooter"; // default
            if(SpiceConfig::getInstance()->get('spiceattachments.downloadlink_position')){
                $downloadLinkPosition = SpiceConfig::getInstance()->get('spiceattachments.downloadlink_position');
            }
        }

        if(strpos($email->body, '<html') === false) {
            $bodyParts[] = '<html>';
        }
        if(strpos($email->body, '<head>') === false) {
            $bodyParts[] = '<head>';
            $bodyParts[] = $style;
            $bodyParts[] = '</head>';
        } else {
            $bodySource = str_replace('<head>', '<head>'.$style, $bodySource);
        }

        if(strpos($email->body, '<body') === false){
            $bodyParts[] = '<body>';
            if($downloadLinkPosition == 'beforemailboxheader'){
                $bodyParts[] = $downloadLink;
            }
            $bodyParts[] = $header;
            if($downloadLinkPosition == 'aftermailboxheader'){
                $bodyParts[] = $downloadLink;
            }
        } else{
            $headerText = $header;
            // consider download link position
            switch($downloadLinkPosition){
                case 'beforemailboxheader':
                    $headerText = $downloadLink . $header;
                    break;
                case 'aftermailboxheader':
                    $headerText = $header . $downloadLink;
                    break;
            }
            $bodySource = preg_replace('/<body.*?>/', '$0'.$headerText, $bodySource);
        }

        if(strpos($email->body, '</body>') === false){
            $bodyParts[] = $bodySource;
            if($downloadLinkPosition == 'beforemailboxfooter'){
                $bodyParts[] = $downloadLink;
            }
            $bodyParts[] = $footer;
            if($downloadLinkPosition == 'aftermailboxfooter'){
                $bodyParts[] = $downloadLink;
            }
            $bodyParts[] = '</body>';
        } else{
            $footerText = $footer;
            // consider download link position
            switch($downloadLinkPosition){
                case 'beforemailboxfooter':
                    $footerText = $downloadLink . $footer;
                    break;
                case 'aftermailboxfooter':
                    $footerText = $footer . $downloadLink;
                    break;
            }
            $bodySource = str_replace('</body>',$footerText.'</body>', $bodySource);
            $bodyParts[] = $bodySource;
        }

        if(strpos($email->body, '</html>') === false) {
            $bodyParts[] = '</html>';
        }

        // build full html
        $html = implode("\n", $bodyParts);
        $html = str_replace("\n", "", $html);

        $email->body = $this->parseTemplateBodyOnly($emailTemplate, $email, $html);

        // cleanup the last \n for IMAP
        $email->body = str_replace("\n", "",  $email->body);

        $message = $this->composeEmail($email, $noSecurityCheck);

        // set the date sent
        $email->date_sent = $timedate->nowDb();
        $email->status = $email::STATUS_SENT;
        $result = $this->dispatch( $message, $email);
        }
        catch (Exception $exception) {
            $email->status = $email::STATUS_SEND_ERROR;
            $result = new DispatchResponse(false, [
                'errors' => $exception->getMessage(),
            ]);
            LoggerManager::getLogger()->error(__FUNCTION__, 'e-mail was not sent. Status '.$email->status. ' for id '.$email->id.' . '.$exception->getMessage());
        }
        return (array) $result;
    }

    /**
     * Will parse the link for the download click in the e-mail body
     * @param $email
     * @return string
     */
    private function parseDownloadLink($email)
    {
        $landingPageUrl = SpiceConfig::getInstance()->get('spiceattachments.downloadlink_landingpage_url');
        if(substr($landingPageUrl, -1) == '/'){
            $landingPageUrl = substr($landingPageUrl, 0,strlen($landingPageUrl)-1);
        }
        $landingPageId = substr($landingPageUrl, (strrpos($landingPageUrl, '/') + 1), strlen($landingPageUrl));
        $landingPage = BeanFactory::getBean('LandingPages', $landingPageId);
        $templateId = SpiceConfig::getInstance()->get('spiceattachments.downloadlink_textsnippet_id');

        if ($landingPage && $email->id) {

            $originalLink = "{$landingPageUrl}/{$email->id}";
            if($landingPage){
                $snippet = BeanFactory::getBean('TextSnippets', $templateId);
                if($snippet){
                    $downloadLink = $snippet->parse($landingPage, ['originalLink' => $originalLink]);
                }
            }
            // fallback
            if(empty($downloadLink)){
                $downloadLink = "<div><a href=\"$originalLink\">Download Attachments</a></div>";
            }
        }

        return $downloadLink;
    }


    /**
     * parse template body only
     * @param EmailTemplate $emailTemplate
     * @param Email $email
     * @param string $content
     * @return mixed
     */
    private function parseTemplateBodyOnly(EmailTemplate|TextMessageTemplate $emailTemplate, Email|TextMessage $email, string $content)
    {
        $emailTemplate->body_html = $content;
        $parsedContent = $emailTemplate->parse($email)['body_html'];
        $doc = new DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8">' . $parsedContent);

        # remove <!DOCTYPE
        $doc->removeChild($doc->doctype);

        # remove <html><body></body></html>
//        $doc->replaceChild($doc->firstChild->firstChild->firstChild, $doc->firstChild);
        # if there are still html tags get content
        $doc->getElementsByTagName('body');
        if($doc->textContent == ''){
            $doc->getElementsByTagName('html');
        }

        return $doc->saveHTML();
    }

    /**
     * Maps an Email Bean into a format needed by a given transport handler.
     *
     * @param $email
     * @return mixed
     */
    abstract protected function composeEmail($email);

    /**
     * returns the biody with a tracking pixel if the mailbox sets it
     *
     * @param Email $email
     * @return mixed|string
     */
    protected function trackedBody($email){
        $body = $email->body;
        [$parentType, $parentId] = $email->getTrackingParentData();
        if($this->mailbox->track_mailbox){
            $pixel = EmailTracking::getTrackingPixel("ParentType:$parentType:ParentId:$parentId");
            $body = EmailTracking::attachElementToBody($pixel, $body);
        }

        # prevent misinterpretation of the style tag css class selectors
        return str_replace(["\n.", "\r."], ["\n .", "\r ."], $body);
    }

    /**
     * Handles the sending of a message that is already in a format needed by a given transport handler.
     *
     * @param $message
     * @return DispatchResponse
     */
    abstract protected function dispatch($message, $email): DispatchResponse;

    /**
     * checkConfiguration
     *
     * Check existence of configuration settings
     *
     * @param $settings
     * @return array
     */
    protected function checkConfiguration($settings) {
        $response = [
            'result'  => true,
            'missing' => [],
        ];

        // set the setting values
        if($mailboxSettings = json_decode($this->mailbox->settings, true)){
            foreach($mailboxSettings as $settingKey => $settingValue){
                $this->mailbox->$settingKey = $settingValue;
            }
        }

        // check required parameters
        foreach ($settings as $setting) {
            if (!isset($this->mailbox->$setting) || empty($this->mailbox->$setting)) {
                $response['result'] = false;
                array_push($response['missing'], $setting);
            }
        }

        return $response;
    }

    protected function checkEmailClass($object) {
        if (!($object instanceof Email)) {
            throw new Exception('Email is not of Email class.');
        }
    }

    protected function checkTextMessageClass($object) {
        if (!($object instanceof TextMessage)) {
            throw new Exception('TextMessage is not of TextMessage class.');
        }
    }

    /**
     * Is a White List defined?
     * @return boolean
     */
    public function whiteListing(): bool
    {
        return isset( trim( $this->mailbox->whitelist )[0] );
    }

    /**
     * Check if an destination email address ist white listed or not.
     * @param $destinationAddress
     * @return boolean
     */
    protected function isWhiteListed( string $destinationAddress ): bool
    {
        # Parse the (comma separated) content of the field "whitelist" and build an array
        $whiteAddresses = empty( $this->mailbox->whitelist ) ? [] : explode(',', $this->mailbox->whitelist );
        foreach ( $whiteAddresses as $k => $v ) $whiteAddresses[$k] = trim($v); # Remove whitespace left and right, especially line breaks.
        # Check, if the destination address is one of the addresses in the array (ignoring space characters in case it is a phone number) and return true;
        foreach ( $whiteAddresses as $whiteAddress ) {
            if ( self::compareToWhiteAddress( mb_strtolower( trim( $destinationAddress )), mb_strtolower( $whiteAddress ))) return true;
        }
        return false;
    }

    /**
     * Compare an email address to an email address pattern that may contain a wildcard ("*").
     * @param $destinationAddress
     * @return boolean
     */
    protected static function compareToWhiteAddress( string $address, string $whiteAddress ): bool
    {
        $whiteAddressArray = explode('*', $whiteAddress);
        foreach ( $whiteAddressArray as $k => $v ) $whiteAddressArray[$k] = preg_quote( $v );
        $whiteAddress = implode('.*', $whiteAddressArray );
        $result = preg_match( '/^'.$whiteAddress.'$/', $address );
        return ( $result !== false and $result > 0 );
    }

    /**
     * Filters CC and BCC recipient addresses according to the mailbox
     * whitelist and catch-all configuration.
     *
     * @param array $recipients
     * @param bool $noSecurityCheck
     * @return array
     */
    protected function filterCcBccAddresses(array $recipients, bool $noSecurityCheck = false): array
    {
        $addresses = [];
        $whiteListing = $this->whiteListing();
        $hasCatchAllAddress = $this->mailbox->hasCatchAllAddress();

        foreach ($recipients as $recipient) {
            $address = $recipient['email'];

            if ($noSecurityCheck
                || ($whiteListing && $this->isWhiteListed($address))
                || (!$whiteListing && !$hasCatchAllAddress)) {

                $addresses[] = $address;
            }
        }

        return $addresses;
    }
}
