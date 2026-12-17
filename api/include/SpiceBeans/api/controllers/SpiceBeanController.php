<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceBeans\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\UnauthorizedException;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceBeans\api\handlers\SpiceBeanHandler;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\SpiceACL\SpiceACL;

class SpiceBeanController
{

    public function getBeanList(Request $req, Response $res, array $args): Response
    {
        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);
        $searchParams = $req->getQueryParams();
        RESTManager::getInstance()->excludeImageFields = $searchParams['loadimages'] ? false : true;
        return $res->withJson($moduleHandler->get_bean_list($args['beanName'], $searchParams));
    }

    public function postBean(Request $req, Response $res, array $args): Response
    {
        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);
        $requestParams = $req->getQueryParams();
        $retArray = [];

        if (!SpiceACL::getInstance()->checkAccess($args['beanName'], 'edit', true)
            && !SpiceACL::getInstance()->checkAccess($args['beanName'], 'create', true)) {
            throw (new ForbiddenException('Forbidden to edit in module ' . $args['beanName'] . '.'))
                ->setErrorCode('noModuleEdit');
        }

        $items = $req->getParsedBody();

        if (!is_array($items) || !is_array($items[0])) {
            throw new BadRequestException('Reading Body failed. An Array with at least one Object is expected: [{object1},{object2},...]');
        }

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $args['beanId'] = $moduleHandler->add_bean($args['beanName'], $item['id'], array_merge($item, $requestParams));
            $item['data'] = $args['beanId'];
            $retArray[] = $item;
        }

        return $res->withJson($retArray);
    }

    public function exportBeanList(Request $req, Response $res, array $args): Response
    {
        ob_clean();
        ob_start();
        ini_set('memory_limit', '1024M');
        set_time_limit(300);
        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);
        $searchParams = $req->getParsedBody();
        $csv = $moduleHandler->export_bean_list($args['beanName'], $searchParams);
        $res->getBody()->write($csv['csv']);
        ob_end_clean();
        return $res->withHeader('Content-Type', 'text/csv; charset=' . $csv['charset']);
    }

    public function checkBeanDuplicates(Request $req, Response $res, array $args): Response
    {
        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);
        $postBody = $req->getParsedBody();
        return $res->withJson($moduleHandler->check_bean_duplicates($args['beanName'], $postBody));
    }

    /**
     * action to mass patch beans
     * used for mass delete and mass update
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function patchBeans(Request $req, Response $res, array $args): Response
    {
        $body = $req->getParsedBody();
        foreach ($body['ids'] as $id) {
            switch ($body['action']) {
                case 'DELETE':
                    $seed = BeanFactory::getBean($args['beanName'], $id);

                    if(!$seed){
                        throw new NotFoundException("bean with id $id not found");
                    }

                    if(!$seed->ACLAccess('delete')){
                        throw new ForbiddenException("no rights to delete Bean $id");
                    }

                    $seed->mark_deleted($id);
                    break;
            }
        }
        return $res->withJson(['success' => true]);
    }

    /**
     * core function to retrieve a bean by a given id
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function getBean(Request $req, Response $res, array $args): Response
    {
        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);
        $requestParams = $req->getQueryParams();
        return $res->withJson($moduleHandler->get_bean_detail($args['beanName'], $args['beanId'], $requestParams));
    }
    
    /**
     * find bean by string fields 
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws 
     * @throws NotFoundException | BadRequestException | ForbiddenException
     */
    public function findBeanByStringFields(Request $req, Response $res, array $args): Response
    {
        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);
        $queryParams = $req->getQueryParams();
        $retrieveFields = json_decode($queryParams['retrieveFields'], true);
        $beanData = $moduleHandler->find_bean_by_string_fields($args['beanName'], $retrieveFields);

        if (!empty($queryParams['fields'])) {
            $beanData = array_intersect_key($beanData, array_flip(array_merge(explode(',', $queryParams['fields']), ['id'])));
        }

        return $res->withJson($beanData);
    }

    public function getBeanByExternalId(Request $req, Response $res, array $args): Response
    {
        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);
        $requestParams = $req->getQueryParams();
        return $res->withJson($moduleHandler->get_bean_detail_by_external_id($args['beanName'], $args['externalId'], $requestParams));
    }



    public function addBean(Request $req, Response $res, array $args): Response
    {
        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);
        $params = $req->getParsedBody();

        $req->getBody()->rewind();
        if ($req->getBody()->getContents() === '') { # and $req->getContentType() === 'application/json'
            throw (new BadRequestException('Request has empty content. Retry?! Or contact the administrator!'))
                ->setFatal(true);
        }

        $bean = $moduleHandler->add_bean($args['beanName'], $args['beanId'], $params, $req->getQueryParams());
        return $res->withJson($bean);
    }


    /**
     * adds an image to the record
     *
     * @param \Slim\Psr7\Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function SaveImageData(\Slim\Psr7\Request $req, Response $res, array $args): Response
    {
        // try to get the seed and check the access
        $seed = BeanFactory::getBean($args['beanName'], $args['beanId']);
        if(!$seed){
            throw new NotFoundException("bean with id {$args['beanId']} not found");
        }

        if(!$seed->ACLAccess('edit')){
            throw new ForbiddenException("no rights to Edit Bean");
        }

        if($seed->field_defs[$args['imagefield']]['type'] != 'image'){
            throw new BadRequestException("this is not an image field upload rejected");
        }

        $body = $req->getParsedBody();
        $seed->{$args['imagefield']} = 'data:image/png;base64,'. $body['imagedata'];
        $seed->save();

        return $res->withJson(['success' => true]);
    }

    /**
     * deltes an image from the record
     *
     * @param \Slim\Psr7\Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function deleteImageData(\Slim\Psr7\Request $req, Response $res, array $args): Response
    {
        // try to get the seed and check the access
        $seed = BeanFactory::getBean($args['beanName'], $args['beanId']);
        if(!$seed){
            throw new NotFoundException("bean with id {$args['beanId']} not found");
        }

        if(!$seed->ACLAccess('edit')){
            throw new ForbiddenException("no rights to Edit Bean");
        }

        if($seed->field_defs[$args['imagefield']]['type'] != 'image'){
            throw new BadRequestException("this is not an image field upload rejected");
        }

        $seed->{$args['imagefield']} = '';
        $seed->save();

        return $res->withJson(['success' => true]);
    }

    public function deleteBean(Request $req, Response $res, array $args): Response
    {
        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);

        return $res->withJson($moduleHandler->delete_bean($args['beanName'], $args['beanId']));
    }

    public function getBeanDuplicates(Request $req, Response $res, array $args): Response
    {
        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);

        return $res->withJson($moduleHandler->get_bean_duplicates($args['beanName'], $args['beanId']));
    }

    public function getBeanAuditlog(Request $req, Response $res, array $args): Response
    {
        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);

        $params = $req->getQueryParams();
        return $res->withJson($moduleHandler->get_bean_auditlog($args['beanName'], $args['beanId'], $params));
    }

    public function loadFTSTimeline(Request $req, Response $res, array $args): Response
    {
        $postBody = $req->getParsedBody();

        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);
        $results = $moduleHandler->get_timeline_records($args['beanName'], $args['beanId'], $postBody);
        // $results = $moduleHandler->get_module_records_timeline($args['beanId'], 'Module', true, null, '', $postBody['searchTerm'], '', json_decode($postBody['objects']));
        return $res->withJson($results);
    }

    public function postChecklist(Request $req, Response $res, array $args): Response
    {
        $fieldName = $args['fieldName'];
        $item = $args['item'];
        $bean = BeanFactory::getBean($args['beanName'], $args['beanId'], ['encode' => false]);
        if ($bean->id == $args['beanId']) {
            $values = json_decode($bean->$fieldName, true);
            if (!is_array($values)) {
                $values = [];
            }
            $values[$item] = true;
            $bean->{$fieldName} = json_encode($values);
            $bean->save();
            return $res->withJson(['status' => 'success']);
        }
        return $res->withJson(['status' => 'error']);
    }

    public function deleteChecklist(Request $req, Response $res, array $args): Response
    {
        $fieldName = $args['fieldName'];
        $item = $args['item'];
        $bean = BeanFactory::getBean($args['beanName'], $args['beanId'], ['encode' => false]);
        if ($bean->id == $args['beanId']) {
            $values = json_decode($bean->$fieldName, true);
            if (!is_array($values)) {
                $values = [];
            }
            unset($values[$item]);
            $bean->{$fieldName} = json_encode($values);
            $bean->save();
            return $res->withJson(['status' => 'success']);
        }
        return $res->withJson(['status' => 'error']);
    }

    public function getRelatedBean(Request $req, Response $res, array $args): Response
    {
        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);
        $getParams = $req->getQueryParams();
        return $res->withJson($moduleHandler->get_related($args['beanName'], $args['beanId'], $args['linkName'], $getParams));
    }

    public function addRelatedBean(Request $req, Response $res, array $args): Response
    {
        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);
        $postBody = $req->getParsedBody();
        return $res->withJson($moduleHandler->add_related($args['beanName'], $args['beanId'], $args['linkName'], $postBody['beansData'] ?? $postBody));
    }

    public function setRelatedBean(Request $req, Response $res, array $args): Response
    {
        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);
        $postBody = $req->getParsedBody();
        return $res->withJson($moduleHandler->set_related($args['beanName'], $args['beanId'], $args['linkName'], $postBody));
    }

    public function setRelatedBeans(Request $req, Response $res, array $args): Response {
        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);
        $postBody = $req->getParsedBody();
        $resArray = [];
        foreach ($postBody['beans'] as $item)
            $resArray[] = $moduleHandler->set_related($args['beanName'], $args['beanId'], $args['linkName'], $item);

        return $res->withJson($resArray);
    }

    public function deleteRelatedBean(Request $req, Response $res, array $args): Response
    {
        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);
        $params = $req->getQueryParams();
        return $res->withJson($moduleHandler->delete_related($args['beanName'], $args['beanId'], $args['linkName'], $params));
    }

    public function mergeBeans(Request $req, Response $res, array $args): Response
    {
        set_time_limit(90);

        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);
        $postBody = $body = $req->getParsedBody();
        $postParams = $req->getQueryParams();
        $actionData = $moduleHandler->merge_bean($args['beanName'], $args['beanId'], array_merge($postBody, $postParams));
        if ($actionData === false) {
            return $res->withStatus(501);
        } else {
            $seed = BeanFactory::getBean($args['beanName'], $args['beanId']);
            return $res->withJson(['success' => $actionData, 'data' => $moduleHandler->mapBeanToArray($args['beanName'], $seed)]);
        }
    }

    /**
     * handles teh mass udpate of beans
     *
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function massUpdate(Request $req, Response $res, array $args): Response
    {
        $postBody = $req->getParsedBody();

        switch ($args['action']) {
            case 'assign':
                $beanData = [];
                $handler = new SpiceBeanHandler();
                foreach ($postBody['ids'] as $id) {
                    $seed = BeanFactory::getBean($args['beanName'], $id);
                    if ($seed && $seed->ACLAccess('edit')) {
                        $seed->assigned_user_id = $postBody['assigned_user_id'];
                        $seed->save(true);

                        // repopulate the assigned user name
                        $seed->assigned_user_name = null;
                        $seed->fill_in_relationship_fields();

                        // add the seed data to the response
                        $beanData[] = $handler->mapBeanToArray($args['beanName'], $seed, false);
                    } else {
                        // thros an error if something die not happen .. this will also trigger a rollback
                        if (!$seed) {
                            throw new NotFoundException();
                        } else {
                            throw new ForbiddenException();
                        }
                    }
                }
                return $res->withJson(['success' => true, 'data' => $beanData]);
                break;
        }

        return $res->withJson(['success' => false]);
    }

    /**
     * get bean field html content for iframe
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException | Exception | UnauthorizedException
     */
    public function getBeanFieldHtmlContent(Request $req, Response $res, array $args): Response
    {
        $bean = BeanFactory::getBean($args['beanName'], $args['beanId']);
        if (!!$bean) {
            $content = $bean->{$args['fieldName']};

            if (method_exists($bean, 'getFieldHtmlContent')) {
                $content = $bean->getFieldHtmlContent($args['fieldName']);
            }
            return $res->withJson(['html' => $content]);
        } else {
            return $res->withJson(['success' => false]);
        }
    }

    /**
     * sets is_inactive flag on a Bean
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function manageActiveState(Request $req, Response $res, array $args): Response
    {
        $bean = BeanFactory::getBean($args['beanName'], $args['beanId']);

        if(!$bean->ACLAccess('edit')) {
            throw (new ForbiddenException('MSG_NO_EDIT_RIGHTS'))->setErrorCode('noRecordEdit');
        }

        $postBody = $req->getParsedBody();

        $bean->is_inactive = $postBody['isInactive'];
        $bean->save();

        return $res->withJson(['success' => true, 'isInactive' => $bean->is_inactive]);
    }

    /**
     * sets deleted flag on a Bean
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function deleteInactiveBean(Request $req, Response $res, array $args): Response
    {
        $bean = BeanFactory::getBean($args['beanName'], $args['beanId']);

        if(!$bean->ACLAccess('delete')) {
            throw (new ForbiddenException('MSG_NO_DELETE_RIGHTS'))->setErrorCode('noRecordDelete');
        }

        if($bean->is_inactive == '1') {
            $bean->deleted = 0;
            $bean->save();
        }

        return $res->withJson(['success' => true, 'beanName' => $bean->name, 'beanId' => $bean->id, 'deleted' => $bean->deleted]);
    }

    /**
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function acceptAsDuplicate(Request $req, Response $res, array $args): Response
    {
        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);
        $params = $req->getQueryParams();
        return $res->withJson($moduleHandler->acceptBeanAsDuplicate($args['beanName'], $args['beanId'], $args['beanIdRight'], $params['deleted']));
    }

    /**
     * Converts a bean (call/meeting) to a .ics file
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws NotFoundException
     */
    public function convertToIcs(Request $req, Response $res, array $args): Response
    {
        $bean = BeanFactory::getBean($args['beanName'], $args['beanId']);
        if (!$bean) {
            throw new NotFoundException('Bean not found');
        }

        $content = "BEGIN:VCALENDAR\r\n";
        $content .= "VERSION:2.0\r\n";
        $content .= "PRODID:-//SpiceCrm\r\n";
        $content .= "BEGIN:VEVENT\r\n";
        $content .= "UID:" . SpiceUtils::createGuid() . "\r\n";
        $content .= "DTSTAMP:" . gmdate('Ymd\THis\Z') . "\r\n";
        $content .= "DTSTART:" . date('Ymd\THis', strtotime($bean->date_start)) . "\r\n";
        $content .= "DTEND:" . date('Ymd\THis', strtotime($bean->date_end)) . "\r\n";
        $content .= "SUMMARY: $bean->name\r\n";
        $content .= "DESCRIPTION: $bean->description\r\n";
        $content .= "END:VEVENT\r\n";
        $content .= "END:VCALENDAR\r\n";

        $res->getBody()->write($content);
        return $res->withHeader('Content-Type', 'text/calendar');
    }

}
