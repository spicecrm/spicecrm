<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\Mailboxes\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\Mailboxes\processors\MailboxProcessor;

class MailboxManagerController
{
    const TYPE_SMS   = 'sms';
    const TYPE_EMAIL = 'email';

    /**
     * testConnection
     *
     * Tests connection to mail servers
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function testConnection(Request $req, Response $res, array $args): Response {
        $controller = new MailboxesController();

        $params = $req->getParsedBody();

        $mailbox = BeanFactory::getBean('Mailboxes');
        foreach ($params['data'] as $name => $value) {
            if (isset($mailbox->field_defs[$name])) {
                $mailbox->$name = $value;
            }
        }

        $mailbox->initializeSettings();

        if (($mailbox->outbound_comm == 'single' || $mailbox->outbound_comm == 'mass') && empty($params['test_email'])) {
            return $res->withJson([
                'result' => false,
                'errors' => 'No test email selected',
            ]);
        }

        $result = false;

        if ($mailbox->initTransportHandler()) {
            $result = $mailbox->transport_handler->testConnection($params['test_email']);
        }

        return $res->withJson($result);
    }

    /**
     * getMailboxTransports
     *
     * Returns a list of all Mailbox Transport Processors
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function getMailboxTransports(Request $req, Response $res, array $args): Response {
        $db = DBManagerFactory::getInstance();

        $transports = [];
        $transportsObj = $db->query("SELECT name, label, component FROM sysmailboxtransports UNION SELECT name, label, component FROM syscustommailboxtransports");
        while($transport = $db->fetchByAssoc($transportsObj)){
            $transports[] = $transport;
        }

        return $res->withJson($transports);
    }

    /**
     * getMailboxProcessors
     *
     * Returns a list of all Mailbox Processors
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getMailboxProcessors(Request $req, Response $res, array $args): Response {
        return $res->withJson([
            'result' => true,
            'processors' => MailboxProcessor::all(),
        ]);
    }

    /**
     * getMailboxes
     *
     * Gets all mailboxes that are allowed for outbound communication
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getMailboxes(Request $req, Response $res, array $args): Response {
        $result = [];
        $params = $req->getQueryParams();

        $whereClauses = ['active=1'];
        if(!$params['getHidden']){
            $whereClauses[] = 'hidden=0';
        }
        $where = implode(' AND ', $whereClauses);
        switch ($params['scope']) {
            case 'inbound':
                $where .= ' AND inbound_comm=1';
                break;
            case 'outbound':
                $where .= ' AND (outbound_comm="single" OR outbound_comm="mass")';
                break;
            case 'outboundsingle':
                $where .= ' AND outbound_comm="single"';
                break;
            case 'outboundmass':
                $where .= ' AND outbound_comm="mass"';
                break;
            case 'inbound_sms':
                $where .= ' AND (outbound_comm="single_sms" OR outbound_comm="mass_sms")';
                break;
            case 'outboundsms':
                $where .= ' AND (outbound_comm="single_sms" OR outbound_comm="mass_sms")';
                break;
            case 'outboundsingle_sms':
                $where .= ' AND outbound_comm="single_sms"';
                break;
            case 'outboundmass_sms':
                $where .= ' AND outbound_comm="mass_sms"';
                break;
        }

        $mailboxes = BeanFactory::getBean('Mailboxes')
            ->get_full_list(
                'mailboxes.name',
                $where
            );

        foreach ($mailboxes as $mailbox) {
            $type = self::TYPE_EMAIL;
            if ($mailbox->outbound_comm == 'mass_sms' || $mailbox->outbound_comm == 'single_sms') {
                $type = self::TYPE_SMS;
            }

            try {
                if ($mailbox->isConnected()) {
                    $result[] = [
                        'value' => $mailbox->id,
                        'display' => $mailbox->name,
                        'email_address' => $mailbox->getEmailAddress(),
                        'actionset' => $mailbox->actionset,
                        'type' => $type,
                        'hidden' => $mailbox->hidden,
                        'max_upload' => $mailbox->max_upload,
                        'zip_compress' => is_null($mailbox->zip_compress) ? 0 : $mailbox->zip_compress,
                        'send_read_receipt' => is_null($mailbox->send_read_receipt) ? 0 : $mailbox->send_read_receipt,
                        'downloadlink_attachments' => is_null($mailbox->downloadlink_attachments) ? 0 : $mailbox->downloadlink_attachments,
                        'stylesheet' => $mailbox->stylesheet,
                    ];
                }
            } catch (\Exception $exception) {
                continue;
            }
        }

        return $res->withJson($result);
    }

    /**
     * setDefaultMailbox
     *
     * Sets the given Mailbox as the system default Mailbox.
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function setDefaultMailbox(Request $req, Response $res, array $args): Response {
        $params = $req->getParsedBody();

        try {
            $mailbox = BeanFactory::getBean('Mailboxes', $params['mailbox_id']);
            return $res->withJson($mailbox->setAsDefault());
        } catch (Exception $e) {
            return $res->withJson($e);
        }
    }
}