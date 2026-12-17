<?php
/*********************************************************************************
* This file is part of SpiceCRM. SpiceCRM is an enhancement of SugarCRM Community Edition
* and is developed by SpiceCRM Flexco. All rights are (c) 2016 by SpiceCRM Flexco.
* You can contact us at info@spicecrm.io
*
* SpiceCRM is free software: you can redistribute it and/or modify
* it under the terms of the GNU General Public License as published by
* the Free Software Foundation, either version 3 of the License, or
* (at your option) any later version
*
* The interactive user interfaces in modified source and object code versions
* of this program must display Appropriate Legal Notices, as required under
* Section 5 of the GNU Affero General Public License version 3.
*
* In accordance with Section 7(b) of the GNU Affero General Public License version 3,
* these Appropriate Legal Notices must retain the display of the "Powered by
* SugarCRM" logo. If the display of the logo is not reasonably feasible for
* technical reasons, the Appropriate Legal Notices must display the words
* "Powered by SugarCRM".
*
* SpiceCRM is distributed in the hope that it will be useful,
* but WITHOUT ANY WARRANTY; without even the implied warranty of
* MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
* GNU General Public License for more details.
* You should have received a copy of the GNU General Public License
* along with this program.  If not, see <http://www.gnu.org/licenses/>.
********************************************************************************/

namespace SpiceCRM\includes\SpiceDictionary\api\controllers;

use Exception;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinitions;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\utils\SecurityUtils;
use SpiceCRM\includes\utils\SpiceUtils;

/**
 * handles ad-hoc where-clause queries against dictionary definition tables
 *
 * Class SpiceDictionaryQueryController
 * @package SpiceCRM\includes\SpiceDictionary\api\controllers
 */
class SpiceDictionaryQueryController
{
    /**
     * tables that must never be queried directly through this ad-hoc query endpoint
     */
    public const FORBIDDEN_TABLES = ['config', 'sysdictionaryquerylogs', 'users', 'users_audit', 'user_2fa_codes', 'user_2fa_codes_audit', 'users_password_tokens'];

    /**
     * maximum number of records that may be returned by queryDictionaryDefinitionRecords
     */
    private const MAX_RECORDS = 25;

    /**
     * counts the rows in the table for the given dictionary definition that match a user supplied where clause
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException
     * @throws NotFoundException
     * @throws ForbiddenException
     * @throws DatabaseException
     */
    public function queryDictionaryDefinition(Request $req, Response $res, array $args): Response
    {
        $definition = SpiceDictionaryDefinitions::getInstance()->getDefinitionById($args['defId']);
        if (!$definition) {
            throw new NotFoundException('dictionary definition not found');
        }

        $this->assertTableIsQueryable($definition['tablename']);

        $where = trim((string)($req->getParsedBody()['where'] ?? ''));
        $this->assertWhereClauseIsSafe($where);

        $db = DBManagerFactory::getInstance();
        // dieOnError so an invalid where clause surfaces the real SQL error to the caller
        // instead of silently returning false
        $count = (int)$db->getOne("SELECT COUNT(*) FROM {$definition['tablename']} WHERE $where", true);

        $encryptedWhere = SecurityUtils::encrypt($where, $this->buildEncryptionPassphrase($args['defId']));

        $this->logDictionaryQuery($args['defId'], $where, $count, false);

        return $res->withJson(['count' => $count, 'encryptedwhere' => $encryptedWhere]);
    }

    /**
     * returns the full records for the given dictionary definition that match a previously encrypted where clause
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException
     * @throws NotFoundException
     * @throws ForbiddenException
     * @throws DatabaseException
     */
    public function queryDictionaryDefinitionRecords(Request $req, Response $res, array $args): Response
    {
        $definition = SpiceDictionaryDefinitions::getInstance()->getDefinitionById($args['defId']);
        if (!$definition) {
            throw new NotFoundException('dictionary definition not found');
        }

        $this->assertTableIsQueryable($definition['tablename']);

        $encryptedWhere = (string)($req->getParsedBody()['where'] ?? '');
        if ($encryptedWhere === '') {
            throw new BadRequestException('where clause must not be empty');
        }

        $where = SecurityUtils::decrypt($encryptedWhere, $this->buildEncryptionPassphrase($args['defId']));
        if ($where === false) {
            throw new BadRequestException('where clause could not be decrypted');
        }
        $where = trim((string)$where);
        $this->assertWhereClauseIsSafe($where);

        $db = DBManagerFactory::getInstance();

        $count = (int)$db->getOne("SELECT COUNT(*) FROM {$definition['tablename']} WHERE $where", true);
        if ($count > self::MAX_RECORDS) {
            throw new BadRequestException("query would return $count records, more than the maximum of " . self::MAX_RECORDS);
        }

        $records = $db->fetchAll("SELECT * FROM {$definition['tablename']} WHERE $where", true) ?: [];

        $this->logDictionaryQuery($args['defId'], $where, count($records), true, $records);

        return $res->withJson(['records' => $records]);
    }

