<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\History\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\GenerativeAI\GenerativeAIAgent;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSActivityHandler;
use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * has an AI agent summarize the activity history of a record, as an alternative to the classic
 * summary view that merely lists the activities
 */
class HistoryAISummaryController
{
    /**
     * name of the AI prompt used to summarize a record's history, overridable via the config
     * history.ai_summary_prompt
     */
    const AI_SUMMARY_PROMPT_NAME = 'Summarize Activity History';

    /**
     * the maximum number of history entries handed to the AI, overridable via the config
     * history.ai_summary_max_items - a record with thousands of activities would otherwise exceed
     * the service provider's input limit
     */
    const AI_SUMMARY_MAX_ITEMS = 200;

    /**
     * the fields of an activity that carry content worth summarizing - the full bean array holds
     * every field of every activity module, which bloats the prompt with ids, flags and audit
     * columns the summary has no use for
     */
    const AI_SUMMARY_FIELDS = [
        'name',
        'description',
        'status',
        'direction',
        'date_start',
        'date_due',
        'date_entered',
        'assigned_user_name',
        'from_addr',
        'to_addrs'
    ];

    /**
     * the maximum length of a single text value passed to the AI - one long email body must not
     * crowd out the rest of the history
     */
    const AI_SUMMARY_MAX_TEXT_LENGTH = 4000;

    /**
     * reads the history of the parent record from the activity index and has an AI agent write a
     * summary of it in the current user's language
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception|ForbiddenException|NotFoundException
     */
    public function loadFTSHistoryAISummary(Request $req, Response $res, array $args): Response {
        $parent = $this->getParentBean($args['parentmodule'], $args['parentid']);

        $postBody = $req->getParsedBody() ?: [];

        $activities = SpiceFTSActivityHandler::loadActivities(
            'History',
            $args['parentid'],
            0,
            $this->getAISummaryLimit($postBody),
            $postBody['searchterm'] ?? '',
            $postBody['own'] ?? '',
            json_decode($postBody['objects'] ?? '[]', true) ?: []
        );

        return $res->withJson([
            'summary' => $this->generateHistorySummary($parent, $activities['items']),
            'itemcount' => count($activities['items']),
            'totalcount' => (int) $activities['totalcount']
        ]);
    }

    /**
     * returns the condensed activity history of the parent record for a summary agent, which writes the summary itself
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception|ForbiddenException|NotFoundException
     */
    public function loadFTSHistoryAISummaryActivities(Request $req, Response $res, array $args): Response {
        $this->getParentBean($args['parentmodule'], $args['parentid']);

        $activities = SpiceFTSActivityHandler::loadActivities('History', $args['parentid'], 0, $this->getAISummaryLimit($req->getQueryParams()));

        return $res->withJson([
            'activities' => $this->condenseActivities($activities['items']),
            'itemcount' => count($activities['items']),
            'totalcount' => (int) $activities['totalcount']
        ]);
    }

    /**
     * loads the parent record the history belongs to and makes sure the current user may see it -
     * the summary exposes the content of its activities, so it must not be generated for a record
     * the user has no access to
     *
     * @param string $module
     * @param string $id
     * @return SpiceBean
     * @throws ForbiddenException|NotFoundException
     */
    private function getParentBean(string $module, string $id): SpiceBean {
        if (!SpiceACL::getInstance()->checkAccess($module, 'view', true)) {
            throw (new ForbiddenException("Forbidden to view in module $module."))->setErrorCode('noModuleView');
        }

        $parent = BeanFactory::getBean($module, $id);

        if (!$parent || !$parent->id) {
            throw (new NotFoundException("No record found in module $module with id $id."))->setErrorCode('recordNotFound');
        }

        if (!$parent->ACLAccess('view')) {
            throw (new ForbiddenException('not allowed to view this record'))->setErrorCode('noModuleView');
        }

        return $parent;
    }

