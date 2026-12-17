<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceSecrets\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\modules\Secrets\Secret;
use SpiceCRM\modules\SpiceACL\SpiceACL;

class SecretsController
{
    /**
     * grant additional users decrypt access to an existing secret, without touching its ciphertext;
     * the caller must already hold the DEK client-side to have produced these wrapped copies - applied
     * via the bean's own non-db "grants" json field, the same mechanism used on creation; returns the
     * secret re-retrieved with its "users" relationship resolved, so the frontend can update its own
     * copy of the record immediately without a separate fetch
     * @param Request $req
     * @param Response $res
     * @param array $args route params: secretId
     * @return Response
     * @throws ForbiddenException when the secret does not exist or the user may not edit it
     * @throws \Exception
     */
    public function addGrants(Request $req, Response $res, array $args): Response
    {
        /** @var Secret $secret */
        $secret = BeanFactory::getBean('Secrets', $args['secretId']);
        # a missing secret answers like a forbidden one, so the response does not tell whether the id exists
        if (!$secret || !$secret->ACLAccess('edit')) {
            throw (new ForbiddenException('Forbidden to edit this secret.'))->setErrorCode('noRecordEdit');
        }

        $body = (object)$req->getParsedBody();
        $secret->applyGrants($body->grants ?? []);

        return $res->withJson($secret->toFreshRestArray());
    }

    /**
     * return the ciphertext and this user's wrapped DEK for one secret, so the browser can decrypt it
     * locally; requires view ACL on the module, plus either an existing grant row for the current user
     * or a system-wide break glass grant on the secret. Which one is returned must match whichever
     * physical credential the caller's own passkey ceremony actually used - the browser's own get()
     * prompt may offer both the user's personal passkey and the break glass one side by side, and the
     * backend has no way to tell which one was picked, so the caller flags it explicitly via breakGlass;
     * unflagged, the personal grant is preferred (matching normal reveal), falling back to break glass
     * only if the user holds no personal grant at all
     * @param Request $req
     * @param Response $res
     * @param array $args route params: secretId
     * @return Response
     * @throws ForbiddenException when the user may not view secrets, or the secret does not exist or has no grant for the user
     */
    public function reveal(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('Secrets', 'view', true)) {
            throw (new ForbiddenException('Forbidden to view module Secrets.'))->setErrorCode('noModuleView');
        }

        /** @var Secret $secret */
        $secret = BeanFactory::getBean('Secrets', $args['secretId']);
        $user = AuthenticationController::getInstance()->getCurrentUser();
        $useBreakGlass = !empty($req->getQueryParams()['breakGlass']);

        $grant = !$secret ? null : ($useBreakGlass
            ? ($secret->getBreakGlassGrant() ?? $secret->getGrant($user->id))
            : ($secret->getGrant($user->id) ?? $secret->getBreakGlassGrant()));

        # a missing secret answers like one without a grant, so the response does not tell whether the id exists
        if (!$grant) {
            throw (new ForbiddenException('No access to this secret.'))->setErrorCode('noDecryptGrant');
        }

        return $res->withJson([
            'ciphertext' => $secret->secret,
            'iv' => $secret->iv,
            'wrappedDek' => $grant['wrapped_dek'],
            'dekIv' => $grant['dek_iv'],
            'ephemeralPublicKey' => $grant['ephemeral_public_key'],
        ]);
    }

    /**
     * list the secrets the current user created or holds a decrypt grant for, without their ciphertext
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException when the user has no list access to the Secrets module
     */
    public function getAccessible(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess('Secrets', 'list', true)) {
            throw (new ForbiddenException('Forbidden to list module Secrets.'))->setErrorCode('noModuleList');
        }

        /** @var Secret $seed */
        $seed = BeanFactory::getBean('Secrets');
        $user = AuthenticationController::getInstance()->getCurrentUser();

        return $res->withJson($seed->getAccessibleSecrets($user->id));
    }

    /**
     * revoke a user's decrypt grant on a secret, without touching the secret's ciphertext or anyone
     * else's grant; returns the secret re-retrieved with its "users" relationship resolved, so the
     * frontend can update its own copy of the record immediately without a separate fetch
     * @param Request $req
     * @param Response $res
     * @param array $args route params: secretId, userId
     * @return Response
     * @throws ForbiddenException when the secret does not exist or the user may not edit it
     */
    public function removeGrant(Request $req, Response $res, array $args): Response
    {
        /** @var Secret $secret */
        $secret = BeanFactory::getBean('Secrets', $args['secretId']);
        # a missing secret answers like a forbidden one, so the response does not tell whether the id exists
        if (!$secret || !$secret->ACLAccess('edit')) {
            throw (new ForbiddenException('Forbidden to edit this secret.'))->setErrorCode('noRecordEdit');
        }

        $secret->revokeGrant($args['userId']);

        return $res->withJson($secret->toFreshRestArray());
    }

    /**
     * get the system-wide break glass recovery key's stored secrets-vault public key alone, so a newly
     * created secret can silently wrap a grant for it client-side - null if no break glass key is registered
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getBreakGlassPublicKey(Request $req, Response $res, array $args): Response
    {
        $publicKey = SpiceConfig::getInstance()->get('system.decryption_break_glass_public_key');
        return $res->withJson($publicKey ?: null);
    }

    /**
     * check whether the current user holds any decrypt grant, so the frontend can warn before they
     * delete their passkey - doing so orphans every wrapped DEK grant to it beyond recovery, since the
     * derived keypair depends entirely on that one physical credential
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    public function hasGrants(Request $req, Response $res, array $args): Response
    {
        $user = AuthenticationController::getInstance()->getCurrentUser();
        $db = DBManagerFactory::getInstance();
        $userIdQuoted = $db->quote($user->id);

        $count = $db->getOne("SELECT count(id) FROM secrets_users WHERE user_id = '$userIdQuoted' AND deleted = 0");
        return $res->withJson((int)$count > 0);
    }

    /**
     * check whether any secret currently carries a break glass grant, so the general settings screen
     * can warn before removing the system-wide break glass key - doing so permanently prevents that
     * recovery path for every secret already relying on it
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    public function hasBreakGlassGrants(Request $req, Response $res, array $args): Response
    {
        $db = DBManagerFactory::getInstance();
        $count = $db->getOne("SELECT count(id) FROM secrets WHERE break_glass_wrapped_dek IS NOT NULL AND deleted = 0");
        return $res->withJson((int)$count > 0);
    }
}
