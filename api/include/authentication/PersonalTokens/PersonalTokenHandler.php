<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\authentication\PersonalTokens;

use Exception;
use SpiceCRM\includes\authentication\APIKeyAuthenticate\APIKeyAuthenticate;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\TimeDate;

/**
 * manages the personal tokens a user hands over to an api user so that the api key of that api user may impersonate the user
 */
class PersonalTokenHandler
{
    /**
     * number of random bytes a personal token value consists of
     */
    private const TOKEN_BYTES = 32;

    /**
     * create a personal token of the given user, the clear text value is part of the result and is never stored
     * @param string $userId the user that may be impersonated with the token
     * @param string $createdById the user creating the token
     * @param string $tokenId the id of the new token
     * @param string|null $name a name to recognize the token by
     * @param string|null $expireOn expiry date time in the database format, null for a token that does not expire
     * @return array{id: string, name: string, date_entered: string, expire_on: ?string, created_by_id: string, value: string}
     * @throws Exception when the database insert fails or no random bytes are available
     */
    public static function create(string $userId, string $createdById, string $tokenId, ?string $name, ?string $expireOn): array
    {
        $value = bin2hex(random_bytes(self::TOKEN_BYTES));

        $token = [
            'id' => $tokenId,
            'date_entered' => TimeDate::getInstance()->nowDb(),
            'created_by_id' => $createdById,
            'expire_on' => empty($expireOn) ? null : $expireOn,
            'token' => APIKeyAuthenticate::encrypt($value),
            'user_id' => $userId,
            'name' => $name ?? '',
        ];

        DBManagerFactory::getInstance()->insertQuery('users_personal_tokens', $token);

        unset($token['token'], $token['user_id']);
        $token['value'] = $value;

        return $token;
    }

    /**
     * the personal tokens of the given user, without the token values
     * @param string $userId
     * @return array<int, array{id: string, name: string, date_entered: string, expire_on: ?string, created_by_id: string}>
     * @throws Exception when the query fails
     */
    public static function getForUser(string $userId): array
    {
        $db = DBManagerFactory::getInstance();
        $userId = $db->quote($userId);

        return $db->fetchAll("SELECT id, name, date_entered, expire_on, created_by_id FROM users_personal_tokens WHERE user_id = '$userId'") ?: [];
    }

    /**
     * delete a personal token of the given user
     * @param string $tokenId
     * @param string $userId only a token of this user is deleted
     * @return void
     * @throws NotFoundException when the user has no token with the given id
     * @throws Exception when the query fails
     */
    public static function delete(string $tokenId, string $userId): void
    {
        $db = DBManagerFactory::getInstance();
        $tokenId = $db->quote($tokenId);
        $userId = $db->quote($userId);

        if (!$db->fetchOne("SELECT id FROM users_personal_tokens WHERE id = '$tokenId' AND user_id = '$userId'")) {
            throw new NotFoundException('Personal token not found.');
        }

        $db->query("DELETE FROM users_personal_tokens WHERE id = '$tokenId' AND user_id = '$userId'");
    }

    /**
     * the id of the user the clear text token value belongs to, null when the token is unknown or expired
     * @param string $value
     * @return string|null
     * @throws Exception when the query fails
     */
    public static function getUserIdByToken(string $value): ?string
    {
        $db = DBManagerFactory::getInstance();
        $token = $db->quote(APIKeyAuthenticate::encrypt($value));
        $now = $db->quote(TimeDate::getInstance()->nowDb());

        $row = $db->fetchOne("SELECT user_id FROM users_personal_tokens WHERE token = '$token' AND (expire_on IS NULL OR expire_on > '$now')");

        return $row ? $row['user_id'] : null;
    }
}
