<?php
namespace SpiceCRM\modules\EmailTemplates;

use Exception;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\SpiceAttachments\SpiceAttachments;
use SpiceCRM\includes\SpiceTemplateCompiler\Compiler;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\utils\SpiceUtils;

/*********************************************************************************
* SugarCRM Community Edition is a customer relationship management program developed by
* SugarCRM, Inc. Copyright (C) 2004-2013 SugarCRM Inc.
*
* This program is free software; you can redistribute it and/or modify it under
* the terms of the GNU Affero General Public License version 3 as published by the
* Free Software Foundation with the addition of the following permission added
* to Section 15 as permitted in Section 7(a): FOR ANY PART OF THE COVERED WORK
* IN WHICH THE COPYRIGHT IS OWNED BY SUGARCRM, SUGARCRM DISCLAIMS THE WARRANTY
* OF NON INFRINGEMENT OF THIRD PARTY RIGHTS.
*
* This program is distributed in the hope that it will be useful, but WITHOUT
* ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
* FOR A PARTICULAR PURPOSE.  See the GNU Affero General Public License for more
* details.
*
* You should have received a copy of the GNU Affero General Public License along with
* this program; if not, see http://www.gnu.org/licenses or write to the Free
* Software Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA
* 02110-1301 USA.
*
* You can contact SugarCRM, Inc. headquarters at 10050 North Wolfe Road,
* SW2-130, Cupertino, CA 95014, USA. or at email address contact@sugarcrm.com.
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
********************************************************************************/

/*********************************************************************************

 * Description:  TODO: To be written.
 * Portions created by SugarCRM are Copyright (C) SugarCRM, Inc.
 * All Rights Reserved.
 * Contributor(s): ______________________________________..
 ********************************************************************************/

// EmailTemplate is used to store email email_template information.
class EmailTemplate extends SpiceBean {

    /**
     * List of IDs of possible parent templates (to prevent recursions).
     * @var
     */
    public $idsOfParentTemplates = [];

    /**
     * the language the template is parsed in regardless of the communication language of the bean, e.g. the language of a recipient user
     * @var string|null
     */
    private ?string $recipientLanguage = null;

    /**
     * parses the template in the given language (translated subject and body) instead of the communication language of the bean
     *
     * @param string $language
     * @return void
     */
    public function setRecipientLanguage(string $language): void
    {
        $this->recipientLanguage = $language;
    }

	function __construct() {
		parent::__construct();
	}

    /**
     * get language from the bean or the template
     * @param SpiceBean|null $bean
     * @return string | null
     */
    public function getBeanCommunicationLanguage(?SpiceBean $bean): ?string
    {
        if (!$bean) return null;
        $languageField = array_column(array_filter($bean->field_defs, fn($field) => $field['type'] == 'language'), 'name')[0];
        return $bean->$languageField;
    }

    function parse( $bean, $additionalValues = null, $additionalBeans = [], $additionalStyles = [], $addtionalHeadItems = [] ){
        global $app_list_strings;

        $beanLanguage = $this->recipientLanguage ?? $this->getBeanCommunicationLanguage($bean);

        # if the bean has a communication language apply the template translated content language before parsing
        if ($beanLanguage) {
            $this->language = $beanLanguage;
            $this->translateTranslatableFields($beanLanguage);
        }

        $app_list_strings = SpiceUtils::returnAppListStringsLanguage($this->language);

        $pdfFiles = $this->generatePdfFilesFromOutputTemplates($bean);

        $retArray = [
            'subject' => $this->parsePlainTextField('subject', $bean, $additionalValues, $additionalBeans ),
            'body' => $this->parseHTMLTextField('body', $bean, $additionalValues, $additionalBeans, $additionalStyles ),
            'body_html' => $this->parseHTMLTextField('body_html', $bean, $additionalValues, $additionalBeans, $additionalStyles, $addtionalHeadItems ),
            'reply_to_addr' => $this->parsePlainTextField('reply_to_addr', $bean, $additionalValues, $additionalBeans, $additionalStyles, $addtionalHeadItems ),
            'to_addr' => $this->parsePlainTextField('to_addr', $bean, $additionalValues, $additionalBeans, $additionalStyles, $addtionalHeadItems ),
            'attachments' => array_merge($this->getAttachmentsWithFiles(), $pdfFiles)
        ];
        $retArray['subject'] = preg_replace('#\s+#', ' ', trim( $retArray['subject'] )); // multiple white spaces -> one

        return $this->callContentMethod($retArray, $bean);
    }

    /**
     * get attachments with files
     * @return array|false|string
     * @throws NotFoundException
     */
    private function getAttachmentsWithFiles()
    {
        $attachments = SpiceAttachments::getAttachmentsForBean('EmailTemplates', $this->id, 25, false);
        foreach ($attachments as &$attachment) {
            $attachmentWithFile = SpiceAttachments::getAttachment($attachment['id'], false);
            $attachment['file'] = $attachmentWithFile['file'];
        }

        return $attachments;
    }

