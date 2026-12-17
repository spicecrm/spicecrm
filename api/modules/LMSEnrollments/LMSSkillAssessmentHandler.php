<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments;

use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;

/**
 * the skill assessments of a participant: every attempt at an assessment step of a course is a record of its own with the unit progress as its parent, evaluated as passed or failed and logged
 */
class LMSSkillAssessmentHandler
{
    /**
     * the module of the attempts
     */
    public const MODULE = 'SkillAssessments';

    /**
     * the module of the parent of an attempt at an assessment step of a course
     */
    public const PARENT = 'LMSUnitProgress';

    /**
     * the deliveries of the units that are assessment steps
     */
    private const STEP_DELIVERIES = ['skill_assessment', 'questionnaire'];

    /**
     * a new attempt of the participant of a unit progress at its unit, named after the unit and the participant, which it takes from the enrollment; an earlier attempt not submitted stays unfinished
     * @param SpiceBean $progress
     * @param SpiceBean $unit
     * @param string $mode agent or questionnaire
     * @return SpiceBean the attempt, not yet saved
     * @throws NotFoundException when the enrollment of the unit progress does not exist
     */
    public static function createAttempt(SpiceBean $progress, SpiceBean $unit, string $mode): SpiceBean
    {
        $db = DBManagerFactory::getInstance();
        $attemptNo = (int)$db->getOne("SELECT count(id) FROM skillassessments WHERE parent_type = '" . self::PARENT . "' AND parent_id = '{$db->quote($progress->id)}' AND deleted = 0") + 1;

        $enrollment = LMSEnrollmentAccess::getEnrollment($progress->lmsenrollment_id);
        $participant = !empty($enrollment->parent_id) ? BeanFactory::getBean($enrollment->parent_type, $enrollment->parent_id, ['encode' => false]) : false;
        $attempt = BeanFactory::newBean(self::MODULE);
        $attempt->name = trim($unit->name . ' · ' . ($participant ? $participant->get_summary_text() : (string)$enrollment->parent_name));
        $attempt->parent_type = self::PARENT;
        $attempt->parent_id = $progress->id;
        $attempt->participant_type = $enrollment->parent_type;
        $attempt->participant_id = $enrollment->parent_id;
        $attempt->mode = $mode;
        $attempt->attempt_no = $attemptNo;

        return $attempt;
    }

    /**
     * the attempts of a unit progress not yet submitted, newest first
     * @param string $progressId
     * @return SpiceBean[]
     */
    public static function getOpenAttempts(string $progressId): array
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT id FROM skillassessments WHERE parent_type = '" . self::PARENT . "' AND parent_id = '{$db->quote($progressId)}' AND date_submitted IS NULL AND deleted = 0 ORDER BY date_entered DESC");
        $attempts = [];
        while ($row = $db->fetchByAssoc($result)) {
            $attempt = BeanFactory::getBean(self::MODULE, $row['id'], ['forceRetrieve' => true, 'encode' => false]);
            if ($attempt) $attempts[] = $attempt;
        }

