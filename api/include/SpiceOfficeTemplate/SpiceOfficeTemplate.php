<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceOfficeTemplate;

use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceAttachments\SpiceAttachments;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlResponse;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlWrapper;
use SpiceCRM\includes\SpiceTemplateCompiler\Compiler;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SpiceUtils;

/**
 * client of the office template service (docker/Dockerfile.officetemplate): finds the {{...}} placeholders
 * in a Word, Excel or PowerPoint file and renders the file as pdf, with the placeholders filled or as it is
 *
 * the service url is the config value DocumentParser.serviceUrl (administration: Document Management > Document Parser)
 */
class SpiceOfficeTemplate
{
    /** config value holding the url of the office template service */
    const CONFIG_SERVICE_URL = 'DocumentParser.serviceUrl';

    /** the file extensions the service can process */
    const OFFICE_EXTENSIONS = [
        'docx', 'docm', 'dotx', 'dotm', 'doc', 'dot', 'rtf',
        'xlsx', 'xlsm', 'xltx', 'xltm', 'xls', 'xlt',
        'pptx', 'pptm', 'potx', 'potm', 'ppsx', 'ppsm', 'ppt', 'pot', 'pps',
    ];

    /**
     * whether the url of the service is configured
     * @return bool
     */
    public static function isConfigured(): bool
    {
        $url = SpiceConfig::getInstance()->get(self::CONFIG_SERVICE_URL);

        return is_string($url) && trim($url) !== '';
    }

    /**
     * the configured url of the service without a trailing slash
     * @return string
     * @throws Exception when no service url is configured
     */
    public static function getServiceUrl(): string
    {
        $url = SpiceConfig::getInstance()->get(self::CONFIG_SERVICE_URL);

        if (!self::isConfigured()) {
            throw new Exception('The office template service is not configured (' . self::CONFIG_SERVICE_URL . ').');
        }

        return rtrim(trim($url), '/');
    }

    /**
     * whether the file is a Word, Excel or PowerPoint file the service can process, judged by its extension
     * @param string|null $fileName
     * @return bool
     */
    public static function isOfficeFile(?string $fileName): bool
    {
        return in_array(strtolower(pathinfo((string) $fileName, PATHINFO_EXTENSION)), self::OFFICE_EXTENSIONS, true);
    }

    /**
     * the names of all placeholders in the file, e.g. bean.name for {{bean.name}}
     * @param string $content the raw file
     * @param string $fileName
     * @return string[]
     * @throws Exception when the service rejects the file
     * @throws ServiceUnavailableException when the service cannot be reached or fails
     */
    public static function getVariables(string $content, string $fileName): array
    {
        $response = self::post('/variables', ['file' => base64_encode($content), 'filename' => $fileName]);
        $result = json_decode((string) $response->getRawResponse(), true);

        return array_column($result['variables'] ?? [], 'variable');
    }

    /**
     * the file as pdf, with the placeholders replaced by the given values; placeholders without value stay as they are
     * @param string $content the raw file
     * @param string $fileName
     * @param array<string, string> $values the values keyed by variable name
     * @return string the pdf
     * @throws Exception when the service rejects the file
     * @throws ServiceUnavailableException when the service cannot be reached or fails
     */
    public static function renderPdf(string $content, string $fileName, array $values = []): string
    {
        $response = self::post('/render', [
            'file'     => base64_encode($content),
            'filename' => $fileName,
            # an empty array would be sent as [] - the service takes both, but an object is what it documents
            'values'   => (object) $values,
        ]);

        return (string) $response->getRawResponse();
    }

    /**
     * the file as pdf with every placeholder compiled against the bean, e.g. {{bean.assigned_user_link.full_name}}, a list placeholder such as {{bean.changeHistory[].revision}} once per record of the list
     * @param string $content the raw file
     * @param string $fileName
     * @param SpiceBean $bean
     * @return string the pdf
     * @throws Exception when the service rejects the file
     * @throws ServiceUnavailableException when the service cannot be reached or fails
     */
    public static function renderPdfForBean(string $content, string $fileName, SpiceBean $bean): string
    {
        $compiler = new Compiler(null);
        $compiler->app_list_strings = SpiceUtils::returnAppListStringsLanguage();

        $values = [];
        $listVariables = [];
        foreach (self::getVariables($content, $fileName) as $variable) {
            if (SpiceOfficeTemplateList::isListVariable($variable)) {
                $listVariables[] = $variable;
                continue;
            }
            $values[$variable] = self::compileVariable($compiler, $variable, $bean);
        }

        # a list placeholder, e.g. {{bean.changeHistory[].revision}}, gets one value per record; the service repeats its table row
        $values += SpiceOfficeTemplateList::getValues($listVariables, $bean, $compiler);

        return self::renderPdf($content, $fileName, $values);
    }