    /**
     * generate pdf files from output templates
     * @param ?SpiceBean $bean
     * @return array
     */
    private function generatePdfFilesFromOutputTemplates(?SpiceBean $bean): array
    {
        if (!$bean) return [];

        $outputTemplates = $this->get_linked_beans('outputtemplates');

        $attachments = [];

        foreach ($outputTemplates as $outputTemplate) {

            if ($bean->_module != $outputTemplate->module_name) continue;

            $outputTemplate->bean_id = $bean->id;

            $fileContent = base64_encode($outputTemplate->getPdfContent());

            $attachments[] = [
                'file' => $fileContent,
                'file_mime_type' => 'application/pdf',
                'filename' => $outputTemplate->name . '.pdf',
                'filesize' => strlen($fileContent),
            ];
        }

        return $attachments;
    }


    /**
     * call the content method and return the adjusted html content by the method
     * @param array $retArray
     * @param SpiceBean $bean
     * @return mixed
     */
    private function callContentMethod(array $retArray, ?SpiceBean $bean)
    {
        if (empty($this->content_method)) return $retArray;

        $classMethod = SpiceUtils::loadExecutionClassMethod($this->content_method);

        if (!$classMethod) return $retArray;

        return $classMethod->class->{$classMethod->method}($this, $retArray, $bean);
    }


    public function parseHTMLTextField( $field, $parentbean = null, $additionalValues = null, $additionalBeans = [], $additionalStyles = [], $addtionalHeadItems = [] )
    {
        $templateCompiler = new Compiler($this);
        $templateCompiler->idsOfParentTemplates = array_merge( $this->idsOfParentTemplates, [$this->id] );
        $html = $templateCompiler->compile($this->$field, $parentbean, $this->language, $additionalValues, $additionalBeans, [...$additionalStyles, $this->style], false, $addtionalHeadItems);
        return html_entity_decode($html);
    }

    public function parsePlainTextField($field, $parentbean = null, $additionalValues = null, array $additionalBeans = [] )
    {
        $templateCompiler = new Compiler($this);
        $templateCompiler->idsOfParentTemplates = array_merge( $this->idsOfParentTemplates, [$this->id] );
        $templateCompiler->additionalValues = $additionalValues;
        $text = $templateCompiler->compileblock($this->$field, array_merge([ 'bean' => $parentbean ], $additionalBeans), $this->language, true);
        return $text;
    }

    private function getStyle(){
        $style= '';
        if(!empty($this->style)){
            $styleRecord = $this->db->fetchByAssoc($this->db->query("SELECT csscode FROM sysuihtmlstylesheets WHERE id='{$this->style}'"));
            $style = html_entity_decode($styleRecord['csscode'], ENT_QUOTES);
        }
        return $style;
    }

    /**
     * Creates an ics attachment in the email template
     *
     * @param $emailTemplate
     * @param $retArray
     * @param $bean
     * @return array
     */
    public function attachIcsToEmail($emailTemplate, $retArray, $bean)
    {
        if (!property_exists($bean, 'date_start') || !property_exists($bean, 'date_end')) {
            return $retArray;
        }

        $content = "BEGIN:VCALENDAR\r\n";
        $content .= "VERSION:2.0\r\n";
        $content .= "PRODID:-//SpiceCrm\r\n";
        $content .= "BEGIN:VEVENT\r\n";
        $content .= "UID:" . SpiceUtils::createGuid() . "\r\n";
        $content .= "DTSTAMP:" . gmdate('Ymd\THis\Z') . "\r\n";
        $content .= "DTSTART:" . date('Ymd\THis\Z', strtotime($bean->date_start)) . "\r\n";
        $content .= "DTEND:" . date('Ymd\THis\Z', strtotime($bean->date_end)) . "\r\n";
        $content .= "SUMMARY:" . $bean->name . "\r\n";

        $cleanDescription = $this->htmlToPlainText($bean->description);
        $cleanDescription = str_replace("\n", "\\n", $cleanDescription);

        $content .= "DESCRIPTION:" . $cleanDescription . "\r\n";
        $content .= "END:VEVENT\r\n";
        $content .= "END:VCALENDAR\r\n";

        $retArray['attachments'][] = [
            'file' => base64_encode($content),
            'file_mime_type' => 'text/calendar',
            'filename' => $bean->name . '.ics',
            'filesize' => strlen($content),
        ];

        return $retArray;
    }

    private function htmlToPlainText($html) {
        $html = str_replace(['<br>', '<br/>', '<br />'], "\n", $html);
        $html = str_replace('</p>', "\n\n", $html);
        $html = str_replace(['<p>', '</div>'], '', $html);
        $html = str_replace('<div>', "\n", $html);
        $html = str_replace('&nbsp;', ' ', $html);

        $text = strip_tags($html);

        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        $text = preg_replace('/\n\s*\n\s*\n/', "\n\n", $text);
        $text = preg_replace('/[ \t]+/', ' ', $text);
        $text = trim($text);

        return $text;
    }

}

