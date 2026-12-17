<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\SpiceACLObjects\api\controllers;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\SpiceACLObjects\SpiceACLObjectsRESTHandler;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceSlim\SpiceResponse;


class SpiceACLObjectsController
{


    /**
     * Spice Acl Object
     *
     * @param $req RequestInterface
     * @param $res SpiceResponse
     * @param $args
     * @return SpiceResponse
     */
    public function getSpiceACLObjects(Request $req, Response $res, array $args): Response {
        $spiceACLObjectsRESTHandler = new SpiceACLObjectsRESTHandler();
        $getParams = $req->getQueryParams();
        return $res->withJson($spiceACLObjectsRESTHandler->getSpiceACLObjects($getParams));
    }

    /**
     * Create Spice Acl Default Objects
     *
     * @param $req RequestInterface
     * @param $res SpiceResponse
     * @param $args
     * @return SpiceResponse
     */
    public function createDefaultObjects(Request $req, Response $res, array $args): Response {
        /**
         * get a Rest Manager Instance
         */
        $RESTManager = RESTManager::getInstance();

        /**
         * get a Spice ACL Object Handler
         */
        $spiceACLObjectsRESTHandler = new SpiceACLObjectsRESTHandler();

        $postParams = $req->getParsedBody();
        return $res->withJson($spiceACLObjectsRESTHandler->createDefaultACLObjectsForModule($RESTManager->app, $postParams));
    }

    /**
     * Spice ACL get usage count of SpiceACLObjects for all modules
     *
     * @param $req RequestInterface
     * @param $res SpiceResponse
     * @param $args
     * @return SpiceResponse
     */
    public function getACLModules(Request $req, Response $res, array $args): Response {
        $spiceACLObjectsRESTHandler = new SpiceACLObjectsRESTHandler();
        return $res->withJson($spiceACLObjectsRESTHandler->getAuthTypes());
    }

    /**
     * Delete Spice ACL Auth Type
     *
     * @param $req RequestInterface
     * @param $res SpiceResponse
     * @param $args
     * @return SpiceResponse
     */
//    public function deleteAuthType(Request $req, Response $res, array $args): Response {
//        $spiceACLObjectsRESTHandler = new SpiceACLObjectsRESTHandler();
//        return $res->withJson($spiceACLObjectsRESTHandler->deleteAuthType($args['id']));
//    }

    /**
     * Get Spice ACL module including fields & actions
     *
     * @param $req RequestInterface
     * @param $res SpiceResponse
     * @param $args
     * @return SpiceResponse
     */
    public function getACLModule(Request $req, Response $res, array $args): Response {
        $spiceACLObjectsRESTHandler = new SpiceACLObjectsRESTHandler();
        return $res->withJson($spiceACLObjectsRESTHandler->getACLModule($args['moduleid']));
    }

    /**
     * Create Spice ACL Auth Type Field
     *
     * @param $req RequestInterface
     * @param $res SpiceResponse
     * @param $args
     * @return SpiceResponse
     */
    public function addACLModuleField(Request $req, Response $res, array $args): Response {
        $spiceACLObjectsRESTHandler = new SpiceACLObjectsRESTHandler();
        $body = $req->getParsedBody();
        return $res->withJson($spiceACLObjectsRESTHandler->addACLModuleField($body));
    }

    /**
     * Delete Spice ACL Auth Type Field
     *
     * @param $req RequestInterface
     * @param $res SpiceResponse
     * @param $args
     * @return SpiceResponse
     */
    public function deleteACLModuleField(Request $req, Response $res, array $args): Response {
        $spiceACLObjectsRESTHandler = new SpiceACLObjectsRESTHandler();
        return $res->withJson($spiceACLObjectsRESTHandler->deleteACLModuleField($args['fieldid']));
    }

    /**
     * returns the linked access types configured for an acl module
     * @param Request $req
     * @param Response $res
     * @param array{moduleid: string} $args
     * @return Response
     * @throws \Exception
     */
    public function getACLModuleLinkedAccessTypes(Request $req, Response $res, array $args): Response {
        $spiceACLObjectsRESTHandler = new SpiceACLObjectsRESTHandler();
        return $res->withJson($spiceACLObjectsRESTHandler->getACLModuleLinkedAccessTypes($args['moduleid']));
    }

