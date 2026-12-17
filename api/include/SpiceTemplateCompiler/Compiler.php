<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceTemplateCompiler;

use DateInterval;
use DateTime;
use DateTimeZone;
use DOMDocument;
use DOMElement;
use DOMXPath;
use SpiceCRM\includes\GenerativeAI\GenerativeAIAgent;
use SpiceCRM\includes\GenerativeAI\GenerativeAIFactory;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\DataStreams\StreamFactory;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceTemplateCompiler\TemplateFunctions\SystemTemplateFunctions;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDomainValidation;
use SpiceCRM\includes\SugarObjects\LanguageManager;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\SysModuleFilters\SysModuleFilters;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\includes\utils\SpicePdfLibClient;
use SpiceCRM\modules\Users\User;
use Throwable;

// CR1000360

/*
 * a class to compile templates. used in EmailTemplates and OutputTemplates...
 *
 * this allows logic in html templates to be parsed.
 *
 * parse variables:
 *   <p>this is the account {bean.name} with contact {bean.contacts.first_name}</p>
 *   typical starting point is bean but can also be current_user or system for system functions
 *   on the bean the value can be an object value or a method to be called
 *
 * loop through arrays with data-spicefor
 *      <table style="height: 64px;" width="100%">
 *          <tbody>
 *              <tr data-spicefor="bean.contacts as contact">
 *                  <td style="width: 33%;">{contact.first_name}</td>
 *                  <td style="width: 33%;">{contact.last_name}</td>
 *                  <td style="width: 33%;">{contact.email1}</td>
 *              </tr>
 *          </tbody>
 *      </table>
 *
 *      add spoicefor as an attribute to add a loop
 *
 * add conditions with data-spiceif
 *      <p data-spiceif="bean.industry == 'Chemicals'">a chemicals customer</p>
 *
 * mark the place of a signature with data-spicesignature, the element becomes a signature field of that name in the PDF,
 * data-spicesignature-module and data-spicesignature-id name the record that is to sign it
 *      <div data-spicesignature="Sig1" data-spicesignature-module="Contacts" data-spicesignature-id="{bean.contact_id}" style="width: 60mm; height: 15mm; border-bottom: 1px solid #000"></div>
 *
 */

class SpiceFor {
    public function __construct( $dataArray )
    {
        foreach ( $dataArray as $k => $v ) $this->{$k} = $v;
    }
}

class Compiler
{
    # what an uploaded file is served as when the bean does not say, a jpeg served as png relies on
    # the reader sniffing it
    const DEFAULT_FILE_MIME_TYPE = 'image/png';

    # a file of this type is rasterized into page images first, an img element cannot embed a pdf
    const PDF_MIME_TYPE = 'application/pdf';

    # what a pdf starts with, so one uploaded without its mime type recorded is still recognized
    const PDF_MAGIC_BYTES = '%PDF-';

    # how many further pages of a pdf sit next to each other before the row wraps
    const PDF_THUMBNAILS_PER_ROW = 2;

    # the share of the box of the field the first page keeps when a thumbnail row sits underneath it,
    # leaving the row the rest: the fewer thumbnails to a row, the wider and so the taller they are
    const PDF_FIRST_PAGE_HEIGHT_SHARE = 70;

    # up to this many pages are rendered underneath each other, each of them readable. beyond it the
    # first page keeps the box and the rest follow as thumbnails, they would be too small stacked
    const PDF_STACKED_PAGES = 2;

    /**
     * @var bool if true keep the comment tags
     */
    public $keepComments = true;
    public $additionalValues;
    public $doc;
    public $root;
    public $lang;
    public $pipeFunctions = null;
    public $noPipeFunctions = null;
    public $app_list_strings = [];
    /**
     * holds the current template class to enable access it by {template.key}
     * @var mixed
     */
    private $currentTemplate;
    /**
     * holds the root template class to enable access it by {root_template.key}
     * @var mixed
     */
    private $rootTemplate;

    /**
     * the type of the validations met while compiling, keyed by validation
     * @var array
     */
    private $validationTypes = [];

    /**
     * the values of the foreign validations met while compiling, keyed by validation and value
     * @var array
     */
    private $foreignValidationOptions = [];

    public function __construct($template)
    {
        $this->initialize($template);
    }

    /**
     * set the current template
     * initialize a DOM Document
     * @param $template
     */
    private function initialize($template){

        if (empty($this->rootTemplate)) {
            $this->rootTemplate = $template;
        }

        $this->currentTemplate = $template;
        $this->doc = new DOMDocument('1.0');
        $this->root = $this->doc->appendChild( $this->doc->createElement('html') );
    }

    /**
     * List of IDs of possible parent templates (to prevent recursions).
     * @var
     */
    public $idsOfParentTemplates = [];

    public function compile($txt, $bean = null, $lang = null, ?array $additionalValues = null, $additionalBeans = [], $additionalStyleId = null, $bodyContentOnly = false, $headItems = [])
    {
        $this->additionalValues = $additionalValues;
        $this->lang = empty( $lang ) ? AuthenticationController::getInstance()->getCurrentUser()?->getPreference('language') : $lang;
        if ( empty( $this->lang )) $this->lang = 'de_DE';

        $this->loadEnumTranslations($lang);

        $dom = new DOMDocument();

        #$html = preg_replace("/\n|\r|\t/", "", html_entity_decode($txt, ENT_QUOTES));
        $dom->loadHTML('<?xml encoding="utf-8"?>' . html_entity_decode($txt, ENT_QUOTES));

        preg_match_all('/<img[^>]+src="([^"]*)"/i', $txt, $matches);

        # escaping the ampersands and ensuring the proper img URL encoding
        $fixedImgSources = [];
        foreach ($matches[1] as $src) {
            $fixedSrc = str_replace('&', '&amp;', $src);
            $fixedImgSources[] = $fixedSrc;
        }

        $tags = $dom->getElementsByTagName('img');
        foreach ($tags as $index => $tag) {
            $tag->setAttribute('src', $fixedImgSources[$index]);
        }

        // handle the beans array
        $beans = ['bean' => $bean];
        foreach($additionalBeans as $beanName => $beanObject){
            $beans[$beanName] = $beanObject;
        }

        $dummy = $dom->getElementsByTagName('html');
        foreach( $this->parseDom( $dummy[0], $beans ) as $newElement ){
            $this->root->appendChild($newElement);
        }

        if (!is_array($additionalStyleId)) {
            $additionalStyleId = !$additionalStyleId ? [] : [$additionalStyleId];
        }

        // add additonal Head Items
        foreach ($headItems as $headItem) $this->addHeadItem($headItem);

        // add addtional style items
        foreach ($additionalStyleId as $id) $this->addStyleTag($id);

        if ($bodyContentOnly) {
            return str_replace(['<body>', '</body>'], '', $this->doc->saveHTML($this->doc->getElementsByTagName('body')->item(0)));
        } else {
            return $this->doc->saveHTML();
        }
    }

    /**
     * load enum translations
     * @param string|null $lang
     * @return void
     * @throws \Exception
     */
    private function loadEnumTranslations(?string $lang): void
    {
        $this->app_list_strings = SpiceUtils::returnAppListStringsLanguage($lang);
    }

