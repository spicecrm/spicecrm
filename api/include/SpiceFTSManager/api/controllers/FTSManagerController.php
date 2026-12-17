<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
namespace SpiceCRM\includes\SpiceFTSManager\api\controllers;

use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSAttachmentsHandler;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSRESTManager;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSHandler;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;

class FTSManagerController {

    /**
     * the fts rest manager used by all endpoints of this controller
     */
    private SpiceFTSRESTManager $ftsManager;

    /**
     * initialize the fts rest manager
     */
    public function __construct()
    {
        $this->ftsManager = new SpiceFTSRESTManager();
    }

    /**
     * get modules list
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getModules(Request $req, Response $res, array $args): Response {
        return $res->withJson($this->ftsManager->getModules());
    }

    /**
     * get analyzers
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getAnalyzers(Request $req, Response $res, array $args): Response {
        return $res->withJson($this->ftsManager->getAnalyzers());
    }

    /**
     * initialize (create all indexes)
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function initialize(Request $req, Response $res, array $args): Response {

        $params = $req->getQueryParams();

        $deleteModuleIndexes = !empty($params['deletemoduleindexes']);
        $deleteAttachmentsIndex = !empty($params['deleteattachmentsindex']);

        if (!$deleteModuleIndexes && !$deleteAttachmentsIndex) {
            throw new BadRequestException('either deletemoduleindexes or deleteattachmentsindex has to be set');
        }

        # the attachments index is not tied to the module indexes, so each of them is dropped on its own
        if ($deleteAttachmentsIndex) {
            SpiceFTSAttachmentsHandler::getInstance()->deleteIndex();
        }

        if ($deleteModuleIndexes) {
            $emptyOnly = !empty($params['emptyonly']);
            $deletedModules = SpiceFTSHandler::getInstance()->elasticHandler->deleteAllIndexes($emptyOnly);

            foreach(SpiceFTSHandler::getInstance()->modules as $module){
                # a module whose index was kept still holds its documents, so its records stay indexed
                if ($emptyOnly && !in_array(strtolower($module['module']), $deletedModules)) continue;

                // check if we can create a bean for the module
                $seed = BeanFactory::getBean($module['module']);
                if(!$seed) continue;

                // reset the index
                SpiceFTSHandler::getInstance()->resetIndexModule($module['module']);
            }

            SpiceFTSHandler::getInstance()->loadModules(true);
        }

        return $res->withJson(['status' => 'success']);
    }

    /**
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function getFTSFields(Request $req, Response $res, array $args): Response {
        return $res->withJson($this->ftsManager->getFTSFields($args['module']));
    }


    /**
     * get FTS index settings
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getFTSSettings(Request $req, Response $res, array $args): Response
    {
        return $res->withJson($this->ftsManager->getFTSSettings($args['module']));
    }

    /**
     * delete FTS index settings
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function deleteIndexSettings(Request $req, Response $res, array $args): Response {
        return $res->withJson($this->ftsManager->deleteIndexSettings($args['module']));
    }

    /**
     * set FTS fields
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function setFTSFields(Request $req, Response $res, array $args): Response {
        $items = $req->getParsedBody();

        return $res->withJson($this->ftsManager->setFTSFields($args['module'], $items));
    }

    /**
     * index data
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function index(Request $req, Response $res, array $args): Response {
        set_time_limit(300);

        $message = '';

        $params = $req->getQueryParams();
        if (isset($params['resetIndexDates'])) {
            SpiceFTSHandler::getInstance()->resetIndexModule($args['module']);
        }

        if (isset($params['bulkAmount']) && $params['bulkAmount'] != 0) {
            ob_start();
            SpiceFTSHandler::getInstance()->indexModuleBulk($args['module'], $params['bulkAmount']); //CR1000257
            $message = ob_get_clean();
        }

        return $res->withJson(['status' => 'success', 'message' => $message]);
    }

    /**
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function deleteIndex(Request $req, Response $res, array $args): Response {
        return $res->withJson($this->ftsManager->deleteIndex($args['module']));
    }

    /**
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function resetIndex(Request $req, Response $res, array $args): Response {

        // delete and recreate the index
        $this->ftsManager->deleteIndex($args['module']);

        // index the beans
        SpiceFTSHandler::getInstance()->resetIndexModule($args['module'], true);

        // get the query param and see if we also shoudl map the module
        $queryParams = $req->getQueryParams();
        if($queryParams['action'] == 'map') {
            $mapResults = $this->ftsManager->mapModule($args['module']);

            if (!$mapResults->acknowledged) {
                return $res->withJson([
                    'status' => 'error',
                    'type' => $mapResults->error->type,
                    'message' => $mapResults->error->reason,
                ]);
            }
        }

        // reset the cache and reload the module
        SpiceFTSHandler::getInstance()->loadModules(true);

        return $res->withJson(['status' => 'success']);
    }
}
