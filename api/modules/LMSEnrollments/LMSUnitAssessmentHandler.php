<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments;

use SpiceCRM\includes\GenerativeAI\GenerativeAIAgent;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;
use SpiceCRM\includes\DataStreams\StreamFactory;
use SpiceCRM\includes\TimeDate;

/**
 * the AI assessment of a unit: the agent of the unit writes multiple choice questions on the content of the source units it names; every attempt is a skill assessment that logs questions, answers and grading, and completes the unit progress when passed
 */
class LMSUnitAssessmentHandler
{
    /**
     * the agent of a unit that names none
     */
    private const DEFAULT_AGENT = 'LMS Training Assessment';

    /**
     * the units whose content an assessment can ask about
     */
    private const SOURCE_DELIVERIES = ['online_lti', 'classroom', 'self_study'];
    /**
     * starts a new attempt at the AI assessment of the unit of a progress: the agent of the unit writes new questions on the content of its source units, in the language the unit sets (the user's, the training's or the company's); the attempt logs the questions with their right answers, the content and the agent, the participant gets only questions and options
     * @param string $progressId
     * @param string|null $language the language the user works in, e.g. de_DE; the language preference of the user when empty or not a system language
     * @return array{skillAssessmentId: string, questions: array<array{question: string, options: string[]}>, passMark: int}
     * @throws NotFoundException when the unit progress, its enrollment or its unit does not exist
     * @throws ForbiddenException when the current user is not the user of the participant
     * @throws BadRequestException when the unit is locked or completed
     * @throws ServiceUnavailableException when a source unit has a Moodle course and Moodle is not configured or does not answer
     * @throws Exception when Moodle refuses the call, the source units have no content, the agent answers no valid questions or the attempt or the unit progress cannot be saved
     */
    public static function startAssessment(string $progressId, ?string $language = null): array
    {
        $progress = LMSEnrollmentAccess::getOwnProgress($progressId);
        if (in_array($progress->status, ['locked', 'completed'], true)) {
            throw new BadRequestException('the unit is ' . $progress->status);
        }

        $unit = LMSEnrollmentAccess::getUnit($progress->lmscourseunit_id);
        $questionCount = (int)$unit->assessmentquestions ?: 5;
        $snapshot = [];
        $agentName = (string)($unit->assessmentagent ?: self::DEFAULT_AGENT);
        $questions = self::writeQuestions($agentName, self::getSourceContent($unit, $snapshot), $questionCount, self::getQuestionLanguage($unit, $language));
        $passMark = self::getPassMark($unit, $questionCount);

        $attempt = LMSSkillAssessmentHandler::createAttempt($progress, $unit, 'agent');
        $attempt->questions = json_encode($questions);
        $attempt->contentsnapshot = json_encode($snapshot);
        $attempt->model = $agentName;
        $attempt->passmark = $passMark;
        $attempt->save();
        if ($progress->status === 'open') $progress->status = 'in_progress';
        if (empty($progress->date_started)) $progress->date_started = TimeDate::getInstance()->nowDb();
        $progress->save();

        return [
            'skillAssessmentId' => $attempt->id,
            'questions'         => array_map(fn(array $question): array => ['question' => $question['question'], 'options' => $question['options']], $questions),
            'passMark'          => $passMark,
        ];
    }