    /**
     * adds a linked access type to an acl module
     * @param Request $req
     * @param Response $res
     * @param array{moduleid: string, linkid: string} $args
     * @return Response
     * @throws \Exception
     */
    public function addACLModuleLinkedAccessType(Request $req, Response $res, array $args): Response {
        $spiceACLObjectsRESTHandler = new SpiceACLObjectsRESTHandler();
        return $res->withJson($spiceACLObjectsRESTHandler->addACLModuleLinkedAccessType($args['moduleid'], $args['linkid'], $req->getParsedBody() ?: []));
    }

    /**
     * adds an acl reference to an acl module
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    public function addACLModuleReference(Request $req, Response $res, array $args): Response {
        $spiceACLObjectsRESTHandler = new SpiceACLObjectsRESTHandler();
        return $res->withJson($spiceACLObjectsRESTHandler->addACLModuleReference($args['moduleid'], $args['referenceid'], $req->getParsedBody() ?: []));
    }

    /**
     * deletes an acl reference of an acl module
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    public function deleteACLModuleReference(Request $req, Response $res, array $args): Response {
        $spiceACLObjectsRESTHandler = new SpiceACLObjectsRESTHandler();
        return $res->withJson($spiceACLObjectsRESTHandler->deleteACLModuleReference($args['referenceid']));
    }

    /**
     * deletes a linked access type of an acl module
     * @param Request $req
     * @param Response $res
     * @param array{linkid: string} $args
     * @return Response
     * @throws \Exception
     */
    public function deleteACLModuleLinkedAccessType(Request $req, Response $res, array $args): Response {
        $spiceACLObjectsRESTHandler = new SpiceACLObjectsRESTHandler();
        return $res->withJson($spiceACLObjectsRESTHandler->deleteACLModuleLinkedAccessType($args['linkid']));
    }

    /**
     * Get Spice ACL Auth Type Action
     *
     * @param $req RequestInterface
     * @param $res SpiceResponse
     * @param $args
     */
    public function getACLModuleActions(Request $req, Response $res, array $args): Response {
        $spiceACLObjectsRESTHandler = new SpiceACLObjectsRESTHandler();
        return $res->withJson($spiceACLObjectsRESTHandler->getACLModuleActions($args['moduleid']));
    }

    /**
     * Create Spice ACL Auth Type Action
     *
     * @param $req RequestInterface
     * @param $res SpiceResponse
     * @param $args
     */
    public function addACLModuleAction(Request $req, Response $res, array $args): Response {
        $spiceACLObjectsRESTHandler = new SpiceACLObjectsRESTHandler();
        $body = $req->getParsedBody();
        return $res->withJson(['success' => $spiceACLObjectsRESTHandler->addACLModuleAction($body)]);
    }

    /**
     * Delete Spice ACL Auth Type Action
     *
     * @param $req RequestInterface
     * @param $res SpiceResponse
     * @param $args
     */
    public function deleteACLModuleAction(Request $req, Response $res, array $args): Response {
        $spiceACLObjectsRESTHandler = new SpiceACLObjectsRESTHandler();
        return $res->withJson($spiceACLObjectsRESTHandler->deleteACLModuleAction($args['actionid']));
    }

    /**
     * Activate
     *
     * @param $req RequestInterface
     * @param $res SpiceResponse
     * @param $args
     * @return SpiceResponse
     */
    public function activateObject(Request $req, Response $res, array $args): Response {
        $spiceACLObjectsRESTHandler = new SpiceACLObjectsRESTHandler();
        return $res->withJson($spiceACLObjectsRESTHandler->activateObject($args['id']));
    }

    /**
     * Delete Activation
     *
     * @param $req RequestInterface
     * @param $res SpiceResponse
     * @param $args
     * @return SpiceResponse
     */
    public function deactivateObject(Request $req, Response $res, array $args): Response {
        $spiceACLObjectsRESTHandler = new SpiceACLObjectsRESTHandler();
        return $res->withJson($spiceACLObjectsRESTHandler->deactivateObject($args['id']));
    }


    /**
     * returns the system handler classes an acl object field value can use
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getFieldHandlerClasses(Request $req, Response $res, array $args): Response
    {
        return $res->withJson(['handlers' => (new SpiceACLObjectsRESTHandler())->getFieldHandlerClasses()]);
    }

}
