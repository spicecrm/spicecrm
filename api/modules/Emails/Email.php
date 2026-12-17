<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\Emails;

use DateTime;
use DateInterval;
use DOMDocument;
use DOMElement;
use DOMNodeList;
use DOMXPath;
use Exception;
use RuntimeException;
use SpiceCRM\extensions\modules\WorkflowTasks\WorkflowTask;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\DataStreams\StreamFactory;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\MessageInterceptedException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceAttachments\SpiceAttachments;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSHandler;
use SpiceCRM\includes\SpiceMailParse\SpiceMailParse;
use SpiceCRM\includes\SpiceMailParse\SpiceMailParseResult;
use SpiceCRM\includes\SpiceTemplateCompiler\Compiler;
use SpiceCRM\includes\SpiceCleanerHelper;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SecurityUtils;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\DBUtils;
use SpiceCRM\includes\utils\SpiceFileUtils;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\EmailAddresses\EmailAddress;
use SpiceCRM\modules\Emails\interfaces\ParseEmailObject;
use SpiceCRM\modules\EmailTemplates\EmailTemplate;
use SpiceCRM\modules\EmailTrackingActions\EmailTracking;
use SpiceCRM\modules\EmailTrackingLinks\EmailTrackingLink;
use SpiceCRM\modules\Mailboxes\Mailbox;
use stdClass;
use ZipArchive;

class Email extends SpiceBean
{
    public $attachment_image;

    public $recipient_addresses = [];
    public $processors = [];

    public $mailbox;
    /**
     * holds the attachments
     * @var array
     */
    public $attachments = [];

    /**
     * holds wether or not the attachments shall be sent as download link
     * @var bool
     */
    public $downloadlink_attachments = false;

    /**
     * Openness Statuses
     */
    const OPENNESS_OPEN = 'open';
    const OPENNESS_USER_CLOSED = 'user_closed';
    const OPENNESS_SYSTEM_CLOSED = 'system_closed';

    const STATUS_UNREAD = 'unread';
    const STATUS_READ = 'read';
    const STATUS_CREATED = 'created';

    const STATUS_DRAFT = 'draft';
    const STATUS_PLANNED = 'planned';
    const STATUS_SENT = 'sent';
    const STATUS_SEND_ERROR = 'send_error';

    const TYPE_INBOUND = 'inbound';
    const TYPE_OUTBOUND = 'out';
    /**
     * holds the tracking parent type during the runtime to be used for email tracking actions
     * @var string|null
     */
    private ?string $runtime_tracking_parent_type = null;
    /**
     * holds the tracking parent id during the runtime to be used for email tracking actions
     * @var string|null
     */
    private ?string $runtime_tracking_parent_id = null;
    /**
     * @var false|SpiceBean
     */
    public $emailAddress;
    /**
     * if true, send the email immediately or wait for the transaction commit if started
     * @var bool
     */
    public bool $to_be_sent = false;
    /**
     * if true, send the email immediately and ignore transaction
     * @var bool
     */
    public bool $to_be_sent_now = false;

    /**
     * sole constructor
     */
    function __construct()
    {
        parent::__construct();

        $this->emailAddress = BeanFactory::getBean('EmailAddresses');
    }

    /**
     * register the tracking parent data on runtime to be used for generating the email tracking actions link
     * @param string $parentType
     * @param string $parentId
     * @return void
     */
    public function registerTrackingParentData(string $parentType, string $parentId)
    {
        $this->runtime_tracking_parent_type = $parentType;
        $this->runtime_tracking_parent_id = $parentId;
    }

    /**
     * @return array {parentType: string, parentId: string}
     */
    public function getTrackingParentData(): array
    {
        return [
            $this->runtime_tracking_parent_type ?: 'Emails',
            $this->runtime_tracking_parent_id ?: $this->id
        ];
    }
    /**
     * sets the proper date either date_entered, date_start or date_
     */
    public function add_fts_fields()
    {

        if ($this->date_sent) {
            $retvalue = $this->date_sent;
        } else {

            $retvalue = $this->date_entered;
        }

        return ['date_activity' => $retvalue];
    }

    public function save($check_notify = false, $fts_index_bean = true, bool $ignoreInvalidEmailAddresses = true)
    {
        if (empty($this->name)) {
            $this->name = '<no-subject>';
        }

        if($this->status == self::STATUS_DRAFT){
            return $this->saveDraft($check_notify, $fts_index_bean,  $ignoreInvalidEmailAddresses);
        }
        return $this->saveEmail($check_notify, $fts_index_bean,  $ignoreInvalidEmailAddresses);
    }

    /**
     * Overrides save handler
     * @throws Exception
     */
    public function saveEmail($check_notify = false, $fts_index_bean = true, bool $ignoreInvalidEmailAddresses = true)
    {
        $timedate = TimeDate::getInstance();

        if ($this->isDuplicate) {
            LoggerManager::getLogger()->debug("EMAIL - tried to save a duplicate Email record");
        } else {

            if ( empty( $this->mailbox_id )) {
                if ( $this->to_be_sent || $this->to_be_sent_now ) {
                    $mailbox = Mailbox::getDefaultMailbox();
                    $this->mailbox_id = $mailbox->id;
                }
            } else {
                $mailbox = $this->getMailbox();
                if ( $mailbox ) // check on object (mainly for spicecrm installation process)
                    $mailbox->initTransportHandler();
            }

            $this->generateGUID();

            if (!empty($this->reference_id) && $this->new_with_id) {
                $this->cloneRelatedBeansFromReference();
            }

            if ($this->to_be_sent || $this->to_be_sent_now) {
                $this->type = self::TYPE_OUTBOUND;
                $this->status = self::STATUS_CREATED;
            }

            $this->setEmailAddresses();
            $this->description      = SpiceCleanerHelper::cleanHtml($this->description);
            $this->description_html = SpiceCleanerHelper::cleanHtml($this->description_html, true);
            $this->raw_source       = SpiceCleanerHelper::cleanHtml($this->raw_source, true);
            // disable cache! timedate->now() return null at this time
            $timedate->allow_cache = false;

            // handle legacy concatenation of date and time fields
            //Bug 39503 - SpiceBean is not setting date_sent when seconds missing
            # a planned email is dated by its schedule until it is sent, so the activity timeline lists it at that time
            if ($this->status == self::STATUS_PLANNED && !empty($this->date_scheduled)) {
                $this->date_sent = $this->date_scheduled;
            } elseif (empty($this->date_sent)) {
                $this->date_sent = $timedate->now();
            }

            // check assigned user
            if(empty($this->assigned_user_id)){
                $this->assigned_user_id = AuthenticationController::getInstance()->getCurrentUser()->id;
            }

            // save without indexing
            parent::save($check_notify, false);

            // handle the email addresses
            if (!is_array($this->recipient_addresses) || empty($this->recipient_addresses)) {
                $this->fillInEmailAddressesFromLegacyFields();

            }
            $this->handleFromAddress();
            $this->saveRecipientAddresses($ignoreInvalidEmailAddresses);

            // process the indexing after the addresseshave been saved so relationships are updated
            if ($fts_index_bean) {
                SpiceFTSHandler::getInstance()->indexBean($this);
            }
        }

        // send the email only if the send flag is set
        if ($this->to_be_sent || $this->to_be_sent_now) {
            if (EmailTransactionHandler::getInstance()->transactionStarted && !$this->to_be_sent_now) {
                EmailTransactionHandler::getInstance()->push($this->id);
            } else {
                try {
                    $this->loadAttachments();

//                START ZIP ARCHIVE
                    if (!!$this->zip_compress) {
                        $zipAttachment = $this->createZipFromAttachments();

                        //empty the attachments array and push the created zip attachment to it
                        $this->attachments = [];
                        $this->attachments[0] = $zipAttachment;
                    }
                    $result = $this->sendEmail();
                    $this->to_be_sent = false;
                    $this->to_be_sent_now = false;
                }
                catch ( MessageInterceptedException $e ) {
                    throw $e;
                }
                catch (Exception $e) {
                    $result = [
                        'result' => false,
                        'message' => 'Mail not sent: ' . $e->getMessage(),
                    ];
                }

                if ($result['result'] == true) {
                    $this->status = self::STATUS_SENT;

                } else {
                    $this->status = $result['errors'] ? self::STATUS_SEND_ERROR : self::STATUS_CREATED;
                    LoggerManager::getLogger()->error(__FUNCTION__, 'e-mail was not sent. Status '.$this->status. ' for id '.$this->id.' . '.$result['message']);
                }

                $this->new_with_id = false;
                parent::save($check_notify, $fts_index_bean);

                return $result;
            }
        }
        $this->setParentNotification();
    }