    /**
     * scores the answers to the open attempt of a unit progress and logs them on the attempt with the right options; the attempt is passed or failed, a pass completes the unit
     * @param string $progressId
     * @param int[] $answers the index of the chosen option per question, in the order of the questions
     * @return array{correct: int, total: int, passMark: int, passed: bool, rightOptions: int[]}
     * @throws NotFoundException when the unit progress, its enrollment or its unit does not exist
     * @throws ForbiddenException when the current user is not the user of the participant
     * @throws BadRequestException when no attempt is open or the answers do not match its questions
     * @throws Exception when the attempt or the unit progress cannot be saved
     */
    public static function submitAnswers(string $progressId, array $answers): array
    {
        $progress = LMSEnrollmentAccess::getOwnProgress($progressId);
        $attempt = current(array_filter(LMSSkillAssessmentHandler::getOpenAttempts($progress->id), fn(SpiceBean $candidate): bool => $candidate->mode === 'agent'));
        $questions = $attempt ? json_decode((string)$attempt->questions, true) ?: [] : [];
        if (empty($questions)) {
            throw new BadRequestException('there is no open assessment, start it again');
        }
        if (count($answers) !== count($questions)) {
            throw new BadRequestException('every question needs one answer');
        }

        $unit = LMSEnrollmentAccess::getUnit($progress->lmscourseunit_id);
        $rightOptions = array_column($questions, 'correct');
        $correct = count(array_filter(array_keys($questions), fn(int $index): bool => (int)$answers[$index] === (int)$rightOptions[$index]));
        $passMark = (int)$attempt->passmark ?: self::getPassMark($unit, count($questions));
        $isPassed = $correct >= $passMark;

        $attempt->grading = json_encode([
            'date'      => TimeDate::getInstance()->nowDb(),
            'correct'   => $correct,
            'total'     => count($questions),
            'passMark'  => $passMark,
            'passed'    => $isPassed,
            'questions' => array_map(fn(array $question, int $index): array => [
                'question' => $question['question'],
                'options'  => $question['options'],
                'chosen'   => (int)$answers[$index],
                'right'    => (int)$question['correct'],
            ], $questions, array_keys($questions)),
        ]);
        LMSSkillAssessmentHandler::evaluate($attempt, $isPassed);

        return ['correct' => $correct, 'total' => count($questions), 'passMark' => $passMark, 'passed' => $isPassed, 'rightOptions' => array_map('intval', $rightOptions)];
    }

    /**
     * the agents that can write the questions of an assessment: the prompts whose answer is a list of questions, by name
     * @return array<array{name: string, description: string}>
     */
    public static function getAgents(): array
    {
        $db = DBManagerFactory::getInstance();
        $agents = [];
        foreach (['sysaiprompts', 'syscustomaiprompts'] as $table) {
            $result = $db->query("SELECT name, description, prompt_params FROM $table WHERE type = 'prompt'");
            while ($row = $db->fetchByAssoc($result)) {
                $schema = json_decode((string)$row['prompt_params'], true)['responseJsonSchema'] ?? [];
                if (!in_array('questions', $schema['required'] ?? [], true)) continue;
                $agents[$row['name']] = ['name' => $row['name'], 'description' => (string)$row['description']];
            }
        }
        ksort($agents);

        return array_values($agents);
    }

