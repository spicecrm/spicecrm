<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\Mailboxes\Handlers;

use Exception;
use SpiceCRM\includes\DataStreams\StreamFactory;
use SpiceCRM\includes\ErrorHandlers\MessageInterceptedException;
use SpiceCRM\includes\Logger\APILogEntryHandler;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\modules\Mailboxes\Handlers\DispatchResponse;
use SpiceCRM\includes\SpiceAttachments\SpiceAttachments;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\Emails\Email;
use SpiceCRM\modules\EmailTrackingActions\EmailTracking;
use SpiceCRM\modules\Mailboxes\Mailbox;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email as MimeEmail;


/**
 * Class ImapHandler
 */
class ImapHandler extends TransportHandler
{
    use SymfonyInlineImagesTrait;

    private $message_ids = [];

    const TYPE_TEXT        = 0;
    const TYPE_MULTIPART   = 1;
    const TYPE_MESSAGE     = 2;
    const TYPE_APPLICATION = 3;
    const TYPE_AUDIO       = 4;
    const TYPE_IMAGE       = 5;
    const TYPE_VIDEO       = 6;
    const TYPE_OTHER       = 7;

    const ENC_7BIT             = 0;
    const ENC_8BIT             = 1;
    const ENC_BINARY           = 2;
    const ENC_BASE64           = 3;
    const ENC_QUOTED_PRINTABLE = 4;

    protected $incoming_settings = [
        'imap_pop3_protocol_type',
        'imap_pop3_host',
        'imap_pop3_port',
        'imap_pop3_encryption',
        'imap_pop3_username',
        'imap_pop3_password',
//        'shared_mailbox_auth_user',
//        'shared_mailbox_user',
//        'imap_delete_after_fetch',
    ];

    protected $outgoing_settings = [
        'smtp_host',
        'smtp_port',
        'smtp_encryption',
        'imap_pop3_username',
        'imap_pop3_password',
    ];

    /**
     * Creates a Symfony SMTP transport using the mailbox configuration, authenticating only when SMTP authentication is enabled.
     *
     * @return EsmtpTransport
     */
    protected function createSymfonySmtpTransport(): EsmtpTransport
    {
        $implicitTls = $this->mailbox->smtp_encryption === 'ssl';

        $transport = new EsmtpTransport(
            $this->mailbox->smtp_host,
            (int) $this->mailbox->smtp_port,
            $implicitTls
        );

        # an EsmtpTransport with a username always attempts to log in, so the credentials are only set when SMTP authentication is enabled
        if (!empty($this->mailbox->smtp_auth)) {
            $transport->setUsername((string) $this->mailbox->imap_pop3_username)
                ->setPassword((string) $this->mailbox->imap_pop3_password);
        }

        $stream = $transport->getStream();

        if ($stream instanceof SocketStream) {
            $stream->setStreamOptions([
                'ssl' => [
                    'verify_peer'       => (bool) $this->mailbox->smtp_verify_peer,
                    'verify_peer_name'  => (bool) $this->mailbox->smtp_verify_peer_name,
                    'allow_self_signed' => (bool) $this->mailbox->smtp_allow_self_signed,
                ],
            ]);
        }

        return $transport;
    }

    /**
     * Initializes the Symfony SMTP transport.
     */
    protected function initTransportHandler(): void
    {
        if ($this->checkConfiguration($this->outgoing_settings)['result']) {
            $this->transport_handler = $this->createSymfonySmtpTransport();
        }
    }

    /**
     * testConnection
     *
     * Tests both the IMAP and SMTP connections
     *
     * @return mixed
     */
    public function testConnection($testEmail)
    {
        if ($this->mailbox->inbound_comm == 1) {
            $response['imap'] = $this->testImapConnection();
        }

        if ($this->mailbox->outbound_comm == 'single' || $this->mailbox->outbound_comm == 'mass') {
            $response['smtp'] = $this->testSmtpConnection($testEmail);
        }

        return $response;
    }

