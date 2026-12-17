<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
namespace SpiceCRM\includes\SpiceFTSManager;

use Exception;
use SpiceCRM\modules\SystemDeploymentCRs\SystemDeploymentCR ;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\SystemTenants\SystemTenant;

class SpiceFTSRESTManager
{

    public function checkAdmin()
    {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        if(!$current_user->is_admin)
            throw ( new ForbiddenException('No administration privileges.'))->setErrorCode('notAdmin');
            # header("Access-Control-Allow-Origin: *");
    }

    public function __construct()
    {
        if (SystemTenant::isInTenantSystem()) {
            throw new ForbiddenException("The fts apis are only accessible for the master system");
        }
    }


    /**
     * returns the modules that have an active fts configutaion
     *
     * @return mixed
     */
    function getModules()
    {
        $this->checkAdmin();

        return array_column(
            SpiceFTSHandler::getInstance()->modules, 'module'
        );
    }

    /**
     * clears all caches derived from the sysfts table, to be called after any change to the fts configuration
     */
    private function clearConfigCaches(): void
    {
        SpiceCache::clear('ftsBeanIndexSettings');
        SpiceCache::clear('ftsBeanIndexProperties');
        SpiceFTSUtils::resetRuntimeCaches();

        # both caches above are derived from the sysfts records held in ftsModules, so that has to be rebuilt too
        SpiceFTSHandler::getInstance()->loadModules(true);
    }

    /**
     * deletes the index settings from the Database and attpmts to drop the index from Elastic (if it exists)
     *
     * @param $module
     * @return mixed
     */
    function deleteIndexSettings($module)
    {
        $db = DBManagerFactory::getInstance();

        $this->checkAdmin();

        $db->query("DELETE FROM sysfts WHERE module = " . $db->quoted($module));
        $deleteIndex = json_decode(SpiceFTSHandler::getInstance()->elasticHandler->deleteIndex($module), true);

        $this->clearConfigCaches();

        return $deleteIndex;
    }


    /**
     * deletes the inex from elastic
     *
     * @param $module
     * @return mixed
     */
    function deleteIndex($module)
    {
        $this->checkAdmin();

        $deleteIndex = json_decode(SpiceFTSHandler::getInstance()->elasticHandler->deleteIndex($module), true);

        return $deleteIndex;
    }

    /**
     * @param $module
     * @return array|mixed
     * @throws ForbiddenException
     */
    function getFTSFields($module)
    {
        $this->checkAdmin();

        $seed = BeanFactory::getBean($module);

        $ftsFields = [];
        $record = SpiceFTSHandler::getInstance()->modules[$module];
        if ($record && $ftsFields = json_decode(html_entity_decode($record['ftsfields']), true)) {
            foreach ($ftsFields as &$ftsField) {
                $ftsField['indexfieldname'] = SpiceFTSUtils::getFieldIndexName($seed, $ftsField['path']);
            }
        }

        return $ftsFields;
    }

    /**
     * returns the analyzers defined in the system
     *
     * @return array
     */
    function getAnalyzers()
    {
        $analyzers = [];

        $this->checkAdmin();

        foreach (SpiceFTSHandler::getInstance()->elasticHandler->standardSettings['analysis']['analyzer'] as $analyzer => $analyzerData)
            $analyzers[] = ['value' => $analyzer, 'text' => $analyzer];

        return $analyzers;
    }

    function getFTSSettings($module)
    {
        $db = DBManagerFactory::getInstance();

        $this->checkAdmin();

        $ftsFields = [];
        $record = SpiceFTSHandler::getInstance()->modules[$module];
        if ($record && $ftsFields = json_decode(html_entity_decode($record['settings']), true)) {
            $ftsFields = json_decode(html_entity_decode($record['settings']), true);
        }

        $ftsFields['index_priority'] = $record['index_priority'] ?: 100;

        return $ftsFields;
    }

    function mapModule($module)
    {
        $this->checkAdmin();
        $beanHandler = new SpiceFTSBeanHandler($module);
        return json_decode(SpiceFTSHandler::getInstance()->elasticHandler->putMapping($module, $beanHandler->mapModule()));
    }

    /**
     * @throws ForbiddenException
     * @throws Exception
     */
    function setFTSFields($module, $items)
    {
        $this->checkAdmin();

        $record = SpiceFTSHandler::getInstance()->modules[$module];

        if ($record) {

            $data = [];
            if ($items["fields"] != '') {
                $data['ftsfields'] = json_encode($items["fields"]);
            }
            if ($items["settings"] != '') {
                $data['index_priority'] = intval($items["settings"]["index_priority"]);
                $data['settings'] = json_encode($items["settings"]);
            }
            if (count($data) > 0) {
                SystemDeploymentCR::writeDBEntry("sysfts", $record['id'], $data, $module, SystemDeploymentCR::ACTION_UPDATE);
            }
        } else {

            $data = [
                'id' => SpiceUtils::createGuid(),
                'module' => $module,
                'ftsfields' => json_encode($items['fields']),
                'settings' => json_encode($items['settings'])
            ];

            SystemDeploymentCR::writeDBEntry("sysfts", $data['id'], $data, $module, SystemDeploymentCR::ACTION_INSERT);
        }

        $this->clearConfigCaches();

        return true;
    }

}