    /**
     * the content of the source units of an assessment unit, in their order in the course: name and description of each, the text of the Moodle course of an online unit and the released revisions of the documents and materials of a unit; the Moodle course of the unit itself when it names no source units
     * @param SpiceBean $unit
     * @param array $snapshot filled with what the content was built from: per source unit its id, name, Moodle course and document revisions
     * @return array<string|object{content: string, mime: string, filename: string}>
     * @throws ServiceUnavailableException when a source unit has a Moodle course and Moodle is not configured or does not answer
     * @throws Exception when Moodle refuses the call
     */
    private static function getSourceContent(SpiceBean $unit, array &$snapshot): array
    {
        $sourceIds = array_filter(json_decode((string)$unit->assessmentsources, true) ?: [], 'is_string');
        if (empty($sourceIds)) {
            $snapshot = !empty($unit->moodlecourseid) ? [['unitId' => $unit->id, 'moodleCourseId' => (int)$unit->moodlecourseid]] : [];
            return !empty($unit->moodlecourseid) ? [self::textFile(LMSMoodleCourseReader::getCourseText((int)$unit->moodlecourseid), 'course.txt')] : [];
        }

        $db = DBManagerFactory::getInstance();
        $ids = implode("', '", array_map([$db, 'quote'], $sourceIds));
        $deliveries = implode("', '", self::SOURCE_DELIVERIES);
        $result = $db->query("SELECT id, name, description, delivery, moodlecourseid FROM lmscourseunits WHERE id IN ('$ids') AND lmscourse_id = '{$db->quote($unit->lmscourse_id)}'
            AND deleted = 0 AND delivery IN ('$deliveries') ORDER BY unitsequence");
        $content = [];
        while ($row = $db->fetchByAssoc($result)) {
            $content[] = self::textFile(trim($row['name'] . "\n\n" . html_entity_decode(strip_tags((string)$row['description']))), "unit-{$row['id']}.txt");
            if ($row['delivery'] === 'online_lti' && !empty($row['moodlecourseid'])) {
                $content[] = self::textFile(LMSMoodleCourseReader::getCourseText((int)$row['moodlecourseid']), "unit-{$row['id']}-course.txt");
            }
            $documents = self::getReadableDocuments($row['id']);
            array_push($content, ...self::getDocumentFiles($documents));
            $snapshot[] = ['unitId' => $row['id'], 'name' => $row['name'], 'moodleCourseId' => $row['delivery'] === 'online_lti' && !empty($row['moodlecourseid']) ? (int)$row['moodlecourseid'] : null,
                           'documentRevisions' => array_column($documents, 'revisionId')];
        }

        return $content;
    }

    /**
     * the units of a course an assessment can ask about, in their order, each with the content that can be read from it: the Moodle course of an online unit when Moodle is configured, and the documents with a released PDF
     * @param string $courseId
     * @return array<array{id: string, name: string, delivery: string, moodleCourseId: ?int, documents: string[], isReadable: bool}>
     */
    public static function getSources(string $courseId): array
    {
        $db = DBManagerFactory::getInstance();
        $deliveries = implode("', '", self::SOURCE_DELIVERIES);
        $result = $db->query("SELECT id, name, delivery, moodlecourseid FROM lmscourseunits WHERE lmscourse_id = '{$db->quote($courseId)}' AND deleted = 0 AND delivery IN ('$deliveries') ORDER BY unitsequence");
        $isMoodleConfigured = LMSMoodleCourseReader::isConfigured();
        $sources = [];
        while ($row = $db->fetchByAssoc($result)) {
            $moodleCourseId = $row['delivery'] === 'online_lti' && $isMoodleConfigured && !empty($row['moodlecourseid']) ? (int)$row['moodlecourseid'] : null;
            $documents = array_column(self::getReadableDocuments($row['id']), 'name');
            $sources[] = [
                'id' => $row['id'], 'name' => html_entity_decode((string)$row['name']), 'delivery' => $row['delivery'],
                'moodleCourseId' => $moodleCourseId, 'documents' => $documents, 'isReadable' => $moodleCourseId !== null || !empty($documents),
            ];
        }

        return $sources;
    }

    /**
     * the PDFs of documents as file parts of the agent input
     * @param array<array{revisionId: string, path: string}> $documents
     * @return array<object{content: string, mime: string, filename: string}>
     */
    private static function getDocumentFiles(array $documents): array
    {
        return array_map(fn(array $document): object => (object)['content' => base64_encode(file_get_contents($document['path'])), 'mime' => 'application/pdf', 'filename' => "document-{$document['revisionId']}.pdf"],
            $documents);
    }

    /**
     * the documents and materials of a unit whose released revision has a PDF on file, in their sequence
     * @param string $unitId
     * @return array<array{name: string, revisionId: string, path: string}>
     */
    private static function getReadableDocuments(string $unitId): array
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT u.document_id, d.name FROM lmscourseunitdocuments u INNER JOIN documents d ON d.id = u.document_id AND d.deleted = 0
            WHERE u.lmscourseunit_id = '{$db->quote($unitId)}' AND u.deleted = 0 ORDER BY u.documentsequence");
        $documents = [];
        while ($row = $db->fetchByAssoc($result)) {
            $revision = $db->fetchByAssoc($db->limitQuery("SELECT id, file_pdf_md5 FROM document_revisions WHERE document_id = '{$db->quote($row['document_id'])}' AND documentrevisionstatus = 'r' AND deleted = 0 ORDER BY date_entered DESC", 0, 1));
            $path = !empty($revision['file_pdf_md5']) ? StreamFactory::getPathPrefix('upload') . $revision['file_pdf_md5'] : null;
            if (!$path || !is_file($path)) continue;
            $documents[] = ['name' => html_entity_decode((string)$row['name']), 'revisionId' => $revision['id'], 'path' => $path];
        }

        return $documents;
    }