    /**
     * fetchEmails
     *
     * Fetches Emails and saves them in the internal DB
     * It also fetches the attachments
     *
     * @param string|null $startFromDate
     * @return array|int[]
     * @throws Exception
     * @deprecated
     */
    public function fetchEmails(?string $startFromDate = null): array
    {
        $imap_status = $this->checkConfiguration($this->incoming_settings);
        if (!$imap_status['result']) {
            $this->log(Mailbox::LOG_DEBUG,
                $this->mailbox->name . ': No IMAP connection set up. Missing values for: '
                    . implode(', ', $imap_status['missing']));

            return [
                'result' => false,
                'errors' => 'No IMAP connection set up. Missing values for: '
                    . implode(', ', $imap_status['missing']),
            ];
        }

        $stream = $this->getImapStream($this->mailbox->imap_inbox_dir);

        $imapErrors = imap_errors();

        if ($imapErrors) {
            LoggerManager::getLogger()->error('IMAP connection failure: ' . implode(';', $imapErrors));
        }

        $this->initMessageIDs();

        if ($startFromDate) {
            $dateSince = date('d-M-Y', strtotime($startFromDate));
            $criteria = 'SINCE ' . $dateSince;

        } else if ($this->mailbox->last_checked != '') {
            if (isset(SpiceConfig::getInstance()->config['mailboxes']['delta_t'])) {
                $dateSince = date(
                    'd-M-Y',
                    strtotime(
                        '-' . (int) SpiceConfig::getInstance()->config['mailboxes']['delta_t'] . ' day',
                        strtotime($this->mailbox->last_checked)
                    )
                );
            } else {
                $dateSince = date('d-M-Y', strtotime($this->mailbox->last_checked));
            }

            $criteria = 'SINCE ' . $dateSince;
        } else {
            $criteria = 'ALL';
        }

        $items = imap_search($stream, $criteria);

        $this->log(Mailbox::LOG_DEBUG, is_array($items) ? count($items) : 0 . ' emails in mailbox since '
            . date('d-M-Y', strtotime($dateSince)));

        $new_mail_count = 0;
        $checked_mail_count = 0;

        if (is_array($items)) {
            foreach ($items as $item) {
                ++$checked_mail_count;
                $email = BeanFactory::getBean('Emails');
                $overview = imap_fetch_overview($stream, $item);
                $header = imap_headerinfo($stream, $item);

                if ($this->emailExists($overview[0]->message_id)) {
                    continue;
                }

                $email->mailbox_id = $this->mailbox->id;
                $email->message_id = $overview[0]->message_id;
                $email->name = $email->name = $this->parseSubject($overview[0]->subject);
                $email->date_sent = date('Y-m-d H:i:s', strtotime($overview[0]->date));
                $email->from_addr = $this->parseAddress($overview[0]->from);
                $email->to_addrs = $this->parseAddress($overview[0]->to); // todo multiple addresses
                if (isset($header->ccaddress)) {
                    $email->cc_addrs = $header->ccaddress;
                }
                if (isset($header->bccaddress)) {
                    $email->bcc_addrs = $header->bccaddress;
                }
                $email->type = Email::TYPE_INBOUND;
                $email->status = Email::STATUS_UNREAD;
                $email->openness = Email::OPENNESS_OPEN;

                $structure = new ImapStructure($stream, $item);
                $structure->parseStructure();

                $email->body = $structure->getEmailBody();
                try {
                    $email->processEmail('before_save');
                    $email->save(false, true, false);
                    $email->processEmail('after_save');
                } catch (Exception $e) {
                    LoggerManager::getLogger()->error('Could not save email: ' . $email->name . ' ' . $email->message_id .'. Error Message: '.$e->getMessage());
                    continue;
                }


                foreach ($structure->getAttachments() as $attachment) {
                    SpiceAttachments::saveEmailAttachment('Emails', $email->id, $attachment);
                }


                if ($new_mail_count > 100) {
                    break;
                }

                $mailboxStatus = imap_mailboxmsginfo($stream);
                if (isset($this->mailbox->imap_delete_after_fetch) && $this->mailbox->imap_delete_after_fetch == true) {
                    imap_delete($stream, $item);
                }

                ++$new_mail_count;
            }

            $this->mailbox->last_checked = date('Y-m-d H:i:s');
            $this->mailbox->save();

            $mailboxStatus = imap_mailboxmsginfo($stream);

            if (isset($this->mailbox->imap_delete_after_fetch) && $this->mailbox->imap_delete_after_fetch == true) {
                imap_expunge($stream);
            }

            $mailboxStatus = imap_mailboxmsginfo($stream);
        }

        imap_close($stream);

        $this->log(Mailbox::LOG_DEBUG, $checked_mail_count . ' emails checked');
        $this->log(Mailbox::LOG_DEBUG, $new_mail_count . ' emails fetched');


        if (isset($this->mailbox->allow_external_delete) && $this->mailbox->allow_external_delete == true) {
            $this->fetchDeleted();
        }

        return ['new_mail_count' => $new_mail_count];
    }