    public function saveDraft($check_notify = false, $fts_index_bean = true, bool $ignoreInvalidEmailAddresses = true)
    {
        $timedate = TimeDate::getInstance();
        $mailbox = null;
        if (!empty($this->mailbox_id)) {
            $mailbox = $this->getMailbox();
        }

        $this->generateGUID();

        if (!empty($this->reference_id) && $this->new_with_id) {
            $this->cloneRelatedBeansFromReference();
        }

        $this->setEmailAddresses();
        $this->description      = SpiceCleanerHelper::cleanHtml($this->description);
        $this->description_html = SpiceCleanerHelper::cleanHtml($this->description_html, true);
        // disable cache! timedate->now() return null at this time
        $timedate->allow_cache = false;

        // check assigned user
        if(empty($this->assigned_user_id)){
            $this->assigned_user_id = AuthenticationController::getInstance()->getCurrentUser()->id;
        }

        // save without indexing
        parent::save($check_notify, false);

        if (!is_array($this->recipient_addresses) || empty($this->recipient_addresses)) {
            $this->fillInEmailAddressesFromLegacyFields();

        }
        $this->handleFromAddress();
        $this->saveRecipientAddresses($ignoreInvalidEmailAddresses);

        // process the indexing after the addresseshave been saved so relationships are updated
        if ($fts_index_bean) {
            SpiceFTSHandler::getInstance()->indexBean($this);
        }

        $this->new_with_id = false;
        return parent::save($check_notify, $fts_index_bean);
    }

    /**
     * removes the zip a preflight request cached for the given guid
     *
     * @param string $guid
     * @return void
     */
    private function removeCachedZip(string $guid): void
    {
        $this->loadAttachments();
        if (empty($this->attachments)) return;
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $this->attachments[0]->filename . '_' . $guid . '.zip';
        $cachedFile = 'upload/' . md5($path);
        if (file_exists($cachedFile)) {
            @unlink($cachedFile);
        }
    }

