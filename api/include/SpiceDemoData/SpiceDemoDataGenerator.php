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
namespace SpiceCRM\includes\SpiceDemoData;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlWrapper;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SpiceUtils;

/**
 * Class SpiceDemoDataGenerator
 *
 * this class supports generation of demo data using mockaroo.com as a service
 * method names shall be written as in following pattern: generateModulename.
 * Example generateAccounts
 * the mockaroo API key is read from the config table, category demodata, name mockaroo_key
 * @package SpiceCRM\includes\SpiceDemoData
 */
class SpiceDemoDataGenerator
{

    /**
     * generate some Accounts
     * @throws ServiceUnavailableException when no mockaroo API key is configured or mockaroo does not deliver demo data
     */
    public function generateAccounts(){
        $accounts = $this->makeCall('accounts');
        foreach($accounts as $account){
            $seed = BeanFactory::getBean('Accounts');
            foreach($seed->field_defs as $fieldName => $fieldData){
                if(isset($account[$fieldName])){
                    $seed->{$fieldName} = $account[$fieldName];
                }
            }
            if(!empty($seed->id)){
                $seed->new_with_id = true;
            }

            // populate some default values
            $this->popuplateDefaults($seed);

            // save the bean
            $seed->save();
        }
    }

    /**
     * generate some Contacts
     * @throws ServiceUnavailableException when no mockaroo API key is configured or mockaroo does not deliver demo data
     */
    public function generateContacts(){
        $db = DBManagerFactory::getInstance();

        $contacts = $this->makeCall('contacts');
        foreach($contacts as $contact){
            $seed = BeanFactory::getBean('Contacts');
            foreach($seed->field_defs as $fieldName => $fieldData){
                if(isset($contact[$fieldName])){
                    $seed->{$fieldName} = $contact[$fieldName];
                }
            }
            if(!empty($seed->id)){
                $seed->new_with_id = true;
            }

            // populate some default values
            $this->popuplateDefaults($seed);

            // save the bean
            $seed->save();

            $seed->load_relationship('accounts');
            $account = $db->fetchByAssoc($db->limitQuery("SELECT id FROM accounts WHERE billing_address_country = " . $db->quoted($seed->primary_address_country) . " ORDER BY RAND()", 0, 1));
            $seed->accounts->add($account['id']);
        }
    }

    /**
     * generate some Consumers
     * @throws ServiceUnavailableException when no mockaroo API key is configured or mockaroo does not deliver demo data
     */
    public function generateConsumers(){
        $db = DBManagerFactory::getInstance();

        $contacts = $this->makeCall('consumers');
        foreach($contacts as $contact){
            $seed = BeanFactory::getBean('Consumers');
            foreach($seed->field_defs as $fieldName => $fieldData){
                if(isset($contact[$fieldName])){
                    $seed->{$fieldName} = $contact[$fieldName];
                }
            }
            if(!empty($seed->id)){
                $seed->new_with_id = true;
            }

            // populate some default values
            $this->popuplateDefaults($seed);

            // save the bean
            $seed->save();
        }
    }

    /**
     * generate some Leads
     * @throws ServiceUnavailableException when no mockaroo API key is configured or mockaroo does not deliver demo data
     */
    public function generateLeads(){
        $db = DBManagerFactory::getInstance();
        $leadTypes = ['b2b', 'b2c'];
        $randomType = rand(0,1);

        $leads = $this->makeCall('leads');
        foreach($leads as $lead){
            $seed = BeanFactory::getBean('Leads');
            foreach($seed->field_defs as $fieldName => $fieldData){
                if(isset($lead[$fieldName])){
                    $seed->{$fieldName} = $lead[$fieldName];
                }
            }
            if(!empty($seed->id)){
                $seed->new_with_id = true;
            }

            // set type
            $seed->lead_type = $leadTypes[$randomType];

            // populate some default values
            $this->popuplateDefaults($seed);

            // save the bean
            $seed->save();
        }
    }

    /**
     * generate some Opportunities
     */
    public function generateOpportunities(){
        $db = DBManagerFactory::getInstance();

        $opportunities = $this->makeOpportunities();
        foreach($opportunities as $opportunity){
            $seed = BeanFactory::getBean('Opportunities');
            foreach($seed->field_defs as $fieldName => $fieldData){
                if(isset($opportunity[$fieldName])){
                    $seed->{$fieldName} = $opportunity[$fieldName];
                }
            }
            if(!empty($seed->id)){
                $seed->new_with_id = true;
            }

            // populate some default values
            $this->popuplateDefaults($seed);

            // relate to random account
            $seed->load_relationship('accounts');
            $account = $db->fetchByAssoc($db->limitQuery("SELECT id, name FROM accounts WHERE deleted=0 ORDER BY RAND()", 0, 1));

            // save the bean
            $seed->name = $account['name'];
            $seed->save();

            $seed->accounts->add($account['id']);
        }
    }