    /**
     * the variable compiled against the bean as plain text for an office file: line breaks stay line breaks instead of the <br /> the compiler adds for html
     * @param Compiler $compiler
     * @param string $variable e.g. bean.change_log or bean.released_date | dateFormat:'d.m.Y'
     * @param SpiceBean $bean
     * @return string
     */
    public static function compileVariable(Compiler $compiler, string $variable, SpiceBean $bean): string
    {
        # the compiler splits the pipes itself and would keep the blanks around them
        $value = $compiler->compileblock('{' . preg_replace('/\s*\|\s*/', '|', $variable) . '}', ['bean' => $bean]);

        # nl2br keeps the line break itself and only puts <br /> in front of it
        return preg_replace('#<br\s*/?>\R?#i', "\n", (string) $value);
    }

    /**
     * store an uploaded file in the bean's file field and its pdf rendition in the matching _pdf file field, then save the bean; without a rendition (no office file or pdf, or no service configured) the _pdf field is cleared
     * @param SpiceBean $bean
     * @param string $fieldPrefix the file field, e.g. file - the pdf goes to file_pdf
     * @param string $content the raw file
     * @param string $fileName
     * @param string $mimeType
     * @return void
     * @throws BadRequestException when the bean has no such file fields
     * @throws Exception when the office file cannot be converted or a file cannot be stored
     * @throws ServiceUnavailableException when the service cannot be reached or fails
     */
    public static function storeFileWithPdf(SpiceBean $bean, string $fieldPrefix, string $content, string $fileName, string $mimeType): void
    {
        $pdfPrefix = $fieldPrefix . '_pdf';
        if (!isset($bean->field_defs[$fieldPrefix . '_md5'], $bean->field_defs[$pdfPrefix . '_md5'])) {
            throw new BadRequestException("The module {$bean->_module} has no file fields $fieldPrefix and $pdfPrefix.");
        }

        $pdf = self::renderPdfIfPossible($content, $fileName, $mimeType);

        $bean->{$fieldPrefix . '_name'} = $fileName;
        $bean->{$fieldPrefix . '_mime_type'} = $mimeType;
        $bean->{$fieldPrefix . '_md5'} = self::storeFile($content);

        # an empty string, not null: the db helpers skip null values and the previous rendition would stay
        $bean->{$pdfPrefix . '_name'} = $pdf === null ? '' : pathinfo($fileName, PATHINFO_FILENAME) . '.pdf';
        $bean->{$pdfPrefix . '_mime_type'} = $pdf === null ? '' : 'application/pdf';
        $bean->{$pdfPrefix . '_md5'} = $pdf === null ? '' : self::storeFile($pdf);

        $bean->save();
    }

    /**
     * the pdf rendition of a file: a pdf as it is, an office file converted by the service with its placeholders kept
     * @param string $content
     * @param string $fileName
     * @param string $mimeType
     * @return string|null the pdf, null for any other file or when the service is not configured
     * @throws Exception when the service rejects the file
     * @throws ServiceUnavailableException when the service cannot be reached or fails
     */
    private static function renderPdfIfPossible(string $content, string $fileName, string $mimeType): ?string
    {
        if ($mimeType === 'application/pdf') return $content;
        if (!self::isOfficeFile($fileName) || !self::isConfigured()) return null;

        return self::renderPdf($content, $fileName);
    }

    /**
     * store the content in the upload directory under its md5 hash
     * @param string $content
     * @return string the md5 hash
     * @throws Exception when the file cannot be stored
     */
    private static function storeFile(string $content): string
    {
        $md5 = md5($content);
        SpiceAttachments::saveAttachmentFile(['file' => base64_encode($content), 'filemd5' => $md5]);

        return $md5;
    }

    /**
     * posts the json body to the service
     * @param string $path
     * @param array $body
     * @return SpiceCurlResponse the response with status 200
     * @throws Exception when the service rejects the file
     * @throws ServiceUnavailableException when the service cannot be reached or fails
     */
    private static function post(string $path, array $body): SpiceCurlResponse
    {
        $url = self::getServiceUrl() . $path;

        # the request carries the whole file and the answer the whole pdf, neither belongs in the api log
        $response = SpiceCurlWrapper::postRequest($url)
            ->setContentType('application/json')
            ->setPostFields($body)
            ->disableLogger()
            ->send();

        $httpCode = $response->getHttpCode();
        $error = json_decode((string) $response->getRawResponse(), true)['error'] ?? '';

        if ($httpCode === 0 || $httpCode >= 500) {
            LoggerManager::getLogger()->error("officetemplate: $url answered HTTP $httpCode: " . ($error ?: $response->getErrors()));
            throw (new ServiceUnavailableException('The office conversion service is not available. Contact Admin, see CRM log.'))->setFatal(false);
        }

        if ($httpCode !== 200) {
            throw new Exception('The office file could not be processed: ' . ($error ?: "HTTP $httpCode"));
        }

        return $response;
    }
}
