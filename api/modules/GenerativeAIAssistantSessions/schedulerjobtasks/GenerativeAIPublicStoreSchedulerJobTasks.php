<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\GenerativeAIAssistantSessions\schedulerjobtasks;

use SpiceCRM\modules\GenerativeAIAssistantSessions\GenerativeAIPublicAssistant;
use SpiceCRM\modules\GenerativeAIAssistantSessions\GenerativeAIPublicStore;

/**
 * scheduler job tasks of the public AI assistant: cleaning the store and deleting the old public sessions, each a job task of its own
 */
class GenerativeAIPublicStoreSchedulerJobTasks
{
    /**
     * deletes the expired visitor links, counters, blocks and used challenges of the public AI assistant, e.g. hourly, so the store is cleaned also without public traffic
     * @return bool
     */
    public function deleteExpiredEntries(): bool
    {
        GenerativeAIPublicStore::deleteExpired();

        return true;
    }

    /**
     * deletes the public sessions of anonymous visitors not changed for public_ai_assistant.session_retention_days (default 30), e.g. daily
     * @return bool
     * @throws \Exception when the public sessions can not be deleted
     */
    public function deleteExpiredSessions(): bool
    {
        GenerativeAIPublicAssistant::deleteExpiredSessions();

        return true;
    }
}
