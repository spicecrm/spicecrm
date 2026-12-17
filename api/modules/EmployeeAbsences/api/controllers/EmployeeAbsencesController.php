<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\EmployeeAbsences\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\EmployeeAbsences\EmployeeAbsence;
use SpiceCRM\modules\SpiceACL\SpiceACL;

class EmployeeAbsencesController
{
    /**
     * the module the controller serves
     */
    const MODULE = 'EmployeeAbsences';

    /**
     * delivers the absences of every employee the user may see that touch the given window
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     * @throws BadRequestException
     */
    public function getTimeline(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess(self::MODULE, 'list', true)) {
            throw new ForbiddenException('Forbidden to list in module ' . self::MODULE . '.');
        }

        $params = $req->getQueryParams();
        $dateStart = $params['date_start'] ?? '';
        $dateEnd = $params['date_end'] ?? '';

        if (empty($dateStart) || empty($dateEnd)) {
            throw new BadRequestException('date_start and date_end are both required.');
        }

        if ($dateEnd < $dateStart) {
            throw new BadRequestException('date_end must not lie before date_start.');
        }

        /** @var EmployeeAbsence $absenceSeed */
        $absenceSeed = BeanFactory::getBean(self::MODULE);

        return $res->withJson($absenceSeed->getTimeline($dateStart, $dateEnd, $params['modulefilter'] ?? ''));
    }
}
