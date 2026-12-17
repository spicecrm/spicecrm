<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceOfficeEditor\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\ErrorHandlers\UnauthorizedException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\api\handlers\SpiceBeanHandler;
use SpiceCRM\includes\SpiceOfficeEditor\SpiceOfficeEditor;
use SpiceCRM\includes\SpiceOfficeEditor\SpiceOfficeEditorProof;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * session route of the office editor and the WOPI routes Collabora Online calls
 */
class SpiceOfficeEditorController
{
    /**
     * open an editing session on the office file in a file field of a record
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not edit the record
     * @throws NotFoundException when the record does not exist
     * @throws BadRequestException when the field holds no office file
     * @throws Exception when Collabora or the wopi host is not configured
     * @throws ServiceUnavailableException when Collabora cannot be reached or does not edit this file type
     */
    public function createSession(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess($args['module'], 'edit', true)) {
            throw (new ForbiddenException("Forbidden to edit in module {$args['module']}."))->setErrorCode('noModuleEdit');
        }

        $bean = BeanFactory::getBean($args['module'], $args['id']);
        if (!$bean) {
            throw new NotFoundException('Record not found');
        }

        if (!$bean->ACLAccess('edit')) {
            throw (new ForbiddenException('Forbidden to edit record.'))->setErrorCode('noRecordEdit');
        }

        $body = $req->getParsedBody();

        return $res->withJson(SpiceOfficeEditor::createSession($bean, $args['fieldprefix'], (string) $body['origin'], (string) $body['language']));
    }

    /**
     * start the file field of a record with a blank Word, Excel or PowerPoint file
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not edit the record
     * @throws NotFoundException when the record does not exist
     * @throws BadRequestException when the type is unknown or the record has no such file fields
     * @throws Exception when the file cannot be converted or stored
     * @throws ServiceUnavailableException when the office template service cannot be reached
     */
    public function createBlankFile(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess($args['module'], 'edit', true)) {
            throw (new ForbiddenException("Forbidden to edit in module {$args['module']}."))->setErrorCode('noModuleEdit');
        }

        $bean = BeanFactory::getBean($args['module'], $args['id']);
        if (!$bean) {
            throw new NotFoundException('Record not found');
        }

        if (!$bean->ACLAccess('edit')) {
            throw (new ForbiddenException('Forbidden to edit record.'))->setErrorCode('noRecordEdit');
        }

        SpiceOfficeEditor::createBlankFile($bean, $args['fieldprefix'], (string) $req->getParsedBody()['type']);

        return $res->withJson((new SpiceBeanHandler())->mapBeanToArray($args['module'], $bean));
    }

    /**
     * WOPI CheckFileInfo
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws UnauthorizedException when the WOPI proof or the access token is invalid, expired or issued for another file
     * @throws NotFoundException when the record no longer exists
     * @throws Exception when Collabora is not configured
     * @throws ServiceUnavailableException when Collabora cannot be reached for its proof keys
     */
    public function checkFileInfo(Request $req, Response $res, array $args): Response
    {
        $token = (string) ($req->getQueryParams()['access_token'] ?? '');
        SpiceOfficeEditorProof::verify($req, $token);

        return $res->withJson(SpiceOfficeEditor::getFileInfo($args['fileid'], $token));
    }

    /**
     * WOPI GetFile
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws UnauthorizedException when the WOPI proof or the access token is invalid, expired or issued for another file
     * @throws NotFoundException when the record or its file no longer exists
     * @throws Exception when Collabora is not configured
     * @throws ServiceUnavailableException when Collabora cannot be reached for its proof keys
     */
    public function getFile(Request $req, Response $res, array $args): Response
    {
        $token = (string) ($req->getQueryParams()['access_token'] ?? '');
        SpiceOfficeEditorProof::verify($req, $token);

        $res->getBody()->write(SpiceOfficeEditor::getFileContent($args['fileid'], $token));

        return $res->withHeader('Content-Type', 'application/octet-stream');
    }

    /**
     * WOPI PutFile
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException when the request is no PUT override or the stored file is no office file
     * @throws UnauthorizedException when the WOPI proof or the access token is invalid, expired or issued for another file
     * @throws NotFoundException when the record no longer exists
     * @throws Exception when Collabora is not configured or the file cannot be converted or stored
     * @throws ServiceUnavailableException when Collabora or the office template service cannot be reached
     */
    public function putFile(Request $req, Response $res, array $args): Response
    {
        if ($req->getHeaderLine('X-WOPI-Override') !== 'PUT') {
            throw new BadRequestException('Only the WOPI PUT override is supported.');
        }

        $token = (string) ($req->getQueryParams()['access_token'] ?? '');
        SpiceOfficeEditorProof::verify($req, $token);

        return $res->withJson(SpiceOfficeEditor::saveFileContent($args['fileid'], $token, (string) $req->getBody()));
    }
}
