<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments;

use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\domainhandlers\SpiceDictionaryDomainHandler;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDomain;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * the check-in link of a session as a non-db field, so an output template can print it as a QR code
 */
class LMSSessionCheckinUrlHandler extends SpiceDictionaryDomainHandler
{
    /**
     * fills the field with the check-in link of the session, empty while the session has no check-in token
     * @param array $item
     * @param SpiceDictionaryDomain $domain
     * @param array $fields
     * @param SpiceBean $bean
     * @return bool
     */
    public function onRetrieve(array $item, SpiceDictionaryDomain $domain, array &$fields, SpiceBean $bean): bool
    {
        $fields[$item['name']] = self::getCheckinUrl($bean);
        return true;
    }

    /**
     * the check-in link of a session: the frontend url with the check-in route of the session and its token
     * @param SpiceBean $session
     * @return string
     */
    public static function getCheckinUrl(SpiceBean $session): string
    {
        if (empty($session->id) || empty($session->checkin_token)) return '';

        $frontendUrl = rtrim((string)(SpiceConfig::getInstance()->config['frontend_url'] ?? ''), '/');
        return "{$frontendUrl}/#/lms/checkin/{$session->id}/{$session->checkin_token}";
    }
}
