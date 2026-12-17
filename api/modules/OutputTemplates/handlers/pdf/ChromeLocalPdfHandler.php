<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\OutputTemplates\handlers\pdf;

use HeadlessChromium\BrowserFactory;
use HeadlessChromium\Clip;
use HeadlessChromium\Exception\CommunicationException;
use HeadlessChromium\Exception\EvaluationFailed;
use HeadlessChromium\Exception\JavascriptException;
use HeadlessChromium\Page;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

class ChromeLocalPdfHandler extends PdfHandler
{
    public $basicFontSize = '9pt';

    public function process($html = null, ?array $options = null)
    {
        parent::process( $html, $options );
        if ( get_class( $this ) === 'SpiceCRM\modules\OutputTemplates\handlers\pdf\ChromeLocalPdfHandler' ) $this->createChromeLocalPdf();
    }

    /**
     * Creates the CSS code google chrome needs to know for rendering the pdf file, using the parameters of the output template.
     * @return string The CSS Code
     */
    public function getPageStyle() {
        return '@page { 
                    size: ' . ( $this->options['page_size'] ?: 'A4' ) . ( $this->options['page_orientation'] === 'L' ? ' landscape' : ' portrait' ).';
                    margin-top: '.( $this->options['margin_top'] ?: '0' ).'mm;
                    margin-right: '.(  $this->options['margin_right'] ?: '0' ).'mm;
                    margin-bottom: '.( $this->options['margin_bottom'] ?: '0' ).'mm;
                    margin-left: '.( $this->options['margin_left'] ?: '0' ).'mm;
                }
            ';
    }

    /**
     * Take the content (HTML) and create a PDF.
     * @return void
     */
    public function createChromeLocalPdf()
    {
        $this->htmlOfPdfCreation = $this->createHtmlForPdf( $this->html_content );
        $this->content = self::createPdf( $this->htmlOfPdfCreation );
    }

    /**
     * Create the HTML code needed by Google Chrome to generate the PDF document.
     * @param $htmlInput The HTML code of the content.
     * @return string The HTML code for Google Chrome.
     */
    public function createHtmlForPdf( $htmlInput )
    {
        $htmlOutput = $htmlInput;

        # Chrome needs for some css (background and background-color) a specific treatment:
        $htmlOutput = preg_replace_callback('#<style>(.*?)</style>#s', function ( $match ) {
            $styleElement = $match[0];
            $styleElement = preg_replace('/(background:(.+?))(;|})/s', '\1!important\3', $styleElement );
            $styleElement = preg_replace('/(background-color:(.+?))(;|})/s', '\1!important\3', $styleElement );
            return $styleElement;
        }, $htmlOutput );

        $htmlOutput = '<!DOCTYPE html>'.$htmlOutput;

        if ( isset( $this->template->header[0] ) or isset( $this->template->footer[0] )) {
            $stylesheetHeaderFooter = "
                <style>
                    #header_cell, #footer_cell, td.header_cell, td.footer_cell { 
                        box-sizing: border-box;
                    }
                    table.header_footer_table {
                        border-spacing: 0;
                        /* for testing: */
                        /* 
                        background-color: #ccf; 
                        */
                    } 
                    header, footer {
                        display: block;
                        position: fixed;
                        width: auto;
                        page-break-before: avoid; /* hack for chrome */
                        /* for testing: */
                        /*
                        background-color: gray;
                        opacity: 0.5; 
                        */
                    }
                    header {
                        top: 0; left: 0; right: 0;
                        margin-top: 1px; /* optical hack */
                    }
                    footer { bottom: 0; left: 0; right: 0; }
                    #header_cell, #footer_cell { height: 0; }
                </style>
            ";


            # Insert layout table, necessary for header and/or footer:
            /*
            $htmlOutput = preg_replace('#<main>(.*?)</main>#su', '
                <table class="header_footer_table">
                    <thead><tr>
                        <td id="header_cell"></td>
                    </tr></thead>
                    <tbody><tr>
                        <td><main>\1</main></td>
                    </tr></tbody>
                    <tfoot><tr>
                        <td id="footer_cell"></td>
                    </tr></tfoot>
                </table>
            ', $htmlOutput, 1 );
            */
            // fix since preg_replace has issues with embedded base64 images
            // ToDo: find longterm solution
            $htmlOutput = str_replace(['<main>', '</main>'], ['
                <table class="header_footer_table">
                    <thead><tr>
                        <td id="header_cell"></td>
                    </tr></thead>
                    <tbody><tr>
                        <td><main>', '</main></td>
                    </tr></tbody>
                    <tfoot><tr>
                        <td id="footer_cell"></td>
                    </tr></tfoot>
                </table>'], $htmlOutput);
        }


        # Javascript, necessary for setting header/footer cell height, by measured header/footer height:
        $handlerSpecificJavascript = '
            <script>
                window.onload = function () {
                    document.getElementById("header_cell").style.height = (document.getElementById("spice_page_header").offsetHeight + 10)+"px";
                    // document.getElementById("header_cell").style.backgroundColor = "red"; // for testing
                    // document.getElementById("header_cell").style.opacity = "0.5"; // for testing
                    document.getElementById("footer_cell").style.height = (document.getElementById("spice_page_footer").offsetHeight + 10)+"px";
                    // document.getElementById("footer_cell").style.backgroundColor = "green"; // for testing
                    // document.getElementById("footer_cell").style.opacity = "0.5"; // for testing
                }
            </script>
        ';

        $handlerSpecificHead = '
            <meta charset="utf-8" />
            <style>'.$this->getPageStyle().'</style>
            <style>
                * { -webkit-print-color-adjust: exact; }
                html, body { padding: 0; margin: 0; }
                html { font-size: '.$this->basicFontSize.'; }
            </style>
            '.$stylesheetHeaderFooter.'
        ';

        # Insert handler specific head elements (styles):
        $htmlOutput = preg_replace('#<head>#s', '<head>'.$handlerSpecificHead, $htmlOutput );

        # Insert handler specific javascript at the end of the document:
        $htmlOutput = preg_replace('#</html>$#s', $handlerSpecificJavascript.'</html>', $htmlOutput );

        # for testing:
        # echo $htmlOutput; exit;

        return $htmlOutput;
    }

    /**
     * generate screenshot
     * @param $html
     * @param string|null $selector
     * @param string|null $format png | jpeg
     * @return string
     * @throws \Exception
     */
    /** how long the screenshot waits for the document and its assets to load, in milliseconds */
    const SCREENSHOT_LOAD_TIMEOUT = 15000;

    /** how long the screenshot waits for chrome to return the captured image, in milliseconds */
    const SCREENSHOT_CAPTURE_TIMEOUT = 10000;

    public static function getScreenshot($html, ?string $selector = null, ?string $format = 'png'): string
    {
        # the screenshot has to run on the same chrome the pdf generation is configured with,
        # otherwise the factory falls back to whatever it can discover on the path
        $chromePath = SpiceConfig::getInstance()->get('outputtemplates.chrome_path');
        $options = SpiceConfig::getInstance()->get('outputtemplates.chrome_no_sandbox', 0) ? ['noSandbox' => true] : [];

        $browserFactory = new BrowserFactory($chromePath);
        $browser = $browserFactory->createBrowser($options);

        try {
            $page = $browser->createPage();

            # the load event waits for the images and fonts of the document, while chrome never emits
            # a network idle event for content set through Page.setDocumentContent
            $page->setHtml($html, self::SCREENSHOT_LOAD_TIMEOUT, Page::LOAD);

            $options = ['format' => $format];

            $options += self::getScreenshotElementRect($page, $selector);

            return $page->screenshot($options)->getBase64(self::SCREENSHOT_CAPTURE_TIMEOUT);

        } catch (\Exception $e) {
            throw new \Exception('Error occurred while generating screenshot: ' . $e->getMessage());
        } finally {
            $browser->close();
        }
    }

    /**
     * get screenshot element rect by css selector
     * @param Page $page
     * @param string|null $selector
     * @return array
     * @throws CommunicationException
     * @throws EvaluationFailed
     * @throws JavascriptException
     * @throws \Exception
     */
    private static function getScreenshotElementRect(Page $page, ?string $selector): array
    {
        if (!$selector) return [];

        # validate the selector
        if (!preg_match('/^[a-zA-Z0-9\-_.#+>\s*]+$/', $selector)) {
            throw new \Exception('ChromeLocalPdfHandler::getScreenshot Invalid html selector');
        }

        $options = [];

        $rect = $page->evaluate("(() => {
                const el = document.querySelector('$selector');
                if (!el) return null;
                const r = el.getBoundingClientRect();
                return { x: r.x, y: r.y, width: r.width, height: r.height };})()"
        )->getReturnValue();

        if ($rect) {
            $options['clip'] = new Clip($rect['x'], $rect['y'], $rect['width'], $rect['height']);
            # an element larger than the browser window, e.g. a whole org chart, is captured in full
            $options['captureBeyondViewport'] = true;
        }

        return $options;
    }

    /**
     * Take the HTML Code and let Google Chrome generate the PDF file.
     * @param $htmlOutput
     * @return string The content of the generated PDF file.
     */
    public static function createPdf( $htmlOutput ) {

        # Create temporary html file, get name for temporary pdf file:
        do {
            $tmpHtmlFilename = tempnam(sys_get_temp_dir(), '');
        } while( !rename( $tmpHtmlFilename, $tmpHtmlFilename .= '.html'));
        file_put_contents( $tmpHtmlFilename, $htmlOutput );
        $tmpPdfFilename = tempnam( sys_get_temp_dir(), '' );

        $chromePath = SpiceConfig::getInstance()->config['outputtemplates']['chrome_path'];
        $chromeNoSandbox = SpiceConfig::getInstance()->get('outputtemplates.chrome_no_sandbox', 0 );

        # also available command line parameters of chrome, but not used:
        # --run-all-compositor-stages-before-draw
        # --enable-logging
        #
        # Sometimes Chrome creates an empty pdf file. In this case try to create the file again, up to 10 times:
        $counter = 0;
        do {
            if ( $counter !== 0 ) unlink( $tmpPdfFilename );
            $counter++;
            exec( sprintf('%s --virtual-time-budget=10000 --headless --disable-gpu --print-to-pdf=%s --no-pdf-header-footer --print-to-pdf-no-header --no-margins'.( $chromeNoSandbox ? ' -no-sandbox':'' ).' %s', escapeshellarg($chromePath), escapeshellarg($tmpPdfFilename), escapeshellarg($tmpHtmlFilename)), $output, $resultCode );
            $fs = filesize( $tmpPdfFilename );
        } while ( $fs < 2000 and $counter < 10 );
        if ( $counter > 1 ) {
            if ( $counter === 10 and $fs < 2000 ) LoggerManager::getLogger()->fatal('chromepdf', 'ChromeLocalPdfHandler: Could not generate PDF successfully after 10 attempts (PDF size less than 2000 Bytes).');
            else LoggerManager::getLogger()->warn('chromepdf', 'ChromeLocalPdfHandler: Problems to generate PDF successfully (PDF size less than 2000 Bytes). Tried '.$counter.' times to succeed.');
        }
        unlink( $tmpHtmlFilename );

        # in case there was an error generating the pdf file:
        if ( $resultCode !== 0 ) {
            unlink( $tmpPdfFilename );
            throw new Exception('Error generating PDF (with handler "chromelocal").');
        }

        $pdfContent = file_get_contents( $tmpPdfFilename );
        unlink( $tmpPdfFilename );

        return $pdfContent;
    }

    public function toDownload($file_name = null)
    {
        if ( !$this->content ) $this->process();
        return $this->content;
    }

    public function toFile($destination_path, $file_name = null)
    {
        if(!$file_name)
            $filename = $this->id.'.pdf';

        if(!$this->content)
            $this->process();

        if(!file_put_contents("$destination_path/$filename", $this->content))
            throw new Exception("Could not save file to $destination_path/$filename!");

        return ['name' => $filename, 'path' => $destination_path, 'mime_type' => 'application/pdf'];
    }

     protected function createInstance() {return null;}
}
