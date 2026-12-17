<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
namespace SpiceCRM\includes\SpiceNotes\api\controllers;

use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceNotes\SpiceNotes;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;

class SpiceNotesController
{
    /**
     * get the notes of a bean, each with its replies
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function getQuickNotesForBean(Request $req, Response $res, array $args): Response {
        $this->checkRecordAccess($args);

        return $res->withJson(SpiceNotes::getQuickNotesForBean($args['beanName'], $args['beanId']));
    }

    /**
     * saves a new note, or a reply to a note when parent_id is posted
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function saveQuickNote(Request $req, Response $res, array $args): Response {
        $this->checkRecordAccess($args);

        $data = array_merge($req->getParsedBody(), $req->getQueryParams());
        return $res->withJson(SpiceNotes::saveQuickNote($args['beanName'], $args['beanId'], $data));
    }

    /**
     * edits a note of the current user
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function editQuickNote(Request $req, Response $res, array $args): Response {
        $this->checkRecordAccess($args);

        $data = array_merge($req->getParsedBody(), $req->getQueryParams());
        return $res->withJson(SpiceNotes::editQuickNote($args['beanName'], $args['beanId'], $args['noteId'], $data));
    }

    /**
     * deletes a note of the current user together with its replies
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     * @throws NotFoundException
     */
    public function deleteQuickNote(Request $req, Response $res, array $args): Response {
        $this->checkRecordAccess($args);

        return $res->withJson(SpiceNotes::deleteQuickNote($args['beanName'], $args['beanId'], $args['noteId']));
    }

    /**
     * the notes of a record are only reachable for a user who may view the record
     *
     * @param array{beanName: string, beanId: string} $args
     * @return void
     * @throws ForbiddenException
     */
    private function checkRecordAccess(array $args): void {
        $seed = BeanFactory::getBean($args['beanName'], $args['beanId'], ['relationships' => false]);

        if (!$seed || !$seed->ACLAccess('view')) {
            throw (new ForbiddenException('not allowed to view this record'))->setErrorCode('noModuleView');
        }
    }
}
