<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\OutputTemplates;

use DateTime;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceAttachments\SpiceAttachments;
use SpiceCRM\includes\SpiceTemplateCompiler\Compiler;
use SpiceCRM\includes\SpiceTemplateCompiler\PdfSignatureFieldWriter;
use SpiceCRM\includes\SpiceUI\SpiceUIRESTHandler;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\OutputTemplates\TemplatePostProcessors\OutputTemplatePostprocessor;

class OutputTemplate extends SpiceBean
{

    // fields which holds options to create pdfs
    public static $PDF_OPTION_FIELDS = [
        'page_size',
        'page_orientation',
        'margin_left',
        'margin_top',
        'margin_right',
        'margin_bottom'
    ];

    /**
     * the loaded PDF handler Class
     *
     * @var
     */
    private $pdf_handler;

    /**
     * hold potential additonal values
     *
     * @var array
     */
    private $additonalValues = [];

    /**
     * an be called to set an array or object with different values to be
     *
     * @param $additonalValues an stdclass object
     */
    public function setAdditonalValues($additonalValues)
    {
        $this->additonalValues = $additonalValues;
    }

    /**
     * List of IDs of possible parent templates (to prevent recursions).
     * @var
     */
    public $idsOfParentTemplates = [];

    public $useFrontendStylesheet = false;

    public $filename;

    /**
     * the ID of the bean to be used as paren
     * @var
     */
    public $bean_id;

    /**
     * if not the id is set the bean can be set alternatively.
     *
     * @var
     */
    public $bean;

    /**
     * the parsed name of the template
     *
     * @var
     */
    public $parsed_name;

    public function __construct()
    {
        parent::__construct();
        $this->setPDFHandler();
    }

