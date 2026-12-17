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
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionary;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinition;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDefinitions;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;

/**
 * handles the dictioonary definitions
 *
 * Class SpiceDictionaryDefinitionsController
 */
class SpiceDictionaryDefinitionsController
{
    /**
     * seconds granted to a reshuffle, a rebuild copies every record of the table and needs more than the default
     */
    const RESHUFFLE_TIME_LIMIT = 900;


    /**
     * posts a Dictionary Definition
     *
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     */
    public function postDictionaryDefinition(Request $req, Response $res, array $args): Response
    {
        // get the body
        $body = $req->getParsedBody();

        SpiceDictionaryDefinitions::getInstance()->addDefinition($body);

        SpiceDictionary::getInstance()->clearSessionCache();

        return $res->withJson((new SpiceDictionaryDefinition($args['id']))->getDefinition());
    }

    /**
     * posts a Dictionary Definition
     *
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     */
    public function deleteDictionaryDefinition(Request $req, Response $res, array $args): Response
    {
        $params = $req->getQueryParams();

        $deleted = (new SpiceDictionaryDefinition($args['id']))->delete($params['drop'] == '1');

        SpiceDictionary::getInstance()->clearSessionCache();

        return $res->withJson($deleted);
    }

    /**
     * activates a Dictionary Definition
     *
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     */
    public function activateDictionaryDefinition(Request $req, Response $res, array $args): Response
    {
        $success = (new SpiceDictionaryDefinition($args['id']))->activate();

        SpiceDictionary::getInstance()->clearSessionCache();

        return $res->withJson($success);
    }

    /**
     * deactivates a Dictionary Definition
     *
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     */
    public function deactivateDictionaryDefinition(Request $req, Response $res, array $args): Response
    {
        $params = $req->getQueryParams();

        $success = (new SpiceDictionaryDefinition($args['id']))->deactivate();

        SpiceDictionary::getInstance()->clearSessionCache();

        return $res->withJson($success);
    }

    /**
     * repairs a Dictionary Definition
     *
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     */
    public function repairDictionaryDefinition(Request $req, Response $res, array $args): Response
    {
        $sql = (new SpiceDictionaryDefinition($args['id']))->repair();

        SpiceDictionary::getInstance()->clearSessionCache();

        return $res->withJson(['success' => true, 'sql' => $sql]);
    }

    /**
     * reshuffles a Dictionary Definition
     *
     * @param $req
     * @param $res
     * @param $args
     * @return mixed
     */
    /**
     * returns what the reshuffle confirmation dialog needs: the table name, whether the table exists,
     * the number of records it holds and whether the driver can reorder the columns in place
     * @param Request $req
     * @param Response $res
     * @param array $args
     */
    public function getDictionaryDefinitionReshuffleInfo(Request $req, Response $res, array $args): Response
    {
        return $res->withJson((new SpiceDictionaryDefinition($args['id']))->getReshuffleInfo());
    }

    public function reshuffleDictionaryDefinition(Request $req, Response $res, array $args): Response
    {
        set_time_limit(self::RESHUFFLE_TIME_LIMIT);

        $definition = new SpiceDictionaryDefinition($args['id']);

        # a driver that can reposition a column in place implements reshuffleFields(), so use it directly.
        # a failure there is reported as such rather than falling through to the destructive rebuild
        if (method_exists(DBManagerFactory::getInstance(), 'reshuffleFields')) {
            return $res->withJson(['success' => $definition->reshuffle($req->getParsedBody()), 'rebuilt' => false]);
        }

        # postgres and oracle cannot reorder columns, so the table is rebuilt from the dictionary
        return $res->withJson(['success' => $definition->rebuildInDictionaryOrder(), 'rebuilt' => true]);
    }

    /**
     * repair template related dictionaries
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     * @throws
     */
    public function repairTemplateRelatedDictionaries(Request $req, Response $res, array $args): Response
    {
        $sql = (new SpiceDictionaryDefinition($args['id']))->repairRelatedDictionaries();

        SpiceDictionary::getInstance()->clearSessionCache();

        return $res->withJson(['success' => true, 'sql' => $sql]);
    }
}