    /**
     * fetchDeleted
     *
     * Fetches Emails from the trash folder and marks them as deleted in the database
     *
     * @return array
     * @deprecated
     */
    public function fetchDeleted(): array
    {
        $deleted_mail_count = 0;

        $stream = $this->getImapStream($this->mailbox->imap_trash_dir);

        // don't proceed if we don't have imap connection
        if(!$stream) return ['deleted_mail_count' => $deleted_mail_count];

        $items = imap_search($stream, 'ALL');

        if (is_array($items) || is_object($items)) {
            foreach ($items as $item) {
                $overview = imap_fetch_overview($stream, $item);
                $email = BeanFactory::getBean('Emails')
                    ->get_full_list(
                        '',
                        'message_id= "' . $overview[0]->message_id . '"'
                    )[0];

                if (!$this->emailExists($overview[0]->message_id)) {
                    continue;
                }

                $email->mark_deleted($email->id);

                ++$deleted_mail_count;
            }
        }

        imap_close($stream);

        return ['deleted_mail_count' => $deleted_mail_count];
    }

    /**
     * getMailboxes
     *
     * Returns the mailbox folders
     *
     * @return array
     * @deprecated
     */
    public function getMailboxes(): array
    {
        $mailboxes = imap_getmailboxes($this->getImapStream(), $this->mailbox->getRef(), '*');

        // in case we had an error return false
        if(!$mailboxes){
            return [
                'result'    => false
            ];
        }

        // we have a list of mailboxes .. get the names
        return [
            'result'    => true,
            'mailboxes' => $this->getMailboxNames($mailboxes),
        ];
    }

    /**
     * getImapStream
     *
     * Gets IMAP connection stream
     *
     * @param string $folder
     * @return resource|boolean
     * @deprecated
     */
    private function getImapStream($folder = "INBOX")
    {
        $stream = imap_open(
            $this->mailbox->getRef() . $folder,
            $this->mailbox->imap_pop3_username,
            $this->mailbox->imap_pop3_password,
            null,
            1,
            ['DISABLE_AUTHENTICATOR' => 'GSSAPI']
        );

        $imapErrors = imap_errors();

        if ($imapErrors) {
            LoggerManager::getLogger()->error("Unable to open an IMAP stream to a mailbox with id: " . $this->mailbox->id . ". Error: " . print_r($imapErrors, true));
        }

        return $stream;
    }

    /**
     * getMailboxNames
     *
     * Extracts the actual folder names
     * Changes character encoding to UTF-8
     *
     * @param array $mailboxes
     * @return array
     * @deprecated
     */
    private function getMailboxNames(array $mailboxes): array
    {
        $names = [];

        foreach ($mailboxes as $mailbox) {
            array_push(
                $names,
                mb_convert_encoding(
                    substr($mailbox->name, strpos($mailbox->name, '}') + 1),
                    "UTF8",
                    "UTF7-IMAP"
                )
            );
        }

        return $names;
    }

