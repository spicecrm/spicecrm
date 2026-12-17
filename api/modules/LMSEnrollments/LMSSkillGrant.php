<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments;

use DateInterval;
use DateTime;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDomainValidation;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * the skills a course grants: applied to the participant on completion, the level only ever raised, the validity extended from the later of the old expiry and the completion
 */
class LMSSkillGrant
{
    /**
     * the link of a participant that holds skills
     */
    private const SKILLS_LINK = 'hcmskills';

    /**
     * the category fields of a skill, from the root of the skill tree down
     */
    private const CATEGORY_FIELDS = ['hcmskilltypecategory_id1', 'hcmskilltypecategory_id2', 'hcmskilltypecategory_id3', 'hcmskilltypecategory_id4'];

    /**
     * what the completion of an enrollment does to the skills of its participant; after the completion the skills as they are now
     * @param string $enrollmentId
     * @return array{holdsSkills: bool, isApplied: bool, skills: array<int, array{name: string, grantedLevel: string, currentLevel: ?string, validUntil: ?string, levelAfter: string, validUntilAfter: ?string, outcome: string}>}
     * @throws NotFoundException when the enrollment does not exist
     * @throws ForbiddenException when the current user may not see the enrollment
     * @throws Exception when the skill levels cannot be read
     */
    public static function getPreview(string $enrollmentId): array
    {
        $enrollment = LMSEnrollmentAccess::getEnrollment($enrollmentId);
        if (!SpiceACL::getInstance()->checkAccess($enrollment, 'view')) {
            throw new ForbiddenException('no access to the enrollment');
        }

        $participant = self::getParticipant($enrollment);
        $isApplied = $enrollment->status === 'completed';
        $completion = $isApplied && !empty($enrollment->date_completed) ? $enrollment->date_completed : TimeDate::getInstance()->nowDbDate();
        $skills = [];
        foreach (self::getCourseSkills($enrollment->lmscourse_id) as $courseSkill) {
            $held = $participant ? self::getHeldSkill($participant, $courseSkill) : null;
            $skills[] = ['name' => (string)$courseSkill->name, 'grantedLevel' => (string)$courseSkill->skill_level, 'currentLevel' => $held->skill_level ?? null,
                         'validUntil' => !empty($held->date_end) ? substr($held->date_end, 0, 10) : null] + self::getOutcome($courseSkill, $held, $completion);
        }

        return ['holdsSkills' => $participant !== null, 'isApplied' => $isApplied, 'skills' => $skills];
    }

    /**
     * applies the skills of the course to the participant of a completed enrollment; a participant that holds no skills keeps the completion only
     * @param SpiceBean $enrollment
     * @return void
     * @throws Exception when the skill levels cannot be read or a skill cannot be saved
     */
    public static function apply(SpiceBean $enrollment): void
    {
        $participant = self::getParticipant($enrollment);
        if (!$participant) return;

        $completion = !empty($enrollment->date_completed) ? $enrollment->date_completed : TimeDate::getInstance()->nowDbDate();
        foreach (self::getCourseSkills($enrollment->lmscourse_id) as $courseSkill) {
            $held = self::getHeldSkill($participant, $courseSkill);
            $outcome = self::getOutcome($courseSkill, $held, $completion);
            if ($held && $outcome['outcome'] === 'kept' && $outcome['validUntilAfter'] === $outcome['validUntil']) continue;

            $skill = $held ?: self::newSkill($participant, $courseSkill, $completion);
            $skill->skill_level = $outcome['levelAfter'];
            if ($outcome['validUntilAfter']) $skill->date_end = $outcome['validUntilAfter'] . ' 00:00:00';
            $skill->save();
        }
    }

    /**
     * the level and the validity after the completion: the level is only raised, the validity is extended from the later of the old expiry and the completion
     * @param SpiceBean $courseSkill
     * @param SpiceBean|null $held the skill the participant holds, null when none
     * @param string $completion the completion date
     * @return array{levelAfter: string, validUntilAfter: ?string, outcome: string}
     * @throws Exception when the skill levels cannot be read or the extension is not a valid interval
     */
    private static function getOutcome(SpiceBean $courseSkill, ?SpiceBean $held, string $completion): array
    {
        $levels = self::getLevels();
        $isRaised = $held && array_search($courseSkill->skill_level, $levels, true) > array_search($held->skill_level, $levels, true);
        $levelAfter = !$held || $isRaised ? (string)$courseSkill->skill_level : (string)$held->skill_level;

        $validUntil = !empty($held->date_end) ? substr($held->date_end, 0, 10) : null;
        $months = (int)$courseSkill->validity_extension_months;
        if ($months > 0) {
            $base = new DateTime(max($validUntil ?? '', substr($completion, 0, 10)));
            $validUntil = $base->add(new DateInterval("P{$months}M"))->format('Y-m-d');
        }

        return ['levelAfter' => $levelAfter, 'validUntilAfter' => $validUntil, 'outcome' => !$held ? 'new' : ($isRaised ? 'raised' : 'kept')];
    }