    /**
     * add style tag to the dom
     * @param string|null $additionalStyleId
     * @return void
     * @throws \Exception
     */
    private function addStyleTag(?string $additionalStyleId): void
    {
        if (!$additionalStyleId) return;

        $head = $this->root->getElementsByTagName('head')[0];

        if (!$head) {
            $head = $this->doc->createElement('head');
            $this->doc->appendChild($head);
        }

        $db = DBManagerFactory::getInstance();

        $content = (string) $db->getOne("SELECT csscode FROM sysuihtmlstylesheets WHERE id = " . $db->quoted($additionalStyleId));

        if (empty($content)) return;

        $styleElement = $this->doc->createElement('style', html_entity_decode($content, ENT_QUOTES));
        $typeAttr = $this->doc->createAttribute('type');
        $typeAttr->value = 'text/css';
        $styleElement->appendChild($typeAttr);

        $head->appendChild($styleElement);
    }

    /**
     * add attributes to the header
     *
     * headitem needs to have type and optional content
     * and an array of attributes
     *
     * @return void
     * @throws \Exception
     */
    private function addHeadItem($headItem): void
    {

        $head = $this->root->getElementsByTagName('head')[0];

        if (!$head) {
            $head = $this->doc->createElement('head');
            $this->doc->appendChild($head);
        }

        $headElement = $this->doc->createElement($headItem['type'], html_entity_decode($headItem['content'], ENT_QUOTES));
        foreach ($headItem['attrs'] as $attrName => $attrValue) {
            $addAttr = $this->doc->createAttribute($attrName);
            $addAttr->value = $attrValue;
            $headElement->appendChild($addAttr);
        }

        $head->appendChild($headElement);
    }

    /**
     * apply inline styles from a stylesheet that are marked with spice-compiler-inline comment
     * the selector must be either an id selector or an html tag name e.g. #myElementId or body
     * @param string $html
     * @param string $cssCode
     * @return string
     */
    public static function applyInlineStyles(string $html, string &$cssCode): string
    {
        if (empty($cssCode)) return $html;

        $doc = new DOMDocument();
        // load html and use utf-8 encoding
        $doc->loadHTML('<?xml encoding="utf-8"?>' . $html);

        # regex example /* spice-compiler-inline */ #spice { font-family: 'Titillium Web', sans-serif;}
        $tagsFound = preg_match_all("/\/\*\s*spice-compiler-inline\s*\*\/\s*(#*\w+)\s*{([^{}]+?)}/", $cssCode, $matches);

        if ($tagsFound < 1) return $html;

        # loop though all the found comments for inline styles
        for ($i = 0; $i < count($matches[0]); $i++) {

            $elements = [];

            # check if the selector is id or tag name and get the elements
            if (str_starts_with($matches[1][$i], '#')) {
                $elementWithId = $doc->getElementById(substr($matches[1][$i], 1));
                if ($elementWithId) $elements[] = $elementWithId;

            } else {
                $elements = $doc->getElementsByTagName($matches[1][$i]);
            }

            # apply the style to the elements
            foreach ($elements as $element) {
                $style = $element->getAttribute('style');
                $element->setAttribute('style', $matches[2][$i] . $style);
            }
        }

        $cssCode = preg_replace("/\/\*\s*spice-compiler-inline\s*\*\/\s*#*\w+\s*{[^{}]+?}/", '', $cssCode);

        return $doc->saveHTML();
    }

