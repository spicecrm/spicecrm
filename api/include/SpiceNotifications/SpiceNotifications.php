<?php

namespace SpiceCRM\includes\SpiceNotifications;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;
use SpiceCRM\includes\SpiceSocket\SpiceSocket;
use SpiceCRM\includes\SugarObjects\LanguageManager;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\Mailboxes\Mailbox;

class SpiceNotifications
{
    private $id;
    private $beanModule;
    private $beanId;
    private $userId;
    private $notificationDate;
    private $notificationType;
    private $notificationText;

    private $bean;
    private $assignedUser;
    private $socketEnabled = true;

    /**
     * the changes of a change notification, as collected in SpiceBean::auditDataChanges
     * @var array<array{field_name: string, data_type: string, before: mixed, after: mixed}>
     */
    private array $changedFields = [];

    /**
     * the module the notification email template is selected for when it is not the module of the bean, e.g. WorkflowTasks for a workflow notification
     * @var string|null
     */
    private ?string $templateModule = null;

    /**
     * further beans available in the notification email template by name, e.g. the workflow task of a workflow notification
     * @var array<string, SpiceBean>
     */
    private array $templateBeans = [];

    /**
     * true if the email is sent even when the recipient turned email notifications off
     * @var bool
     */
    private bool $isEmailForced = false;

    const TYPE_ASSIGNMENT = 'assign';
    const TYPE_CHANGE     = 'change';
    const TYPE_DELETE     = 'delete';
    const TYPE_GENERIC     = 'generic';
    const TYPE_RELATE     = 'relate';
    const TYPE_WORKFLOW   = 'workflow';

    /**
     * key of the workflow task id in the additional infos of a workflow notification
     */
    const WORKFLOW_TASK_ID_INFO = 'workflowTaskId';

    /**
     * email template type of a notification template that serves every notification type, the specific one is this type followed by the notification type
     */
    const TEMPLATE_TYPE = 'notification';

    /**
     * session key of the notification template ids, by template type, module and language
     */
    const TEMPLATES_SESSION_KEY = 'notification_templates_by_type';

    public function __construct(SpiceBean $bean, string $type = self::TYPE_ASSIGNMENT, ?string $userId = null, ?string $text = null)
    {
        $timedate = TimeDate::getInstance();

        $this->id = SpiceUtils::createGuid();
        $this->beanModule = $bean->_module; // todo change it to the actual module name
        $this->beanId = $bean->id;
        $this->userId = $userId ?? $bean->assigned_user_id;
        $this->notificationDate = $timedate->nowDb();
        $this->notificationType = $type;
        $this->notificationText = $text;
        $this->bean = $bean;
        if (SpiceModules::getInstance()->getModuleDetails($bean->_module)['socket_disabled'] == 1) {
            $this->socketEnabled = false;
        }
        $this->assignedUser = BeanFactory::getBean('Users', $this->userId);
    }

    /**
     * sets the changes a change notification reports, they are listed in the notification email
     *
     * @param array<array{field_name: string, data_type: string, before: mixed, after: mixed}> $changedFields
     * @return void
     */
    public function setChangedFields(array $changedFields): void
    {
        $this->changedFields = $changedFields;
    }

    /**
     * sends the email even when the recipient turned email notifications off
     *
     * @param bool $isEmailForced
     * @return void
     */
    public function setEmailForced(bool $isEmailForced): void
    {
        $this->isEmailForced = $isEmailForced;
    }

    /**
     * sets the text of the notification, shown in the notification list and in the email
     *
     * @param string $notificationText
     * @return void
     */
    public function setNotificationText(string $notificationText): void
    {
        $this->notificationText = $notificationText;
    }

    /**
     * makes a further bean available in the notification email under the given name and selects the email template for its module
     *
     * @param string $name
     * @param SpiceBean $bean
     * @return void
     */
    public function setTemplateBean(string $name, SpiceBean $bean): void
    {
        $this->templateBeans[$name] = $bean;
        $this->templateModule = $bean->_module;
    }

