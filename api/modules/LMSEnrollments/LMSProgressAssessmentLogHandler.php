<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments;

use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\domainhandlers\SpiceDictionaryDomainHandler;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDomain;

/**
 * the assessment attempts of a unit progress with their questions and answers as a non-db JSON field, read from the skill assessments of the progress
 */
class LMSProgressAssessmentLogHandler extends SpiceDictionaryDomainHandler
{
    /**
     * fills the field with the graded attempts of the progress in the order they were submitted
     * @param array $item
     * @param SpiceDictionaryDomain $domain
     * @param array $fields
     * @param SpiceBean $bean
     * @return bool
     */
    public function onRetrieve(array $item, SpiceDictionaryDomain $domain, array &$fields, SpiceBean $bean): bool
    {
        $fields[$item['name']] = json_encode(self::getAttempts((string)$bean->id));
        return true;
    }

    /**
     * the graded attempts of a progress, each with its date, score, pass mark, result and the questions with the chosen and the right option
     * @param string $progressId
     * @return array<int, array>
     */
    private static function getAttempts(string $progressId): array
    {
        if ($progressId === '') return [];

        $db = DBManagerFactory::getInstance();
        $result = $db->query("SELECT grading FROM skillassessments WHERE parent_type = 'LMSUnitProgress' AND parent_id = '{$db->quote($progressId)}' AND deleted = 0
            AND grading IS NOT NULL ORDER BY date_submitted");
        $attempts = [];
        while ($row = $db->fetchByAssoc($result, false)) {
            $attempt = json_decode((string)$row['grading'], true);
            if (is_array($attempt) && is_array($attempt['questions'] ?? null)) $attempts[] = $attempt;
        }

        return $attempts;
    }
}
