<?php

/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceBeanGuides;

use Exception;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\domainhandlers\SpiceDictionaryDomainHandler;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDomain;

/**
 * fills the non db stage timer field of a record with the time it spent in the stage it sits on
 */
class SpiceBeanGuideStageTimerHandler extends SpiceDictionaryDomainHandler
{
    /**
     * the suffix of the domain field holding the moment the alert time of the stage is passed
     */
    const FIELD_DATE_ALERT = '_date_alert';

    /**
     * the suffix of the domain field holding the moment the escalation time of the stage is passed
     */
    const FIELD_DATE_ESCALATE = '_date_escalate';

    /**
     * the suffix of the domain field carrying the level, supplied by elasticsearch as a runtime field
     */
    const FIELD_LEVEL = '_level';

    /**
     * reads the time the record spent in the stage of the default time tracked bean guide of its module and pushes it, with the level that time reached, to the non db field as json
     * @param array $item
     * @param SpiceDictionaryDomain $domain
     * @param array $fields
     * @param SpiceBean $bean
     * @return bool
     * @throws Exception
     */
    public function onRetrieve(array $item, SpiceDictionaryDomain $domain, array &$fields, SpiceBean $bean): bool
    {
        $this->setTimer($item, $fields, $bean);

        return true;
    }

    /**
     * publishes the timer to the bean before it is written, so the two due date columns go into the save and the search index
     * @param array $item
     * @param SpiceDictionaryDomain $domain
     * @param array $fields
     * @param SpiceBean $bean
     * @return bool
     * @throws Exception
     */
    public function beforeSave(array $item, SpiceDictionaryDomain $domain, array &$fields, SpiceBean $bean): bool
    {
        $this->setTimer($item, $fields, $bean);

        return true;
    }

    /**
     * writes the stage timer of the bean to the non db field as json and its two moments to the date fields of the domain
     * @param array $item
     * @param array $fields
     * @param SpiceBean $bean
     * @return void
     * @throws Exception
     */
    private function setTimer(array $item, array &$fields, SpiceBean $bean): void
    {
        $timer = SpiceBeanGuideTimeTracker::getInstance()->getStageTimer($bean);

        $fields[$item['name']] = $timer ? json_encode($timer) : '';
        $fields[$item['name'] . self::FIELD_DATE_ALERT] = $timer['alert_due'] ?? null;
        $fields[$item['name'] . self::FIELD_DATE_ESCALATE] = $timer['escalation_due'] ?? null;

        # the _level field of the domain is deliberately left empty: elastic derives it per query from the two
        # dates above, and a value written here would sit in the indexed document as a second, ageing copy
    }
}