    /**
     * Creates a ZIP archive containing all attachments
     * When a guid is given the archive gets a deterministic name and an archive already created for that guid
     * (e.g. by a preceding preflight request) is reused instead of being built again.
     * @param string|null $guid optional guid used in the file name of the archive
     * @return object The new ZIP attachment
     */
    private function createZipFromAttachments(?string $guid = null): object
    {
        $this->loadAttachments();

        // create a zip file in the temporary directory
        $tempDir = sys_get_temp_dir();
        $filename = $this->attachments[0]->filename . '_' . ($guid ?: SpiceUtils::createGuid()) . '.zip';
        $path = $tempDir . DIRECTORY_SEPARATOR . $filename;

        if (!empty($guid)) {
            $cachedFilemd5 = md5($path);
            if (file_exists("upload/$cachedFilemd5")) {
                $cachedZipAttachment = new stdClass();
                $cachedZipAttachment->filemd5 = $cachedFilemd5;
                $cachedZipAttachment->filename = $filename;
                return $cachedZipAttachment;
            }
        }

        //create ZIP folder and add attachments to it
        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE === TRUE)) {
            foreach ($this->attachments as $attachment) {
                SpiceAttachments::handleFileExtensionInDisplayName($attachment);

                if ($attachment->display_name && str_contains($attachment->display_name, "/")) {

                    $filePath = explode("/", $attachment->display_name);

                    if (count($filePath) > 1 && $zip->locateName(implode("/", array_slice($filePath, 0, -1))) === FALSE) {
                        $zip->addEmptyDir(implode("/", array_slice($filePath, 0, -1)));
                    }

                    $zip->addFile("upload/" . $attachment->filemd5, $attachment->display_name);
                } else {
                    $zip->addFile("upload/" . $attachment->filemd5, $attachment->display_name ?: $attachment->filename);
                }
            }
        }

        $zip->close();

        //hash the zip file as md5 (or the path in case of a guid, so it can be found again) and save it to upload folder
        $filemd5 = !empty($guid) ? md5($path) : md5_file($path);
        # move instead of file_get_contents/file_put_contents, the archive may be larger than the memory limit
        if (!@rename($path, "upload/$filemd5")) {
            copy($path, "upload/$filemd5");
        }

        //create a new attachment object
        $newZipAttachment = new stdClass();
        $newZipAttachment->filemd5 = $filemd5;
        $newZipAttachment->filename = $filename;

        //delete the zip folder from temporary location
        if (file_exists($path)) {
            unlink($path);
        }

        return $newZipAttachment;
    }

    /**
     * sets notification on @parentBean at the end of save when an Email comes
     *
     * @return void
     * @throws Exception
     */
    public function setParentNotification()
    {
        if (empty($this->parent_type) || empty($this->parent_id)) return;

        // load the parent bean and check that we haf a field 'has_notification'
        $parentBean = BeanFactory::getBean($this->parent_type, $this->parent_id);

        if (!$parentBean || !isset($parentBean->has_notification)) return;

        // check that the read status is changed or the status is unread and the bean is being deleted
        $isUnread = ($this->status === self::STATUS_UNREAD);
        $isDeleted = ($this->deleted == 1);

        // if then
        // email is unread and status of the bean has notifcation => false -> set to true and save parent
        if (!$isDeleted && $isUnread) {
            if (!$parentBean->has_notification) {
                $parentBean->has_notification = true;
                $parentBean->save();
            }
            return;
        }

        // email status changes from unread to read -> and the status on the bean is true
        // -> make a query if any other email not deletd and linked to the parnet is unread -> if no -> set the status to false and save parent

        if ($parentBean->has_notification) {
            $query = "SELECT count(e.id) FROM emails e WHERE e.parent_type = '{$this->parent_type}'  AND e.parent_id = '{$this->parent_id}' AND e.deleted = 0 AND e.status = '" . self::STATUS_UNREAD . "' AND e.id != '{$this->id}'";

            $count = $this->db->getOne($query);

            if ($count == 0) {
                $parentBean->has_notification = false;
                $parentBean->save();
            }
        }
    }

    private function setEmailAddresses(): void
    {
        $this->from_addr_name = $this->cleanEmails($this->from_addr_name);
        if (empty($this->from_addr) && !empty($mailbox)) {
            $this->from_addr = $mailbox->getEmailAddress();
        } elseif (empty($this->from_addr) && !empty($this->from_addr_name)) {
            $this->from_addr = $this->from_addr_name;
        }
        if (!empty($this->to_addrs)) {
            $this->to_addrs = $this->cleanEmails($this->to_addrs);
        }
        if (!empty($this->to_addrs_names) && empty($this->to_addrs)) {
            $this->to_addrs = $this->cleanEmails($this->to_addrs_names);
        }
        $this->to_addrs_names = $this->extractAddresses($this->to_addrs_names);
        $this->cc_addrs_names = $this->cleanEmails($this->cc_addrs_names);
        $this->bcc_addrs_names = $this->cleanEmails($this->bcc_addrs_names);
        $this->reply_to_addr = $this->cleanEmails($this->reply_to_addr);
    }

    private function generateGUID(): void
    {
        if (empty($this->id)) {
            $this->id = SpiceUtils::createGuid();
            $this->new_with_id = true;
        }
    }

    /**
     * clone the related beans from the reference email
     */
    private function cloneRelatedBeansFromReference()
    {
        global $resavingRelatedBeans;
        if ($resavingRelatedBeans) return;
        $referenceEmail = BeanFactory::getBean('Emails', $this->reference_id);
        $linked_fields = array_filter(
            $this->get_linked_fields(),
            function ($key) {
                return !in_array($key, ['assigned_user_link', 'created_by_link', 'modified_user_link', 'mailboxes', 'email_addresses']);
            },
            ARRAY_FILTER_USE_KEY
        );

        foreach ($linked_fields as $name => $properties) {

            if (!$referenceEmail->load_relationship($name)) continue;

            $referenceEmail->$name->load(['relationship_fields' => $referenceEmail->$name->relationship_fields]);

            $data = $referenceEmail->$name->rows;

            if (!is_array($data) || empty($data)) continue;

            foreach ($data as $row) {

                $additionalValues = [];

                foreach ($referenceEmail->$name->relationship_fields as $field => $def) {
                    $additionalValues[$field] = $row[$field];
                }

                if (!$this->load_relationship($name)) continue;

                # add to primary bean
                $this->$name->add($row['id'], $additionalValues);
            }
        }
    }

    /**
     * @param string $templateId
     * @param SpiceBean $bean
     * @param null $additionalValues
     * @param array $additionalBeans
     * @return void
     * @throws Exception
     */
    public function generateFromTemplate(string $templateId, SpiceBean $bean, $additionalValues = null, array $additionalBeans = [])
    {
        if (empty($this->id)) {
            $this->id = SpiceUtils::createGuid();
            $this->new_with_id = true;
        }

        /** @var EmailTemplate $template */
        $template = BeanFactory::getBean('EmailTemplates');
        $template->retrieve($templateId);
        $parsedTpl = $template->parse($bean, $additionalValues, $additionalBeans);
        $this->body = $parsedTpl['body_html'];
        $this->name = $parsedTpl['subject'];

        foreach ($parsedTpl['attachments'] as $file) {
            SpiceAttachments::saveAttachmentHashFiles('Emails', $this->id, $file);
        }
    }

    /**
     * load attachments from database for send
     */
    public function loadAttachments()
    {
        if (!empty($this->attachments) || empty($this->id)) {
            return;
        }
        $attachments = SpiceAttachments::getAttachmentsForBean('Emails', $this->id);
        $this->attachments = json_decode($attachments);
        $this->attachments_count = count($this->attachments);
    }

    /**
     * set the local property attachments for send
     * @param $attachments
     */
    public function setAttachments($attachments)
    {
        $this->attachments = json_decode(json_encode($attachments));
        $this->attachments_count = count($this->attachments);
    }


    /**
     * fill in email addresses from legacy fields
     */
    function fillInEmailAddressesFromLegacyFields(bool $ignoreInvalid = true)
    {
        if (!is_array($this->recipient_addresses)) {
            $this->recipient_addresses = [];
        }

        $fields = [
            'bcc' => 'bcc_addrs',
            'cc' => 'cc_addrs',
            'to' => 'to_addrs',
            'from' => 'from_addr',
        ];

        foreach ($fields as $type => $field) {

            # if no changes detected ignore the fill in
            if (empty($this->$field) || $this->$field == $this->fetched_row[$field]) continue;

            $addresses = [];

            if (is_array($this->$field)) {
                foreach ($this->$field as $address) $addresses[] = DBUtils::fromHtml($address);
            } else {
                $addressesString = str_replace([",", ";"], "::", DBUtils::fromHtml($this->$field));
                $addresses = explode("::", $addressesString);
            }

            if (empty($addresses)) continue;

            foreach ($addresses as $address) {
                $this->addEmailAddress($type, $address);
            }

        }
    }

    /**
     * handle saving email address from string if it does not exist
     * @param string $addressString
     * @param bool $ignoreInvalid
     * @return string the existing/new email address id
     */
    private function handleSaveEmailAddress(string $addressString, bool $ignoreInvalid = true): string
    {
        $addressString = $this->db->quote(DBUtils::fromHtml($addressString));
        $id = EmailAddress::getEmailAddressId($addressString);

        if (empty($id)) {
            $newAddress = BeanFactory::newBean('EmailAddresses');
            $newAddress->email_address = $addressString;
            $newAddress->email_address_caps = strtoupper($addressString);
            $id = $newAddress->save(false, true, $ignoreInvalid);
        }

        return $id;
    }

    /**
     * Sets the from address in case it is not set for an outgoing Email.
     */
    private
    function handleFromAddress()
    {
        if ($this->type != 'out') {
            return;
        }
        $fromAddress = $this->from_addr;

        if(empty($fromAddress)){
            foreach ($this->recipient_addresses as $recipientAddress) {
                if(is_object($recipientAddress)) {
                    if ($recipientAddress->address_type == 'from' && !empty($recipientAddress->email_address)) {
                        $fromAddress = $recipientAddress->email_address;
                        break;
                    }
                }
                elseif(is_array($recipientAddress)) {
                    if ($recipientAddress['address_type'] == 'from' && $recipientAddress['email_address'] != '') {
                        $fromAddress = $recipientAddress['email_address'];
                        break;
                    }
                }
            }
        }

        if (empty($fromAddress)) {
            $mailbox = $this->getMailbox();
            $this->addEmailAddress('from', $mailbox->getEmailAddress());
        }
    }

    /**
     * compares the recipients before the save and removes the ones that are not in the POST data
     * can happen when a draft is edited
     * @return void
     */
    public function removeRecipientAdresses()
    {
        $removedIds = [];
        $beforeSaveRecipients = $this->db->fetchAll(
            "SELECT id FROM emails_email_addr_rel WHERE email_id = '{$this->id}' AND deleted='0' AND address_type IN('to','cc','bcc')"
        );

       if($beforeSaveRecipients && $this->recipient_addresses) {
            foreach ($beforeSaveRecipients as $beforeSaveRecipient) {
                if (array_search($beforeSaveRecipient['id'], array_column($this->recipient_addresses, 'id')) === false) {
                    $removedIds[] = $beforeSaveRecipient['id'];
                }
            }

            if (count($removedIds) > 0) {
                $this->db->query(
                    "UPDATE emails_email_addr_rel SET
                            deleted = 1
                            WHERE id IN ('" . implode("','", $removedIds) . "')
                        "
                );
            }
        }
    }

    /**
     * saves the recipient addresses into emails_email_addr_rel and links their parents to the email, skipping entries with an unknown address type
     * @param bool $ignoreInvalid
     * @return void
     * @throws \Exception
     */
    function saveRecipientAddresses($ignoreInvalid = true)
    {
        if (!is_array($this->recipient_addresses) || empty($this->recipient_addresses)) {
            $this->addressesToArray();
        }

        $addresses = [
            'to_addrs' => [],
            'cc_addrs' => [],
            'bcc_addrs' => [],
        ];

        // handle removed recipients
        // if($this->status == self::STATUS_DRAFT){
            $this->removeRecipientAdresses();
        // }

        $emailId = $this->db->quoted($this->id);
        foreach ($this->recipient_addresses as $recipientIndex => $recipient_address) {
            if (!empty($recipient_address['address_type']) && !in_array($recipient_address['address_type'], ['to', 'cc', 'bcc', 'from'], true)) continue;

            $doUpdate = false; // for the emails_email_addr_rel record

            $record = $this->db->fetchByAssoc($this->db->query(
                "SELECT * FROM emails_email_addr_rel WHERE id = " . $this->db->quoted($recipient_address['id'])
            ));
            if ($record) {
                // check if record has been deleted
                if (array_key_exists('deleted', $recipient_address) && !empty($recipient_address['deleted'])) {
                    $this->db->query(
                        "UPDATE emails_email_addr_rel SET deleted = 1 WHERE id = " . $this->db->quoted($recipient_address['id'])
                    );
                } // check if record changed recipient group
                elseif($recipient_address['address_type'] && $record['address_type'] != $recipient_address['address_type']){
                    $this->db->query(
                        "UPDATE emails_email_addr_rel SET address_type = " . $this->db->quoted($recipient_address['address_type']) . " WHERE id = " . $this->db->quoted($recipient_address['id'])
                    );
                }
            } else {
                // handle that the email address is created if it does not exist
                if (empty($recipient_address['email_address_id'])) {
                    $emailAddress = BeanFactory::getBean('EmailAddresses');

                    if (strtoupper($recipient_address['email_address']) != "") {
                        if (!$emailAddress->retrieve_by_string_fields(
                            ['email_address_caps' => strtoupper($recipient_address['email_address'])]
                        )) {
                            $emailAddress->email_address = $recipient_address['email_address'];
                            $emailAddress->email_address_caps = strtoupper($recipient_address['email_address']);
                            $emailAddress->invalid_email = 0;
                            $emailAddress->opt_out = 0;
                            $emailAddress->save(false, true, $ignoreInvalid);
                        }
                        $recipient_address['email_address_id'] = $emailAddress->id;
                    }
                }

                // check if we have an id
                if (empty($recipient_address['id']) || !$record) {
                    $recordid = $this->db->fetchByAssoc($this->db->query("SELECT id FROM emails_email_addr_rel WHERE email_id = $emailId AND address_type = {$this->db->quoted($recipient_address['address_type'])} AND email_address_id = {$this->db->quoted($recipient_address['email_address_id'])} AND deleted = 0"));
                    if ($recordid['id']) {
                        $doUpdate = true;
                    }
                    $recipient_address['id'] = $recordid['id'] ?: SpiceUtils::createGuid();
                }

                // save the relationship record
                //check if relationship exists.... linkEmailToAddress() might have been called before this (happens during installation when loading demo data)
                if ($doUpdate) {
                    $this->db->query(
                        "UPDATE emails_email_addr_rel SET
                            email_id = $emailId,
                            address_type = {$this->db->quoted($recipient_address['address_type'])},
                            email_address_id = {$this->db->quoted($recipient_address['email_address_id'])},
                            parent_type = {$this->db->quoted($recipient_address['parent_type'])},
                            parent_id = {$this->db->quoted($recipient_address['parent_id'])},
                            deleted = 0
                            WHERE id = {$this->db->quoted($recipient_address['id'])}
                        "
                    );
                } else {
                    $this->db->query(
                        "INSERT INTO emails_email_addr_rel (
                            id,
                            email_id,
                            address_type,
                            email_address_id,
                            parent_type,
                            parent_id,
                            deleted
                        ) VALUES(
                            {$this->db->quoted($recipient_address['id'])},
                            $emailId,
                            {$this->db->quoted($recipient_address['address_type'])},
                            {$this->db->quoted($recipient_address['email_address_id'])},
                            {$this->db->quoted($recipient_address['parent_type'])},
                            {$this->db->quoted($recipient_address['parent_id'])},
                            0
                        )"
                    );
                }

                # keep the row on the recipient, so saving the same email again updates it instead of replacing it
                $this->recipient_addresses[$recipientIndex]['id'] = $recipient_address['id'];
                $this->recipient_addresses[$recipientIndex]['email_address_id'] = $recipient_address['email_address_id'];
            }

            // save the relationship to the parent
            if ($recipient_address['parent_type'] && $recipient_address['parent_id']) {
                $recExists = $this->db->fetchByAssoc($this->db->query("SELECT id FROM emails_beans WHERE email_id = $emailId AND bean_module = {$this->db->quoted($recipient_address['parent_type'])} AND bean_id = {$this->db->quoted($recipient_address['parent_id'])} AND deleted = 0"));
                if (!$recExists) {
                    $this->db->insertQuery('emails_beans', [
                        'id' => SpiceUtils::createGuid(),
                        'email_id' => $this->id,
                        'bean_module' => $recipient_address['parent_type'],
                        'bean_id' => $recipient_address['parent_id'],
                        'date_modified' => TimeDate::getInstance()->nowDb(),
                        'deleted' => 0
                    ], true);
                }
            }

            $addresses[$recipient_address['address_type'] . '_addrs'][] = trim($recipient_address['email_address']);
        }

        foreach ($addresses as $type => $items) {
            if ($items && $this->$type == '') {
                $this->$type = implode(', ', $items);
            }
        }
    }

    /**
     * @param $id
     * @param $type
     * @return String
     */
    function linkEmailToAddress($id, $type)
    {
        // TODO: make this update?
        $q1 = "SELECT * FROM emails_email_addr_rel WHERE email_id = '{$this->id}' AND email_address_id = '{$id}' AND address_type = '{$type}' AND deleted = 0";
        $r1 = $this->db->query($q1);
        $a1 = $this->db->fetchByAssoc($r1);

        if (!empty($a1) && !empty($a1['id'])) {
            return $a1['id'];
        } else {
            $guid = SpiceUtils::createGuid();
            $q2 = "INSERT INTO emails_email_addr_rel (id, email_id, address_type, email_address_id, deleted) VALUES('{$guid}', '{$this->id}', '{$type}', '{$id}', 0)";
            $r2 = $this->db->query($q2);
        }

        return $guid;
    }

    /**
     * deletes the email
     *
     * @param $id
     */
    public
    function mark_deleted($id)
    {
        if (!empty($this->mailbox_id)) {
            $mailbox = BeanFactory::getBean('Mailboxes', $this->mailbox_id);
            if($mailbox) $mailbox->deleteEmail($this);
        }
        $result = parent::mark_deleted($id);

        $this->setParentNotification();

        return $result;
    }


    function cleanEmails($emails)
    {
        if (empty($emails)) {
            return '';
        }

        $res = [];

        if (is_array($emails)) {
            foreach ($emails as $email) {
                if (!empty($email['email'])) {
                    $res[] = trim($email['email']);
                }
            }
        } else {
            $emails = str_replace([",", ";"], "::", DBUtils::fromHtml($emails));
            $addrs = explode("::", $emails);

            foreach ($addrs as $addr) {
                $parts = $this->emailAddress->splitEmailAddress($addr);
                if (empty($parts["email"])) {
                    continue;
                }
                if (!empty($parts["name"])) {
                    $res[] = "{$parts['name']} <{$parts['email']}>";
                } else {
                    $res[] .= trim($parts["email"]);
                }
            }
        }

        return join(", ", $res);
    }

