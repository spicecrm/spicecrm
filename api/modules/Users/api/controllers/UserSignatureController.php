<?php

namespace SpiceCRM\modules\Users\api\controllers;

use Exception;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\UnauthorizedException;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\utils\SpiceUtils;

class UserSignatureController{

    /**
     * the stored signature of the given user
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function getUserSignature(Request $req, Response $res, array $args): Response {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $signature = $db->fetchByAssoc($db->query("SELECT * FROM users_signatures WHERE user_id={$db->quoted($args['id'])}"));

        return $res->withJson([
            'signature'      => $signature['signature'],
            'signature_html' => $signature['signature_html']
        ]);
    }

    /**
     * legacy signature save from the raw request body, not registered as a route
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function setUserSignatureOld(Request $req, Response $res, array $args): Response {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();

        $signatures = json_decode(file_get_contents('php://input'), true);

        $signature = $db->fetchByAssoc($db->query("SELECT id FROM users_signatures WHERE user_id={$db->quoted($args['id'])}"));
        if ($signature)
            $db->query("UPDATE users_signatures SET signature = {$db->quoted($signatures['signature'])}, signature_html = {$db->quoted($signatures['signature_html'])} WHERE user_id={$db->quoted($signature['id'])}");
        else
            $db->query("INSERT INTO users_signatures (id, deleted, user_id, signature, signatire_html) VALUES('" . SpiceUtils::createGuid() . "', 0, {$db->quoted($args['id'])}, {$db->quoted($signatures['signature'])}, {$db->quoted($signatures['signature_html'])})");

        return $res->withJson(['status' => 'success']);
    }

    /**
     * sets the users signature
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function setUserSignature(Request $req, Response $res, array $args): Response {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        if(!$current_user->id == $args['id']){
            throw new UnauthorizedException("not authroized to set the signature for user {$args['id']}");
        }

        // get the body and save the signature
        $body = $req->getParsedBody();
        $current_user->email_signature = $body['signature'];
        $current_user->save();

        return $res->withJson(['status' => 'success']);
    }

    /**
     * return the signature content for the current user
     * @return string
     * @throws Exception
     */
    public function getCurrentUserSignature(): string {
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        return $current_user->email_signature ?? '';
    }
}