    /**
     * generate data for opportunities
     * @return mixed
     */
    private function makeOpportunities(){
        $opportunities = [];
        $appListStrings = SpiceUtils::returnAppListStringsLanguage('en_us');
        for($i=0; $i < 50; $i++){
            $opportunity = [
                'amount' => round(mt_rand(25000, 150000), -3),
                'sales_stage' => array_rand($appListStrings['sales_stage_dom']),
                'probability' => round(mt_rand(10, 100), -1),
                'date_closed' => date('Y-m-d', strtotime( '+'.mt_rand(20,120).' days')),
                'opportunity_type' => array_rand($appListStrings['opportunity_type_dom']),
                'lead_source' => array_rand($appListStrings['lead_source_dom']),

            ];
            $opportunity['amount_systemcurrency'] = $opportunity['amount'];
            $opportunities[] = $opportunity;
        }
        return $opportunities;
    }

    /**
     * generate some Opportunities
     */
    public function generateServiceTickets(){
        $db = DBManagerFactory::getInstance();

        $tickets = $this->makeServiceTickets();
        foreach($tickets as $ticket){
            $seed = BeanFactory::getBean('ServiceTickets');
            foreach($seed->field_defs as $fieldName => $fieldData){
                if(isset($ticket[$fieldName])){
                    $seed->{$fieldName} = $ticket[$fieldName];
                }
            }
            if(!empty($seed->id)){
                $seed->new_with_id = true;
            }

            // populate some default values
            $this->popuplateDefaults($seed);

            // relate to random account
            $seed->load_relationship('accounts');
            $account = $db->fetchByAssoc($db->limitQuery("SELECT id, name FROM accounts WHERE deleted=0 ORDER BY RAND()", 0, 1));

            // relate to random contact
            $contact = $db->fetchByAssoc($db->limitQuery("SELECT contacts.id FROM contacts inner join accounts_contacts ac on ac.contact_id = contacts.id WHERE contacts.deleted=0 AND ac.deleted=0 AND ac.account_id=" . $db->quoted($account['id']) . " ORDER BY RAND()", 0, 1));
            if(!empty($contact)){
                $seed->parent_id = $contact['id'];
                $seed->parent_type = 'Contacts';
            }
            // save the bean
            $seed->description = "Lorem ipsum dolor sit amet, consetetur sadipscing elitr, sed diam nonumy eirmod tempor invidunt ut labore et dolore magna aliquyam erat, sed diam voluptua. At vero eos et accusam et justo duo dolores et ea rebum. Stet clita kasd gubergren, no sea takimata sanctus est Lorem ipsum dolor sit amet. Lorem ipsum dolor sit amet, consetetur sadipscing elitr, sed diam nonumy eirmod tempor invidunt ut labore et dolore magna aliquyam erat, sed diam voluptua. At vero eos et accusam et justo duo dolores et ea rebum. Stet clita kasd gubergren, no sea takimata sanctus est Lorem ipsum dolor sit amet.";
            $seed->account_id = $account['id'];
            $seed->name = $account['name'];
            $seed->save();

        }
    }

    /**
     * generate data for opportunities
     * @return mixed
     */
    private function makeServiceTickets(){
        $tickets = [];
        $appListStrings = SpiceUtils::returnAppListStringsLanguage('en_us');
        for($i=0; $i < 50; $i++){
            $ticket = [
                'serviceticket_type' => array_rand($appListStrings['serviceticket_type_dom']),
                'serviceticket_status' => array_rand($appListStrings['serviceticket_status_dom']),
            ];
            $tickets[] = $ticket;
        }
        return $tickets;
    }


    /**
     * generate some Calls
     */
    public function generateCalls(){
        $db = DBManagerFactory::getInstance();

        $calls = $this->makeCalls();
        foreach($calls as $call){
            $seed = BeanFactory::getBean('Calls');
            foreach($seed->field_defs as $fieldName => $fieldData){
                if(isset($call[$fieldName])){
                    $seed->{$fieldName} = $call[$fieldName];
                }
            }
            if(!empty($seed->id)){
                $seed->new_with_id = true;
            }

            // populate some default values
            $this->popuplateDefaults($seed);


            // save the bean
            $seed->name = $call['name'];
            $seed->save();

            // relate to random account
            if($seed->load_relationship('accounts')){
                $account = $db->fetchByAssoc($db->limitQuery("SELECT id, name FROM accounts WHERE deleted=0 ORDER BY RAND()", 0, 1));
                $seed->accounts->add($account['id']);
            }
            if($seed->load_relationship('contacts')){
                $contact = $db->fetchByAssoc($db->limitQuery("SELECT id, first_name, last_name FROM contacts WHERE deleted=0 ORDER BY RAND()", 0, 1));
                $seed->contacts->add($contact['id']);;
            }
        }
    }

