<?php
namespace SpiceCRM\modules\Calls\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\extensions\includes\MicrosoftGraph\ModuleHandlers\MSGraphEventHandler;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDomainValidation;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSHandler;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\Users\User;

class CallsController
{

    /**
     * the active accept status values the dictionary defines for the participant table, empty when it defines none
     * @param string $tableName
     * @return string[]
     * @throws \Exception when the validation of the field is not defined or not active
     */
    private function getAcceptStatusValues(string $tableName): array
    {
        $validationId = SpiceDictionary::getInstance()->getDefsByTableName($tableName)['fields']['accept_status']['sysdomainfieldvalidation_id'] ?? null;
        return $validationId ? (new SpiceDictionaryDomainValidation($validationId))->getValidationOptions() : [];
    }

    /**
     * set call participant status
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the current user is neither admin nor the participant
     * @throws BadRequestException when the value is not an accept status of the dictionary
     * @throws \Exception when the accept status validation can not be loaded
     */
    function setStatus(Request $req, Response $res, array $args): Response
    {
        $timedate = TimeDate::getInstance();
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        // acl check if user can edit - must be adming or current user
        if (!$current_user->is_admin && $current_user->id != $args['userid'])
            throw (new ForbiddenException("only allowed for admins or assigned user"));

        $acceptStatusValues = $this->getAcceptStatusValues('calls_users');
        if (!empty($acceptStatusValues) && !in_array($args['value'], $acceptStatusValues, true)) {
            throw new BadRequestException('invalid accept status');
        }

        # update directly on the db
        $db->query("UPDATE calls_users SET accept_status = {$db->quoted($args['value'])}, date_modified = {$db->quoted($timedate->nowDb())} WHERE deleted = 0 AND call_id = {$db->quoted($args['id'])} AND user_id = {$db->quoted($args['userid'])}");

        // CR1000356 re-index call
        if($bean = BeanFactory::getBean('Calls', $args['id'])){
            SpiceFTSHandler::getInstance()->indexBean($bean);
        }

        /** @var User $user */
        $user = BeanFactory::getBean('Users', $bean->assigned_user_id);

        $microsoftActiveService = $user->getPreference('microsoftActiveService') ?: 'msgraph';

        if ($microsoftActiveService == 'msgraph' && SpiceConfig::getInstance()->config['MicrosoftService']['client_id']) {
            $participant = BeanFactory::getBean('Users', $args['userid']);
            $graphHandler = new MSGraphEventHandler($user, $bean);
            $graphHandler->updateGraphAttendeeStatus($participant, $args['value']);
        }

        // return
        return $res->withJson(['status' => 'success']);
    }
}
