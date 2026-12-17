<?php
namespace SpiceCRM\includes\SpiceBeanGuides\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeanGuides\SpiceBeanGuideRestHandler;
use SpiceCRM\includes\SpiceBeanGuides\SpiceBeanGuideTimeTracker;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;

class SpiceBeanGuidesController
{
    /**
     * the stages of the given bean guide for the given record
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    public function getBeanStages(Request $req, Response $res, $args): Response
    {
        $restHandler = new SpiceBeanGuideRestHandler();
        $db = DBManagerFactory::getInstance();

        $fields = "id, name, status_field, systextid, module, is_default, timetracked";
        $guideId = $db->quoted($args['guideId']);
        $guide = $db->fetchOne("SELECT $fields, 'custom' as scope FROM spicebeancustomguides WHERE id = $guideId UNION SELECT $fields, 'global' as scope FROM spicebeanguides  WHERE id = $guideId");
        $bean = BeanFactory::getBean($args['module'], $args['beanid']);

        return $res->withJson($restHandler->getBeanGuideStages($guide, $bean));
    }

    /**
     * the seconds the record spent in each active stage of the bean guide, keyed by stage id
     * @param Request $req
     * @param Response $res
     * @param $args
     * @return Response
     * @throws \Exception
     */
    public function getBeanStageTimes(Request $req, Response $res, $args): Response
    {
        $seed = BeanFactory::getBean($args['module'], $args['beanid']);

        if (!$seed) {
            throw (new NotFoundException('Record not found.'))->setLookedFor(['id' => $args['beanid'], 'module' => $args['module']]);
        }

        if (!$seed->ACLAccess('view')) {
            throw (new ForbiddenException('not allowed to view this record'))->setErrorCode('noModuleView');
        }

        return $res->withJson(SpiceBeanGuideTimeTracker::getInstance()->getStageTimes($args['guideId'], $seed));
    }
}