    /**
     * save the notification data to the database
     * @throws \Exception
     */
    public function saveNotification()
    {
        if (empty($this->beanId) || empty($this->beanModule)) {
            return;
        }

        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        $data = [
            'id' => $this->id,
            'bean_module' => $this->beanModule,
            'bean_id' => $this->beanId,
            'created_by' => $current_user->id,
            'user_id' => $this->userId,
            'notification_date' => $this->notificationDate,
            'notification_type' => $this->notificationType,
            'additional_infos' => $this->additional_infos,
            'notification_text' => $this->notificationText
            ];

        $db->insertQuery('spicenotifications', $data);

        if ($this->assignedUser && ($this->isEmailForced || $this->assignedUser->receive_notifications || $this->assignedUser->getPreference('sendEmailNotifications'))) {
            $this->sendEmailNotification();
        }

        $bean = BeanFactory::getBean($data['bean_module'], $data['bean_id']);
        if ($bean) {
            $data['bean_name'] = $bean->get_summary_text();
        }

        if (!empty($data['created_by'])) {
            $createdByUser = BeanFactory::getBean('Users', $data['created_by']);
            if ($createdByUser) {
                $data['created_by_name'] = $createdByUser->get_summary_text();
            }
        }

        if ($this->socketEnabled) {
            SpiceSocket::getInstance()->emit('notifications', 'new', $data['user_id'], $data);
        }
    }

    private function sendEmailNotification()
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $parsedTpl = $this->getParsedTpl();

        if ($parsedTpl === false) return;

        $sendToEmail = $this->getLinkedEmployee()?->email1 ?: $this->assignedUser->user_email;
        if (empty($sendToEmail)) {
            LoggerManager::getLogger()->warn("Notifications: No e-mail address set for user '{$this->assignedUser->user_name}', cancelling send.");
            return false;
        }