    /**
     * emailExists
     *
     * Checks if an email with the given message ID already exists in the database
     *
     * @param $message_id
     * @return bool
     * @throws \SpiceCRM\includes\ErrorHandlers\DatabaseException
     */
    private function emailExists($message_id): bool
    {
        // Check if the Email exists in the current mailbox
        if (in_array($message_id, $this->message_ids)) {
            return true;
        }

        // Check if the Email exists for a different mailbox
        $db = DBManagerFactory::getInstance();
        $query = "SELECT DISTINCT id FROM emails WHERE message_id = " . $db->quoted($message_id);
        $q = $db->query($query);
        $result = $db->fetchByAssoc($q);

        if (!empty($result)) { // Substitute the old mailbox ID with the current one
            $query2 = "UPDATE emails SET mailbox_id='" . $this->mailbox->id . "' WHERE id='" . $result['id'] . "'";
            $q2 = $db->query($query2);

            return true;
        }

        return false;
    }

    /**
     * initMessageIDs
     *
     * Initializes an array containing the already existing message_ids
     *
     * @return void
     * @throws \SpiceCRM\includes\ErrorHandlers\DatabaseException
     */
    private function initMessageIDs(): void
    {
        $db = DBManagerFactory::getInstance();

        $query = "SELECT DISTINCT message_id FROM emails WHERE mailbox_id = '" . $this->mailbox->id . "'";

        $q = $db->query($query);

        while ($row = $db->fetchRow($q)) {
            array_push($this->message_ids, $row['message_id']);
        }
    }

    /**
     * testImapConnection
     *
     * Tests connection to the IMAP server
     *
     * @return array
     * @deprecated
     */
    private function testImapConnection(): array
    {
        $imap_status = $this->checkConfiguration($this->incoming_settings);
        if (!$imap_status['result']) {
            $response = [
                'result' => false,
                'errors' => 'No IMAP connection set up. Missing values for: '
                    . implode(', ', $imap_status['missing']),
            ];
            return $response;
        }

        $this->getImapStream();

        $response['errors'] = imap_errors();

        if ($response['errors']) {
            $response['result'] = false;
        } else {
            $response['result'] = true;
        }

        return $response;
    }

    /**
     * testSmtpConnection
     *
     * Tests connection to the SMTP server by sending a dummy email
     *
     * @return mixed
     */
    private function testSmtpConnection($testEmail): array
    {
        $smtp_status = $this->checkConfiguration($this->outgoing_settings);

        if (!$smtp_status['result']) {
            return [
                'result' => false,
                'errors' => 'No SMTP connection set up. Missing values for: '
                    . implode(', ', $smtp_status['missing']),
            ];
        }

        try {
            $response = $this->sendMail(Email::getTestEmail($this->mailbox, $testEmail),true);

            if (empty($response['result'])) {
                $error = $response['errors'] ?? $response['message'] ?? 'Unknown SMTP error.';
                LoggerManager::getLogger()->debug('imap', $error);
            }

            return $response;
        } catch (Exception $e) {
            LoggerManager::getLogger()->debug('imap', $e->getMessage());

            return [
                'result' => false,
                'errors' => $e->getMessage(),
            ];
        }
    }

    /**
     * composeEmail
     *
     * Converts the Email bean object into the structure used by the transport handler
     *
     * @param $email
     * @param bool $noSecurityCheck
     * @return MimeEmail
     * @throws MessageInterceptedException
     */
    protected function composeEmail($email, bool $noSecurityCheck = false): MimeEmail
    {
        $this->checkEmailClass($email);

        $senderAddress = $this->mailbox->imap_pop3_username;
        $senderName = $this->mailbox->imap_pop3_display_name ?? $senderAddress;

        $message = (new MimeEmail())
            ->subject($email->name)
            ->from(new Address($senderAddress, $senderName))
            ->html($this->trackedBody($email));

        if (!empty($this->mailbox->send_read_receipt) && !empty($email->send_read_receipt)) {
            $message->getHeaders()->addMailboxHeader(
                'Disposition-Notification-To',
                new Address($senderAddress, $senderName)
            );
        }

        if (!empty($this->mailbox->unsubscribe_header)) {
            $unsubscribeUrl = EmailTracking::getUnsubscribeURL($email);

            if ($unsubscribeUrl) {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$unsubscribeUrl}>");
            }
        }

