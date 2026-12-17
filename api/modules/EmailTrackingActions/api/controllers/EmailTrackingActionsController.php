<?php

namespace SpiceCRM\modules\EmailTrackingActions\api\controllers;


use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\extensions\modules\LandingPages\LandingPage;
use SpiceCRM\extensions\modules\NewsletterLogs\NewsletterLog;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SecurityUtils;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\CampaignLog\CampaignLog;
use SpiceCRM\modules\EmailAddresses\EmailAddress;
use SpiceCRM\modules\Emails\Email;
use SpiceCRM\modules\EmailTrackingActions\EmailTracking;
use SpiceCRM\modules\EmailTrackingActions\EmailTrackingUserAgent;

class EmailTrackingActionsController
{
    /** handles tracking url logging and redirect
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException
     */
    public function handleTrackingLink(Request $req, Response $res, array $args): Response
    {
        $data = EmailTracking::decodeTrackingID($args['key']);

        if (!$data) {
            throw new BadRequestException('Failed to decrypt key');
        }

        $trackingLink = BeanFactory::getBean('EmailTrackingLinks', $data['EmailTrackingLinks']);
        $this->logTrackingAction($data, 'link', false);

        return $res->withHeader('Location', $trackingLink->url)
            ->withStatus(302);
    }

    /**
     * handles logging of email opening
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException
     */
    public function handleTrackingPixel(Request $req, Response $res, array $args): Response
    {
        $data = EmailTracking::decodeTrackingID($args['key']);

        if ($data) {
            $this->logTrackingAction($data, 'opened', false);
        }

        // return an image - 1x1 transparent pixel
        //$res->getBody()->write(base64_decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z/C/HgAGgwJ/lK3Q6wAAAABJRU5ErkJggg=="));
        $res->getBody()->write(base64_decode("R0lGODlhAQABAIAAANvf7wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw=="));
        return $res->withHeader('Content-Type', 'image/gif');
    }

    /**
     * handles unsubscribe, a link scanner following the link gets the same answer without unsubscribing the recipient
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException|Exception
     */
    public function handleUnsubscribe(Request $req, Response $res, array $args): Response
    {
        $data = EmailTracking::decodeTrackingID($args['key']);

        if (!$data) {
            throw new BadRequestException('Failed to decrypt key');
        }

        // a mail gateway checking the link before it lets the recipient through must not unsubscribe the recipient
        $isScanner = EmailTrackingUserAgent::isScanner($req->getHeaderLine('User-Agent'));

        if (!$isScanner) $this->logTrackingAction($data, 'unsubscribe');

        // get the email seed
        /** @var Email | CampaignLog | NewsletterLog $seed */
        $seed = BeanFactory::getBean($data['ParentType'], $data['ParentId']);

        if (!$seed) {
            new NotFoundException('Email or CampaignLog or NewsletterLog not found');
        }

        if (!$isScanner) {
            $this->setEmailToOptedOut($seed);

            // unsubscribe from all newsletters if subscribed
            $this->unsubscribeFromNewsletters($seed);
        }

        $redirectUrl = $this->getEmailTrackingRedirectUrl('unsubscribe_redirect_url', $seed);

        if (!empty($redirectUrl)) {
            return $res->withHeader('Location', $redirectUrl)->withStatus(302);
        }

        // load the unsub landingpage content
        /** @var LandingPage $landingPage */
        $landingPage = BeanFactory::getBean('LandingPages', SpiceConfig::getInstance()->get('emailtracking.unsubscribelandingpage'));
        if ($landingPage && SpiceConfig::getInstance()->get('emailtracking.unsubscribelandingpage') && $landingPage->retrieve(SpiceConfig::getInstance()->get('emailtracking.unsubscribelandingpage'))) {
            $lpContent = $landingPage->parse($seed);
        } else {
            $lpContent['content'] = 'unsubscribed';
        }


        $res->getBody()->write($lpContent['content']);
        return $res->withHeader('Content-Type', 'text/html');
    }