    /**
     * the skill levels of the domain of the skill level of HCMSkills, lowest first
     * @return string[]
     * @throws Exception when the domain validation cannot be read
     */
    public static function getLevels(): array
    {
        static $levels = null;
        if ($levels !== null) return $levels;

        $validationId = BeanFactory::newBean('HCMSkills')->field_defs['skill_level']['sysdomainfieldvalidation_id'] ?? null;
        $levels = $validationId ? array_map('strval', (new SpiceDictionaryDomainValidation($validationId))->getValidationOptions()) : [];
        return $levels;
    }

    /**
     * the skills a course grants
     * @param string $courseId
     * @return SpiceBean[]
     */
    private static function getCourseSkills(string $courseId): array
    {
        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT id FROM lmscourseskills WHERE lmscourse_id = '{$db->quote($courseId)}' AND deleted = 0 ORDER BY name");
        $skills = [];
        while ($row = $db->fetchByAssoc($result)) {
            $skill = BeanFactory::getBean('LMSCourseSkills', $row['id'], ['encode' => false]);
            if ($skill) $skills[] = $skill;
        }

        return $skills;
    }

    /**
     * the skill of the participant on the same node of the skill tree, the one valid longest when there are several
     * @param SpiceBean $participant
     * @param SpiceBean $courseSkill
     * @return SpiceBean|null
     */
    private static function getHeldSkill(SpiceBean $participant, SpiceBean $courseSkill): ?SpiceBean
    {
        $db = DBManagerFactory::getInstance();
        $conditions = array_map(fn(string $field): string => empty($courseSkill->$field) ? "($field IS NULL OR $field = '')" : "$field = '{$db->quote($courseSkill->$field)}'", self::CATEGORY_FIELDS);
        $row = $db->fetchByAssoc($db->limitQuery("SELECT id FROM hcmskills WHERE parent_type = '{$db->quote($participant->_module)}' AND parent_id = '{$db->quote($participant->id)}' AND deleted = 0 AND "
            . implode(' AND ', $conditions) . " ORDER BY date_end DESC", 0, 1));
        return $row ? (BeanFactory::getBean('HCMSkills', $row['id'], ['forceRetrieve' => true, 'encode' => false]) ?: null) : null;
    }

    /**
     * a new skill of the participant on the node of a granted skill, valid from the completion
     * @param SpiceBean $participant
     * @param SpiceBean $courseSkill
     * @param string $completion
     * @return SpiceBean
     */
    private static function newSkill(SpiceBean $participant, SpiceBean $courseSkill, string $completion): SpiceBean
    {
        $skill = BeanFactory::newBean('HCMSkills');
        $skill->parent_type = $participant->_module;
        $skill->parent_id = $participant->id;
        $skill->date_start = substr($completion, 0, 10) . ' 00:00:00';
        foreach (self::CATEGORY_FIELDS as $field) {
            $skill->$field = $courseSkill->$field;
        }

        return $skill;
    }

    /**
     * the deepest node key of a skill or a granted skill
     * @param SpiceBean $skill
     * @return string|null
     */
    public static function getNodeKey(SpiceBean $skill): ?string
    {
        $keys = array_values(array_filter(array_map(fn(string $field) => (string)$skill->$field, self::CATEGORY_FIELDS)));
        return $keys ? end($keys) : null;
    }

    /**
     * the participant of an enrollment, as long as it holds skills, else null
     * @param SpiceBean $enrollment
     * @return SpiceBean|null
     */
    private static function getParticipant(SpiceBean $enrollment): ?SpiceBean
    {
        $participant = !empty($enrollment->parent_id) ? BeanFactory::getBean($enrollment->parent_type, $enrollment->parent_id, ['encode' => false]) : false;
        return $participant && $participant->load_relationship(self::SKILLS_LINK) ? $participant : null;
    }
}