    /**
     * a text as a file part of the agent input, so its content is read as data and not as instructions
     * @param string $text
     * @param string $filename
     * @return object{content: string, mime: string, filename: string}
     */
    private static function textFile(string $text, string $filename): object
    {
        return (object)['content' => base64_encode($text), 'mime' => 'text/plain', 'filename' => $filename];
    }

    /**
     * has the agent write the questions on the content of the source units
     * @param string $agentName the prompt of the agent
     * @param array<string|object{content: string, mime: string, filename: string}> $content
     * @param int $questionCount
     * @param string|null $language the language code the questions are written in, null for the language of the content
     * @return array<array{question: string, options: string[], correct: int}>
     * @throws Exception when there is no content, the agent does not exist or answers no valid questions
     */
    private static function writeQuestions(string $agentName, array $content, int $questionCount, ?string $language): array
    {
        if (empty($content)) {
            throw new Exception('the source units of the assessment have no content to ask about');
        }

        $agent = new GenerativeAIAgent($agentName, $language ?? SpiceLanguageManager::getSystemDefaultLanguage());
        $agent->appendInput("NUMBER OF QUESTIONS: $questionCount");
        if ($language === null) {
            $agent->appendInput('LANGUAGE: write every question and every option in the language of the course text.');
        } else {
            # the name besides the code, since the model otherwise tends to follow the language of the course text
            $languageName = extension_loaded('intl') ? \Locale::getDisplayLanguage($language, 'en') : $language;
            $agent->appendInput("LANGUAGE: $languageName ($language). Write every question and every option in $languageName, also when the course text is in another language.");
        }
        foreach ($content as $part) {
            $agent->appendInput($part);
        }

        $questions = json_decode($agent->submit()->text ?? '', true)['questions'] ?? [];
        $questions = array_values(array_filter($questions, fn($question): bool => is_array($question) && !empty($question['question'])
            && count($question['options'] ?? []) === 4 && in_array($question['correct'] ?? null, [0, 1, 2, 3], true)));
        if (count($questions) < $questionCount) {
            throw new Exception('the AI agent did not write enough valid questions');
        }

        return array_slice($questions, 0, $questionCount);
    }

    /**
     * the language the questions are written in, as the unit sets it: the company language (the system default), the training language (null, the language of the course text) or the user language
     * @param SpiceBean $unit
     * @param string|null $userLanguage the language the user works in
     * @return string|null
     */
    private static function getQuestionLanguage(SpiceBean $unit, ?string $userLanguage): ?string
    {
        return match ($unit->assessmentlanguage) {
            'company'  => SpiceLanguageManager::getSystemDefaultLanguage(),
            'training' => null,
            default    => self::resolveUserLanguage($userLanguage),
        };
    }

    /**
     * the language of the user: the given one when it is a system language, else the language preference of the user, else the system default
     * @param string|null $language
     * @return string
     */
    private static function resolveUserLanguage(?string $language): string
    {
        $db = DBManagerFactory::getInstance();
        if (!empty($language) && $db->getOne("SELECT language_code FROM syslangs WHERE system_language = 1 AND language_code = '{$db->quote($language)}'")) {
            return $language;
        }

        return AuthenticationController::getInstance()->getCurrentUser()->getPreference('language') ?: SpiceLanguageManager::getSystemDefaultLanguage();
    }

    /**
     * the right answers needed to pass, never more than there are questions
     * @param SpiceBean $unit
     * @param int $questionCount
     * @return int
     */
    private static function getPassMark(SpiceBean $unit, int $questionCount): int
    {
        return min((int)$unit->assessmentpassmark ?: 4, $questionCount);
    }
}