    /**
     * handles newsletter unsubscribe, a link scanner following the link gets the same answer without unsubscribing the recipient
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException|Exception
     */
    public function handleNewsletterUnsubscribe(Request $req, Response $res, array $args): Response
    {
        $data = EmailTracking::decodeTrackingID($args['key']);

        if (!$data) {
            throw new BadRequestException('Failed to decrypt key');
        }

        // a mail gateway checking the link before it lets the recipient through must not unsubscribe the recipient
        $isScanner = EmailTrackingUserAgent::isScanner($req->getHeaderLine('User-Agent'));

        if (!$isScanner) $this->logTrackingAction($data, 'newsletterunsubscribe');

        // get the email seed
        /** @var Email | CampaignLog | NewsletterLog $seed */
        $seed = BeanFactory::getBean($data['ParentType'], $data['ParentId']);

        if (!$seed) {
            new NotFoundException('Email or CampaignLog or NewsletterLog not found');
        }

        if (!$isScanner && $seed->_module = 'NewsletterLogs') {
            $recipient = BeanFactory::getBean($seed->target_type, $seed->target_id);
            BeanFactory::getBean('Newsletters')->handleUnsubscribeAction($seed->newsletter_id, $recipient->id);
        }

        $redirectUrl = $this->getEmailTrackingRedirectUrl('unsubscribe_redirect_url', $seed);

        if (!empty($redirectUrl)) {
            return $res->withHeader('Location', $redirectUrl)->withStatus(302);
        }

        // load the unsub landingpage content
        /** @var LandingPage $landingPage */
        $landingPage = BeanFactory::getBean('LandingPages', SpiceConfig::getInstance()->get('emailtracking.unsubscribelandingpage'));
        if ($landingPage && SpiceConfig::getInstance()->get('emailtracking.unsubscribelandingpage') && $landingPage->retrieve(SpiceConfig::getInstance()->get('emailtracking.unsubscribelandingpage'))) {
            $lpContent = $landingPage->parse($seed);
        } else {
            $lpContent['content'] = 'unsubscribed';
        }

        $res->getBody()->write($lpContent['content']);
        return $res->withHeader('Content-Type', 'text/html');
    }

    /**
     * handles adding the recipient to the suppression list of the campaign, a link scanner following the link gets the same answer without suppressing the recipient
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException when the key cannot be decrypted
     * @throws Exception
     */
    public function handleCampaignSuppression(Request $req, Response $res, array $args): Response
    {
        $data = EmailTracking::decodeTrackingID($args['key']);

        if (!$data) {
            throw new BadRequestException('Failed to decrypt key');
        }

        // a mail gateway checking the link before it lets the recipient through must not suppress the recipient
        $isScanner = EmailTrackingUserAgent::isScanner($req->getHeaderLine('User-Agent'));

        if (!$isScanner) $this->logTrackingAction($data, 'suppression');

        // get the email seed
        /** @var Email | CampaignLog | NewsletterLog $seed */
        $seed = BeanFactory::getBean($data['ParentType'], $data['ParentId']);

        if (!$seed) {
            new NotFoundException('Email or CampaignLog or NewsletterLog not found');
        }

        if (!$isScanner && $seed->_module = 'CampaignLog') {
            BeanFactory::getBean('Campaigns')->addToSuppressionList($seed->campaign_id, $seed->target_type, $seed->target_id);
        }

        $redirectUrl = $this->getEmailTrackingRedirectUrl('suppression_redirect_url', $seed);

        if (!empty($redirectUrl)) {
            return $res->withHeader('Location', $redirectUrl)->withStatus(302);
        }

        // load the unsub landingpage content
        /** @var LandingPage $landingPage */
        $landingPage = BeanFactory::getBean('LandingPages', SpiceConfig::getInstance()->get('emailtracking.suppressionlandingpage'));
        if ($landingPage && SpiceConfig::getInstance()->get('emailtracking.suppressionlandingpage') && $landingPage->retrieve(SpiceConfig::getInstance()->get('emailtracking.suppressionlandingpage'))) {
            $lpContent = $landingPage->parse($seed);
        } else {
            $lpContent['content'] = 'suppression';
        }

        $res->getBody()->write($lpContent['content']);
        return $res->withHeader('Content-Type', 'text/html');
    }

    public function getEmailTrackingRedirectUrl($key, $seed)
    {
        $redirectUrl = SpiceConfig::getInstance()->get('emailtracking.' . $key);

        switch ($seed->_module) {
            case 'NewsletterLogs':
                $bean = BeanFactory::getBean('Newsletters', $seed->newsletter_id);
                break;
            case 'CampaignLog':
                $bean = BeanFactory::getBean('CampaignTasks', $seed->campaigntask_id);
                break;
            case 'Emails':
                $bean = $seed;
                break;
        }

        $mailbox = BeanFactory::getBean('Mailboxes', $bean->mailbox_id);
        $redirectUrl = $mailbox->$key ?: $redirectUrl;

        if(str_contains($redirectUrl, '{refid}')){
            return str_replace('{refid}', EmailTracking::encodeTrackingID("ParentType:$seed->_module:ParentId:$seed->id"), $redirectUrl);
        }

        return $redirectUrl;
    }

