<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpicePdfDiff\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpicePdfDiff\SpicePdfDiff;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * routes of the pdf diff service client
 */
class SpicePdfDiffController
{
    /**
     * compare the pdf in a file field of a record with the one of another record of the same module
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user may not view the module or one of the records
     * @throws NotFoundException when a record does not exist or has no file in the field
     * @throws BadRequestException when the module has no such file field or a file is no pdf
     * @throws Exception when the service is not configured or rejects the files
     * @throws ServiceUnavailableException when the service cannot be reached or fails
     */
    public function compareRecordFiles(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess($args['module'], 'view', true)) {
            throw (new ForbiddenException("Forbidden to view in module {$args['module']}."))->setErrorCode('noModuleView');
        }

        $changed = $this->viewableRecord($args['module'], $args['id']);
        $original = $this->viewableRecord($args['module'], $args['compareid']);

        $params = $req->getQueryParams();
        $settings = [
            'mode'          => (string) ($params['mode'] ?? ''),
            'originalLabel' => (string) ($params['originalLabel'] ?? ''),
            'changedLabel'  => (string) ($params['changedLabel'] ?? ''),
            'texts'         => json_decode((string) ($params['texts'] ?? ''), true) ?: [],
        ];

        return $res->withJson(SpicePdfDiff::compareRecordFiles($changed, $original, $args['fieldprefix'], $settings));
    }

    /**
     * the record, if the user may view it
     * @param string $module
     * @param string $id
     * @return SpiceBean
     * @throws NotFoundException when the record does not exist
     * @throws ForbiddenException when the user may not view the record
     */
    private function viewableRecord(string $module, string $id): SpiceBean
    {
        $bean = BeanFactory::getBean($module, $id);
        if (!$bean) {
            throw new NotFoundException('Record not found');
        }

        if (!$bean->ACLAccess('view')) {
            throw (new ForbiddenException('Forbidden to view record.'))->setErrorCode('noRecordView');
        }

        return $bean;
    }
}
