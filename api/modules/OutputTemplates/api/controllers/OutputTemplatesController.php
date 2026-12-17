<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
namespace SpiceCRM\modules\OutputTemplates\api\controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\ConflictException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceBeans\api\handlers\SpiceBeanHandler;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceFTSManager\SpiceFTSHandler;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\SpiceSocket\SpiceSocket;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\DBUtils;
use SpiceCRM\modules\OutputTemplates\OutputTemplate;
use SpiceCRM\modules\OutputTemplates\TemplatePostProcessors\OutputTemplatePostprocessor;
use SpiceCRM\modules\SchedulerJobTasks\SchedulerJobTask;
use SpiceCRM\modules\SpiceACL\SpiceACL;

class OutputTemplatesController
{
    /**
     * live compile html content
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function liveCompileHtml(Request $req, Response $res, array $args): Response
    {
        $params = $req->getParsedBody();
        /** @var OutputTemplate $outputTemplate */
        $outputTemplate = BeanFactory::getBean("OutputTemplates", $args['id']);
        $field = $params['field'] ?? 'body';
        $outputTemplate->$field = $params['html'];
        $bean = BeanFactory::getBean($args['parentmodule'], $args['parentid']);

        return $res->withJson(['html' => $outputTemplate->parse($bean, $field)]);
    }

    public function compile(Request $req, Response $res, array $args): Response {
        $bean = BeanFactory::getBean('OutputTemplates', $args['id']);
        $bean->bean_id = $args['bean_id'];
        return $res->withJson(['content' => $bean->translateBody(), 'filename' => $bean->getFileName()]);

    }

    /**
     * generate related bean bulk pdf
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     * @throws NotFoundException
     * @throws ForbiddenException
     */
    public function generateRelatedBulkPDF(Request $req, Response $res, array $args): Response
    {
        ini_set('memory_limit', '512M');
        
        $moduleHandler = new SpiceBeanHandler(RESTManager::getInstance()->app);
        $getParams = $req->getQueryParams();
        unset($getParams['sort']);
        $relatedBeans = $moduleHandler->get_related($args['beanName'], $args['beanId'], $args['linkName'], $getParams)['list'];

        $bean = BeanFactory::newBean($args['beanName']);
        $bean->load_relationship($args['linkName']);
        $relModule = $bean->{$args['linkName']}->getRelatedModuleName();

        return $res->withJson([
            'content' => $this->generateBulkPDFForIds($args['id'], $relModule, array_column($relatedBeans, 'id'))]
        );
    }

    /**
     * generate beans bulk pdf
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     * @throws NotFoundException
     * @throws ForbiddenException
     */
    public function generateBulkPDF(Request $req, Response $res, array $args): Response
    {
        ini_set('memory_limit', '512M');

        $beanIds = $req->getParsedBody()['beanIds'];

        return $res->withJson([
            'content' => $this->generateBulkPDFForIds($args['id'], $args['module'], $beanIds)]
        );
    }

    /**
     * generate bulk pdf for the selected beans
     * @param string $templateId
     * @param string $module
     * @param array $ids
     * @return string
     * @throws Exception
     */
    public function generateBulkPDFForIds(string $templateId, string $module, array $ids): string
    {
        /** @var OutputTemplate $outputTemplate */
        $outputTemplate = BeanFactory::getBean('OutputTemplates', $templateId, ['forceRetrieve' => true]);

        $html = "";

        foreach ($ids as $id) {

            $bean = BeanFactory::getBean($module, $id, ['relationships' => false]);
            $html .= $outputTemplate->translateBody($bean, true);
            $html .= $outputTemplate->addPageBreak();
        }

        $style = $outputTemplate->getStyle();

        $completeHTML = "<html><head><style>$style</style></head><body>" . $html . "</body></html>";
        $outputTemplate->setOutputHtml($completeHTML);
        return base64_encode($outputTemplate->getPdfContent());
    }

    public function previewpdf(Request $req, Response $res, array $args): Response {
        $body = $req->getParsedBody();
        $bean = BeanFactory::getBean('OutputTemplates');

        $bean->id = $body['id'];
        $bean->body = $body['body'];
        $bean->header = $body['header'];
        $bean->footer = $body['footer'];
        $bean->stylesheet_id = $body['stylesheet_id'];

        $bean->margin_left = $body['margin_left'];
        $bean->margin_top = $body['margin_top'];
        $bean->margin_right = $body['margin_right'];
        $bean->margin_bottom = $body['margin_bottom'];
        $bean->page_size = $body['page_size'];
        $bean->page_orientation = $body['page_orientation'];
        $bean->language = $body['language'];
        $bean->module_name = $body['parentype'];
        $bean->bean_id = $body['parentid'];
        $file = $bean->getPdfContent();

        $response = [ 'content' => base64_encode( $file ), 'filename' => $bean->getFileName() ];
        if ( SpiceConfig::getInstance()->config['outputtemplates']['debug_mode'] ) $response['htmlOfPdfCreation'] = $bean->getHtmlOfPdfCreation();
        return $res->withJson( $response );
    }

    public function previewhtml(Request $req, Response $res, array $args): Response {
        $body = $req->getParsedBody();
        /** @var OutputTemplate $bean */
        $bean = BeanFactory::getBean('OutputTemplates');

        $bean->id = $body['id'];
        $bean->body = $body['body'];
        $bean->header = $body['header'];
        $bean->footer = $body['footer'];
        $bean->stylesheet_id = $body['stylesheet_id'];
        $bean->module_name = $body['parentype'];
        $bean->bean_id = $body['parentid'];
        return $res->withJson(['content' => $bean->translateBody(), 'filename' => $bean->getFileName()]);

    }

    public function convertToFormat(Request $req, Response $res, array $args): Response {
        $bean = BeanFactory::getBean('OutputTemplates', $args['id']);
        $bean->bean_id = $args['bean_id'];
        $file = $bean->getPdfContent();
        $res->getBody()->write($file);
        return $res->withHeader('Content-Type', 'application/pdf');
    }

    public function convertToBase64(Request $req, Response $res, array $args): Response {

        $params = $req->getParsedBody();

        /** @var OutputTemplate $outputTemplate */
        $outputTemplate = BeanFactory::getBean('OutputTemplates', $args['id']);
        $outputTemplate->bean_id = $args['bean_id'];

        if (is_array($params['bean_data']) && count($params['bean_data']) > 0) {

            $params['bean_data']['id'] = $args['bean_id'];
            $content = $this->liveCompile($outputTemplate, $params['bean_data']);
        } else {
            $content = $outputTemplate->getPdfContent();
        }

        return $res->withJson(['content' => base64_encode($content), 'filename' => $outputTemplate->getFileName()]);
    }

    /**
     * returns the templates for the bean
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function getModuleTemplates(Request $req, Response $res, array $args): Response {
        $bean = $args['id'] ? BeanFactory::getBean($args['module'], $args['id']) : BeanFactory::getBean($args['module']) ;
        return $res->withJson($bean->getOutputTemplates());
    }

    public function getTemplateFunctions( Request $req, Response $res, array $args ): Response
    {
        $db = DBManagerFactory::getInstance();
        $functions = [ 'pipe' => [], 'noPipe' => [] ];
        $dbResult = $db->query('SELECT name, no_pipe, param_configs FROM systemplatefunctions UNION ALL SELECT name, no_pipe, param_configs FROM syscustomtemplatefunctions');
        while ( $function = $db->fetchByAssoc( $dbResult )) {
            if ( $function['no_pipe'] === '1' ) $functions['noPipe'][] = ['name'=>$function['name'],'paramConfigs'=>json_decode($function['param_configs'])];
            else $functions['pipe'][] = ['name'=>$function['name'],'paramConfigs'=>json_decode($function['param_configs'])];
        }
        return $res->withJson( $functions );
    }

    /**
     * save the bean data temporary to generate the template content from and rollback the changes
     * @param $outputTemplate
     * @param array $beanData
     * @return string
     * @throws ConflictException
     * @throws Exception
     * @throws NotFoundException
     */
    public function liveCompile($outputTemplate, array $beanData): string
    {

        $db = DBManagerFactory::getInstance();

        $moduleHandler = new SpiceBeanHandler();
        $moduleHandler->add_bean($outputTemplate->module_name, $beanData['id'], $beanData);

        $content = $outputTemplate->getPdfContent();

        // rollback all transactions to prevent saving the temporary data we got for the pdf content
        $db->transactionRollback();
        SpiceFTSHandler::getInstance()->rollbackTransaction();
        SpiceSocket::getInstance()->rollbackTransaction();

        // start new transactions again for further processing
        $db->transactionStart();
        SpiceFTSHandler::getInstance()->startTransaction();
        SpiceSocket::getInstance()->startTransaction();



        return $content;
    }
    /**
     * compiles the email body for a given module
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     */
    public function liveCompileEmailBody(Request $req, Response $res, array $args): Response
    {
        $params = $req->getParsedBody();

        $templateBean = BeanFactory::getBean($args['module'], $args['id']);
        $field = $params['field'] ?? 'body';
        $templateBean->$field = $params['html'];

        # preview the template as the client currently has it, so a stylesheet picked but not saved yet still shows
        if (!empty($params['stylesheet_id'])) {
            $templateBean->style = $params['stylesheet_id'];
        }

        if ($params['language']) {
            $templateBean->translateTranslatableFields($params['language']);
        }

        $parentBean = BeanFactory::getBean($args['parentmodule'], $args['parentid']);

        if(!$parentBean){
            throw new NotFoundException("record for {$args['module']} with ID {$args['id']} not found");
        }

        # set the current user to the one assigned to the task. fallback set the admin user
        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $user = BeanFactory::getBean('Users', $parentBean->assigned_user_id ?: '1');
        AuthenticationController::getInstance()->setCurrentUser($user);
        $mailbox = BeanFactory::getBean('Mailboxes', $parentBean->mailbox_id);
        $styles = !$mailbox ? [] : [$mailbox->stylesheet];

        switch ($templateBean->_module) {
            case 'OutputTemplates':
                $field = 'html'; // for frontend content
                $html = $templateBean->parse($parentBean, 'body');
                break;
            case 'LandingPages':
                $parsedTpl = $templateBean->parse($parentBean, $field);
                $field = 'html';
                $html = $parsedTpl['content'];
                break;
            case 'TextMessages':
                $field = 'description';
                $parsedTpl = $templateBean->parse($parentBean);
                $html = DBUtils::fromHtml(wordwrap($parsedTpl, true));
                break;
            case 'Newsletters':
            case 'NewsletterIssues':
            case 'CampaignTasks':
                $field = 'html';
                // set email template values for parsing
                $emailTemplate = BeanFactory::newBean('EmailTemplates');
                $emailTemplate->subject = $templateBean->email_subject;
                $emailTemplate->body = $templateBean->email_body;
                $emailTemplate->style = $params['stylesheet_id'] ?? $templateBean->style;

                $parsedTpl = $emailTemplate->parse($parentBean, null, [], $styles);
                $html = $parsedTpl['body'];
                break;
            default:
                $field = 'html';
                $parsedTpl = $templateBean->parse($parentBean, null, [], $styles);
                $html = $parsedTpl['body_html'];
        }


        # reset the current user for the system after parsing
        AuthenticationController::getInstance()->setCurrentUser($current_user);

        return $res->withJson([$field => $html, true]);
    }

    public function generateFrontendOutput(Request $req, Response $res, array $args): Response
    {
        if (!SpiceACL::getInstance()->checkAccess($args['parentmodule'], 'export')) {
            throw new ForbiddenException("Forbidden to export {$args['parentmodule']}");
        }

        $parsedBody = $req->getParsedBody();

        $outputTemplate = BeanFactory::getBean('OutputTemplates');
        $outputTemplate->useFrontendStylesheet = true;

        $outHtml = '<html><head><style>' . "\n" . $outputTemplate->getStyle() . "\n" . '</style></head>';
        $outHtml .= '<body>' . $parsedBody['html'] . '</body></html>';

        $outputTemplate->page_orientation = 'P';
        $outputTemplate->page_size = 'A4';
        $outputTemplate->margin_top = $outputTemplate->margin_right = $outputTemplate->margin_bottom = $outputTemplate->margin_left = '1.5cm';

        $outputTemplate->setOutputHtml($outHtml);

        $res->getBody()->write($outputTemplate->getPdfContent());
        return $res->withHeader('Content-Type', 'application/pdf');
    }


    public function getPostProcessors(Request $req, Response $res, array $args): Response
    {
        $classList = [];
        $checkRootPaths = ['include', 'modules', 'extensions/include', 'extensions/modules', 'custom/modules', 'custom/extensions/modules', 'custom/include', 'custom/extensions/include', 'custom/Extension/modules'];

        foreach ($checkRootPaths as $checkRootPath) {
            $dirHandle = opendir("./$checkRootPath");
            if ($dirHandle) {
                while (($nextDir = readdir($dirHandle)) !== false) {
                    if ($nextDir != '.' && $nextDir != '..' && is_dir("./$checkRootPath/$nextDir")
                        && file_exists("./$checkRootPath/$nextDir/" . OutputTemplatePostprocessor::POSTPROCESSOR_DIRECTORY)
                    ) {
                        $subDirHandle = opendir("./$checkRootPath/$nextDir/" . OutputTemplatePostprocessor::POSTPROCESSOR_DIRECTORY);
                        if ($subDirHandle) {
                            while (false !== ($nextFile = readdir($subDirHandle))) {
                                if (preg_match('/.php$/', $nextFile)) {
                                    require_once("./$checkRootPath/$nextDir/" . OutputTemplatePostprocessor::POSTPROCESSOR_DIRECTORY . "/$nextFile");
                                }
                            }
                        }
                    }
                }
            }
        }

        foreach (get_declared_classes() as $className) {
            if (is_subclass_of($className, 'SpiceCRM\modules\OutputTemplates\TemplatePostProcessors\OutputTemplatePostprocessor')) {
                $classList[] = $className;
            }
        }

        return $res->withJson($classList);

    }
}
