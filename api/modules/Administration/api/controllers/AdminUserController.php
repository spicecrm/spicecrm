<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\Administration\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceInstaller\SpiceInstaller;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\SystemStartupMode\SystemStartupMode;

class AdminUserController
{
    /**
     * creates the initial administrator user for the first-startup flow shown right after installation, then switches the system out of install mode into normal operation.
     * Skips authentication since no user can exist yet, but only runs while the system is empty (no users, only the tables shipped with the system package) to prevent abuse on a live system
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     * @throws \Exception
     */
    public function createFirstAdminUser(Request $req, Response $res, array $args): Response
    {
        $db = DBManagerFactory::getInstance();

        $userCount = $db->getOne('SELECT COUNT(*) FROM users');
        $usersTableNotEmpty = $userCount === false || (int) $userCount > 0;

        if ($usersTableNotEmpty || SystemStartupMode::getMode() !== 'install') {
            throw new ForbiddenException('the system already contains data; the administrator user can only be created on an empty system');
        }

        $postData = (array) $req->getParsedBody();
        $spiceInstaller = new SpiceInstaller();
        $spiceInstaller->createAdminUser($db, ['credentials' => $postData]);
        $languageResult = $spiceInstaller->loadInitialLanguage();

        SystemStartupMode::setInstallMode(false);

        return $res->withJson($languageResult, 201);
    }
}
