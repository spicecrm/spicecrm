<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\GenerativeAIAssistantSessions;

use SpiceCRM\includes\GenerativeAI\agents\AILabels;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceAttachments\SpiceAttachments;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;

/**
 * a chat session of an AI assistant: the conversation of its agents, the pending plan and the uploaded files (attachments of this record)
 */
class GenerativeAIAssistantSession extends SpiceBean
{
    /**
     * the session waits for the next request
     */
    public const STATUS_IDLE = 'idle';

    /**
     * an agent asked the user a question and waits for the answer
     */
    public const STATUS_AWAITING_INPUT = 'awaiting_input';

    /**
     * the agents planned changes that wait for the approval of the user
     */
    public const STATUS_AWAITING_APPROVAL = 'awaiting_approval';

    /**
     * the last plan was executed or discarded
     */
    public const STATUS_DONE = 'done';

    /**
     * the last run of the agent was aborted
     */
    public const STATUS_FAILED = 'failed';

    /**
     * maximum number of sessions listed in the history
     */
    private const HISTORY_LIMIT = 50;

    /**
     * the fields the history needs of a session, the large run state fields are not loaded
     */
    private const HISTORY_FIELDS = ['id', 'name', 'pinned', 'date_modified', 'status', 'conversation'];

    /**
     * maximum length of a session title in the history
     */
    private const TITLE_LENGTH = 80;

    /**
     * loads the session, creating it as the active session of the current user in the language of the user for the given prompt if it does not exist yet, and saves a missing prompt, owner or context record
     * @param string $sessionId
     * @param string $promptId id of the entry agent prompt, set on a session that has none yet
     * @param string $contextModule module of the record the assistant is opened on, set on a session without context
     * @param string $contextId id of that record
     * @return self
     * @throws \Exception
     */
    public static function loadOrCreate(string $sessionId, string $promptId, string $contextModule = '', string $contextId = ''): self
    {
        /** @var self|false $session */
        $session = BeanFactory::getBean('GenerativeAIAssistantSessions', $sessionId);

        if ($session === false) {
            /** @var self $session */
            $session = BeanFactory::newBean('GenerativeAIAssistantSessions');
            $session->id = $sessionId;
            $session->new_with_id = true;
            $session->assigned_user_id = AuthenticationController::getInstance()->getCurrentUser()->id;
            $session->activesession = 1;
            $session->language = AILabels::getUserLanguage();
        }

        $isContextMissing = $contextId !== '' && empty($session->context_bean_id);

        if (empty($session->prompt_id) || empty($session->assigned_user_id) || $isContextMissing) {
            $session->prompt_id = $session->prompt_id ?: $promptId;
            $session->assigned_user_id = $session->assigned_user_id ?: AuthenticationController::getInstance()->getCurrentUser()->id;
            # the record the assistant was opened on first stays the context of the session
            if ($isContextMissing) {
                $session->context_bean_module = $contextModule;
                $session->context_bean_id = $contextId;
            }
            $session->save();
        }

        return $session;
    }

    /**
     * reads the files uploaded to this session
     * @return array
     */
    public function getAttachments(): array
    {
        return SpiceAttachments::getAttachmentsForBean($this->_module, $this->id, 100, false);
    }

    /**
     * lists the sessions of the current user for the given entry agent prompt that have a name or messages, pinned first, then latest first, titled by their name or their first user message
     * @param string $promptId
     * @return array<array{id: string, title: string, date_modified: string, status: string, pinned: bool}>
     * @throws \Exception
     */
    public static function listForCurrentUser(string $promptId): array
    {
        $db = DBManagerFactory::getInstance();
        $userId = AuthenticationController::getInstance()->getCurrentUser()->id;

        /** @var self $seed */
        $seed = BeanFactory::newBean('GenerativeAIAssistantSessions');
        $table = $seed->getTableName();
        $where = "$table.assigned_user_id = '{$db->quote($userId)}' AND $table.prompt_id = '{$db->quote($promptId)}'";

        $list = $seed->get_list("$table.pinned DESC, $table.date_modified DESC", $where, 0, self::HISTORY_LIMIT, self::HISTORY_LIMIT, 0, false, self::HISTORY_FIELDS)['list'] ?? [];

        $sessions = [];
        /** @var self $session */
        foreach ($list as $session) {
            $title = trim((string)$session->name) ?: self::getTitleFromConversation((string)$session->conversation);
            if ($title === '') continue;

            $sessions[] = [
                'id' => $session->id,
                'title' => $title,
                'date_modified' => $session->date_modified,
                'status' => (string)$session->status,
                'pinned' => !empty($session->pinned),
            ];
        }

        return $sessions;
    }

    /**
     * returns the shortened text of the first user message of a stored conversation, an empty string if there is none
     * @param string $conversation the conversation as JSON, double encoded by former versions
     * @return string
     */
    private static function getTitleFromConversation(string $conversation): string
    {
        $messages = $conversation;
        while (is_string($messages) && $messages !== '') {
            $messages = json_decode($messages, true);
        }

        foreach (is_array($messages) ? $messages : [] as $message) {
            $text = trim((string)($message['text'] ?? ''));
            if (($message['role'] ?? '') === 'user' && $text !== '') {
                return mb_strimwidth($text, 0, self::TITLE_LENGTH, '…');
            }
        }

        return '';
    }
}