        return $attempts;
    }

    /**
     * evaluates an attempt as passed or failed; a pass completes the unit progress
     * @param SpiceBean $attempt
     * @param bool $isPassed
     * @return void
     * @throws Exception when the attempt or the unit progress cannot be saved
     */
    public static function evaluate(SpiceBean $attempt, bool $isPassed): void
    {
        $attempt->date_submitted = TimeDate::getInstance()->nowDb();
        $attempt->passed = $isPassed ? 1 : 0;
        $attempt->save();

        self::applyToProgress($attempt);
    }

    /**
     * completes the unit progress of a passed attempt with its date; a failed or open attempt leaves the progress in progress
     * @param SpiceBean $attempt
     * @return void
     * @throws Exception when the unit progress cannot be saved
     */
    private static function applyToProgress(SpiceBean $attempt): void
    {
        $progress = $attempt->parent_type === self::PARENT && !empty($attempt->parent_id) ? BeanFactory::getBean(self::PARENT, $attempt->parent_id, ['forceRetrieve' => true, 'encode' => false]) : false;
        if (!$progress || $progress->status === 'completed') return;

        if (!empty($attempt->passed)) {
            $progress->status = 'completed';
            $progress->date_completed = TimeDate::getInstance()->nowDbDate();
        } elseif ($progress->status === 'open') {
            $progress->status = 'in_progress';
        }
        if (empty($progress->date_started)) $progress->date_started = TimeDate::getInstance()->nowDb();
        $progress->save();
    }

    /**
     * starts a questionnaire attempt at the unit of a unit progress for the user of the participant: the attempt is the parent of the questionnaire participation the participant fills in
     * @param string $progressId
     * @return array{skillAssessmentId: string, questionnaireId: string}
     * @throws NotFoundException when the unit progress, its enrollment or its unit does not exist
     * @throws ForbiddenException when the current user is not the user of the participant
     * @throws BadRequestException when the unit is locked or completed, or is no questionnaire unit with a questionnaire
     * @throws Exception when the attempt or the unit progress cannot be saved
     */
    public static function startQuestionnaire(string $progressId): array
    {
        $progress = LMSEnrollmentAccess::getOwnProgress($progressId);
        if (in_array($progress->status, ['locked', 'completed'], true)) {
            throw new BadRequestException('the unit is ' . $progress->status);
        }
        $unit = LMSEnrollmentAccess::getUnit($progress->lmscourseunit_id);
        if ($unit->delivery !== 'questionnaire' || empty($unit->questionnaire_id)) {
            throw new BadRequestException('the unit has no questionnaire');
        }

        $attempt = self::createAttempt($progress, $unit, 'questionnaire');
        $attempt->passmark = (float)$unit->questionnairepassscore;
        $attempt->save();
        self::applyToProgress($attempt);

        return ['skillAssessmentId' => $attempt->id, 'questionnaireId' => $unit->questionnaire_id];
    }

    /**
     * evaluates a questionnaire attempt once its participation is completed: the points of the chosen options against the points the unit needs
     * @param string $attemptId
     * @return array{points: float, passScore: float, passed: bool}
     * @throws NotFoundException when the attempt, its unit progress or its enrollment does not exist
     * @throws ForbiddenException when the current user is not the user of the participant
     * @throws BadRequestException when the attempt is no open questionnaire attempt or its questionnaire is not completed
     * @throws Exception when the attempt or the unit progress cannot be saved
     */
    public static function completeQuestionnaire(string $attemptId): array
    {
        $attempt = BeanFactory::getBean(self::MODULE, $attemptId, ['forceRetrieve' => true, 'encode' => false]);
        if (!$attempt) {
            throw new NotFoundException('the skill assessment does not exist');
        }
        LMSEnrollmentAccess::getOwnProgress((string)$attempt->parent_id);
        if ($attempt->mode !== 'questionnaire' || !empty($attempt->date_submitted)) {
            throw new BadRequestException('the skill assessment is no open questionnaire');
        }

        $db = DBManagerFactory::getInstance();
        $participation = $db->fetchByAssoc($db->limitQuery("SELECT id, completed FROM questionnaireparticipations WHERE parent_type = '" . self::MODULE . "' AND parent_id = '{$db->quote($attempt->id)}' AND deleted = 0 ORDER BY date_entered DESC", 0, 1));
        if (!$participation || empty($participation['completed'])) {
            throw new BadRequestException('the questionnaire is not completed');
        }

        $points = (float)$db->getOne("SELECT sum(o.points) FROM questionanswers a INNER JOIN questionsetparticipations p ON p.id = a.questionsetparticipation_id AND p.deleted = 0
            INNER JOIN questionoptions o ON o.id = a.questionoption_id WHERE p.questionnaireparticipation_id = '{$db->quote($participation['id'])}' AND a.deleted = 0");
        $passScore = (float)$attempt->passmark;
        $isPassed = $points >= $passScore;
        $attempt->grading = json_encode(['date' => TimeDate::getInstance()->nowDb(), 'points' => $points, 'passScore' => $passScore, 'passed' => $isPassed, 'questionnaireParticipationId' => $participation['id']]);
        self::evaluate($attempt, $isPassed);

        return ['points' => $points, 'passScore' => $passScore, 'passed' => $isPassed];
    }

    /**
     * the results of the assessment steps of a course: per step its submitted attempts passed and failed, the participants who submitted one and the average attempts per participant
     * @param string $courseId
     * @return array<array{id: string, name: string, delivery: string, passed: int, failed: int, participants: int, averageAttempts: float}>
     */
    public static function getCourseResults(string $courseId): array
    {
        $db = DBManagerFactory::getInstance();
        $deliveries = implode("', '", self::STEP_DELIVERIES);
        $result = $db->query("SELECT id, name, delivery FROM lmscourseunits WHERE lmscourse_id = '{$db->quote($courseId)}' AND deleted = 0 AND delivery IN ('$deliveries') ORDER BY unitsequence");
        $steps = [];
        while ($unit = $db->fetchByAssoc($result)) {
            # an attempt belongs to the unit progress of one participant at the unit, so its progress counts the participant
            $submitted = "FROM skillassessments s INNER JOIN lmsunitprogress p ON p.id = s.parent_id AND p.deleted = 0
                WHERE s.parent_type = '" . self::PARENT . "' AND p.lmscourseunit_id = '{$db->quote($unit['id'])}' AND s.date_submitted IS NOT NULL AND s.deleted = 0";
            $passed = (int)$db->getOne("SELECT count(s.id) $submitted AND s.passed = 1");
            $attempts = (int)$db->getOne("SELECT count(s.id) $submitted");
            $participants = (int)$db->getOne("SELECT count(DISTINCT s.parent_id) $submitted");
            $steps[] = [
                'id' => $unit['id'], 'name' => html_entity_decode((string)$unit['name']), 'delivery' => $unit['delivery'],
                'passed' => $passed, 'failed' => $attempts - $passed, 'participants' => $participants,
                'averageAttempts' => $participants > 0 ? round($attempts / $participants, 1) : 0.0,
            ];
        }

        return $steps;
    }
}