    /**
     * handle marketing action
     * @throws BadRequestException
     * @throws NotFoundException
     */
    public function handleMarketingAction(Request $req, Response $res, array $args): Response
    {
        $decrypted = $this->decryptEncryptionKey(base64_decode($args['key']));

        if (!$decrypted) {
            throw new BadRequestException('Failed to decrypt key');
        }
        $chunks = array_chunk(preg_split('/(:|:)/', $decrypted), 2);
        $data = array_combine(array_column($chunks, 0), array_column($chunks, 1));

        if (!array_key_exists('MarketingActions', $data) || empty($data['MarketingActions'])) {
            throw new BadRequestException('Missing url params');
        }

        /** @var Email $email */
        $email = BeanFactory::getBean('Emails', $data['Emails']);
        /** @var SpiceBean $marketingAction */
        $marketingAction = BeanFactory::getBean('MarketingActions', $data['MarketingActions']);

        if (!$email) {
            throw (new NotFoundException('Record not found.'))->setLookedFor(['id' => $data['Emails'], 'module' => 'Emails']);
        }
        switch ($marketingAction->name) {
            case "optin":
                $this->setEmailToOptedIn($email);
                break;
            case "optout":
                $this->setEmailToOptedOut($email);
                break;
            default:
                $email->handleEvent($marketingAction->name);
                break;
        }


        return $res->withJson(['redirectUrl' => $this->getRedirectUrl($marketingAction, $email->id)]);
    }

    /**
     * decrypts the key
     * @param $key
     */
    private function decryptEncryptionKey($key)
    {
        return SecurityUtils::decrypt($key);
    }


    /**
     * generate redirect url from the marketing action
     * @param SpiceBean $marketingAction
     * @param string $emailId
     * @return string
     */
    private function getRedirectUrl(SpiceBean $marketingAction, string $emailId): string
    {
        switch ($marketingAction->redirect_type) {
            case 'landing_page':
                $landingPageId = $marketingAction->redirect_url;
                $url = SpiceConfig::getInstance()->config['landingpage']['base_url'];
                return "$url/#/0/$landingPageId/$emailId";
            case 'url':
            default:
                return $marketingAction->redirect_url;
        }
    }

    /**
     * sets the optin status of a recipient's email address to opted in
     * @param $email SpiceBean
     * @return bool
     * @throws BadRequestException
     */
    private function setEmailToOptedIn($email): bool
    {
        return $this->setEmailOptinStatus($email, 'opted_in');
    }

    public function setEmailOptinStatus($bean, string $status): bool
    {
        switch ($bean->_module) {
            case 'Emails':
                $recipient = BeanFactory::getBean($bean->parent_type, $bean->parent_id);
                $emailAddresses = $recipient->get_linked_beans('email_addresses');
                foreach ($emailAddresses as $address) {
                    foreach ($bean->to() as $emailAddress) {
                        if ($address->email_address == $emailAddress['email']) {
                            if (EmailAddress::setOptInStatus($recipient, $address, $status)) {
                                return true;
                            } else {
                                throw new BadRequestException('could not set the opt-in status for this address');
                            }
                        }
                    }
                }
                break;
            case 'CampaignLog':
            case 'NewsletterLogs':
                $recipient = BeanFactory::getBean($bean->target_type, $bean->target_id);
                $recipient->load_relationship('email_addresses');

                $emailAddress = BeanFactory::getBean('EmailAddresses')->getEmailAddressForBean($recipient, $bean->email_addr_bean_rel_id);

                if (EmailAddress::setOptInStatus($recipient, $emailAddress, $status)) {
                    return true;
                } else {
                    throw new BadRequestException('could not set the opt-in status for this address');
                }
                break;
        }
        return true;
    }

    public function unsubscribeFromNewsletters($seed)
    {

        $newsletter = BeanFactory::getBean('Newsletters');
        switch ($seed->_module) {
            case 'Emails':
                $recipient = BeanFactory::getBean($seed->parent_type, $seed->parent_id);
                break;
            case 'CampaignLog':
            case 'NewsletterLogs':
                $recipient = BeanFactory::getBean($seed->target_type, $seed->target_id);
                break;
        }
        $newsletter->unsubscribeTargetFromAllNewsletters($recipient->id);
    }