        $toAddresses        = [];
        $intendedRecipients = [];

        foreach ($email->to() as $recipient) {
            if ($noSecurityCheck) {
                $toAddresses[] = $recipient['email'];
                continue;
            }

            if ($this->whiteListing()) {
                if ($this->isWhiteListed($recipient['email'])) {
                    $toAddresses[] = $recipient['email'];
                } else {
                    $intendedRecipients[] = $recipient['email'];
                }

                continue;
            }

            if ($this->mailbox->hasCatchAllAddress()) {
                $intendedRecipients[] = $recipient['email'];
            } else {
                $toAddresses[] = $recipient['email'];
            }
        }

        if (count($intendedRecipients)) {
            if (!$this->mailbox->hasCatchAllAddress()) {
                throw (new MessageInterceptedException('Email intercepted.'))
                    ->setErrorCode('emailIntercepted')
                    ->setLbl('LBL_EMAIL_INTERCEPTED');
            }

            $toAddresses[] = $this->mailbox->catch_all_address;

            $email->name .= ' [to ' . $this->mailbox->catch_all_address . ' intended for ' . implode(', ', $intendedRecipients) . ']';

            $message->subject($email->name);
        }

        if (count($toAddresses)) {
            $message->to(...$toAddresses);
        }

        if (!empty($email->cc_addrs)) {
            $ccAddresses = $this->filterCcBccAddresses($email->cc(), $noSecurityCheck);

            if (count($ccAddresses)) {
                $message->cc(...$ccAddresses);
            }
        }

        if (!empty($email->bcc_addrs)) {
            $bccAddresses = $this->filterCcBccAddresses(
                $email->bcc(),
                $noSecurityCheck
            );

            if (count($bccAddresses)) {
                $message->bcc(...$bccAddresses);
            }
        }

        if (!empty($email->reply_to_addr)) {
            $message->replyTo($email->reply_to_addr);
        } elseif (!empty($this->mailbox->reply_to)) {
            $message->replyTo($this->mailbox->reply_to);
        }

        if ($email->id && !$email->downloadlink_attachments) {
            foreach ($email->attachments as $attachment) {
                $displayName = null;

                if (!empty($attachment->display_name)) {
                    $displayName = $attachment->display_name . substr($attachment->filename, strrpos($attachment->filename, '.'));
                }

                $message->attachFromPath(
                    StreamFactory::getPathPrefix('upload') . $attachment->filemd5,
                    $displayName ?: $attachment->filename
                );
            }
        }

        if ($email->id) {
            $this->handleSymfonyInlineImages($message);
        }

