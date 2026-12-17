<?php
namespace SpiceCRM\modules\EmailAddresses\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\validators\logical\EmailValidator;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\EmailAddresses\EmailAddress;
use SpiceCRM\modules\EmailAddresses\EmailAddressRestHandler;

class EmailAddressesController
{
    /**
     * searches for emails
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */

    public function searchMailAddress(Request $req, Response $res, array $args): Response {
        $emailAddress = BeanFactory::getBean('EmailAddresses');
        return $res->withJson($emailAddress->search($args['searchterm']));

    }

    /**
     * get the parsed body of an email
     * todo remove. Replaced with searchBeansFts
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */

    public function getMailText(Request $req, Response $res, array $args): Response {
        $result = EmailAddressRestHandler::searchBeans($req->getParsedBody());
        return $res->withJson($result);

    }

    public function searchParentBeanMailAddress(Request $req, Response $res, array $args): Response {
        $seed = BeanFactory::getBean($args['parentmodule'], $args['parentid']);
        if(!$seed){
            throw new NotFoundException('record not found');
        }


        $emailAddress = BeanFactory::getBean('EmailAddresses');
        return $res->withJson($emailAddress->searchForParentBean($seed));
    }

    /**
     * validate email address
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function validateEmailAddress(Request $req, Response $res, array $args): Response
    {
        $body = $req->getParsedBody();

        EmailAddress::validateEmailAddress($body['text']);

        return $res->withStatus(204);
    }

    /**
     * fts search all email search modules by the given addresses array
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    public function searchBeansFts(Request $req, Response $res, array $args): Response
    {
        $body = $req->getParsedBody();

        return $res->withJson(
            EmailAddress::ftsSearchByEmailAddresses($body['addresses'])
        );
    }
}