    /**
     * this is done in the email addresses class
     * @deprecated
     * */
/*    public function getEmailAddress(SpiceBean $person, $emailAddrBeanRelId): ?EmailAddress
    {
        $db = DBManagerFactory::getInstance();
//        $emailAddrBeanRelId = $db->getOne("SELECT email_addr_bean_rel_id from prospect_lists_prospects WHERE prospect_list_id = '$listId' AND related_id ='$person->id' AND deleted = 0");

        // fallback
        if (empty($emailAddrBeanRelId)) {
            return !$person->email1 ? null : BeanFactory::newBean('EmailAddresses')->retrieve_by_string_fields(['email_address' => $person->email1]);
        }

        $q = "SELECT eabr.* FROM email_addr_bean_rel eabr where eabr.id ='{$emailAddrBeanRelId}' and eabr.bean_id ='$person->id' and eabr.deleted = 0";
        $row = $db->fetchOne($q);

        return BeanFactory::getBean('EmailAddresses', $row['email_address_id']);
    }*/

    /**
     * sets the optin status of a recipient's email address to opted out
     * @param $email SpiceBean
     * @return bool
     * @throws BadRequestException
     */
    private function setEmailToOptedOut($email): bool
    {
        return $this->setEmailOptinStatus($email, 'opted_out');
    }

    /**
     * sets the optin status of the provided email address to 'pending'
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws \Exception
     */
    public function handleSubscription(Request $req, Response $res, array $args): Response
    {
        $body = $req->getParsedBody();
        $beanAndAddress = $this->findBeanByPrimaryEmailAddress($body['emailAddress']);
        # what if there is no Bean?
        if ($beanAndAddress['bean']) {
            EmailAddress::setOptInStatus($beanAndAddress['bean'], $beanAndAddress['emailAddress'], 'pending');
        }

        return $res->withJson(['success' => true]);
    }

    /**
     * saves the tracking action, only if it's not already saved
     * @param $data
     * @param $action
     */
    private function logTrackingAction($data, $action, $once = true)
    {
        $trackedAction = BeanFactory::getBean('EmailTrackingActions');
        if (!$once || !$trackedAction->retrieve_by_string_fields(['parent_type' => $data['ParentType'], 'parent_id' => $data['ParentId'], 'action' => $action], true, false)) {
            $trackedAction = BeanFactory::newBean('EmailTrackingActions');
            $trackedAction->parent_type = $data['ParentType'];
            $trackedAction->parent_id = $data['ParentId'];
            $trackedAction->action = $action;
            $trackedAction->user_agent = $_SERVER['HTTP_USER_AGENT'];
            $trackedAction->ip_address = SpiceUtils::getClientIP();
            //check if the link is here
            if (array_key_exists('EmailTrackingLinks', $data) && !empty($data['EmailTrackingLinks'])) {
                $trackedAction->emailtrackinglink_id = $data['EmailTrackingLinks'];
            }
            $trackedAction->emailaddress_id = $this->getEmailAddressId($data);

            $trackedAction->save();

            if ($data['ParentType'] && $data['ParentId']) {
                switch ($action) {
                    case 'opened':
                    case 'clicked':
                    case 'link':
                    case 'unsubscribe':
                    case 'newsletterunsubscribe':
                    case 'doubleoptin':
                        // set the email to opened
                        $seed = BeanFactory::getBean($data['ParentType'], $data['ParentId']);
                        if ($seed) {
                            switch ($data['ParentType']) {
                                case 'NewsletterLogs':
                                case 'CampaignLog':
                                    $seed->activity_type = $action;
                                    $seed->activity_date = TimeDate::getInstance()->nowDb();
                                    break;
                                default;
                                    $seed->status = $action;
                                    break;
                            }

                            $seed->save();
                        }
                        break;
                }
            }
        }
    }
    public function getEmailAddressId($data){
        $db = DBManagerFactory::getInstance();
        $bean = BeanFactory::getBean($data['ParentType'], $data['ParentId']);
        switch ($bean->_module){
            case 'Emails':
                $emailAddressId = $db->fetchOne("SELECT email_address_id FROM emails_email_addr_rel where email_id ='{$bean->id}' and address_type = 'to' and deleted = 0");
                break;
            case 'NewsletterLogs':
            case 'CampaignLog':
                $emailAddressId = $db->fetchOne("SELECT email_address_id FROM email_addr_bean_rel eabr where eabr.id ='{$bean->email_addr_bean_rel_id}' and eabr.deleted = 0");
        }
        return $emailAddressId['email_address_id'];
    }
    /**
     * finds the bean by searching the primary email address in the email-bean relationship table
     * Delivers an array containing the found bean and the email address instances
     * @param $emailAddress string
     * @return array
     */
    private function findBeanByPrimaryEmailAddress($emailAddress): array
    {
        $db = DBManagerFactory::getInstance();
        $q = "SELECT * FROM email_addr_bean_rel eabl INNER JOIN email_addresses ea ON ea.id = eabl.email_address_id ";
        $q .= "WHERE ea.email_address = '$emailAddress' and eabl.deleted = 0 and eabl.primary_address = 1";
        $query = $db->query($q);
        while ($row = $db->fetchByAssoc($query)) {
            $result['bean'] = BeanFactory::getBean($row['bean_module'], $row['bean_id']);
            $result['emailAddress'] = BeanFactory::getBean('EmailAddresses', $row['email_address_id']);
        }
        return $result;
    }

