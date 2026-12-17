<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\OutputTemplates\handlers\pdf;

use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\Logger\APILogEntryHandler;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

class SpicePDFServiceHandler extends PdfHandler
{

    protected function createInstance() {return null;}

    protected ?array $parsed_template = null;

    public function process($html = null, ?array $options = null): void
    {
        if($html)
            $this->html_content = $html;
        if(!$html && !$this->html_content){
            $this->html_content = $this->template->translateBody();
        }

        $this->options = (array) $this->getOptions() + (array) $options;

        $this->parsed_template = $this->splitTemplateHtml( $this->html_content );
        $this->htmlOfPdfCreation = $this->parsed_template['html']; # Save the HTML code the PDF is based on.
        $this->getSpicePdf( $this->htmlOfPdfCreation );
    }

    /**
     * Splits the template's rendered <html> (header/main/footer inside <body>, styles in <head>)
     * into the page content sent to puppeteer and the header/footer templates puppeteer renders
     * separately into the page margins on every page.
     * @param string $html the full document from OutputTemplate::translateBody()
     * @return array{html: string, header: ?string, footer: ?string}
     */
    protected function splitTemplateHtml( string $html ): array
    {
        $style = '';
        if ( preg_match( '#<style>(.*?)</style>#s', $html, $match ) ) {
            $style = $match[1];
        }

        # @page belongs to the printed page layout, not to the isolated margin box puppeteer
        # renders header/footer templates into - leaving it in there is invalid and makes
        # Chromium's print pipeline fail with a generic "Printing failed" protocol error
        $headerFooterStyle = preg_replace( '#@page\s*\{[^}]*\}#s', '', $style );

        // stip any @import from teh css
        $headerFooterStyle = preg_replace( '/@import\s+(url\()?[\'"]?[^\'");]+[\'"]?\)?[^;]*;/', '', $headerFooterStyle );

        $header = '';
        if ( preg_match( '#<header[^>]*>(.*?)</header>#s', $html, $match ) ) {
            $header = '<style>'.$headerFooterStyle.'</style>' . $match[1];
        }

        $footer = '';
        if ( preg_match( '#<footer[^>]*>(.*?)</footer>#s', $html, $match ) ) {
            $footer = '<style>'.$headerFooterStyle.'</style>' .$match[1];
        }

        # the header/footer markup is dropped from the page content itself - puppeteer renders
        # it separately via headerTemplate/footerTemplate into the reserved margin area
        #
        # located by string position rather than by a regular expression: the lazy .*? of
        # '#<main[^>]*>(.*?)</main>#s' has to span the whole document, which exhausts
        # pcre.backtrack_limit (1M by default) as soon as the html carries embedded images - an
        # expense report with a few receipt scans is several MB. preg_match then returns false
        # without raising anything, the whole document including <header> stays in the page
        # content, and the header ends up rendered twice on the first page: once in the flow and
        # once in the margin box. The header/footer patterns above are safe, their lazy part only
        # spans the header/footer itself.
        $main = $html;
        $mainStart = strpos( $html, '<main' );
        $mainEnd = strrpos( $html, '</main>' );
        if ( $mainStart !== false && $mainEnd !== false && $mainEnd > $mainStart ) {
            $contentStart = strpos( $html, '>', $mainStart ) + 1;
            $main = substr( $html, $contentStart, $mainEnd - $contentStart );
        }

        return [
            'html' => '<!DOCTYPE html><html><head><style>'.$style.'</style></head><body>'.$main.'</body></html>',
            'header' => $header,
            'footer' => $footer,
        ];
    }

    /**
     * Maps the output template's PDF options to the options object the remote
     * service passes straight through to puppeteer's page.pdf().
     * @return array
     */
    protected function getPuppeteerOptions(): array
    {
        $options =  [
            'format' => $this->options['page_size'] ?: 'A4',
            'landscape' => $this->options['page_orientation'] === 'L',
            'margin' => [
                'top' => ( $this->options['margin_top'] ?: '0' ).'mm',
                'right' => ( $this->options['margin_right'] ?: '0' ).'mm',
                'bottom' => ( $this->options['margin_bottom'] ?: '0' ).'mm',
                'left' => ( $this->options['margin_left'] ?: '0' ).'mm',
            ],
        ];


        if(!empty($this->parsed_template['header']) || !empty($this->parsed_template['footer'])){
            $options['displayHeaderFooter'] = true;
            $options['headerTemplate'] = $this->parsed_template['header'];
            $options['footerTemplate'] = $this->parsed_template['footer'];
        }


        return $options;
    }

    /**
     * Contact the Spice PDF Service (a hosted puppeteer instance) to render HTML to a PDF file.
     * @param $htmlOutput The HTML code for the PDF file.
     * @return void
     * @throws ServiceUnavailableException In case the service doesn´t do it´s job.
     */
    public function getSpicePdf( $htmlOutput )
    {
        $endpoint = SpiceConfig::getInstance()->get( 'outputtemplates.spice_pdf_service_endpoint' );

        if(empty($endpoint)) {
            throw new ServiceUnavailableException('No Endpoint defined');
        }

        $ch = curl_init(  );
        $curlBody = json_encode([ 'html' => $htmlOutput, 'options' => $this->getPuppeteerOptions() ]);
        $curlOptions = [
            CURLOPT_URL => $endpoint,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => $curlBody,
            CURLOPT_HTTPHEADER => [ 'Content-Type: application/json', 'Content-Length: '.strlen( $curlBody ) ]
        ];
        curl_setopt_array( $ch, $curlOptions );
        $logEntryHandler = new APILogEntryHandler();
        $logEntryHandler->generateOutgoingLogEntry($curlOptions, 'spicepdfservice');
        $logEntryHandler->writeOutogingLogEntry();
        $result = curl_exec( $ch );
        $logEntryHandler->updateOutgoingLogEntry($ch, $result);

        $info = curl_getinfo( $ch );
        if ( $info['http_code'] != 200 ) {
            LoggerManager::getLogger()
                ->error('Spice PDF Service not available or not accessible. Service reports: HTTP error '.$info['http_code'].', "'.$result.'"');
            throw ( new ServiceUnavailableException('Spice PDF Service not available or not accessible. Contact Admin, see CRM log.'))->setFatal( false );
        }

        # the service responds with the raw PDF file, not a JSON envelope
        $this->content = $result;
    }

    public function toDownload($file_name = null)
    {
        if ( !$this->content ) $this->process();
        return $this->content;
    }

    public function toFile($destination_path, $file_name = null)
    {
        $filename = $file_name ?: $this->id.'.pdf';

        if ( !$this->content ) $this->process();

        if ( !file_put_contents("$destination_path/$filename", $this->content) )
            throw new Exception("Could not save file to $destination_path/$filename!");

        return ['name' => $filename, 'path' => $destination_path, 'mime_type' => 'application/pdf'];
    }

}