///////////////////////////////////////////////////////////////////////////
////	RETRIEVERS
    function retrieve($id = -1, $encoded = true, $deleted = true, $relationships = true)
    {
        // cn: bug 11915, return SpiceBean's retrieve() call bean instead of $this
        $ret = parent::retrieve($id, $encoded, $deleted, $relationships);

        // if bean was not found --- return false
        if (!$ret) return false;

        //$ret->raw_source = SugarCleaner::cleanHtml($ret->raw_source);
        $ret->description = DBUtils::toHtml($ret->description);
        //$ret->description_html = SugarCleaner::cleanHtml($ret->description_html);

        // BEGIN CR1000307
        if (empty($this->body)) {
            if (!empty($ret->description)) {
                $this->body = $ret->description;
            }
            if (!empty($ret->description_html)) {
                $this->body = $ret->description_html;
            }
        }
        // END

        // if body does NOT contain html elements, add a default style so the UI can display it properly
        // assume charset is UTF-8
        if (empty($this->body) || !$this->containsHTMLElem($this->body)) {
            $this->body = '<html><head><meta charset="UTF-8"><style type="text/css">body {word-break: break-word; white-space: pre-wrap; font-size:12px; font-family:Titillium Web, sans-serif;}</style></head><body>' . $this->body . '</body></html>';
        }

        // check on the charset
        $this->correctCharsetTag();

        // get the email addresses
        $ret->retrieveEmailAddresses();

        $ret->date_start = '';
        $ret->time_start = '';
        $dateSent = explode(' ', $ret->date_sent);
        if (!empty($dateSent)) {
            $ret->date_start = $dateSent[0];
            if (isset($dateSent[1]))
                $ret->time_start = $dateSent[1];
        }
        // for Email 2.0
        foreach ($ret as $k => $v) {
            $this->$k = $v;
        }

        // force utf8 encode if body cannot be encoded
        if (!json_encode(['text' => $this->body])) {
            if (json_last_error() === JSON_ERROR_UTF8) {
                $this->body = mb_convert_encoding($this->body, 'UTF-8', 'Windows-1252');
            }
        }

        // get the number of attachments
        $this->attachments_count = SpiceAttachments::getAttachmentsCount('Emails', $this->id);

        // return the bean
        return $ret;
    }

    /**
     * checks wheter the E-mail body contains HTML Elements
     * @param string $body (body of the E-Mail)
     * @param array $htmlElements (collection of html elements)
     * @return bool
     */
    function containsHTMLElem(?string $emailBody): bool
    {
        // to of HTML elements check if the body contains one of the html elements.
        $htmlElements = ['</html>','</head>','</style>', '</div>'];

        foreach($htmlElements as $htmlElement) {
            if (stripos($emailBody, $htmlElement) !== false) return true;
        }

        return false;
    }

    /**
     * return the meta tag with the microsoft information
     * @param string $emailBody
     * @return mixed
     */
    public function containsMicrosoftWordGeneratorHTML(string $emailBody){
        $pattern = '/(<meta.*name=.*Generator.*content=.*Microsoft.*>)/i';
        preg_match($pattern, $emailBody, $matches);

        if(is_array($matches)) return $matches[0];
        return null;
    }

    /**
     * check if we find a head tag
     * @param string $emailBody
     * @return false|int
     */
    public function containsHeadTag(string $emailBody){
        $pattern = "/<\/head>/";
        return preg_match($pattern, $emailBody);
    }

    /**
     * check if there is any html meta tag for a charset
     * .msg e-mail might lack it or contain an iso charset
     * In case we find any, we check on utf-8 (for ckeditor)
     * If it is not uft-8 we set utf-8
     * @return int|false
     */
    public function findMetaCharset(?string &$emailBody): bool
    {
        if (empty($emailBody)) {
            return false;
        }

        $pattern = '#<\s*meta\b[^>]*charset\s*=\s*["\']?[^"\'>\s;]+[^>]*>#is';
        $found = preg_match($pattern, $emailBody);

        if ($found === 1) {
            $emailBody = preg_replace(
                $pattern,
                '<meta charset="UTF-8">',
                $emailBody,
                1
            );

            return true;
        }

        return false;
    }

    /**
     * try to correct missing charset tag
     * will be mostly because of microsoft emails renders with microsoft word
     * We check first if there is any charset tag
     * Then we inject the charset tag before the end </head> tag
     * @return void
     */
    public function correctCharsetTag(){
        if(!$this->findMetaCharset($this->body)){
            $foundHeadTag = $this->containsHeadTag($this->body);
            if($foundHeadTag){
                $searchHtmlTag = '</head>';
                $htmlTagReplace = '<meta charset="UTF-8"></head>';
                $this->body = str_replace($searchHtmlTag, $htmlTagReplace, $this->body);
            } else {
                $foundHTMLTag = SpiceUtils::containsHTMLElem($this->body, ['html']);
                if($foundHTMLTag){
                    $pattern = "#<\s*?html\b[^>]*>#is";
                    $htmlTagReplace = '<html><meta charset="UTF-8">';
                    if($foundText = preg_replace($pattern, $htmlTagReplace, $this->body)){
                        $this->body = $foundText;
                    }
                } else{
                    $startTag = '<html><meta charset="UTF-8">';
                    $endTag = '</html>';
                    $this->body = $startTag.$this->body.$endTag;
                }
            }
        }
    }

    public function mapToRestArray($beanDataArray)
    {

        $q = "SELECT eam.id, eam.email_address_id, ea.email_address, eam.address_type, eam.parent_type, eam.parent_id, eam.deleted
				FROM emails_email_addr_rel eam
				JOIN email_addresses ea ON ea.id = eam.email_address_id
				WHERE eam.email_id = '{$this->id}' AND eam.deleted=0";
        $r = $this->db->query($q);

        $bwcFrom = true; // a bwc indicator for a from value

        while ($a = $this->db->fetchByAssoc($r)) {
            // PHP >=7.1 triggers an error
            // [] operator not supported by string
            if ($beanDataArray['recipient_addresses'] == '') {
                unset($beanDataArray['recipient_addresses']);
            }

            $a['parent_name'] = $this->getAddressParentName($a['parent_type'], $a['parent_id']);
            $beanDataArray['recipient_addresses'][] = $a;

            if($a['address_type'] == 'from') $bwcFrom = false;
        }

        // BWC for imported emails before recipient_addresses functionality
        if(is_array($beanDataArray) && $bwcFrom && !empty($this->from_addr)){
            if(!is_array($beanDataArray['recipient_addresses'])){
                $beanDataArray['recipient_addresses'] = [];
            }
            $beanDataArray['recipient_addresses'][] = [
                'id' => SpiceUtils::createGuid(),
                'email_address_id' => $this->id,
                'email_address' => $this->from_addr,
                'address_type' => 'from',
                'parent_type' => $this->parent_type,
                'parent_id' => $this->parent_id,
                'deleted' => 0
            ];
        }

        return $beanDataArray;
    }

    /**
     * the name of the record an email address of this email is linked to, so the frontend can show it without loading the record
     * @param string|null $parentType
     * @param string|null $parentId
     * @return string|null null when the address is not linked or the record cannot be read
     */
    private function getAddressParentName(?string $parentType, ?string $parentId): ?string
    {
        if (empty($parentType) || empty($parentId)) return null;

        $parent = BeanFactory::getBean($parentType, $parentId, ['encode' => false, 'relationships' => false]);
        if (!$parent || empty($parent->id)) return null;

        return $parent->get_summary_text();
    }


    public
    function mapFromRestArray($beanDataArray)
    {

        $this->recipient_addresses = $beanDataArray['recipient_addresses'];
    }


    /**
     * Retrieves email addresses from GUIDs
     */
    function retrieveEmailAddresses()
    {
        $return = [];

        $q = "SELECT email_address, address_type
				FROM emails_email_addr_rel eam
				JOIN email_addresses ea ON ea.id = eam.email_address_id
				WHERE eam.email_id = '{$this->id}' AND eam.deleted=0";
        $r = $this->db->query($q);

        while ($a = $this->db->fetchByAssoc($r)) {
            if (!isset($return[$a['address_type']])) {
                $return[$a['address_type']] = [];
            }
            $return[$a['address_type']][] = $a['email_address'];
        }

        if (count($return) > 0) {
            if (isset($return['from'])) {
                $this->from_addr = implode(", ", $return['from']);
            }
            if (isset($return['to'])) {
                $this->to_addrs = implode(", ", $return['to']);
                foreach ($return['to'] as $mail) $this->to_addrs_arr[] = ['email' => $mail];
            }
            if (isset($return['cc'])) {
                $this->cc_addrs = implode(", ", $return['cc']);
                foreach ($return['cc'] as $mail) $this->cc_addrs_arr[] = ['email' => $mail];
            }
            if (isset($return['bcc'])) {
                $this->bcc_addrs = implode(", ", $return['bcc']);
                foreach ($return['bcc'] as $mail) $this->bcc_addrs_arr[] = ['email' => $mail];
            }
        }
    }

    /**
     * @param $trackingurl of the mailbox
     * generate a tracking pixel with encryptionkey hash and adds it to the email body
     */
    private function generateTrackingPixel()
    {
        return '<img style="visibility: hidden;" src="' . EmailTracking::getTrackingPixelSrc($this->_module . ':' . $this->id) . '" height="1" width="1">';
    }

    /**
     * @param $trackingurl of the mailbox
     * generate a tracking pixel DOM Element to be appended to the email
     */
    private function generateTrackingPixelDOMElement(DOMDocument $dom)
    {
        $img = $dom->createElement('img');
        $img->setAttribute('style', "visibility: hidden; height: 0px; width: 0px;");
        $img->setAttribute('src', EmailTracking::getTrackingPixelSrc($this->_module . ':' . $this->id));
        return $img;
    }

    /**
     * search for trackable links and replace them with encrypted crm web hook urls
     * @throws Exception
     */
    private function replaceEmailTrackingLinks($trackMailbox, $trackAll = false)
    {
        $handlingLink = SpiceConfig::getInstance()->get('emailtracking.tracking_clicks_url');

        // set the default handlink link
        if(!$handlingLink){
            $handlingLink = SpiceConfig::getInstance()->config['site_url'] . '/email/t/{refid}';
        }

        // removed to always parese the email
        // if (!$handlingLink) return;

        // boolean flag to see if we made any changes ... otherwise we leave the body untouched
        $tracked = false;


        // load the document with proper encoding
        $dom = new DOMDocument();
        $dom->loadHTML( '<?xml encoding="utf-8"?>'.$this->body);

        // if we track the mailbox add the tracking pixel
        /*
        if ($trackMailbox) {
            // $this->body .= $this->generateTrackingPixel();
            $img = $this->generateTrackingPixelDOMElement($dom);
            $body = $dom->getElementsByTagName('body')->item(0);
            $body->appendChild($img);
            $tracked = true;
        }
        */

        [$parentType, $parentId] = $this->getTrackingParentData();

        if(!$trackAll){
            $bodyDiv = $dom->getElementsByTagName('div')->item(0);
            if(!empty($bodyDiv)){
                if($bodyDiv->hasAttribute('data-trackinglinkall')){
                    $trackAll = $bodyDiv->getAttribute('data-trackinglinkall');
                }
            }
        }

        /** @var DOMElement $node */
        foreach ($dom->getElementsByTagName('a') as $node) {

            if ($trackAll || $node->hasAttribute('data-trackinglink')) {
                $trackingId = $node->getAttribute('data-trackinglink');

                if (empty($trackingId)) {
                    $trackingId = EmailTrackingLink::getTrackingLinkId(
                        $node->getAttribute('href'),
                        $node->getAttribute('text'),
                        $this->id,
                        'Emails'
                    );
                }

                $trackingLink = EmailTrackingLink::transformEmailTrackingLinks($parentType, $parentId, $trackingId, $handlingLink);
                $this->assignBeanToEmail($trackingId, 'EmailTrackingLinks');
                $node->setAttribute('href', $trackingLink);
                $tracked = true;
            }

            if ($node->hasAttribute('data-emailaction')) {
                $emailAction= $node->getAttribute('data-emailaction');
                switch($emailAction) {
                    case 'unsubscribe':
                        $node->setAttribute('href', EmailTracking::getUnsubscribeURL($this));
                        $tracked = true;
                        break;
                    case 'newsletterunsubscribe':
                        $node->setAttribute('href', EmailTracking::getNewsletterUnsubscribeURL($this));
                        $tracked = true;
                        break;
                    case 'doi':
                        $node->setAttribute('href', EmailTracking::getDoubleOptinUrl($this));
                        $tracked = true;
                        break;
                    case 'manage':
                        $node->setAttribute('href', EmailTracking::getManagePreferencesUrl($this));
                        $tracked = true;
                        break;
                    case 'preview':
                        $node->setAttribute('href', EmailTracking::getPreviewUrl($this));
                        $tracked = true;
                        break;
                    case 'suppression':
                        $node->setAttribute('href', EmailTracking::getSuppressionURL($this));
                        $tracked = true;
                        break;
                }
            }
        }

        // save full html or body only depending on what we got in
        if($tracked){
            $this->body = strpos($this->body, '<html>') >= 0 ? $dom->saveHTML($dom->getElementsByTagName('html')->item(0)) : str_replace(['<body>', '</body>'], '', $dom->saveHTML($dom->getElementsByTagName('body')->item(0))); // $dom->saveHTML('body');
        }


    }

    /**
     * searches for links with the data-marketingaction attribute, replaces it with the encoded and encrypted data
     * @param $mailboxTrackingUrl
     */
    private function findMarketingActions($mailboxTrackingUrl) {
        $dom = new DOMDocument();

        // encode dom object
        $dom->loadHTML('<?xml encoding="utf-8"?>'. $this->body);
        foreach ($dom->getElementsByTagName('a') as $node) {
            $marketingaction = $node->getAttribute('data-marketingaction');
            if (!empty($marketingaction)) {
                [$parentType, $parentId] = $this->getTrackingParentData();
                $data = "ParentType:$parentType:ParentId:$parentId:MarketingActions:$marketingaction";
                $link = SecurityUtils::encrypt($data);
                $href = $mailboxTrackingUrl. 'action/' . base64_encode($link);
                $node->setAttribute('href', $href);
            }
        }
        $this->body = $dom->saveHTML();
    }

    /**
     * Send the Email
     *
     * @return mixed
     * @throws Exception
     */
    public function sendEmail()
    {
        /*prep for tracking pixel .. ToDo: complete this
        $key = '2fs5uhnjcnpxcpg9';
        $method = 'blowfish';
        $data = $this->_module .':'.$this->id;
        $encrypted = openssl_encrypt($data, $method, $key);

        // $decrypted = openssl_decrypt($encrypted, $method, $key);

        $this->body .= '<img src="https://softwarecheck.us3.list-manage.com/track/open.php?'.base64_encode($encrypted) .'" height="1" width="1">';
        */

        if ($this->mailbox_id) {
            $mailbox = BeanFactory::getBean('Mailboxes', $this->mailbox_id);
        }

        if (!$mailbox) {
            try {
                $mailbox = Mailbox::getDefaultMailbox();
                $this->mailbox_id = $mailbox->id;
            } catch (Exception $exception) {
                throw $exception;
            }
        }



        $this->replaceEmailTrackingLinks($mailbox->track_mailbox, $this->track_all);

        /*
        if ($mailbox->track_mailbox) {
            $this->findMarketingActions($mailbox->tracking_url);
        }
        */

        $mailbox->initTransportHandler();
//        $mailbox->transport_handler->zip_attachments = true;
        $result = $mailbox->transport_handler->sendMail($this);

        if (!empty($result['message_id'])) {
            $this->message_id = $result['message_id'];
        }

        return $result;
    }


    function getSystemDefaultEmail()
    {
        $email = [];

        $r1 = $this->db->query('SELECT config.value FROM config WHERE name=\'fromaddress\'');
        $r2 = $this->db->query('SELECT config.value FROM config WHERE name=\'fromname\'');
        $a1 = $this->db->fetchByAssoc($r1);
        $a2 = $this->db->fetchByAssoc($r2);

        $email['email'] = $a1['value'];
        $email['name'] = $a2['value'];

        return $email;
    }


    public function extractAddresses($items)
    {
        if (is_array($items)) {
            $addresses = [];

            foreach ($items as $item) {
                $address = [];

                if (!empty($item['displayname'])) {
                    $address['name'] = substr($item['displayname'], 0, strpos($item['displayname'], '<'));
                }
                if (!empty($item['email'])) {
                    $address['email'] = trim($item['email']);
                }

                array_push($addresses, $address);
            }

            return json_encode($addresses);
        } else {
            return $this->cleanEmails($items);
        }
    }

    /**
     * getTestEmail
     *
     * Generates a test email with dummy data for use in transport handler connection testing
     *
     * @return Email
     */
    public static function getTestEmail(Mailbox $mailbox, $testEmailAddress)
    {
        $testEmail = BeanFactory::newBean('Emails');

        // todo add recipient_addresses
        // that would require saving the test email
        $testEmail->from_addr = $mailbox->imap_pop3_username ?? $mailbox->ews_username;
        if (isset($mailbox->imap_pop3_display_name)) {
            $testEmail->from_addr = $mailbox->imap_pop3_display_name . ' <' . $testEmail->from_addr . '>';
        }

        $testEmail->to_addrs = $testEmailAddress;
        $testEmail->name = "Connection Test Email from SpiceCRM";
        $testEmail->body = "<p>This is a machine generated Test Email</p>";

        return $testEmail;
    }

    /**
     * to
     *
     * Extracts and returns a list of to recipients.
     *
     * @return array
     */
    public function to()
    {
        if (!empty($this->recipient_addresses)) {
            $emailAddresses = [];

            if (is_array($this->recipient_addresses)) {
                foreach ($this->recipient_addresses as $address) {
                    if ($address['address_type'] == 'to') {
                        $emailAddresses[] = ['email' => $address['email_address']];
                    }
                }
            }
            return $emailAddresses;
        } else {
            $items = explode(', ', $this->to_addrs);
            return $this->extractEmailAddress($items);
        }
    }

    /**
     * from
     *
     * Extracts and returns a list of from recipients.
     * Although realistically there should only be one.
     *
     * @return array
     */
    public function from()
    {
        $emailAddresses = [];

        if (is_array($this->recipient_addresses) && sizeof($this->recipient_addresses) > 0) {
            $emailAddresses = [];
            foreach ($this->recipient_addresses as $address) {
                if ($address['address_type'] == 'from') {
                    $emailAddresses[] = ['email' => $address['email_address']];
                }
            }
        }

        if (sizeof($emailAddresses) == 0) {
            $emailAddresses = $this->extractEmailAddress([$this->from_addr]);
        }

        return $emailAddresses;
    }

    /**
     * cc
     *
     * Extracts and returns a list of cc recipients.
     *
     * @return array
     */
    public function cc()
    {
        if (!empty($this->recipient_addresses)) {
            $emailAddresses = [];

            if (is_array($this->recipient_addresses)) {
                foreach ($this->recipient_addresses as $address) {
                    if ($address['address_type'] == 'cc') {
                        $emailAddresses[] = ['email' => $address['email_address']];
                    }
                }
            }
            return $emailAddresses;
        } else {
            $items = explode(', ', $this->cc_addrs);
            return $this->extractEmailAddress($items);
        }
    }

    /**
     * bcc
     *
     * Extracts and returns a list of bcc recipients.
     * Only useful for outgoing emails.
     *
     * @return array
     */
    public
    function bcc()
    {
        if (!empty($this->recipient_addresses)) {
            $emailAddresses = [];

            if (is_array($this->recipient_addresses)) {
                foreach ($this->recipient_addresses as $address) {
                    if ($address['address_type'] == 'bcc') {
                        $emailAddresses[] = ['email' => $address['email_address']];
                    }
                }
            }
            return $emailAddresses;
        } else {
            $items = explode(', ', $this->bcc_addrs);
            return $this->extractEmailAddress($items);
        }
    }

    /**
     * extractEmailAddress
     *
     * Extracts the email address and name from email header data.
     * Addresses in the email header form can also be stored in from_addr, to_addrs, cc_addrs and bcc_addrs.
     *
     * @param $items
     * @return array
     */
    private function extractEmailAddress($items)
    {
        $email_array = [];

        foreach ($items as $item) {
            if (empty($item)) {
                return null;
            }

            $pos = strpos($item, ' <');
            if ($pos > 0) { // name and email
                $emailAddress['name'] = substr($item, 0, $pos);
                $emailAddress['email'] = trim(str_replace('<', '',
                    str_replace('>', '', substr($item, $pos + 1)))
                );
            } else { // just email
                $emailAddress['name'] = null;
                $emailAddress['email'] = trim($item);
            }

            array_push($email_array, $emailAddress);
        }

        return $email_array;
    }

    /**
     * addressesToArray
     *
     * Converts all the address fields (from, to, cc, bcc) into an array
     * The result is stored in $this->recipient_addresses
     *
     * @return void
     */
    public function addressesToArray()
    {
        if (empty($this->recipient_addresses)) {
            $this->recipient_addresses = [];
        }

        $address_fields = [
            'bcc' => 'bcc_addrs',
            'cc' => 'cc_addrs',
            'to' => 'to_addrs',
            'from' => 'from_addr',
        ];

        foreach ($address_fields as $type => $address_field) {
            if (empty($this->$address_field)) {
                continue;
            }

            $replace = [',', ';'];
            $items = $this->extractEmailAddress(explode(',', $this->$address_field));

            foreach ($items as $item) {
                $address = [
                    'address_type' => $type,
                    'email_address' => trim($item['email']),
                    'name' => $item['name'],
                ];

                array_push($this->recipient_addresses, $address);
            }
        }
    }

    function addEmailAddress($type, $address)
    {
        $existingIndex = array_search($address, array_column($this->recipient_addresses, 'email_address'));

        if (!$address || ($existingIndex !== false && $this->recipient_addresses[$existingIndex]['address_type'] == $type)) {
            return null;
        }

        // check that the email address is valid
        $emailAddress = trim($this->emailAddress->splitEmailAddress($address)['email']);
        if(!EmailAddress::isValidEmailAddress($emailAddress)) {
            return null;
        }

        $this->recipient_addresses[] = [
            'address_type' => $type,
            'email_address' => $emailAddress
        ];
    }

    /**
     * init Processors
     *
     * Initializes the mailbox processors
     */
    public function initProcessors()
    {
        $db = DBManagerFactory::getInstance();

        $query = "SELECT * FROM mailbox_processors WHERE mailbox_id='" . $this->mailbox_id . "' AND deleted=0 ORDER BY priority";
        $q = $db->query($query);

        while ($processor = $db->fetchByAssoc($q)) {
            array_push($this->processors, $processor);
        }
    }

    /**
     * processEmail
     *
     * Goes thru the list of email processors assigned to this email's mailbox and runs the processing.
     * @param string $phase 'before_save' | 'after_save'
     */
    public function processEmail(string $phase)
    {
        if (empty($this->processors)) {
            $this->initProcessors();
        }

        foreach ($this->processors as $processor) {
            if (class_exists($processor['processor_class']) && $processor['processor_phase'] == $phase) {
                if (method_exists($processor['processor_class'], $processor['processor_method'])) {
                    $mailbox_processor = new $processor['processor_class']($this);

                    if ($this->mailbox->log_level == Mailbox::LOG_DEBUG) {
                        LoggerManager::getLogger()->error('Processor ' . $processor['processor_class'] . '->'
                            . $processor['processor_method'] . ' started for email ' . $this->id);
                    }

                    $result = call_user_func_array(
                        [$mailbox_processor, $processor['processor_method']],
                        []
                    );

                    if ($result && $processor['stop_on_success']) {
                        break;
                    }
                } else {
                    // todo trigger an exception maybe?
                }
            } else {
                // todo check file existence
            }
        }
    }

    /**
     * assignBeanToEmail
     *
     * Assigns a Bean to Email
     *
     * @param $beanOrId
     * @param $bean_module
     * @return array|null
     */
    public function assignBeanToEmail($beanOrId, $bean_module): ?array
    {
        if (is_string($beanOrId)) {
            $bean = BeanFactory::getBean($bean_module, $beanOrId);
        } else {
            $bean = $beanOrId;
        }

        if (!$bean) {
            return null;
        }

        $bean->load_relationship('emails');

        $bean->emails->add($this);

        return ['id' => $bean->id, 'module' => $bean->_module];
    }


    /**
     * @deprecated
     * addStylesheet
     *
     * If the mailbox has a stylesheet set, it will be added to the email body
     *
     * @param $stylesheet_id
     */
    public function addStylesheet($stylesheet_id)
    {
        $db = DBManagerFactory::getInstance();

        $query = "SELECT * FROM sysuihtmlstylesheets WHERE id='" . $stylesheet_id . "'";
        $q = $db->query($query);

        while ($row = $db->fetchByAssoc($q)) {

            $this->body = Compiler::applyInlineStyles($this->body, $row['csscode']);

            $this->body = '<style>' . $row['csscode'] . '</style>' . $this->body;

            if (strpos($this->body, '</head>')) {
                return str_replace('</head>', "<style>{$row['csscode']}</style></head>", $this->body);
            } else {
                return "<style>{$row['csscode']}</style>" . $this->body;
            }
        }
    }

    /**
     * returns the stylesheet code
     * @param $stylesheet_id
     * @return mixed|string
     * @throws Exception
     */
    public function getStylesheet($stylesheet_id)
    {
        $db = DBManagerFactory::getInstance();

        $query = "SELECT * FROM sysuihtmlstylesheets WHERE id='" . $stylesheet_id . "'";
        $row = $db->fetchOne($query);
        if($row['csscode']){
            return $row['csscode'];
        }
        return '';
    }

    public static function findByMessageId($message_id)
    {
        $db = DBManagerFactory::getInstance();

        $query = "SELECT id, message_id FROM emails WHERE message_id = " . $db->quoted($message_id) . " AND deleted = 0";
        $q = $db->query($query);

        while ($row = $db->fetchRow($q)) {
            // re-check because of message ID case sensitivity! The SQL query will not consider the difference between a and A
            if ($row['message_id'] !== $message_id) {
                continue;
            }

            $email = BeanFactory::getBean('Emails', $row['id']);
        }

        if (!isset($email)) {
            throw new Exception('Cannot find Email');
        } else {
            return $email;
        }
    }

    public function getMailbox()
    {
        $mailbox = BeanFactory::getBean('Mailboxes', $this->mailbox_id);
        if ( $mailbox === false ) throw new \SpiceCRM\includes\ErrorHandlers\Exception('Error loading Mailbox (ID: '.$this->mailbox_id.').');
        return $mailbox;
    }

    public function setParent(SpiceBean $bean)
    {
        $this->parent_type = $bean->_module;
        $this->parent_id = $bean->id;
        return true;
    }

    /**
     * sends planned emails
     */
    public function sendPlannedEmails()
    {
        $now =  gmDate( 'Y-m-d H:i:s');

        // get the planned emails
        $plannedEmails = $this->db->limitQuery("SELECT id from emails WHERE status = 'planned' AND deleted = 0 AND date_scheduled <= '$now' ORDER by date_modified DESC", 0, 25);

        while ($plannedEmail = $this->db->fetchByAssoc($plannedEmails)) {

            $email = BeanFactory::getBean('Emails', $plannedEmail['id']);
            $mailbox = BeanFactory::getBean('Mailboxes', $email->mailbox_id);

            if($mailbox->transport == 'personalMSGraph' || $mailbox->transport == 'personalGmail'){
                $current_user = AuthenticationController::getInstance()->getCurrentUser();
                $current_user->retrieve($email->assigned_user_id);
            }
          $email->sendEmail();
        }
        return true;
    }

    /**
     * saveSentiment
     *
     * Sets and saves the sentiment and magnitude of the email
     * without going thru whatever it is that happens in the save function.
     *
     * @param $sentiment
     * @param $magnitude
     */
    public function saveSentiment($sentiment, $magnitude)
    {
        $this->sentiment = $sentiment;
        $this->magnitude = $magnitude;
        parent::save();
    }

    /**
     * retrieves all related emails to a given bean
     * should be static I know...
     * @param SpiceBean $bean
     * @return array of Emails or empty
     */
    public function retrieve_for_bean(SpiceBean $bean)
    {
        $emails = [];
        $sql = "SELECT email_id FROM emails_beans WHERE bean_id = '{$bean->id}' AND deleted = 0";
        $res = $this->db->query($sql);
        while ($row = $this->db->fetchByAssoc($res)) {
            $emails[] = $this->retrieve($row['email_id']);
        }
        return $emails;
    }

    /**
     * @param string $body
     * @return string
     */
    public function setBodyEncodingToUTF8(string $body): string
    {
        if (!mb_check_encoding($body, 'UTF-8')) {
            $body = mb_convert_encoding($body, 'UTF-8', 'ISO-8859-1');
        }
        return $body;
    }

    /**
     * convertMsgToEmail
     *
     * Converts a file in Outlook .msg format into an Email Bean.
     *
     * @param $fileId md5 of the file in the upload store
     * @param null $beanModule
     * @param null $beanId
     *
     * @throws Exception
     */
    public function convertMsgToEmail($fileId, $beanModule = null, $beanId = null): void
    {
        $this->applyParsedMail(SpiceMailParse::parseUploadedFile($fileId), $beanModule, $beanId);
    }

    /**
     * convertEMLToEmail
     *
     * Converts a file in .eml format into an Email Bean.
     *
     * @param $fileId md5 of the file in the upload store, used when no content is handed over
     * @param $filecontent the decoded file - when it is there the mail is parsed straight from it,
     *                     so it does not have to be in the upload store at all
     * @param null $beanModule
     * @param null $beanId
     *
     * @throws Exception
     */
    public function convertEMLToEmail($fileId, $filecontent, $beanModule = null, $beanId = null)
    {

        $mail = !empty($filecontent)
            ? SpiceMailParse::parseContent($filecontent, $this->file_name ?? null)
            : SpiceMailParse::parseUploadedFile($fileId, $this->file_name ?? null);

        $this->applyParsedMail($mail, $beanModule, $beanId);
    }

    /**
     * writes a parsed mail - .eml or .msg, parsed locally or by the mailparse service - onto this
     * bean: subject, body, date, the addresses and the attachments
     *
     * the attachments are stored right away, so the bean has to carry its id already - which is
     * what every caller does before handing the mail over
     *
     * @param SpiceMailParseResult $mail
     * @param null $beanModule module of the bean the mail is filed on, if any
     * @param null $beanId
     * @throws Exception
     */
    private function applyParsedMail(SpiceMailParseResult $mail, $beanModule = null, $beanId = null): void
    {
        $parentSeed  = $beanModule && $beanId ? BeanFactory::getBean($beanModule, $beanId) : null;
        $parentEmail = $parentSeed && $parentSeed->email1 ? strtolower($parentSeed->email1) : null;

        $this->name = $mail->subject;
        $this->body = $this->setBodyEncodingToUTF8($mail->getBody());

        if ($mail->messageId) $this->message_id = $mail->messageId;
        if ($mail->dateSent) $this->date_sent = $mail->dateSent;

        $fromAddress = $mail->getFromAddress();

        if ($fromAddress !== '') {
            $this->from_addr = $fromAddress;
            $this->recipient_addresses[] = ['email_address' => $fromAddress, 'address_type' => 'from'];

            # a mail sent by the bean it is filed on is one this crm received, one sent to it went
            # out from here - without a bean to compare against there is nothing to tell, so the
            # default below decides
            if ($parentEmail) {
                $this->type = strtolower($fromAddress) === $parentEmail ? self::TYPE_INBOUND : self::TYPE_OUTBOUND;
            }
        }

        foreach (['to', 'cc', 'bcc'] as $addressType) {
            foreach ($mail->$addressType as $address) {
                if (empty($address['email'])) continue;
                $this->recipient_addresses[] = ['email_address' => $address['email'], 'address_type' => $addressType];
            }
        }

        if (!$this->type) $this->type = self::TYPE_INBOUND;

        $this->status = self::STATUS_UNREAD;
        $this->openness = self::OPENNESS_OPEN;
        $this->to_be_sent = false;
        $this->to_be_sent_now = false;

        foreach ($mail->attachments as $attachment) {
            if ($attachment->content === null) {
                LoggerManager::getLogger()->fatal('emailattachment', 'Could not read the attachment '
                    . $attachment->name . ' of email ' . $this->id . ': ' . $attachment->error);
                continue;
            }

            $fileArray = $attachment->toAttachmentArray();

            # a mail is free to announce nothing but "some binary" for a file it carries - the name
            # then says more about it than the mail itself does
            if ($fileArray['filemimetype'] === 'application/octet-stream' && $attachment->name) {
                $fileArray['filemimetype'] = SpiceFileUtils::getMimeSoap($attachment->name);
            }

            SpiceAttachments::saveAttachmentHashFiles('Emails', $this->id, $fileArray);
        }

        // set the parent
        $this->parent_id = $beanId;
        $this->parent_type = $beanModule;
    }

    /**
     * parse msg file
     *
     * @param $path
     * @return ParseEmailObject
     * @throws Exception
     * @deprecated use SpiceMailParse::parseFile(), which tells .eml and .msg apart on its own and
     *             hands back the addresses, both bodies and the attachments rather than this
     *             reduced object
     */
    public static function parseMsgFile($path): ParseEmailObject
    {
        return SpiceMailParse::parseFile($path, null, false)->toParseEmailObject();
    }

    /**
     * Parses EML and returns a structured object.
     *
     * @param string $path
     * @return ParseEmailObject
     * @throws Exception
     * @deprecated use SpiceMailParse::parseFile(), see parseMsgFile()
     */
    public static function parseEmlContent(string $path): ParseEmailObject
    {
        return SpiceMailParse::parseFile($path, null, false)->toParseEmailObject();
    }

    /**
     * Searches for inline base64 images in the email body.
     */
    public function findInlineImages(): DOMNodeList
    {
        $doc = new DOMDocument();
        // load html and use utf-8 encoding
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $this->body);
        $selector = new DOMXPath($doc);

        // query all inline images. some images include charset utf-8 in the src
        return $selector->query("//img[contains(@src, 'data:image/') or contains(@src, 'data:IMAGE/')]");
    }

    public function addDocumentAttachment($doc): void
    {
        SpiceAttachments::saveDocumentAttachment('Emails', $this->id, $doc);
    }

    /**
     * Handle fired event by workflow.
     *
     * @param string $event
     * @return void
     * @throws Exception
     */
    public function handleEvent(string $event): void
    {
        $db = DBManagerFactory::getInstance();
        $taskId = $db->getOne("SELECT id FROM workflowtasks WHERE email_id ='{$this->id}' AND workflowtask_status = 20 AND deleted != 1");

        if (empty($taskId)) return;

        /* @var WorkflowTask $workflowTask */
        $workflowTask = BeanFactory::getBean('WorkflowTasks', $taskId);
        if ($workflowTask->workflow->workflow_status < 30) {
            $workflowTask->callHandlerMethod('handleEvent', [$event]);
        }
    }

    /**
     * get field html content
     * @param string $fieldName
     * @return string
     */
    public function getFieldHtmlContent(string $fieldName): ?string
    {
        switch ($fieldName) {
            case 'body':
                return $this->getBodyFieldAsHtml();
            default:
                return $this->$fieldName;
        }
    }

    /**
     * get the body field content with the images as base64
     * @return string
     */
    private function getBodyFieldAsHtml(): ?string
    {
        $content = $this->body;

        // check for embedded files, if they are attached embed them as base64 ref
        $matches = [];
        if (preg_match_all('/src\s*=\s*"(.+?)"/i', html_entity_decode($content), $matches)) {
            $attachments = SpiceAttachments::getAttachmentsForBean('Emails', $this->id, 100, false);
            foreach ($attachments as $attachment) {
                foreach ($matches[1] as $match) {
                    if (($attachment['external_id'] && strpos($match, $attachment['external_id']) !== false) || strpos($match, $attachment['filename']) !== false) {
                        // catch exception so that error on getting attchments would not break fts indexing of the record
                        try {
                            $attachmentDetails = SpiceAttachments::getAttachment($attachment['id'], false);
                            $content = str_replace($match, "data:{$attachmentDetails['file_mime_type']};charset=utf-8;base64,{$attachmentDetails['file']}", $content);
                        } catch (Exception $e) {
                            // do nothing
                        }
                    }
                }
            }
        }

        return $content;
    }

    /**
     * @throws Exception
     * @return boolean|string
     */
    public function validateEmailForDownload( $doIncrement = false ): bool|string
    {
        // is download enabled?
        $downloadAttachmentsEnabled = (int) $this->getFieldValue('downloadlink_attachments');
        if ( !$downloadAttachmentsEnabled ) return 'notAccessible';

        // is the download within allowed time frame?
        $downloadDaysMax = 3; // default
        if(SpiceConfig::getInstance()->get('spiceattachments.downloadlink_days_max')){
            $downloadDaysMax = SpiceConfig::getInstance()->get('spiceattachments.downloadlink_days_max');
        }
        $datenow = TimeDate::getInstance()->nowDbDate();
        $datesent = new DateTime($this->date_sent);
        $datemax = new DateTime($this->date_sent);
        $datemax->add(new DateInterval('P'.$downloadDaysMax.'D'));
        if($datenow > $datemax->format(TimeDate::DB_DATE_FORMAT) || $datenow < $datesent->format(TimeDate::DB_DATE_FORMAT)){
            return 'timeExceeded';
        }

        // is the number of number of downloads within range?
        $downloadCounterMax = 3;
        if(SpiceConfig::getInstance()->get('spiceattachments.downloadlink_counter_max')){
            $downloadCounterMax = SpiceConfig::getInstance()->get('spiceattachments.downloadlink_counter_max');
        }
        $downloadCounter = $this->getFieldValue('download_counter');

        if ( $downloadCounterMax !== null and $downloadCounter >= $downloadCounterMax) return 'limitExceeded';

        if ( $downloadCounterMax !== null and $doIncrement ) {
            # increment in one atomic query: with load + save two parallel downloads would both write the same
            # value (lost update) and could together exceed the limit
            $db = DBManagerFactory::getInstance();
            $currentUserId = $db->quote(AuthenticationController::getInstance()->getCurrentUser()->id ?? '');
            $db->query("UPDATE {$this->_tablename} SET download_counter = COALESCE(download_counter, 0) + 1, date_modified = '" . TimeDate::getInstance()->nowDb() . "', modified_user_id = '$currentUserId' WHERE id = '{$db->quote($this->id)}' AND COALESCE(download_counter, 0) < " . (int) $downloadCounterMax);
            if ( $db->getAffectedRowCount(null) < 1 ) return 'limitExceeded';
            $this->download_counter = (int) $this->download_counter + 1;
        }

        return true;
    }

    /**
     * Returns info about the ZIP archive with all attachments of the email.
     * In preflight mode only the file info (size, type, name) is returned, the download counter is not incremented
     * and the archive is kept for the following regular request.
     * Otherwise the info contains an open file pointer to the archive, the download counter is incremented
     * and the archive is deleted at the end of the request.
     *
     * @param bool $preflight
     * @param string|null $guid guid used in the file name of the archive, needed to reuse the archive of the preflight request
     * @return array{pointer?: resource, size: int, type: string, name: string}
     * @throws ForbiddenException in case the download is not allowed (error codes: notAccessible, timeExceeded, limitExceeded)
     * @throws NotFoundException
     * @throws Exception
     */
    public function returnDownloadFromDownloadLink(bool $preflight = false, ?string $guid = null): array
    {
        $validation = $this->validateEmailForDownload(!$preflight);
        if ($validation !== true) {
            # a zip cached by the preceding preflight is not needed anymore
            if (!$preflight && !empty($guid)) {
                $this->removeCachedZip($guid);
            }
            throw (new ForbiddenException($validation))->setErrorCode($validation);
        }

        $newZipAttachment = $this->createZipFromAttachments($guid);

        if (!$newZipAttachment || empty($newZipAttachment->filemd5)) {
            throw new RuntimeException('Failed to create ZIP file from attachments.');
        }

        $zipFilePath = "upload/" . $newZipAttachment->filemd5;

        if (!file_exists($zipFilePath)) {
            throw new NotFoundException('ZIP file not found.');
        }

        $fileInfo = [
            'size' => filesize($zipFilePath),
            'type' => 'application/zip',
            'name' => $newZipAttachment->filename,
        ];

        if ($preflight) {
            return $fileInfo;
        }

        $pointer = fopen($zipFilePath, 'rb');
        if ($pointer === false) {
            throw new RuntimeException('ZIP file could not be opened.');
        }

        // the file is streamed to the client after this method has returned, so it can only be removed at the end of the request
        // (closing the pointer first, an open file cannot be deleted on windows; absolute path, the working directory may differ on shutdown)
        $absoluteZipFilePath = realpath($zipFilePath);
        register_shutdown_function(static function () use ($pointer, $absoluteZipFilePath): void {
            if (is_resource($pointer)) {
                fclose($pointer);
            }
            if ($absoluteZipFilePath && file_exists($absoluteZipFilePath)) {
                unlink($absoluteZipFilePath);
            }
        });

        $fileInfo['pointer'] = $pointer;
        return $fileInfo;
    }

    /**
     * initialize this email for generating from msg or eml file
     * upload the file
     * @param array{filename: string, filemimetype: string, file: string, md5: string} $file
     * @return string
     */
    public function initializeForMimeFile(array $file): string
    {
        $this->id = SpiceUtils::createGuid();
        $this->new_with_id = true;
        $this->file_name = $file['filename'];
        $this->file_mime_type = $file['filemimetype'];

        // create a guid for the email and save the message as file with the bean id
        $decodedFile = base64_decode($file['file']);

        # upload the file if is not yet uploaded
        if (!$file['md5']) {
            $this->file_md5 = md5($decodedFile);
            file_put_contents(StreamFactory::getPathPrefix('upload') . $this->file_md5, $decodedFile);
        }

        return $decodedFile;
    }
}