    /**
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException
     * @throws Exception
     *
     */
    public function handleDoubleOptin(Request $req, Response $res, array $args): Response
    {
        $data = EmailTracking::decodeTrackingID($args['key']);

        if (!$data) {
            throw new BadRequestException('Failed to decrypt key');
        }

        $this->logTrackingAction($data, 'doubleoptin');

        // get the email seed
        /** @var Email | CampaignLog | NewsletterLog $seed */
        $seed = BeanFactory::getBean($data['ParentType'], $data['ParentId']);

        $this->setEmailToOptedIn($seed);

        $redirectUrl = $this->getEmailTrackingRedirectUrl('double_optin_redirect_url', $seed);

        if (!empty($redirectUrl)) {
            return $res->withHeader('Location', $redirectUrl)->withStatus(302);
        }

        // load the optin landingpage content
        /** @var LandingPage $landingPage */
        $landingPage = BeanFactory::getBean('LandingPages', SpiceConfig::getInstance()->get('emailtracking.double_optin_landing_page'));
        $lpContent = $landingPage->parse($seed);

        $res->getBody()->write($lpContent['content']);
        return $res->withHeader('Content-Type', 'text/html');
    }

    /**
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException
     * @throws Exception
     *
     */
    public function getPreferences(Request $req, Response $res, array $args): Response
    {
        $data = EmailTracking::decodeTrackingID($args['key']);

        if (!$data) {
            throw new BadRequestException('Failed to decrypt key');
        }
        $return = EmailTracking::getPreferences($data);

        return $res->withJson($return);
    }

    /**
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException
     * @throws Exception
     *
     */
    public function decodeTrackingKey(Request $req, Response $res, array $args): Response
    {
        $data = EmailTracking::decodeTrackingID($args['key']);

        if (!$data) {
            throw new BadRequestException('Failed to decrypt key');
        }

        return $res->withJson($data);
    }

    /**
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException
     * @throws Exception
     *
     */
    public function handlePreferences(Request $req, Response $res, array $args): Response
    {
        $body = $req->getParsedBody();
        $data = EmailTracking::decodeTrackingID($args['key']);

        if (!$data) {
            throw new BadRequestException('Failed to decrypt key');
        }
        $return = EmailTracking::handlePreferences($data, $body['preferences']);

        return $res->withJson($return);
    }

    /**
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException
     * @throws Exception
     *
     */
    public function createPreview(Request $req, Response $res, array $args): Response
    {
        $data = EmailTracking::decodeTrackingID($args['key']);

        if (!$data) {
            throw new BadRequestException('Failed to decrypt key');
        }

        $body = '';
        switch ($data['ParentType']) {
            case 'Emails':
                $bean = BeanFactory::getBean($data['ParentType'], $data['ParentId']);
                $body = $bean->body;
                break;
            case 'CampaignTasks':
            case 'NewsletterLogs':
                $bean = BeanFactory::getBean($data['ParentType'], $data['ParentId']);
                $body = $bean->getBody();
                break;
        }

        $res->getBody()->write($body);
        return $res->withHeader('Content-Type', 'text/html');
    }
}