    /**
     * the number of history entries to read for the summary: the request may ask for fewer, but
     * never for more than the configured maximum
     *
     * @param array $postBody the body or the query parameters of the request
     * @return int
     */
    private function getAISummaryLimit(array $postBody): int {
        $maximum = (int) (SpiceConfig::getInstance()->get('history.ai_summary_max_items') ?: self::AI_SUMMARY_MAX_ITEMS);
        $requested = (int) ($postBody['limit'] ?? 0);

        return $requested > 0 ? min($requested, $maximum) : $maximum;
    }

    /**
     * submits the history to the AI agent and returns the summary text it wrote
     *
     * @param SpiceBean $parent
     * @param array $items
     * @return string
     * @throws Exception
     */
    private function generateHistorySummary(SpiceBean $parent, array $items): string {
        if (empty($items)) return '';

        $language = $this->getUserLanguage();

        $agent = new GenerativeAIAgent($this->getAISummaryPromptName(), $language, $parent);

        // names the record the history belongs to, so the summary can be written about it rather
        // than about a bare list of activities
        $agent->appendInput("PARENT RECORD: {$parent->_module} - " . $parent->get_summary_text());

        // the language the summary must be written in is stated explicitly rather than left to be
        // guessed from the activities, whose content may well be in another language than the
        // user's own
        $agent->appendInput("USER LANGUAGE: $language");

        // as a JSON file part rather than inline text, so the activity content - which is user
        // generated and may contain anything - is passed as data and not read as instructions
        $agent->appendInput((object) [
            'content' => base64_encode(json_encode($this->condenseActivities($items))),
            'mime' => 'application/json',
            'filename' => 'activities.json'
        ]);

        $raw = $agent->submit();

        $text = $raw->text ?? $raw->parts[0]->text ?? null;

        if (!$text) {
            throw new Exception('The AI service did not return a summary.');
        }

        return trim($text);
    }

    /**
     * reduces the activities to the modules, dates and content fields the summary is written from
     *
     * @param array $items
     * @return array
     */
    private function condenseActivities(array $items): array {
        $activities = [];

        foreach ($items as $item) {
            $data = $item['data'] ?? [];

            $activity = [
                'module' => $item['module'],
                'date' => $item['date_activity']
            ];

            foreach (self::AI_SUMMARY_FIELDS as $field) {
                if (!isset($data[$field]) || !is_scalar($data[$field])) continue;

                $value = $this->toPlainText((string) $data[$field]);

                if ($value === '') continue;

                $activity[$field] = $value;
            }

            // emails carry their body as html only when no plain text version was stored
            if (!isset($activity['description']) && is_scalar($data['description_html'] ?? null)) {
                $activity['description'] = $this->toPlainText((string) $data['description_html']);
            }

            $activities[] = $activity;
        }

        return $activities;
    }

    /**
     * turns a field value into the plain, length capped text the AI is given: html bodies are
     * stripped of their markup and whitespace is collapsed, both of which are pure noise in the
     * prompt and can make up the bulk of an email body
     *
     * @param string $value
     * @return string
     */
    private function toPlainText(string $value): string {
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = trim(preg_replace('/\s+/u', ' ', $value));

        if (mb_strlen($value) > self::AI_SUMMARY_MAX_TEXT_LENGTH) {
            $value = mb_substr($value, 0, self::AI_SUMMARY_MAX_TEXT_LENGTH) . '…';
        }

        return $value;
    }

    /**
     * the language the summary is to be written in: the current user's own, falling back to the
     * system default when they have none set
     *
     * @return string
     */
    private function getUserLanguage(): string {
        return AuthenticationController::getInstance()->getCurrentUser()->getPreference('language')
            ?: SpiceLanguageManager::getSystemDefaultLanguage();
    }

    /**
     * the name of the AI prompt to submit the history to
     *
     * @return string
     */
    private function getAISummaryPromptName(): string {
        return SpiceConfig::getInstance()->get('history.ai_summary_prompt') ?: self::AI_SUMMARY_PROMPT_NAME;
    }
}