    public function translateBody($bean = null, $bodyOnly = false)
    {
        if (!$bean) {

            if(!$this->bean || $this->bean->id != $this->bean_id) {
                $this->retrieveBean();
            }

            $bean = $this->bean;
        }

        if (!$bean)
            throw new Exception("No Bean found, translation aborted!");

        $templateCompiler = new Compiler($this);
        $templateCompiler->idsOfParentTemplates = array_merge($this->idsOfParentTemplates, [$this->id]);
        if ($bodyOnly) {
            $html = $templateCompiler->compile(html_entity_decode($this->body), $bean, $this->language, $this->additonalValues, [], null, $bodyOnly);
        } else {
            $html = $templateCompiler->compile('
                <body>
                    <header id="spice_page_header">
                        ' . html_entity_decode($this->header) . '
                    </header>
                    <main>
                            ' . html_entity_decode($this->body) . '
                    </main>
                    <footer id="spice_page_footer">
                            ' . html_entity_decode($this->footer) . '
                    </footer>
                    </body>', $bean, $this->language, $this->additonalValues);
            $html = preg_replace('#^<html>#s', '<html>
                <head>
                    <style>
                        ' . $this->getStyle() . '
                    </style>
                </head>
            ', $html);
        }

        // if we have a public name -> parse it as well
        if ($this->public_name) {
            $this->parsed_name = str_replace(["\n", "\n"], "", strip_tags($this->parseHTMLTextField('public_name', $bean, $this->additonalValues)));
        }


        return $html;
    }

    /**
     * parse html content
     * @param $bean
     * @param $additionalValues
     * @param $additionalBeans
     * @return array|string|string[]|null
     */
    function parse($bean, $field = 'body_html', $additionalValues = null, $additionalBeans = [])
    {

        global $app_list_strings;

        $app_list_strings = SpiceUtils::returnAppListStringsLanguage($this->language);

        // if we have a public name -> parse it
        if ($this->public_name) {
            $this->parsed_name = $this->parseHTMLTextField('public_name', $bean, $additionalValues, $additionalBeans);
        }

        return preg_replace(
            '#^<html>#', '<html><head><style>' . $this->getStyle() . '</style></head>',
            $this->parseHTMLTextField($field, $bean, $additionalValues, $additionalBeans)
        );
    }

    /**
     * parse html text field
     * @param $field
     * @param $parentbean
     * @param $additionalValues
     * @param $additionalBeans
     * @return string
     */
    public function parseHTMLTextField($field, $parentbean = null, $additionalValues = null, $additionalBeans = [])
    {
        $templateCompiler = new Compiler($this);
        $templateCompiler->idsOfParentTemplates = array_merge($this->idsOfParentTemplates, [$this->id]);
        $html = $templateCompiler->compile($this->$field, $parentbean, $this->language, $additionalValues, $additionalBeans);
        return html_entity_decode($html);
    }

    public function __toString()
    {
        return $this->translateBody();
    }

    private function setPDFHandler()
    {
        $class = @SpiceConfig::getInstance()->config['outputtemplates']['pdf_handler_class'];
        if (!$class) $class = '\SpiceCRM\modules\OutputTemplates\handlers\pdf\DomPdfHandler';
        $this->pdf_handler = new $class($this);
    }

    public function download()
    {
        return $this->pdf_handler->toDownload();
    }

    private function saveAsTmpFile($filename = null)
    {
        return $this->pdf_handler->toTempFile($filename);
    }

    /**
     * returns a filen ame for the generated PDF
     *
     * @return array|string|string[]
     */
    public function getFileName()
    {
        // if a public name is set .. use it
        if($this->parsed_name || $this->public_name) return $this->parsed_name ?  "{$this->parsed_name}.pdf" : "{$this->public_name}.pdf";

        // load the bean if it is not laoded
        if (!$this->bean) $this->retrieveBean();

        // generate a generic filename
        $date = (new DateTime())->format('Y-m-d_His');
        $summary = $this->bean->get_summary_text();
        return "{$summary}_{$date}.pdf";
    }

    /**
     * the post processors of this template, in the sequence they are configured in, regardless of the current user's access to them
     * @return SpiceBean[]
     */
    private function postProcessors(): array
    {
        if (!$this->load_relationship('outputtemplatepostprocessors')) return [];

        # a post processor is part of how the template renders, not a record the user is reading: whoever
        # may generate the document gets the whole document. Reading the link under ACL instead hands a
        # user without access to the post processors an unprocessed PDF, with nothing to say so
        $heldIgnoreACL = $this->outputtemplatepostprocessors->ignoreACL;
        $this->outputtemplatepostprocessors->ignoreACL = true;

        try {
            return $this->get_linked_beans('outputtemplatepostprocessors', 'OutputTemplatePostProcessor', ['sortfield' => 'processor_sequence']);
        } finally {
            $this->outputtemplatepostprocessors->ignoreACL = $heldIgnoreACL;
        }
    }

    /**
     * returns the generated PDF, with a signature field for every data-spicesignature element, run through the post processors of the template
     * @return string|false
     */
    public function getPdfContent()
    {
        $content = (new PdfSignatureFieldWriter())->addSignatureFields($this->pdf_handler->__toString());

        foreach ($this->postProcessors() as $postProcessor) {
            if(class_exists($postProcessor->name)){
                $pp = new $postProcessor->name();
                if ($pp instanceof OutputTemplatePostprocessor) {
                    $content = $pp->process($content, $this->bean);
                }
            }
        }

        return $content;
    }

    public function setOutputHtml($html)
    {
        $this->pdf_handler->html_content = $html;
    }

    public function convertToSpiceAttatchment()
    {
        $file = $this->saveAsTmpFile();
        return SpiceAttachments::saveAttachmentLocalFile($this->module_name, $this->bean_id, $file);
    }

    private function retrieveBean()
    {
        if ($this->bean_id) {
            $this->bean = BeanFactory::getBean($this->module_name, $this->bean_id, ['forceRetrieve'=>true]);
        }

        return $this->bean;
    }

    public function getStyle(): string
    {
        if ($this->useFrontendStylesheet) return $this->getFrontendStylesheet();
        $style = '';
        if (!empty($this->stylesheet_id)) {
            $styleRecord = $this->db->fetchByAssoc($this->db->query("SELECT csscode FROM sysuihtmlstylesheets WHERE id='{$this->stylesheet_id}'"));
            $style = html_entity_decode($styleRecord['csscode'], ENT_QUOTES);
        }
        return str_replace(["\n", "\t"], "", $style);
    }

    /**
     * Gets the stylesheet of the SpiceCRM frontend
     */
    public static function getFrontendStylesheet(): string
    {
        $css = '';

        // first the stylesheet of the core
        $filepath = '../app/styles.css';
        if (is_readable($filepath)) $css .= file_get_contents($filepath) . "\n";

        // second the custom stylesheet, if available
        $filepath = '../config/assets/css/spicecrm.css';
        if (is_readable($filepath)) $css .= file_get_contents($filepath) . "\n";

        // at last last the CI colors/styles from the assets table
        $assets = (new SpiceUIRESTHandler())->getAssets();
        foreach ($assets as $asset) {
            if ($asset['assetkey'] === 'colors') {
                $dummy = json_decode($asset['assetvalue']);
                foreach ($dummy as $k => $v) {
                    $css .= '--' . $k . ':' . $v . ';';
                }
            }
        }
        return $css;
    }

    /**
     * Gets the HTML code the PDF document is based on. For debugging the template.
     *
     * @return string the HTML code
     */
    public function getHtmlOfPdfCreation(): string
    {
        return $this->pdf_handler->htmlOfPdfCreation;
    }

    public function addPageBreak(): string
    {
        return '<div style="page-break-after: always;"></div>';
    }
}