    /**
     * generate data for calls
     * @return mixed
     */
    private function makeCalls(){
        $calls = [];
        $appListStrings = SpiceUtils::returnAppListStringsLanguage('en_us');
        for($i=0; $i < 20; $i++){
            $randomDate = date('Y-m-d H:i:s', strtotime( '+'.mt_rand(20,120).' days'.'+'.mt_rand(0,24).'hours'));
            $call = [
                'name' => ['Meeting', 'Discuss request', 'Purchase order', 'Marketing meeting'][rand(0,3)],
                'date_start' => $randomDate,
                'date_end'=> date('Y-m-d H:i:s', strtotime($randomDate .'+ 15 minutes')),
                'status' => array_rand($appListStrings['call_status_dom']),
                'direction' => array_rand($appListStrings['call_direction_dom']),

            ];
            $calls[] = $call;
        }
        return $calls;
    }

    /**
     * generate some meetings
     */
    public function generateMeetings(){
        $db = DBManagerFactory::getInstance();

        $meetings = $this->makeMeetings();
        foreach($meetings as $meeting){
            $seed = BeanFactory::getBean('Meetings');
            foreach($seed->field_defs as $fieldName => $fieldData){
                if(isset($meeting[$fieldName])){
                    $seed->{$fieldName} = $meeting[$fieldName];
                }
            }
            if(!empty($seed->id)){
                $seed->new_with_id = true;
            }

            // populate some default values
            $this->popuplateDefaults($seed);


            // save the bean
            $seed->name = $meeting['name'];
            $seed->save();

            // relate to random account
            if($seed->load_relationship('accounts')){
                $account = $db->fetchByAssoc($db->limitQuery("SELECT id, name FROM accounts WHERE deleted=0 ORDER BY RAND()", 0, 1));
                $seed->accounts->add($account['id']);
            }
            if($seed->load_relationship('contacts')){
                $contact = $db->fetchByAssoc($db->limitQuery("SELECT id, first_name, last_name FROM contacts WHERE deleted=0 ORDER BY RAND()", 0, 1));
                $seed->contacts->add($contact['id']);;
            }
        }
    }

    /**
     * generate data for meetings
     * @return mixed
     */
    private function makeMeetings(){
        $meetings = [];
        $appListStrings = SpiceUtils::returnAppListStringsLanguage('en_us');
        for($i=0; $i < 20; $i++){
            $randomDate = date('Y-m-d H:i:s', strtotime( '+'.mt_rand(20,120).' days'.'+'.mt_rand(0,24).'hours'));
            $meeting = [
                'name' => ['Contract negotiations', 'CRM Setup', 'Purchase offer agreement', 'Sales meeting'][rand(0,3)],
                'location' => 'Vienna',
                'date_start' => $randomDate,
                'date_end'=> date('Y-m-d H:i:s', strtotime($randomDate .'+ 1 hour')),
                'status' => array_rand($appListStrings['meeting_status_dom']),
            ];
            $meetings[] = $meeting;
        }
        return $meetings;
    }

    /**
     * populate default bean properties
     * @param $seed
     */
    private function  popuplateDefaults(&$seed){
        $current_user = AuthenticationController::getInstance()->getCurrentUser();

        $seed->assigned_user_id = $current_user->id;
    }

    /**
     * fetch a list of demo records of the given mockaroo API
     * @param string $api name of the mockaroo API, e.g. accounts
     * @return array
     * @throws ServiceUnavailableException when no API key is configured or mockaroo does not deliver a list of records
     */
    private function makeCall(string $api): array
    {
        $key = SpiceConfig::getInstance()->get('demodata.mockaroo_key');
        if (empty($key)) {
            throw new ServiceUnavailableException('No mockaroo API key configured (config table: category demodata, name mockaroo_key).');
        }

        $response = SpiceCurlWrapper::getRequest("https://my.api.mockaroo.com/$api.json")
            ->setRouteAlias('mockaroo_demodata')
            ->setQueryParams(['key' => $key])
            ->send();

        $records = $response->getJsonResponse();
        if ($response->getHttpCode() != 200 || !is_array($records)) {
            throw new ServiceUnavailableException("mockaroo did not deliver demo data for $api (HTTP {$response->getHttpCode()}).");
        }

        return $records;
    }
}