        try {
            $defaultMailbox = Mailbox::getDefaultMailbox();

            $email = BeanFactory::getBean('Emails');
            $email->mailbox_id = $defaultMailbox->id;
            $email->name = $parsedTpl['subject'];
            $email->body = $parsedTpl['body_html'];
            $email->addEmailAddress('to', $sendToEmail);
            // add the from address
            $email->addEmailAddress('from', $current_user->email1);
            $sendResults = $email->sendEmail();
            if (isset($sendResults['errors'])) {
                LoggerManager::getLogger()->fatal('Error sending notification email over Mailbox in SpiceBean on file ' . __FILE__ . ', line ' . __LINE__ . '.');
                LoggerManager::getLogger()->fatal($sendResults);
            }
            return true;
        } catch (Exception $e) {
            LoggerManager::getLogger()->fatal('Notifications: No Notification sent. Please check if default mailbox is set.');
            return false;
        }
    }

    private function getParsedTpl()
    {
        $destLang = $this->getRecipientLanguage();

        $templateModule = $this->templateModule ?? $this->beanModule;
        $tplId = $this->findTemplateId($destLang, $templateModule);

        if (empty($tplId)) {
            LoggerManager::getLogger()->fatal("Notifications: No suitable template available in DB (in the langue of the destination user or in english) for module '{$templateModule}', cancelling send.");
            return false;
        }

        $tpl = BeanFactory::getBean('EmailTemplates', $tplId);
        $tpl->setRecipientLanguage($destLang);

        $additionalValues = [
            'notificationType' => $this->notificationType,
            'assignedUserName' => $this->assignedUser->summary_text,
            'notificationDate' => $this->notificationDate,
            'notificationText' => $this->notificationText,
            'changes' => $this->getChangedFieldsForTemplate($destLang),
        ];

        $parsedTpl = $tpl->parse($this->bean, $additionalValues, $this->templateBeans);

        return $parsedTpl;
    }

    /**
     * returns the employee linked to the recipient user, or null when the user is not linked to one
     *
     * @return SpiceBean|null
     */
    private function getLinkedEmployee(): ?SpiceBean
    {
        if ($this->assignedUser->parent_type != 'Employees' || empty($this->assignedUser->parent_id)) return null;

        return BeanFactory::getBean('Employees', $this->assignedUser->parent_id) ?: null;
    }

    /**
     * returns the language of the recipient: the communication language of the employee linked to the user, else the language the user last used, else the system default
     *
     * @return string
     */
    public function getRecipientLanguage(): string
    {
        $employee = $this->getLinkedEmployee();
        if ($employee && !empty($employee->communication_language)) return $employee->communication_language;

        $userPreferences = BeanFactory::getBean('UserPreferences')->setUser($this->assignedUser);
        $userPreferences->reloadPreferences();

        return $userPreferences->getPreference('language') ?: SpiceLanguageManager::getSystemDefaultLanguage();
    }

    /**
     * returns the id of the notification template for the module, a template for the notification type taking precedence over one for every type
     * and a template for the module over one for every module (*); within those a template in the language is preferred, any other one is translated when parsed
     *
     * @param string $language
     * @param string $module
     * @return string|null
     */
    private function findTemplateId(string $language, string $module): ?string
    {
        $this->initNotificationTemplates();

        $templates = $_SESSION[self::TEMPLATES_SESSION_KEY];
        $typeSpecific = self::TEMPLATE_TYPE . $this->notificationType;

        foreach ([[$typeSpecific, $module], [self::TEMPLATE_TYPE, $module], [$typeSpecific, '*'], [self::TEMPLATE_TYPE, '*']] as [$templateType, $templateModule]) {
            $templatesByLanguage = $templates[$templateType][$templateModule] ?? [];
            if (!empty($templatesByLanguage)) return $templatesByLanguage[$language] ?? reset($templatesByLanguage);
        }

        return null;
    }

    /**
     * returns the changes of a change notification as objects with the translated field label and the displayed values before and after the change
     *
     * @param string $language
     * @return object[]
     */
    private function getChangedFieldsForTemplate(string $language): array
    {
        if (empty($this->changedFields)) return [];

        $appListStrings = SpiceUtils::returnAppListStringsLanguage($language);
        $changes = [];

        foreach ($this->changedFields as $change) {
            $fieldDef = $this->bean->field_defs[$change['field_name']] ?? ['name' => $change['field_name']];

            $changes[] = (object) [
                'name' => $change['field_name'],
                'label' => LanguageManager::getFieldLabel($fieldDef, $language),
                'before' => $this->getDisplayValue($fieldDef, $change['before'], $appListStrings, $language),
                'after' => $this->getDisplayValue($fieldDef, $change['after'], $appListStrings, $language),
            ];
        }

        return $changes;
    }

    /**
     * returns a changed value as it is displayed in the notification email: enum values translated, booleans as yes or no
     *
     * @param array $fieldDef
     * @param mixed $value
     * @param array|null $appListStrings
     * @param string $language
     * @return string
     */
    private function getDisplayValue(array $fieldDef, $value, ?array $appListStrings, string $language): string
    {
        if ($value === null || $value === '') return '';

        $options = !empty($fieldDef['options']) ? ($appListStrings[$fieldDef['options']] ?? []) : [];

        switch ($fieldDef['type'] ?? '') {
            case 'enum':
                return (string) ($options[$value] ?? $value);
            case 'multienum':
                return implode(', ', array_map(fn($item) => $options[$item] ?? $item, SpiceUtils::unencodeMultienum($value)));
            case 'bool':
                return LanguageManager::getLabelTranslation($value ? 'LBL_YES' : 'LBL_NO', $language)['default'] ?? (string) $value;
            default:
                return (string) $value;
        }
    }

    /**
     * loads the ids of all notification templates into the session, a custom template replacing the standard one for the same module and language
     *
     * @return void
     */
    private function initNotificationTemplates(): void
    {
        if (!empty($_SESSION[self::TEMPLATES_SESSION_KEY])) return;

        $db = DBManagerFactory::getInstance();
        $customType = self::TEMPLATE_TYPE . '_custom';
        $templateTypes = [self::TEMPLATE_TYPE, $customType];
        foreach ([self::TYPE_ASSIGNMENT, self::TYPE_CHANGE, self::TYPE_DELETE, self::TYPE_GENERIC, self::TYPE_RELATE, self::TYPE_WORKFLOW] as $notificationType) {
            $templateTypes[] = self::TEMPLATE_TYPE . $notificationType;
        }

        $_SESSION[self::TEMPLATES_SESSION_KEY] = [];
        $restpl = $db->query("SELECT id, type, for_bean, language FROM email_templates WHERE type IN ('" . implode("','", $templateTypes) . "') AND is_inactive = 0 AND deleted = 0 ORDER BY type ASC");
        while ($row = $db->fetchByAssoc($restpl)) {
            $templateType = $row['type'] == $customType ? self::TEMPLATE_TYPE : $row['type'];
            $_SESSION[self::TEMPLATES_SESSION_KEY][$templateType][$row['for_bean']][$row['language']] = $row['id'];
        }
    }
}
