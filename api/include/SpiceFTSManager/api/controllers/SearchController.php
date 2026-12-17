<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceFTSManager\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSAttachmentsHandler;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSHandler;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;

class SearchController {

    /**
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function export(Request $req, Response $res, array $args): Response {
        $postBody = $req->getParsedBody();
        $charsetTo=SpiceFTSHandler::getInstance()->export($postBody);
        return $res->withHeader('Content-Type', 'text/csv; charset=' . $charsetTo);
    }


    /**
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     */
    public function searchPhone(Request $req, Response $res, array $args): Response {
        // get post body or get Request param
        $postBody = $req->getParsedBody();
        $getParams = $req->getQueryParams();

        // replace leading 00 with +
        $phonenumber = $postBody['searchterm'] ?: $getParams['searchterm'];
        return $res->withJson(SpiceFTSHandler::getInstance()->searchPhone($phonenumber));
    }


    /**
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function search(Request $req, Response $res, array $args): Response {
        $postBody = $req->getParsedBody();
        return $res->withJson(SpiceFTSHandler::getInstance()->search($postBody));
    }

    /**
     * searches the extracted content of the files attached to one bean
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function searchAttachment(Request $req, Response $res, array $args): Response {
        $postBody = $req->getParsedBody();

        # the files are the ones of a record, so the search is only run for a record the user may see
        $seed = BeanFactory::getBean($postBody['bean_module'], $postBody['bean_id']);

        if (!$seed || $seed->id != $postBody['bean_id']) {
            throw new NotFoundException("no {$postBody['bean_module']} found with id {$postBody['bean_id']}");
        }

        if (!$seed->ACLAccess('view')) {
            throw (new ForbiddenException("not allowed to view this record"))->setErrorCode('noModuleView');
        }

        return $res->withJson(SpiceFTSAttachmentsHandler::getInstance()->searchAttachments(
            $postBody['searchterm'],
            $postBody['bean_module'],
            $postBody['bean_id'],
            $postBody['folder_id'] ?? ''
        ));
    }

}