    private function parseDom($thisNode, $beans = []){
        $elements = [];

        if (!$thisNode || !$thisNode->hasChildNodes()) return $elements;

        foreach ($thisNode->childNodes as $node)
        {
            switch(get_class($node)){
                case 'DOMDocumentType':
                    $this->parseDom($node, $beans);
                    break;

                case 'DOMCdataSection':
                    $newElement = $this->doc->createCDATASection($node->data);
                    $elements[] = $newElement;
                    break;
                case 'DOMText':
                    $elementcontent = $this->compileblock($node->textContent, $beans, $this->lang);
                    // check if we have embedded HTML that is returned from the replaceing functions
                    // ToDo: check if there is not a nice way to do this
                    if(strip_tags($elementcontent) != $elementcontent) {
                        $elementdom = new DOMDocument();
                        # $elementhtml = preg_replace("/\n|\r|\t/", "", html_entity_decode($elementcontent, ENT_QUOTES));
                        $elementhtml = html_entity_decode($elementcontent, ENT_QUOTES);
                        $elementdom->loadHTML('<?xml encoding="utf-8"?><embedded>'.$elementhtml.'</embedded>');
                        $embeddednode = $elementdom->getElementsByTagName('embedded');
                        $elements[] = $this->createNewElement($embeddednode[0], $beans);
                    } else {
                        $newElement = $this->doc->createTextNode($elementcontent);
                        $elements[] = $newElement;
                    }
                    break;
                case 'DOMComment':
                    if ($this->keepComments) {
                        $comment = $this->doc->createComment($node->data);
                        $elements[] = $comment;
                    }
                    break;
                case 'DOMElement':
//                    $newElement = $this->doc->createElement($node->tagName);

                    // check spiceif, spicefor
                    if($node->getAttribute('data-spiceif')){
                        $spiceif = $node->getAttribute('data-spiceif');
                        if ($this->processCondition($spiceif, $beans)) {
                            $elements[] = $this->createNewElement($node, $beans);
                        }
                    }
                    else if($node->getAttribute('data-spicefor')){
                        $spicefor = $node->getAttribute('data-spicefor');

                        // check if we have a curly brackets statement
                        $matches = [];
                        $matched = preg_match("/{(.*?)}/", $spicefor,  $matches);
                        if($matched) {
                            $linkedBeans = $this->handleSubstitution($matches[1], $beans);
                            $forArray = explode(" as ", $spicefor);
                        } else {
                            // CR1000360
                            // split looking for pipes
                            $attributeParts = preg_split("/(\|)/", $spicefor);
                            $countParts = count($attributeParts);
                            $params = [];

                            // scenario 1: we have 1 parts only. This means NO additional parameters
                            // $attributeParts[0] = bean.linkname as linkedbean (the full haystack returned when no match) or
                            // $attributeParts[0] = func.functionname as function (a template function to be called)
                            if ($countParts == 1) {
                                $forArray = explode(" as ", $attributeParts[0]);
                            }

                            // scenario 2: we have 3 parts. This means additional parameters
                            // CR1000360 check on params (like filter)
                            // $attributeParts[0] = bean.linkname | func.functionname
                            // $attributeParts[1] = some_urlencode_sring (the string between the pipes)
                            // $attributeParts[2] = as linkedbean
                            if ($countParts == 3) {
                                // string " as linkedbean" to "linkedbean"
                                $attributeParts[2] = substr($attributeParts[2], 4, strlen($attributeParts[2]));
                                $forArray = [$attributeParts[0], $attributeParts[2]];
                                $params = $this->parsePipeToArray($attributeParts[1]);
                            }

                            if (str_starts_with($forArray[0], 'value.') && $this->additionalValues[explode('.', $forArray[0])[1]]) {
                                $linkedBeans = $this->additionalValues[explode('.', $forArray[0])[1]];
                            } elseif (str_starts_with($forArray[0], 'func.')) {
                                $tplFunctionName = explode('.', $forArray[0])[1];
                                $linkedBeans = $this->doFunction($tplFunctionName, '', $beans) ;
                            }
                            else {
                                $linkedBeans = $this->getLinkedBeans($forArray[0], NULL, $beans, $params); // CR1000360 added $params
                            }
                        }
                        foreach ($linkedBeans as $index => $linkedBean) {
                            // set the params for teh first or last entry
                            $params = [];
                            if( $index === 0 ) $params[] = 'data-spicefor-first';
                            if ( $index === count($linkedBeans) - 1) $params[] = 'data-spicefor-last';
                            if ( $index > 0 and $index < count($linkedBeans) - 1 ) $params[] = 'data-spicefor-inner';
                            if ( (int)$index % 2 === 0 ) $params[] = 'data-spicefor-even';
                            if ( (int)$index % 2 === 1 ) $params[] = 'data-spicefor-odd';

                            $spiceforParent = ( isset( $beans['spicefor'] ) ? $beans['spicefor'] : null );
                            $elements[] = $this->createNewElement(
                                $node,
                                array_merge( $beans, [
                                    $forArray[1] => $linkedBean,
                                    'spicefor' => new SpiceFor([
                                        'index' => $index,
                                        'index_one_based' => $index + 1,
                                        'first' => ( $index === 0 ),
                                        'last' => ( $index === count( $linkedBeans ) - 1 ),
                                        'inner' => ( $index > 0 and $index < count( $linkedBeans ) - 1 ),
                                        'even' => ( (int)$index % 2 === 0 ),
                                        'odd' => ( (int)$index % 2 === 1 ),
                                        'parent' => $spiceforParent,
                                        'total' => count( $linkedBeans )
                                    ])
                                ]), $params);
                            // $response .= $this->processBlocks($this->getBlocks($contentString), array_merge($beans, [$forArray[1] => $linkedBean]), $lang);
                        }
                        break;
                        # sub template
                    } else if( $node->getAttribute('data-spicetemplate')) {
                        $templateId = $node->getAttribute('data-spicetemplate');
                        if ( !in_array( $templateId, $this->idsOfParentTemplates )) { # prevents recursion (sub template is the same as template)

                            $subTemplate = BeanFactory::getBean('OutputTemplates', $templateId);
                            $bodyFieldName = 'body';

                            if (!$subTemplate) {
                                $subTemplate = BeanFactory::getBean('EmailTemplates', $templateId);
                                $bodyFieldName = 'body_html';
                            }

                            if (!$subTemplate) {
                                $subTemplate = BeanFactory::getBean('TextMessageTemplate', $templateId);
                            }
                            $subTemplate->idsOfParentTemplates = $this->idsOfParentTemplates;

                            if ( !isset( $subTemplate->id[0] )) {
                                throw new BadRequestException("{$this->module_name}: Subtemplate with ID '$templateId' not found.");
                            }

                            // set the current template from the embedded template to enable access to by {template.key}
                            $previousTemplate = $this->currentTemplate;
                            $this->currentTemplate = $subTemplate;

                            $subDoc = new DOMDocument();
                            # The empty span is a workaround to make loadHTML() work with things like <div data-spiceif="....">...</div>.
                            # LIBXML_HTML_NOIMPLIED is necessary to prevent loadHTML from adding <html> and <body> around.
                            $subDoc->loadHTML( '<span></span>'.mb_convert_encoding($subTemplate->$bodyFieldName, 'HTML-ENTITIES', 'UTF-8'), LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
                            foreach ( $subDoc->childNodes as $item ) {
                                # ignore the item if it is a comment or any other item that does not have a tagName property
                                if (!$item->tagName) continue;
                                $elements[] = $this->createNewElement( $item, $beans );
                            }

                            // reset the current template from the previous template
                            $this->currentTemplate = $previousTemplate;

                        } else {
                            throw new BadRequestException("{$this->module_name}: Recursion with embedded template detected/prevented.");
                        }
                        # handle rss rendering
                    } else if ($node->tagName !== 'td' && in_array('rss-container', explode(' ', $node->getAttribute('class') ?? ''))) {

                        $node = $this->parseRSSFeed($node);

                        $elements[] = $this->createNewElement($node, $beans);
                    } else if ($node->getAttribute('data-media-article')) {

                        $node = $this->parseMediaArticle($node);
                        $elements[] = $this->createNewElement($node, $beans);
                    } else {
                        $elements[] = $this->createNewElement($node, $beans);
                    }
                    break;
            }
        }
        return $elements;
    }

    /**
     * read the media article content and fill in the part elements with its content
     * @param DOMElement $node
     * @return DOMElement
     */
    private function parseMediaArticle(DOMElement $node)
    {
        $article = BeanFactory::getBean('MediaArticles', $node->getAttribute('data-media-article'));

        if (!$article) return $node;

        $publicUrl = SpiceConfig::getInstance()->config['mediafiles']['public_url'] ?? 'https://cdn.spicecrm.io/';

        $finder = new DomXPath($node->ownerDocument);

        $mediaFiles = null;

        $articleParts = $finder->query("//*[@data-media-article-part]", $node);

        foreach ($articleParts as $articlePart) {

            [$scope, $value] = explode('.', $articlePart->getAttribute('data-media-article-part'));

            switch ($scope) {
                case 'article':
                    foreach ($articlePart->childNodes as $childNode) {
                        if (get_class($childNode) != 'DOMElement') continue;
                        $childNode->nodeValue = $article->$value;
                    }
                    break;
                case 'media_article_image_size':

                    # load the media files when needed
                    if (!$mediaFiles) {
                        $mediaFiles = $article->get_linked_beans('mediafiles');
                    }

                    foreach ($mediaFiles as $mediaFile) {
                        if ($mediaFile->media_article_image_size != $value) continue;

                        foreach ($articlePart->getElementsByTagName('img') as $childNode) {
                            $childNode->setAttribute('src', "$publicUrl$mediaFile->id");
                        }

                        break;
                    }
                    break;

            }
        }

        return $node;
    }

    /**
     * parse rss content from the url in the item template
     * @param DOMElement $node
     * @return DOMElement
     */
    private function parseRSSFeed(DOMElement $node)
    {
        $finder = new DomXPath($node->ownerDocument);

        # read the rss data required for the fetch
        $data = $finder->query("//*[@data-spice-rss]", $node);
        $url = $data[0]->getAttribute('data-spice-rss');
        $limit = $data[0]->getAttribute('data-spice-rss-count') ?? 3;

        $xml = simplexml_load_file($url);

        if (!$xml) return $node;

        $itemsTemplates = $this->getElementsByClassName($node, 'rss-item');

        $currentIndex = 0;

        foreach ($xml->channel->item as $xmlItem) {

            if ($currentIndex == $limit) break;

            $this->setRSSItemImage($itemsTemplates[$currentIndex], $xmlItem->enclosure->attributes()['url']);

            $this->setRSSItemHeader($itemsTemplates[$currentIndex], $xmlItem->title, $xmlItem->link);

            $this->setRSSItemDate($itemsTemplates[$currentIndex], $xmlItem->pubDate);

            $this->setRSSItemDescription($itemsTemplates[$currentIndex], $xmlItem->description);

            $currentIndex++;
        }

        return $node;
    }

    /**
     * get elements by class name
     * @param DOMElement $item
     * @param string $className
     * @return array
     */
    private function getElementsByClassName(DOMElement $item, string $className)
    {
        $children = [];

        foreach ($item->getElementsByTagName('td') as $childNode) {
            if (!in_array($className, explode(' ', $childNode->getAttribute('class') ?? ''))) continue;
            $children[] = $childNode;
        }

        return $children;
    }

    /**
     * replace rss item description placeholder with the content
     * @param DOMElement $item
     * @param string $title
     * @param string $link
     * @return void
     */
    private function setRSSItemHeader(DOMElement $item, string $title, string $link)
    {
        $itemHeader = $this->getElementsByClassName($item, 'rss-header')[0];

        foreach ($itemHeader->getElementsByTagName('a') as $childNode) {
            $childNode->nodeValue = $title;
            $childNode->setAttribute('href', $link);
        }
    }

    /**
     * replace rss item image src
     * @param DOMElement $item
     * @param string $src
     * @return void
     */
    private function setRSSItemImage(DOMElement $item, string $src)
    {
        $itemHeader = $this->getElementsByClassName($item, 'rss-image')[0];

        foreach ($itemHeader->getElementsByTagName('img') as $childNode) {
            $childNode->setAttribute('src', $src);
        }
    }

    /**
     * replace rss item description placeholder with the content
     * @param DOMElement $item
     * @param string $description
     * @return void
     */
    private function setRSSItemDescription(DOMElement $item, string $description)
    {
        $description = implode(' ', array_slice(explode(' ', $description), 0, 20));
        $descriptionContainer = $this->getElementsByClassName($item, 'rss-description')[0];

        foreach ($descriptionContainer->childNodes as $childNode) {
            if (get_class($childNode) != 'DOMElement') continue;
            $childNode->nodeValue = $description;
        }
    }

    /**
     * replace rss item date placeholder with the content
     * @param DOMElement $item
     * @param string $date
     * @return void
     */
    private function setRSSItemDate(DOMElement $item, string $date)
    {
        $pubDate = date('d.m.Y H:i',strtotime($date));
        $itemDate = $this->getElementsByClassName($item, 'rss-date')[0];

        foreach ($itemDate->childNodes as $childNode) {
            if (get_class($childNode) != 'DOMElement') continue;
            $childNode->nodeValue = $pubDate;
        }
    }

    /**
     *
     * @param $thisElement
     * @param $beans
     * @param array $params .. an array of additonal params, currentlyused for first and last in an spicefor loop
     * @return mixed
     * @throws BadRequestException
     */
    private function createNewElement($thisElement, $beans, $params = []){
        $newElement = $this->doc->createElement($thisElement->tagName);
        if($thisElement->hasAttributes()){
            foreach($thisElement->attributes as $attribute){
                switch($attribute->nodeName){
                    case 'data-spicefor':
                    case 'data-spiceif':
                        break;
                    case 'data-spicefor-first':
                    case 'data-spicefor-last':
                    case 'data-spicefor-inner':
                    case 'data-spicefor-even':
                    case 'data-spicefor-odd':
                        if(in_array($attribute->nodeName, $params)){
                            $newAttribute = $this->doc->createAttribute($attribute->nodeName);
                            $newAttribute->value = htmlspecialchars($this->compileblock($attribute->nodeValue, $beans, $this->lang));
                            $newElement->appendChild($newAttribute);
                        }
                        break;
                    default:
                        $newAttribute = $this->doc->createAttribute($attribute->nodeName);
                        $newAttribute->value = htmlspecialchars($this->compileblock($attribute->nodeValue, $beans, $this->lang));
                        $newElement->appendChild($newAttribute);
                }
            }
        }
        foreach($this->parseDom($thisElement, $beans) as $newChild){
            $newElement->appendChild($newChild);
        }
        if ($thisElement->getAttribute('data-spicesignature')) {
            $this->addSignatureLink($newElement, PdfSignatureFieldWriter::buildLinkUrl(
                $this->compileblock($thisElement->getAttribute('data-spicesignature'), $beans, $this->lang),
                $this->compileblock($thisElement->getAttribute('data-spicesignature-module'), $beans, $this->lang),
                $this->compileblock($thisElement->getAttribute('data-spicesignature-id'), $beans, $this->lang)
            ));
        }
        return $newElement;
    }

    /**
     * covers the element with an invisible link that names the signature field, PdfSignatureFieldWriter turns it into the field
     *
     * @param DOMElement $element
     * @param string $linkUrl the address built by PdfSignatureFieldWriter::buildLinkUrl()
     * @return void
     */
    private function addSignatureLink(DOMElement $element, string $linkUrl): void
    {
        # the link takes the size of the element, the element has to be its containing block for that
        $element->setAttribute('style', 'position: relative; ' . $element->getAttribute('style'));

        $link = $this->doc->createElement('a');
        $link->setAttribute('href', $linkUrl);
        $link->setAttribute('style', 'position: absolute; top: 0; left: 0; right: 0; bottom: 0; display: block;');
        $element->appendChild($link);
    }

    /**
     * recursive function to explode a locator string and return an aray of beans following the path
     *
     * @param $locator the string to find the link e.g. bean.contacts.calls
     * @param $obj
     * @param $beans the current set of beans in teh scope of the locator string
     * @param $params Array additional parameters to pass to get_linked_beans()
     * @return array of beans
     */
    private function getLinkedBeans($locator, $obj = NULL, $beans = [], $params = [])
    {
        $parts = explode('.', $locator);

        // if we do not have an object we try to resolve it
        if (!$obj) {
            $obj = $this->getObject( $parts[0], $beans );
        }
        // if we do not find it return an empty object
        if (!$obj) return [];

        // if we have only part[0] => then we have an array of additional beans
        // or some other object that we want to use in a template
        if(count($parts) == 1){
            if(!is_array($beans[$parts[0]])) return [];
            return $beans[$parts[0]];
        }

        // check that the field is a link
        if ($obj->field_defs[$parts[1]]['type'] != 'link') return [];

        $obj->load_relationship($parts[1]);
        $relModule = $obj->{$parts[1]}->getRelatedModuleName();

        // CR1000360 additional params for get_linked_beans
        $sort_array = [];
        if(isset($params['sort_array'])) {
            $sort_array = array_merge($sort_array, $params['sort_array']);
        }
        $begin_index = 0;
        if(isset($params['begin_index'])) {
            $begin_index = $params['begin_index'];
        }

        // end_index is deprecated. Keep for compatibility with older Templates
        $end_index = -1;
        $limit = -1;
        if(isset($params['end_index'])) {
            $limit = $params['end_index'];
        }
        if(isset($params['limit'])) {
            $limit = $params['limit'];
        }

        $deleted = 0;
        if(isset($params['deleted'])) {
            $deleted = $params['deleted'];
        }
        $optional_where = '';
        if(isset($params['filter']) && !empty($params['filter'])) {
            $filter = new SysModuleFilters();

            if(isset($params['filterparams']) && $params['filterparams'] > 0){
                $optional_where = $filter->generateWhereClauseForFilterId($params['filter'], '', $obj);
            }
            else{
                $optional_where = $filter->generateWhereClauseForFilterId($params['filter']);
            }
        }

        $linkedBeans = $obj->get_linked_beans($parts[1], $relModule, $sort_array, $begin_index, $limit, $deleted, $optional_where); // CR1000360 added optional_where

        if (count($parts) > 2) {
            $deepLinkedBeans = [];
            foreach ($linkedBeans as $linkedBean) {
                array_shift($parts);
                $deepLinkedBeans = array_merge($deepLinkedBeans, $this->getLinkedBeans(implode(".", $parts),$linkedBean, $beans, $params));
            }
            return $deepLinkedBeans;
        } else {
            return $linkedBeans;
        }
    }

    private function processCondition($condition, $beans)
    {

        // match regular operators
        // preg_match_all('/[\!<>=\/\*]+/', html_entity_decode($condition), $operators);

        // if we match none or more than one operator this cannot be true and return false
        //if(count($operators) != 1) return false;

        $conditionparts = explode(' ', $condition, 3);

        //parse pipe if passed in

        $value1 = $this->handleSubstitution($conditionparts[0], $beans, true);
        if ( count( $conditionparts ) === 1 and is_bool( $value1 )) return $value1;
        if ( count( $conditionparts ) > 1) {
            $value2 = trim($this->handleSubstitution($conditionparts[2], $beans, true), "'");
        }
        # a pipe function returning a bool must not be cast to "1"/"" - compare it as bool, e.g. "x|checkProductType:'A' == true"
        if ( is_bool( $value1 )) {
            $value2 = filter_var( $value2, FILTER_VALIDATE_BOOLEAN );
        } else {
            $value1 = trim( (string)$value1, "'" );
        }

        switch (strtolower($conditionparts[1])) {
            case '>':
                return $value1 > $value2;
            case '>=':
                return $value1 >= $value2;
            case '<':
                return$value1 < $value2;
            case '<=':
                return $value1 <= $value2;
            case '===':
                return $value1 === $value2;
            case '==':
                return $value1 == $value2;
            case '!=':
                return $value1 != $value2;
            case 'contains':
                return str_contains($value1, trim($value2, "'"));
            case 'notContains':
                return !str_contains($value1, trim($value2, "'"));
            case 'in':
                return in_array( $value1, explode( ",", $value2));
            case 'notin':
                return !in_array( $value1, explode( ",", $value2));
        }
        return false;

    }

    /**
     * @param $locator
     * @param $beans
     * @param bool $keepFetchedRowValue // parameter added for CR1000371: enum value shall remain raw value when used in a condition. See processCondition()
     * @return mixed|string
     */
    private function getValue($locator, $beans, $keepFetchedRowValue = false)
    {
        $parts = explode('.', $locator);
        $part = $parts[0];

        // get the object
        $obj = $this->getObject( $part, $beans );
        if (!$obj) return '';

        /**
         * loop recursively through the parts to load relations and return the last part of it
         * {bean.product.publisher.name}
         *  bean ->
         *      product = link -> load product ->
         *          publisher = link -> load publisher ->
         *              name = attribute -> return value;
         */
        $loopThroughParts = function ($obj, $level = 0, $keepFetchedRowValue) use (&$parts, &$loopThroughParts) {

            $part = $parts[$level];
            if ( is_object($obj) and get_class( $obj ) === 'SpiceCRM\includes\SpiceTemplateCompiler\SpiceFor' ) {
                if ( $part === 'parent' ) {
                    $level++;
                    return $loopThroughParts($obj->parent, $level, false );
                } else {
                    $value = $obj->{$part};
                }
            }
            elseif (is_callable([$obj, $part])) {
                $value = $obj->{$part}();
            } else {
                # the password hash of a user never goes into a document
                if ($obj instanceof User && $part === 'user_hash') return '';
                $field = $obj->field_defs[$part];
                switch ($field['type']) {
                    case 'link':
                        $next_bean = $obj->get_linked_beans($field['name'], $field['bean_name'])[0];
                        if ($next_bean) {
                            $level++;
                            return $loopThroughParts($next_bean, $level, $keepFetchedRowValue);
                        } else {
                            $value = '';
                        }
                        break;
                    case 'relate':
                        $next_bean = BeanFactory::getBean($obj->field_defs[$part]['module'], $obj->{$obj->field_defs[$part]['id_name']});
                        if ($next_bean) {
                            $level++;
                            return $loopThroughParts($next_bean, $level);
                        } else {
                            $value = '';
                        }
                        break;
                    case 'enum':
                        $value = $obj->{$part};
                        if(!$keepFetchedRowValue) {
                            $value = $this->getEnumLabel($obj->field_defs[$part], $obj->{$part});
                        }
                        break;
                    case 'categories':
                        $value = SpiceUtils::renderCategoryTreeEntry($obj, $obj->_module, $part, $this->lang);
                        break;
                    case 'multienum':
                        $value = $obj->{$part};
                        if(!$keepFetchedRowValue) {
                            $values = explode(',', $obj->{$part});
                            foreach ($values as &$value) {
                                $value = trim($value, '^');
                                $value = $this->app_list_strings[$obj->field_defs[$part]['options']][$value];
                            }
                            $value = implode(', ', $values);
                            // unencodeMultienum can't be used because of a different language...
                            //$value = implode(', ', SpiceUtils::unencodeMultienum($obj->{$parts[$level]}));
                        }
                        break;
                    default:
                        $value = $obj->{$part};
                        break;
                }
            }
            return $value;
        };

        return $loopThroughParts($obj, 1, $keepFetchedRowValue );
    }

    public function getObject( $object, $beans ) {

        switch ($object) {
            case 'current_user':
                $obj = AuthenticationController::getInstance()->getCurrentUser();
                break;
            case 'system':
                $obj = new System();
                break;
            case 'value':
                #var_dump($this->additionalValues);
                #exit;
                $obj = (object)$this->additionalValues;
                break;
            case 'func':
                $obj = new SystemTemplateFunctions();
                break;
            case 'template':
                $obj = BeanFactory::getBean($this->currentTemplate->_module, $this->currentTemplate->id);
                break;
            case 'root_template':
                $obj = BeanFactory::getBean($this->rootTemplate->_module, $this->rootTemplate->id);
                break;
            case 'ai':
                $obj = (object)[];
                break;
            default:
                $obj = $beans[$object];
        }

        return $obj ?: false;
    }

    /**
     * compile the HTML block and return the results
     * @param $txt
     * @param array $beans
     * @param string|null $lang
     * @param bool $standalone if true, call initial functions before compiling e.g. loadEnumTranslations
     * @return string
     * @throws \Exception
     */
    public function compileblock($txt, array $beans = [], ?string $lang = 'en_us', bool $standalone = false): string
    {
        if (empty($txt)) return '';

        if ($standalone) {
            # a field compiled on its own (e.g. a subject) never ran compile(), so template functions would see no language
            if (empty($this->lang)) $this->lang = $lang;
            $this->loadEnumTranslations($lang);
        }

        $resultText = '';
        $remainingText = $txt;
        while ( strlen( $remainingText )) {

            # Only normal text, without curly brackets?
            if (preg_match('#^([^\{]+)$#s', $remainingText, $matches)) {
                $resultText .= $matches[1];
                break;
            }

            # Normal text preceding a curly bracket:
            if ( preg_match('#^([^\{]+)(\{.*)$#s', $remainingText, $matches)) {
                $resultText .= $matches[1];
                $remainingText = $matches[2];
            }

            preg_match('#^\{([^\}]*)(.*)$#s', $remainingText, $matches);
            # No closing curly bracket? Cancel the parsing, all is normal text.
            if ( strlen($matches[1]) === 0 or !isset($matches[2][0])) {
                $resultText .= $matches[0];
                break;
            } else {
                # tataaaa! found something to subsitute!
                $resultText .= $this->handleSubstitution( $matches[1], $beans );
            }

            if ( isset( $matches[2][1] )) {
                $remainingText = substr( $matches[2], 1 );
            } else {
                $remainingText = '';
            }
            continue;
        }

        return $resultText;

    }

    function handleSubstitution( $string, $beans, $raw = false ) {
        $items = preg_split('#\|#', $string );
        $currentValue = $this->getValueForCompileblock( $items[0], $beans, $raw);
        for ( $i = 1; $i < count( $items ); $i++ ) {
            if (( $temp = $this->doPipeItem( $currentValue, $items[$i], $beans )) === false ) break;
            $currentValue = $temp;
        }
        return $currentValue;
    }

    /**
     * generate an AI content and return the result text
     * @param string $function
     * @param string $param
     * @param SpiceBean|null $bean
     * @return string
     * @throws Exception
     */
    private function generateAIContent(string $function, ?string $param, ?SpiceBean $bean): string
    {
        switch ($function) {
            case 'parsePrompt':
                $idOrName = str_replace("'", '', $param);
                $agent = new GenerativeAIAgent($idOrName, $this->lang, $bean);
                return $agent->submit()->parts[0]->text;
            case 'generateContent':
                $text = $param;
                return GenerativeAIFactory::getInstance()->generateContent($text)->parts[0]->text;
        }
        return '';
    }

    /**
     * a file field as inline images: the file itself when it is an image, and its pages when it is a
     * pdf, which an img element cannot embed. up to PDF_STACKED_PAGES pages are rendered underneath
     * each other, sharing the box the template gives the field. a longer pdf shows its first page in
     * most of that box, the further pages follow underneath as a row of numbered thumbnails
     * @param SpiceBean $obj the bean the field hangs on
     * @param string $part the name of the file field
     * @return string the images, empty when the field carries no readable file
     * @throws Exception
     */
    public function renderFileField(SpiceBean $obj, string $part): string
    {
        $md5 = (string) $obj->{$part . '_md5'};
        if (empty($md5)) return '';

        $path = StreamFactory::getPathPrefix('upload') . $md5;
        if (!file_exists($path)) return '';

        $file = @file_get_contents($path);
        if ($file === false) return '';

        # the bean knows what was uploaded, a jpeg served as png relies on the reader sniffing it
        $mimeType = empty($obj->{$part . '_mime_type'}) ? self::DEFAULT_FILE_MIME_TYPE : (string) $obj->{$part . '_mime_type'};

        $rendered = $mimeType == self::PDF_MIME_TYPE || str_starts_with($file, self::PDF_MAGIC_BYTES)
            ? $this->rasterizePdfFile($file, $obj->getObjectName() . ' ' . $obj->id)
            : ['pageCount' => 1, 'pages' => [['mimeType' => $mimeType, 'data' => base64_encode($file)]]];

        $pages = $rendered['pages'];
        if (count($pages) == 0) return '';

        # few enough pages read best underneath each other, each of them with its share of the box
        if (count($pages) <= self::PDF_STACKED_PAGES) {
            $height = round(100 / count($pages), 2);

            return implode('', array_map(fn(array $page): string => $this->renderPageImage($page, $height), $pages));
        }

        # from there on the first page keeps most of the box and the rest follow as a row of thumbnails
        return $this->renderPageImage($pages[0], self::PDF_FIRST_PAGE_HEIGHT_SHARE)
            . $this->renderPageThumbnails(array_slice($pages, 1), $rendered['pageCount']);
    }

    /**
     * one page of a file as an inline image, scaled into the share of the box it was given
     * @param array{mimeType: string, data: string} $page
     * @param float $maxHeightShare what percent of the box the page may take up
     * @return string
     */
    private function renderPageImage(array $page, float $maxHeightShare): string
    {
        return '<img style="display:block;margin:0 auto;max-width:100%;max-height:' . $maxHeightShare . '%;"'
            . ' src="data:' . htmlspecialchars($page['mimeType']) . ';base64,' . $page['data'] . '">';
    }

    /**
     * the pages of a pdf beyond its first as thumbnails under their page number, sized so
     * PDF_THUMBNAILS_PER_ROW of them fit next to each other before the row wraps
     * @param array $pages the pages left over, each carrying its mimeType and its base64 encoded data
     * @param int $pageCount how many pages the pdf has, named underneath the thumbnails when more of
     * them exist than the rasterizer rendered
     * @return string the thumbnails, empty when the pdf had only the one page
     * @throws Exception
     */
    private function renderPageThumbnails(array $pages, int $pageCount): string
    {
        if (count($pages) == 0) return '';

        $pageLabel = htmlspecialchars((string) LanguageManager::getLabelTranslation('LBL_PAGE', $this->lang)['default']);

        # the thumbnails share the width of the box, PDF_THUMBNAILS_PER_ROW of them to a row
        $width = round(100 / self::PDF_THUMBNAILS_PER_ROW, 2);

        $thumbnails = '';
        foreach ($pages as $index => $page) {
            $thumbnails .= '<div style="display:inline-block;width:' . $width . '%;padding:0 1mm;box-sizing:border-box;'
                . 'vertical-align:top;text-align:center;">'
                . '<img style="display:block;margin:0 auto;max-width:100%;border:1px solid #DDDBDA;"'
                . ' src="data:' . htmlspecialchars($page['mimeType']) . ';base64,' . $page['data'] . '">'
                . '<div style="font-size:8px;color:#706E6B;padding-top:0.5mm;">' . $pageLabel . ' ' . ($index + 2) . '</div>'
                . '</div>';
        }

        return '<div style="padding-top:2mm;text-align:center;">' . $thumbnails
            . $this->renderPageCountInfo($pageCount, count($pages) + 1) . '</div>';
    }

    /**
     * the note underneath the thumbnails saying how long the pdf is, shown only when it has more
     * pages than the rasterizer rendered: the pages that are there are numbered and say so themselves
     * @param int $pageCount how many pages the pdf has
     * @param int $renderedPages how many of them are on the document
     * @return string the note, empty when no page is missing
     * @throws Exception
     */
    private function renderPageCountInfo(int $pageCount, int $renderedPages): string
    {
        if ($pageCount <= $renderedPages) return '';

        $label = fn(string $name): string => htmlspecialchars((string) LanguageManager::getLabelTranslation($name, $this->lang)['default']);

        return '<div style="font-size:8px;color:#706E6B;padding-top:1mm;">'
            . ucfirst($label('LBL_TOTAL')) . ' ' . $pageCount . ' ' . $label('LBL_PAGES') . '</div>';
    }

    /**
     * the pages of a pdf as images, rendered by the pdflibserver.
     * a failure is logged and swallowed: a document is worth rendering without one of its files on it
     * @param string $pdf the raw pdf content
     * @param string $origin what the pdf hangs on, named in the log of a failure
     * @return array{pageCount: int, pages: array<int, array{mimeType: string, data: string}>} the rendered pages in
     * order next to how many pages the pdf has, the rasterizer renders only the first few of a long one
     */
    private function rasterizePdfFile(string $pdf, string $origin): array
    {
        try {
            $rendered = SpicePdfLibClient::extractImages($pdf);
        } catch (Throwable $e) {
            LoggerManager::getLogger()->error("Compiler: rendering the pdf of $origin as images failed: {$e->getMessage()}");
            return ['pageCount' => 0, 'pages' => []];
        }

        return [
            'pageCount' => $rendered['pageCount'],
            'pages' => array_map(fn(array $page): array => [
                'mimeType' => $page['mimeType'],
                'data' => $page['data'],
            ], $rendered['pages']),
        ];
    }

    /**
     * the label an enum value reads as. the type of the validation the domain of the field carries decides
     * where that label comes from: an option list is held in the option lists of the language, a foreign
     * validation names another dictionary and the value is a row of the table that dictionary sits on.
     * @param array $fieldDef the field def of the enum
     * @param string|null $value the stored value
     * @return string the label of the value, empty when nothing defines one
     */
    private function getEnumLabel($fieldDef, $value): string
    {
        if (empty($value)) return '';

        switch ($this->getValidationType($fieldDef)) {
            case 'foreign':
                return $this->getForeignValidationLabel($fieldDef, $value);
            default:
                return (string) ($this->app_list_strings[$fieldDef['options'] ?? ''][$value] ?? '');
        }
    }

    /**
     * the type of the validation the domain of a field carries, empty when the field names no validation
     * or the validation it names is gone. read once per validation.
     * @param array $fieldDef
     * @return string
     */
    private function getValidationType($fieldDef): string
    {
        $validationId = $fieldDef['sysdomainfieldvalidation_id'] ?? '';
        if (empty($validationId)) return '';

        if (!isset($this->validationTypes[$validationId])) {
            try {
                $this->validationTypes[$validationId] = (string) (new SpiceDictionaryDomainValidation($validationId))->domainvalidation->validation_type;
            } catch (Throwable $e) {
                # a field pointing at a validation that is gone reads as if it had none
                $this->validationTypes[$validationId] = '';
            }
        }

        return $this->validationTypes[$validationId];
    }

    /**
     * the label a foreign validation gives a value: the values of such a validation are the rows of the
     * dictionary it names, with the value and the label column set on the validation itself
     * @param array $fieldDef the field def of the enum
     * @param string $value the stored value
     * @return string the label of the value, empty when the validation knows no such value
     */
    private function getForeignValidationLabel($fieldDef, $value): string
    {
        $validationId = $fieldDef['sysdomainfieldvalidation_id'];

        if (!isset($this->foreignValidationOptions[$validationId])) {
            $this->foreignValidationOptions[$validationId] = [];

            foreach ((new SpiceDictionaryDomainValidation($validationId))->getValidationOptions(true) as $option) {
                $this->foreignValidationOptions[$validationId][(string) $option['enumvalue']] = (string) $option['label'];
            }
        }

        $label = $this->foreignValidationOptions[$validationId][(string) $value] ?? '';
        if (empty($label)) return '';

        # the label column of such a dictionary holds a translation label on one system and plain text on the next
        return LanguageManager::getLabelTranslation($label, $this->lang)['default'] ?: $label;
    }

    /**
     * the translation of a label in the language of the template, with the labels it nests as {LABEL:NAME} translated in place
     * @param string $labelName
     * @param int $depth how deep the label is nested already, nesting stops at a few levels so a label cannot nest itself endlessly
     * @return string
     */
    private function translateLabel(string $labelName, int $depth = 0): string
    {
        $translation = (string) LanguageManager::getLabelTranslation($labelName, $this->lang)['default'];
        if ($depth >= 5) return $translation;

        return preg_replace_callback('/\{LABEL:([A-Za-z0-9_]+)\}/', fn(array $match): string => $this->translateLabel($match[1], $depth + 1), $translation);
    }

    function getValueForCompileblock($m, $beans, $raw = false ) {

        # quoted string has nothing to parse. Just return the string as is
        if (str_starts_with($m, "'") && str_ends_with($m, "'")) return $m;

        preg_match('#^([^:]+)(:(.*))?$#s', $m, $matches );

        $parts = explode('.', $matches[1] );

        // if we have no parts return the value itself
        if(count($parts) < 2) return $m;

        // get the name
        $objectname = $parts[0];

        if ( $objectname === 'label' ) {
            return $this->translateLabel($parts[1]);
        }

        // get the object
        $obj = $this->getObject( $objectname, $beans );
        if ( !$obj ) return null;

        if ($objectname == 'ai') {
            return $this->generateAIContent($parts[1], $matches[3], $beans['bean']);
        }

        if ( $objectname === 'func' ) {
            return $this->doFunction( $parts[1], $matches[3], $beans );
        }

        /**
         * loop recursively through the parts to load relations and return the last part of it
         * {bean.product.publisher.name}
         *  bean ->
         *      product = link -> load product ->
         *          publisher = link -> load publisher ->
         *              name = attribute -> return value;
         */
        $loopThroughParts = function ($obj, $level = 0, $raw = false, &$bean) use (&$parts, &$loopThroughParts) {
//            global $app_list_strings;
            $part = $parts[$level];

            if (is_callable([$obj, $part])) {
                $value = $obj->{$part}();
            } elseif ( $obj instanceof SpiceBean ) {
                # the password hash of a user never goes into a document
                if ($obj instanceof User && $part === 'user_hash') return '';
                $field = $obj->field_defs[$part];
                switch ($field['type']) {
                    case 'link':
                        $next_bean = $obj->get_linked_beans($field['name'], $field['bean_name'])[0];
                        if ($next_bean) {
                            $level++;
                            return $loopThroughParts($next_bean, $level, false, $bean);
                        } else {
                            $value = '';
                        }
                        break;
                    case 'enum':
                        $value = $raw ? $obj->{$part} : $this->getEnumLabel($obj->field_defs[$part], $obj->{$part});
                        break;
                    case 'categories':
                        $value = SpiceUtils::renderCategoryTreeEntry($obj, $obj->_module, $part, $this->lang);
                        break;
                    case 'multienum':
                        $values = explode(',', $obj->{$part});
                        foreach ($values as &$value) {
                            $value = trim($value, '^');
                            $value = $this->app_list_strings[$obj->field_defs[$part]['options']][$value];
                        }
                        $value = implode(', ', $values);
                        // unencodeMultienum can't be used because of a different language...
                        //$value = implode(', ', SpiceUtils::unencodeMultienum($obj->{$parts[$level]}));
                        break;
                    case 'date':
                        if (!empty($obj->{$part})) {
                            //set to user preferences format
                            $userTimezone = new DateTimeZone(AuthenticationController::getInstance()->getCurrentUser()->getPreference("timezone"));
                            $gmtTimezone = new DateTimeZone('GMT');
                            $myDateTime = new DateTime($obj->{$part}, $gmtTimezone);
                            $offset = $userTimezone->getOffset($myDateTime);
                            $myInterval = DateInterval::createFromDateString((string)$offset . 'seconds');
                            $myDateTime->add($myInterval);
                            $value = $myDateTime->format(AuthenticationController::getInstance()->getCurrentUser()->getPreference("datef"));
                        } else {
                            $value = '';
                        }
                        break;
                    case 'datetime':
                    case 'datetimecombo':
                        if (!empty($obj->{$part})) {
                            //set to user preferences format
                            $userTimezone = new DateTimeZone(AuthenticationController::getInstance()->getCurrentUser()->getPreference("timezone"));
                            $gmtTimezone = new DateTimeZone('GMT');
                            $myDateTime = new DateTime($obj->{$part}, $gmtTimezone);
                            $offset = $userTimezone->getOffset($myDateTime);
                            $myInterval = DateInterval::createFromDateString((string)$offset . 'seconds');
                            $myDateTime->add($myInterval);
                            $value = $myDateTime->format(AuthenticationController::getInstance()->getCurrentUser()->getPreference("datef") . " " . AuthenticationController::getInstance()->getCurrentUser()->getPreference("timef"));
                        } else {
                            $value = '';
                        }
                        break;
                    case 'time':
                        $value = '';
                        if (!empty($obj->{$part})) {
                            $value = $obj->{$part};
                            //set to user preferences format
//                            $userTimezone = new DateTimeZone(AuthenticationController::getInstance()->getCurrentUser()->getPreference("timezone"));
//                            $gmtTimezone = new DateTimeZone('GMT');
//                            $myDateTime = new DateTime($obj->{$part}, $gmtTimezone);
//                            $offset = $userTimezone->getOffset($myDateTime);
//                            $myInterval = DateInterval::createFromDateString((string)$offset . 'seconds');
//                            $myDateTime->add($myInterval);
//                            $value = $myDateTime->format(AuthenticationController::getInstance()->getCurrentUser()->getPreference("timef"));
                        }
                        break;
                    case 'currency':
                        // $currency = \SpiceCRM\includes\SpiceBeans\BeanFactory::getBean('Currencies');
                        $value = $raw ? $obj->{$part} : SpiceUtils::currencyFormatNumber($obj->{$part}, ['symbol_space' => true]);
                        break;
                    case 'html':
                        $value = SpiceUtils::cleanHtmlBody(html_entity_decode($obj->{$part}));
                        break;
                    case 'image':
                        if (!empty($obj->{$part})) {
                            $value = '<img src="data:' . $obj->{$part} . '" style="max-width:100%;max-height:100%;margin:0">';
                        }
                        break;
                    case 'file':
                        $value = $this->renderFileField($obj, $part);
                        break;
                    default:
                        // moved nl2br to only be added when non specific fields are parsed
                        $value = SpiceUtils::cleanHtmlBody($raw ? $obj->{$part} : nl2br(html_entity_decode($obj->{$part}, ENT_QUOTES)));
                        break;
                    }
                } else {
                    $value = $obj->{$part};
                }
            $bean = $obj;
            return $value;
        };

        $value = $loopThroughParts( $obj, 1, $raw, $bean);

        return $value;
    }

    function doFunction( $function, $paramsText, $beans ) {
        $params = [];
        foreach ( self::parseParams( $paramsText ) as $k => $v ) {
            if ( $v['type'] === 'term' ) $params[] = $this->getValue( $v['value'], $beans );
            else $params[] = $v['value'];
        }
        return $this->executeFunction( true, $function, null, $params, $beans );
    }

    function doPipeItem( $value, $pipeText, $beans ) {
        $pipeParts = self::parseParams( $pipeText );
        $pipeFunction = $pipeParts[0]['value'];
        $pipeParts = array_slice( $pipeParts, 1 );
        $partValues = [];
        foreach ( $pipeParts as $k => $v ) {
            if ( $v['type'] === 'term' ) $partValues[] = $this->getValue( $v['value'], $beans );
            else $partValues[] = $v['value'];
        }
        return $this->executeFunction( false, $pipeFunction, $value, $partValues, $beans );
    }

    /**
     * Parses a ":"-seperated string into parts.
     * Every part can be a term ("bean.first_name"), numeric or a string.
     * @param $string
     * @return array
     */
    private static function parseParams( $string ) {
        preg_match_all("/[^':]+|'(?:\\\\.|[^\\\\'])*'|:/s", $string, $matches );
        foreach ( $matches[0] as $k => $v ) {
            if ( $v === ':' ) continue;
            if ( $v[0] === "'" and $v[-1] === "'" ) {
                $s = substr( $v, 1, strlen( $v )-2 );
                $s = preg_replace("#\\(\\)|\\\(')|\\\(.)#", '\1\2\3', $s );
                $result[] = [ 'value' => $s, 'type' => 'string' ];
            }
            elseif ( is_numeric( $v )) $result[] = [ 'value' => $v*1, 'type' => 'numeric' ];
            else $result[] = [ 'value' => $v, 'type' => 'term' ];
        }
        return $result;
    }

    /**
     * @param $noPipe
     * @param $name
     * @param $value
     * @param array $pipeParams
     * @param $beans holds all beans on the top level that are currently available
     * @param $bean holds the current bean in focus where we are putting the pipe conversion on
     * @return mixed
     * @throws BadRequestException
     */
    private function executeFunction( $noPipe, $name, $value, $pipeParams = [], $beans ) {

        $this->loadTemplateFunctions();

        if (( !$noPipe and !isset( $this->pipeFunctions[$name] )) or ( $noPipe and !isset( $this->noPipeFunctions[$name] ))) {
            throw new BadRequestException("{$this->module_name} Invalid template function '$name'");
        }

        $functionDef = ( $noPipe ? $this->noPipeFunctions[$name] : $this->pipeFunctions[$name] );

        if ( strpos( $functionDef['method'], '::') !== false ) {
            if ( $noPipe ) return $functionDef['method']($this, $beans, ...$pipeParams );
            else return $functionDef['method']($this, $beans, $value, ...$pipeParams ) ;
        } else if ( strpos( $functionDef['method'], '->') !== false ) {
            $funcArray = explode('->', $functionDef['method'] );
            $obj = new $funcArray[0]();
            if ( $noPipe ) return $obj->{$funcArray[1]}($this, $beans, ...$pipeParams );
            else return $obj->{$funcArray[1]}($this, $beans, $value, ...$pipeParams );
        } else {
            return $value;
        }
    }

    /**
     * CR1000360 parse additional parameters passed in attribute
     * Passed after pipe, using syntax key:value&key2:value2 ...
     * value2 may be an urlencoded string to be able to pass json string like for sort_array
     * example: data-spicefor="data-spicefor="account.salesdocs|filter:bddabddb-d13b-6594-90f6-a77af30be45f&limit:10&sort_array:%7B%22sortfield%22%3A%22salesdocnumber%22%2C%22sortdirection%22%3A%22desc%22%7D as salesdoc"
     * @param $str
     * @return array
     */
    private function parsePipeToArray($str) {
        $parsed = [];
        $pairs = explode("&", $str);
        foreach($pairs as $pair){
            $pairvalue = explode(":", $pair);
            $parsed[$pairvalue[0]] = urldecode($pairvalue[1]);
            if($json = json_decode($parsed[$pairvalue[0]], true)){
                $parsed[$pairvalue[0]] = $json;
            }
        }
        return $parsed;
    }

    /**
     * Load the full list of template function definitions from the DB (in case they are not loaded yet).
     */
    private function loadTemplateFunctions( $force = false ) {
        if ( $this->pipeFunctions === null or $force ) {
            $db = DBManagerFactory::getInstance();
            $this->pipeFunctions = [];
            $this->noPipeFunctions = [];
            $dbResult = $db->query('SELECT * FROM systemplatefunctions UNION SELECT * FROM syscustomtemplatefunctions');
            while ( $function = $db->fetchByAssoc( $dbResult )) {
                if ( $function['no_pipe'] === '1' ) $this->noPipeFunctions[$function['name']] = $function;
                else $this->pipeFunctions[$function['name']] = $function;
            }
        }
    }

}