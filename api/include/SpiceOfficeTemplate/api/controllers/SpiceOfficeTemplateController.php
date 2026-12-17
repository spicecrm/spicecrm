<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceOfficeTemplate\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\SpiceBeans\api\handlers\SpiceBeanHandler;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceOfficeTemplate\SpiceOfficeTemplate;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * routes of the office template service client
 */
class SpiceOfficeTemplateController
{
    /**
     * store an uploaded file in a file field of a record and, for a pdf or a convertible office file, its pdf rendition in the matching _pdf field
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not edit the record
     * @throws NotFoundException when the record does not exist
     * @throws BadRequestException when the record has no such file fields
     * @throws Exception when the office file cannot be converted or a file cannot be stored
     * @throws ServiceUnavailableException when the office conversion service cannot be reached or fails
     */
    public function uploadFileWithPdf(Request $req, Response $res, array $args): Response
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
        SpiceOfficeTemplate::storeFileWithPdf($bean, $args['fieldprefix'], base64_decode($body['file']), $body['file_name'], $body['file_mime_type']);

        return $res->withJson((new SpiceBeanHandler())->mapBeanToArray($args['module'], $bean));
    }
}