    /**
     * logs a dictionary query request to sysdictionaryquerylogs
     *
     * @param string $definitionId
     * @param string $where
     * @param int $resultCount
     * @param bool $withDetails
     * @param array|null $records
     * @throws Exception
     */
    private function logDictionaryQuery(string $definitionId, string $where, int $resultCount, bool $withDetails, ?array $records = null): void
    {
        $db = DBManagerFactory::getInstance();
        $currentUser = AuthenticationController::getInstance()->getCurrentUser();

        $id = $db->quote(SpiceUtils::createGuid());
        $queryDate = $db->quote(date('Y-m-d H:i:s'));
        $userId = $db->quote($currentUser->id ?? '');
        $whereClause = $db->quote($where);
        $recordDetails = $records !== null ? "'" . $db->quote(json_encode($records)) . "'" : 'NULL';

        $db->query("INSERT INTO sysdictionaryquerylogs (id, query_date, dictionarydefinition_id, user_id, whereclause, resultcount, resultdetails, recorddetails) VALUES ('$id', '$queryDate', '{$db->quote($definitionId)}', '$userId', '$whereClause', $resultCount, " . ($withDetails ? 1 : 0) . ", $recordDetails)");
    }

    /**
     * builds the passphrase used to encrypt/decrypt the where clause, from the current user id,
     * the system's encryption passphrase and the dictionary definition id
     *
     * @param string $defId
     * @return string
     * @throws \SpiceCRM\includes\ErrorHandlers\Exception
     */
    private function buildEncryptionPassphrase(string $defId): string
    {
        $currentUser = AuthenticationController::getInstance()->getCurrentUser();

        return md5($currentUser->id . SecurityUtils::getPassphrase() . $defId);
    }

    /**
     * checks that the given table is not on the list of tables that must not be queried directly
     *
     * @param string $tablename
     * @throws ForbiddenException
     */
    private function assertTableIsQueryable(string $tablename): void
    {
        if (in_array($tablename, self::FORBIDDEN_TABLES, true)) {
            throw new ForbiddenException("querying table $tablename directly is not allowed");
        }
    }

    /**
     * checks that the given string is a plain where clause and does not contain any other SQL statements
     *
     * @param string $where
     * @throws BadRequestException
     */
    private function assertWhereClauseIsSafe(string $where): void
    {
        if ($where === '') {
            throw new BadRequestException('where clause must not be empty');
        }

        // reject statement separators and comment markers that could be used to terminate
        // the intended query or comment out the rest of it
        if (preg_match('/;|--|#|\/\*|\*\//', $where)) {
            throw new BadRequestException('where clause contains invalid characters');
        }

        // only allow the characters that are needed to express a filter condition
        if (!preg_match('/^[a-zA-Z0-9_.,\'"\s=<>!()%\-\+\/\*]*$/', $where)) {
            throw new BadRequestException('where clause contains invalid characters');
        }

        // reject keywords that would turn this into anything other than a single filter condition
        $forbiddenKeywords = [
            'SELECT', 'INSERT', 'UPDATE', 'DELETE', 'DROP', 'ALTER', 'CREATE', 'TRUNCATE',
            'GRANT', 'REVOKE', 'EXEC', 'EXECUTE', 'UNION', 'MERGE', 'REPLACE', 'CALL',
            'ATTACH', 'DETACH', 'PRAGMA', 'INTO', 'OUTFILE', 'DUMPFILE', 'LOAD_FILE',
            'BENCHMARK', 'SLEEP',
        ];
        foreach ($forbiddenKeywords as $keyword) {
            if (preg_match('/(?<![a-zA-Z0-9_])' . $keyword . '(?![a-zA-Z0-9_])/i', $where)) {
                throw new BadRequestException("where clause contains a forbidden keyword: $keyword");
            }
        }
    }

}