        return $message;
    }

    /**
     * Sends an email using Symfony Mailer.
     *
     * @param MimeEmail $message
     * @param TransportInterface|null $transport
     * @return DispatchResponse
     */
    protected function dispatchSymfonyEmail(MimeEmail $message, ?TransportInterface $transport = null): DispatchResponse
    {
        $transport ??= $this->createSymfonySmtpTransport();

        try {
            $sentMessage = $transport->send($message);

            if ($sentMessage === null) {
                return new DispatchResponse(false, [
                    'errors' => 'SMTP transport did not return a sent message.',
                ]);
            }

            return new DispatchResponse(true, [
                'message_id' => $sentMessage->getMessageId(),
            ]);
        } catch (TransportExceptionInterface $exception) {
            return new DispatchResponse(false, [
                'errors' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Sends the converted Email
     *
     * @param $message
     * @param $email
     * @return \SpiceCRM\modules\Mailboxes\Handlers\DispatchResponse
     * @throws Exception
     */
    protected function dispatch($message, $email): DispatchResponse
    {
        $logEntryHandler = new APILogEntryHandler();
        try {
            $logEntryHandler->generateSmtpLogEntry($message, $this->mailbox,  'smtp_send');

            if (!$this->transport_handler instanceof TransportInterface) {
                throw new Exception('SMTP transport is not initialized.');
            }

            $result = $this->dispatchSymfonyEmail($message, $this->transport_handler);

            if ($result->result === true) {
                $logEntryHandler->updateSmtpLogEntry($result);

                // TODO remove this code block when IMAP support is dropped.
                if (!empty($this->mailbox->imap_sent_dir)) {
                    imap_append(
                        $this->getImapStream(),
                        $this->mailbox->getSentFolder(),
                        $message->toString() . "\r\n"
                    );
                }
            } else {
                $error = $result->errors ?? 'SMTP transport failed to send the message.';

                $exception = new Exception($error);

                $logEntryHandler->updateSmtpLogEntry($exception);

                $this->log(Mailbox::LOG_DEBUG, $this->mailbox->name . ': ' . $error);
            }
        } catch (Exception $exception) {
            $result = new DispatchResponse(false, [
                'errors' => $exception->getMessage(),
            ]);
            $logEntryHandler->updateSmtpLogEntry($exception);
            $this->log(Mailbox::LOG_DEBUG, $this->mailbox->name . ': ' . $exception->getMessage());
        }

        $logEntryHandler->writeSmtpLogEntry();

        return $result;
    }

    /**
     * checkConfiguration
     *
     * Checks the existence of all necessary configuration settings.
     *
     * @param $settings
     * @return array
     */
    protected function checkConfiguration($settings): array
    {
        $response = parent::checkConfiguration($settings);


        // If there is no incoming communication and SMTP authentication is disabled the password is allowed to be empty
        foreach ($response['missing'] as $index => $missingSetting) {
            if ($missingSetting == 'imap_pop3_password' && $this->mailbox->inbound_comm == 0
                && (!isset($this->mailbox->smtp_auth) || $this->mailbox->smtp_auth == 0)) {
                unset($response['missing'][$index]);
            }
        }

        /**
         * If after removing the password from the missing fields array in the case above, the missing fields array
         * is empty, then the response result should be reset to true.
         */

        if (empty($response['missing']) && $response['result'] == false) {
            $response['result'] = true;
        }

        return $response;
    }

    /**
     * parseSubject
     *
     * Parses the subject of the email and converts the encoding if necessary.
     *
     * @param $imapSubject
     * @return string
     * @deprecated
     */
    private function parseSubject($imapSubject): string
    {
        $decodedSubject = imap_mime_header_decode($imapSubject);
        $subject = '';

        if ((substr(strtolower($decodedSubject[0]->charset), 0 ,3) == 'iso')
            || (strtolower($decodedSubject[0]->charset) == 'windows-1252')
            || (strtolower($decodedSubject[0]->charset) == 'windows-1250')) {
            $subject = mb_convert_encoding($decodedSubject[0]->text, 'UTF-8', 'ISO-8859-1');
        } else {
            $subject = $decodedSubject[0]->text;
        }

        return $subject;
    }

    /**
     * parseAddress
     *
     * Parses the email address and converts the encoding if necessary.
     *
     * @param $imapAddress
     * @return string
     * @deprecated
     */
    private function parseAddress($imapAddress): string
    {
        $decodedAddress = imap_mime_header_decode($imapAddress);
        $address = '';

        foreach ($decodedAddress as $addressPart) {
            if (strtolower($addressPart->charset) != 'utf-8'
                && strtolower($addressPart->charset) != 'default') {
                $address .= mb_convert_encoding($addressPart->text, 'UTF-8', 'ISO-8859-1');
            } else {
                $address .= $addressPart->text;
            }
        }

        return str_replace(',', '', $address);
    }

    /**
     * saveRelation
     *
     * Only saves the relation between the current email address and another bean.
     *
     * @param $beanId
     * @param $module
     */
    public function saveRelation($beanId, $module): void
    {
        $query = "INSERT INTO email_addr_bean_rel
                (id, email_address_id, bean_id, bean_module)
                VALUES ('" . SpiceUtils::createGuid() . "', '" . $this->id . "', '" . $beanId . "', '" . $module . "')";
        $this->db->query($query);
    }

    /**
     * gets username configured in mailbox settings
     * @return string|null
     */
    public function getUsername(): ?string
    {
        $username = $this->mailbox->imap_pop3_username;
        return $username;
    }
}
