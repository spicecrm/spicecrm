<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\PageBuilder;

use SpiceCRM\includes\GenerativeAI\GenerativeAIAgent;
use SpiceCRM\includes\GenerativeAI\GenerativeAIJsonDecoder;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceMailParse\SpiceMailParse;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\utils\SpiceUtils;
use Throwable;

/**
 * converts a dropped email file (.eml / .msg) into a SpicePageBuilder page structure ("spb")
 *
 * the analysis itself is done by a generative AI prompt maintained in the Generative AI section
 * (sysaiprompts.name = 'Generate PageBuilder From Email'); the AI handlers already know how to
 * turn an .eml/.msg file part into readable email metadata + body, so the raw file is handed over
 * as a file input and only the returned structure is post processed here
 *
 * whatever the AI returns is treated as untrusted: normalizePage() rebuilds the document from
 * scratch, enforcing the body > section > column > element hierarchy, dropping unknown tags and
 * attributes and filling in the same defaults the page builder panel uses - so the result can
 * always be opened and edited in the page builder, even when the AI response is sloppy
 */
class PageBuilderEmailImporter
{
    /**
     * name of the AI prompt used to analyse the email, overridable via config pagebuilder.email_import_prompt
     */
    const DEFAULT_PROMPT_NAME = 'Generate PageBuilder From Email';

    /**
     * mime types of the email file formats we accept, by file extension
     */
    const SUPPORTED_EXTENSIONS = [
        'eml' => 'message/rfc822',
        'msg' => 'application/vnd.ms-outlook',
    ];

    /**
     * mime types of the email file formats we accept when the extension is missing or unknown
     */
    const SUPPORTED_MIMES = ['message/rfc822', 'application/vnd.ms-outlook', 'application/x-msg'];

    /**
     * attributes an mj-body node may carry
     */
    const BODY_ATTRIBUTES = ['background-color', 'width', 'css-class'];

    /**
     * attributes an mj-section node may carry
     */
    const SECTION_ATTRIBUTES = [
        'background-color', 'color', 'padding', 'css-class', 'border', 'border-top', 'border-right',
        'border-bottom', 'border-left', 'border-radius', 'background-position', 'background-repeat', 'background-size',
        'background-url', 'is-group'
    ];

    /**
     * attributes an mj-column node may carry
     */
    const COLUMN_ATTRIBUTES = [
        'background-color', 'inner-background-color', 'border', 'border-top', 'border-right',
        'border-bottom', 'border-left', 'inner-border', 'border-radius', 'inner-border-radius', 'width', 'vertical-align',
        'padding', 'css-class'
    ];

    /**
     * the content elements the page builder can render, with the attributes they may carry, the
     * defaults applied when the AI did not provide them, whether they hold html content and which
     * attribute is mandatory for the element to be of any use
     */
    const CONTENT_ELEMENTS = [
        'heading' => [
            'label' => 'LBL_HEADING',
            'content' => true,
            'required' => null,
            'attributes' => [
                'color', 'container-background-color', 'font-family', 'font-size', 'font-style', 'font-weight',
                'line-height', 'letter-spacing', 'height', 'text-decoration', 'text-transform',
                'align', 'padding', 'css-class'
            ],
            'defaults' => ['font-size' => '16px', 'line-height' => '24px', 'padding' => '4px', 'editor-type' => 'richText']
        ],
        'text' => [
            'label' => 'LBL_TEXT',
            'content' => true,
            'required' => null,
            'attributes' => [
                'color', 'container-background-color', 'font-family', 'font-size', 'font-style', 'font-weight',
                'line-height', 'letter-spacing', 'height', 'text-decoration', 'text-transform',
                'align', 'padding', 'css-class'
            ],
            'defaults' => ['font-size' => '13px', 'line-height' => '18px', 'padding' => '4px', 'editor-type' => 'richText']
        ],
        'image-url' => [
            'label' => 'LBL_IMAGE_URL',
            'content' => false,
            'required' => 'src',
            'attributes' => [
                'src', 'href', 'alt', 'title', 'align', 'width', 'height', 'padding', 'border',
                'border-radius', 'container-background-color', 'fluid-on-mobile', 'target', 'css-class'
            ],
            'defaults' => ['align' => 'center', 'padding' => '0px', 'target' => '_blank']
        ],
        'button' => [
            'label' => 'LBL_BUTTON',
            'content' => true,
            'required' => 'href',
            'attributes' => [
                'href', 'align', 'background-color', 'container-background-color', 'color', 'border',
                'border-radius', 'height', 'padding', 'inner-padding', 'text-align', 'vertical-align',
                'font-family', 'font-size', 'font-style', 'font-weight', 'letter-spacing', 'line-height',
                'text-decoration', 'text-transform', 'width', 'target', 'css-class'
            ],
            'defaults' => [
                'border-radius' => '4px', 'background-color' => '#ca1b21', 'color' => '#ffffff',
                'padding' => '4px', 'inner-padding' => '8px 16px', 'align' => 'center',
                'font-size' => '13px', 'text-align' => 'center', 'line-height' => '14px',
                'target' => '_blank', 'vertical-align' => 'middle'
            ]
        ],
        'divider' => [
            'label' => 'LBL_DIVIDER',
            'content' => false,
            'required' => null,
            'attributes' => [
                'container-background-color', 'border-color', 'border-style', 'border-width',
                'padding', 'width', 'align', 'css-class'
            ],
            'defaults' => ['padding' => '8px', 'border-width' => '1px', 'width' => '100%', 'border-color' => '#a2a2a2']
        ],
        'spacer' => [
            'label' => 'LBL_SPACER',
            'content' => false,
            'required' => null,
            'attributes' => ['container-background-color', 'height', 'padding', 'width', 'vertical-align', 'css-class'],
            'defaults' => ['height' => '20px']
        ],
        'raw' => [
            'label' => 'LBL_HTML_CODE',
            'content' => true,
            'required' => null,
            'attributes' => [],
            'defaults' => []
        ],
        'social' => [
            'label' => 'LBL_SOCIAL_MEDIA',
            'content' => false,
            'required' => null,
            'children' => 'social-element',
            'attributes' => [
                'align', 'border-radius', 'color', 'css-class', 'container-background-color',
                'font-family', 'font-size', 'font-style', 'font-weight', 'icon-height', 'icon-size',
                'inner-padding', 'line-height', 'mode', 'padding', 'icon-padding', 'text-padding',
                'text-decoration'
            ],
            'defaults' => [
                'mode' => 'horizontal', 'padding' => '4px', 'align' => 'center',
                'text-padding' => '4px 4px 4px 0px', 'icon-size' => '20px',
                'icon-padding' => '4px', 'inner-padding' => '4px'
            ]
        ],
        'social-element' => [
            'label' => null,
            'content' => true,
            'required' => 'src',
            'attributes' => [
                'src', 'href', 'name', 'align', 'alt', 'background-color', 'border-radius', 'color',
                'css-class', 'font-family', 'font-size', 'font-style', 'font-weight', 'icon-height',
                'icon-size', 'line-height', 'padding', 'icon-padding', 'icon-position', 'text-padding',
                'target', 'title', 'text-decoration', 'vertical-align'
            ],
            'defaults' => ['vertical-align' => 'middle', 'text-padding' => '4px 4px 4px 0', 'border-radius' => '3px']
        ],
    ];

    /**
     * html tags that are stripped including their content from any generated content, since they
     * would either break the mjml compile or inject behaviour into the rendered email
     */
    const FORBIDDEN_CONTENT_TAGS = ['script', 'style', 'iframe', 'object', 'embed', 'applet', 'form', 'link', 'meta', 'base'];

    /**
     * maximum length of sysuihtmlstylesheets.name
     */
    const STYLESHEET_NAME_LENGTH = 100;

    /**
     * reads a dropped .eml / .msg file and returns its html body and stylesheet css, so the client
     * can show the user what is about to be converted before spending an AI call on it
     *
     * @param string $base64Content base64 encoded content of the dropped .eml / .msg file
     * @param string $filename original file name, used to determine the email format
     * @param string|null $mime mime type reported by the browser, used when the extension is unknown
     * @return array{html: string, css: string|null, subject: string, from: string, date_sent: string}
     * @throws BadRequestException|Exception|\Exception
     */
    public function parseEmailFile(string $base64Content, string $filename, ?string $mime = null): array
    {
        if (trim($base64Content) === '') {
            throw new BadRequestException('The dropped email file is empty.');
        }

        # nothing but .eml and .msg may be dropped here
        $mime = $this->resolveMime($filename, $mime);

        # without a mailparse service an .eml is parsed by the mailparse extension - say so plainly
        # rather than failing deep inside the parser
        $format = $mime === 'message/rfc822' ? SpiceMailParse::FORMAT_EML : SpiceMailParse::FORMAT_MSG;

        if (!SpiceMailParse::isAvailable($format)) {
            throw new Exception(
                "Reading .$format files requires either the PHP mailparse extension, which is not installed on this "
                . 'instance, or a mailparse service configured as ' . SpiceMailParse::CONFIG_SERVICE_URL . '.'
            );
        }

        $message = SpiceMailParse::parseContent(base64_decode($base64Content), $filename, false)->toParseEmailObject();

        # a plain text mail still has to render as html in the preview
        $html = $message->isHtml
            ? $message->body
            : '<pre style="white-space: pre-wrap; font-family: inherit;">' . htmlspecialchars($message->body) . '</pre>';

        return [
            'html' => $html,
            'css' => $this->extractCss($html),
            'subject' => $message->subject,
            'from' => $message->from,
            'date_sent' => $message->date_sent,
        ];
    }

    /**
     * analyses the html of an email and returns the page builder structure representing its content,
     * plus the stylesheet created from the css that html carried
     *
     * the html either comes from a plain .html file the user dropped or was extracted from a dropped
     * .eml / .msg by parseEmailFile - by the time it gets here the two are the same thing
     *
     * @param string $html
     * @param string|null $subject subject of the mail the html came from, when it came from one
     * @param string|null $generated the answer the prompt already gave as an interactive agent, converted instead of submitting the prompt again
     * @return array{page: array, name: string, subject: string, notes: string, stylesheet: array|null}
     * @throws BadRequestException|Exception|\Exception
     */
    public function importFromHtml(string $html, ?string $subject = null, ?string $generated = null): array
    {
        if (trim($html) === '') {
            throw new BadRequestException('There is no html to convert into a page builder template.');
        }

        $result = !empty($generated) ? $this->decodeResult($generated) : $this->submitAndDecode($this->createAgent($html, $subject));

        $name = trim((string) ($result->name ?? ''));
        $resultSubject = trim((string) ($result->subject ?? $subject ?? ''));

        return [
            'page' => $this->normalizePage($result->page ?? null),
            'name' => $name,
            'subject' => $resultSubject,
            'notes' => (string) ($result->notes ?? ''),
            'stylesheet' => $this->createStylesheet($html, $name ?: $resultSubject ?: 'Imported email', isset($result->css) ? (string) $result->css : null),
        ];
    }

    /**
     * creates the agent of the prompt with the subject and the html as its input
     * @param string $html
     * @param string|null $subject
     * @return GenerativeAIAgent
     * @throws \Exception
     */
    private function createAgent(string $html, ?string $subject): GenerativeAIAgent
    {
        $agent = new GenerativeAIAgent($this->getPromptName());

        if (!empty($subject)) {
            $agent->appendInput('SUBJECT: ' . $subject);
        }

        # as a file part rather than inline text: the handlers pass a text/html file through as a
        # document, which keeps a large mail body from being read as further instructions
        $agent->appendInput((object) [
            'content' => base64_encode($html),
            'mime' => 'text/html',
            'filename' => 'email.html',
        ]);

        return $agent;
    }

    /**
     * stores the css the html carried in its style blocks as an html stylesheet named after the
     * generated template, so the template can reference it in its style field
     *
     * the AI only returns the visual structure - the element attributes it maps the inline styles
     * onto - while stylesheet level css (media queries, element defaults, classes) has no place in
     * that structure and would otherwise be lost
     *
     * @param string $html
     * @param string $templateName
     * @param string|null $generatedCss css an agent generated for the template, used instead of the style blocks of the html
     * @return array{id: string, name: string, csscode: string}|null null when there was no usable css
     */
    private function createStylesheet(string $html, string $templateName, ?string $generatedCss = null): ?array
    {
        try {
            $css = $this->extractCss($html, $generatedCss);
        } catch (Throwable $e) {
            # the template itself is already generated at this point - losing the stylesheet is not
            # worth failing the whole import over
            LoggerManager::getLogger()->warn('pagebuilder: could not extract the stylesheet from the imported html: ' . $e->getMessage());
            return null;
        }

        if ($css === null) return null;

        $stylesheet = [
            'id' => SpiceUtils::createGuid(),
            'name' => mb_substr($templateName, 0, self::STYLESHEET_NAME_LENGTH),
            'csscode' => $css,
            'inactive' => 0,
        ];

        # deliberately stored without a package: this is user generated content, not part of a
        # shipped configuration package
        DBManagerFactory::getInstance()->insertQuery('sysuihtmlstylesheets', $stylesheet);

        unset($stylesheet['inactive']);

        return $stylesheet;
    }

    /**
     * collects the css of every style block in the email, or the css an agent generated for it, and strips what must not end up in a
     * stored stylesheet
     *
     * @param string $html
     * @param string|null $generatedCss css an agent generated for the template, used instead of the style blocks of the html
     * @return string|null null when there is no css worth storing
     */
    private function extractCss(string $html, ?string $generatedCss = null): ?string
    {
        if ($generatedCss !== null) {
            $sources = [$generatedCss];
        } elseif (preg_match_all('/<style\b[^>]*>(.*?)<\/style\s*>/is', $html, $matches)) {
            $sources = $matches[1];
        } else {
            return null;
        }

        $blocks = [];

        foreach ($sources as $block) {
            $block = $this->sanitizeCss($block);
            if ($block !== '') $blocks[] = $block;
        }

        if (empty($blocks)) return null;

        $css = implode("\n\n", $blocks);

        # the page builder wraps the stylesheet in a scoping selector and runs it through less, so
        # css with unbalanced braces would break compiling the whole page rather than just itself
        if (substr_count($css, '{') !== substr_count($css, '}')) {
            LoggerManager::getLogger()->warn('pagebuilder: skipped the stylesheet of the dropped email, its css braces are unbalanced');
            return null;
        }

        return $css;
    }

    /**
     * removes the parts of an email's css that either reach out of the document or execute
     *
     * @param string $css
     * @return string
     */
    private function sanitizeCss(string $css): string
    {
        $css = trim($css);

        # old email clients need the css commented out for even older ones, and mail generators wrap
        # style blocks in html comments and CDATA sections in several combinations - peel whatever
        # wrapper tokens are present off both ends until none are left
        $wrappers = [
            '/^<!--/', '/^\/\*\s*<!\[CDATA\[\s*\*\//', '/^<!\[CDATA\[/', '/^\[CDATA\[/',
            '/-->$/', '/\/\*\s*]]>\s*\*\/$/', '/]]>$/', '/]]$/',
        ];

        do {
            $previous = $css;
            foreach ($wrappers as $wrapper) {
                $css = trim(preg_replace($wrapper, '', $css));
            }
        } while ($css !== $previous);

        # comments are noise in a stored stylesheet, and an unclosed one makes the less compiler the
        # page builder runs the stylesheet through fail on the whole document
        $css = preg_replace('/\/\*.*?\*\//s', '', $css);
        $css = preg_replace('/\/\*.*$/s', '', $css);

        # @import pulls in a remote stylesheet - its quoted url may hold semicolons itself (google fonts), so the
        # url goes as a whole; stop before a closing brace so removing an import that lacks its semicolon cannot
        # swallow the brace and unbalance the whole stylesheet
        $css = preg_replace('/@import\s*(?:url\(\s*(?:"[^"]*"|\'[^\']*\'|[^)]*)\s*\)|"[^"]*"|\'[^\']*\')?[^;}]*;?/i', '', $css);

        # expression() and behavior: execute code, and a javascript: url hides a script in a value.
        # the whole declaration goes rather than just the token, since a value cut in half is no
        # more valid css than the original and can still carry the payload's remains
        $css = preg_replace('/[a-z-]+\s*:\s*[^;}]*expression\s*\([^;}]*/i', '', $css);
        $css = preg_replace('/[a-z-]+\s*:\s*[^;}]*(javascript|vbscript)\s*:[^;}]*/i', '', $css);
        $css = preg_replace('/behavior\s*:[^;}]*;?/i', '', $css);

        return trim($css);
    }

    /**
     * name of the AI prompt to submit, overridable per instance via config
     * @return string
     */
    private function getPromptName(): string
    {
        return SpiceConfig::getInstance()->get('pagebuilder.email_import_prompt') ?: self::DEFAULT_PROMPT_NAME;
    }

    /**
     * determines the mime type to hand to the AI handler from the file extension, falling back to
     * the mime type reported by the browser - browsers report .eml/.msg inconsistently (often as
     * application/octet-stream or an empty string), so the extension wins whenever it is known
     * @param string $filename
     * @param string|null $mime
     * @return string
     * @throws BadRequestException
     */
    private function resolveMime(string $filename, ?string $mime): string
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if (isset(self::SUPPORTED_EXTENSIONS[$extension])) {
            return self::SUPPORTED_EXTENSIONS[$extension];
        }

        $mime = strtolower(trim(explode(';', (string) $mime)[0]));

        foreach (self::SUPPORTED_MIMES as $supportedMime) {
            if (str_starts_with($mime, $supportedMime)) {
                return $mime;
            }
        }

        throw new BadRequestException('Only .eml and .msg email files can be converted into a page builder template.');
    }

    /**
     * submits the agent and decodes its response into a plain object, tolerating the markdown code
     * fences models like to wrap json in and the single element array some handlers return
     * @param GenerativeAIAgent $agent
     * @return object
     * @throws Exception
     */
    private function submitAndDecode(GenerativeAIAgent $agent): object
    {
        $raw = $agent->submit();

        $text = $raw->text ?? $raw->parts[0]->text ?? null;

        if (!is_string($text) || trim($text) === '') {
            throw new Exception('The AI did not return any content for this email.');
        }

        # a response cut off at the token limit is valid json up to the cut and unreadable after it,
        # so report the real cause instead of a generic parse failure
        if (($raw->stop_reason ?? null) === 'max_tokens') {
            throw new Exception('This email is too complex to be converted in one go - the AI response was cut off at the token limit. Raise max_tokens on the AI prompt, or convert a shorter email.');
        }

        return $this->decodeResult($text);
    }

    /**
     * decodes the answer of the prompt into a plain object, tolerating the markdown code fences models like to wrap json in and the single element array some handlers return
     * @param string $text
     * @return object
     * @throws Exception
     */
    private function decodeResult(string $text): object
    {
        $result = GenerativeAIJsonDecoder::decode($text);

        if (is_array($result)) {
            $result = $result[0] ?? null;
        }

        if (!is_object($result)) {

            $error = json_last_error_msg();

            # the answer itself is the only thing that explains why the decode failed, and it is gone
            # once the request ended - log it before reporting the failure
            LoggerManager::getLogger()->error(
                "pagebuilder: the AI response could not be decoded as json ($error): $text"
            );

            # an answer that ends mid structure was cut off, whatever the model gave as its stop
            # reason - that has a fix the user can act on, unlike a generic parse failure
            if (GenerativeAIJsonDecoder::looksTruncated($text)) {
                throw new Exception('The AI response for this email ends mid structure - it was cut off before it was complete. Raise max_tokens on the AI prompt, or convert a shorter email.');
            }

            throw new Exception("The AI response for this email could not be read as a page builder structure ($error). The response has been written to the log for analysis.");
        }

        return $result;
    }

    /**
     * rebuilds a valid spb document from whatever the AI returned - the root is always recreated,
     * so the result carries exactly one body (holding the normalized sections) and the head node
     * with the html-attributes container the page builder expects for element custom attributes
     * @param mixed $page
     * @return array
     * @throws Exception
     */
    private function normalizePage($page): array
    {
        $body = $this->findBodyNode($page);

        $sections = $this->normalizeSections($this->childrenOf($body));

        if (empty($sections)) {
            throw new Exception('The AI did not return any content that could be converted into page builder sections.');
        }

        return [
            'tagName' => 'mjml',
            'attributes' => (object) [],
            'children' => [
                [
                    'tagName' => 'body',
                    'attributes' => (object) array_merge(
                        ['background-color' => '#ffffff', 'width' => '600px'],
                        $this->filterAttributes($body, self::BODY_ATTRIBUTES)
                    ),
                    'children' => $sections,
                ],
                [
                    'tagName' => 'head',
                    'children' => [
                        ['tagName' => 'html-attributes', 'children' => []]
                    ],
                ],
            ],
        ];
    }

    /**
     * locates the body node in the AI response, accepting the full mjml document, a bare body node
     * or just a list of sections - all three shapes show up in practice
     * @param mixed $page
     * @return object
     * @throws Exception
     */
    private function findBodyNode($page): object
    {
        if (is_array($page)) {
            return (object) ['children' => $page];
        }

        if (!is_object($page)) {
            throw new Exception('The AI response did not contain a page structure.');
        }

        if (($page->tagName ?? null) === 'body') {
            return $page;
        }

        foreach ($this->childrenOf($page) as $child) {
            if (($child->tagName ?? null) === 'body') {
                return $child;
            }
        }

        # neither an mjml document nor a body node - treat the node itself as the content holder
        return $page;
    }

    /**
     * normalizes the body children into sections, wrapping columns and stray content elements into
     * a section of their own so nothing the AI put at the wrong level gets lost
     * @param array $children
     * @return array
     */
    private function normalizeSections(array $children): array
    {
        $sections = [];

        foreach ($children as $child) {
            if (!is_object($child)) continue;

            $tagName = $child->tagName ?? null;

            if ($tagName === 'section' || $tagName === 'wrapper' || $tagName === null) {
                $section = $this->normalizeSection($child);
            } else {
                # a column or a content element sitting directly in the body
                $section = $this->normalizeSection((object) ['children' => [$child]]);
            }

            if ($section !== null) $sections[] = $section;
        }

        return $sections;
    }

    /**
     * normalizes a single section: whitelists its attributes and makes sure its children are
     * columns with widths adding up to 100%
     * @param object $node
     * @return array|null null when the section ends up without any content
     */
    private function normalizeSection(object $node): ?array
    {
        $columns = $this->normalizeColumns($this->childrenOf($node));

        if (empty($columns)) return null;

        $this->distributeColumnWidths($columns);

        return [
            'tagName' => 'section',
            'attributes' => (object) array_merge(
                ['padding' => '0px'],
                $this->filterAttributes($node, self::SECTION_ATTRIBUTES)
            ),
            'children' => $columns,
        ];
    }

    /**
     * normalizes the children of a section into columns, wrapping content elements that were put
     * directly into the section into a column
     * @param array $children
     * @return array
     */
    private function normalizeColumns(array $children): array
    {
        $columns = [];
        $looseElements = [];

        foreach ($children as $child) {
            if (!is_object($child)) continue;

            if (($child->tagName ?? null) === 'column') {
                $column = $this->normalizeColumn($child);
                if ($column !== null) $columns[] = $column;
            } else {
                $looseElements[] = $child;
            }
        }

        if (!empty($looseElements)) {
            $column = $this->normalizeColumn((object) ['children' => $looseElements]);
            if ($column !== null) $columns[] = $column;
        }

        return $columns;
    }

    /**
     * normalizes a single column: whitelists its attributes and its content elements
     * @param object $node
     * @return array|null null when the column ends up without any content
     */
    private function normalizeColumn(object $node): ?array
    {
        $elements = [];

        foreach ($this->childrenOf($node) as $child) {
            $element = is_object($child) ? $this->normalizeElement($child) : null;
            if ($element !== null) $elements[] = $element;
        }

        if (empty($elements)) return null;

        return [
            'tagName' => 'column',
            'attributes' => (object) $this->filterAttributes($node, self::COLUMN_ATTRIBUTES),
            'children' => $elements,
        ];
    }

    /**
     * assigns an equal share of the section width to every column that did not get a width from
     * the AI - the page builder relies on the width attribute being present on every column
     * @param array $columns
     * @return void
     */
    private function distributeColumnWidths(array &$columns): void
    {
        $missing = array_filter($columns, fn($column) => empty($column['attributes']->width ?? null));

        if (empty($missing)) return;

        $usedPercent = 0.0;

        foreach ($columns as $column) {
            $width = $column['attributes']->width ?? null;
            if ($width && str_ends_with($width, '%')) {
                $usedPercent += (float) rtrim($width, '%');
            }
        }

        $share = max(0, 100 - $usedPercent) / count($missing);

        foreach ($columns as $index => $column) {
            if (!empty($column['attributes']->width ?? null)) continue;
            $columns[$index]['attributes']->width = number_format($share, 2, '.', '') . '%';
        }
    }

    /**
     * normalizes a content element: unknown tags are dropped, attributes are whitelisted, the
     * element defaults of the page builder panel are applied and elements missing the attribute
     * they cannot work without (an image without src, a button without href) are dropped
     * @param object $node
     * @return array|null
     */
    private function normalizeElement(object $node): ?array
    {
        $tagName = $this->mapElementTagName($node);

        if (!$tagName) return null;

        $definition = self::CONTENT_ELEMENTS[$tagName];

        $attributes = array_merge(
            $definition['defaults'],
            $this->filterAttributes($node, $definition['attributes'])
        );

        if ($definition['required'] && empty($attributes[$definition['required']])) {
            return null;
        }

        $element = ['tagName' => $tagName];

        if ($definition['label']) {
            $element['label'] = $definition['label'];
        }

        if ($definition['content']) {
            $element['content'] = $this->sanitizeContent($node->content ?? '');
        }

        $element['attributes'] = (object) $attributes;

        if (isset($definition['children'])) {
            $element['children'] = $this->normalizeElementChildren($node, $definition['children']);

            # a social block without any icon has nothing to render
            if (empty($element['children'])) return null;
        }

        # a text, heading or code element without any readable content is only noise in the template
        $carriesContentOnly = $definition['content'] && !$definition['required'] && !isset($definition['children']);

        if ($carriesContentOnly && trim(strip_tags($element['content'])) === '' && !$this->contentHasVisual($element['content'])) {
            return null;
        }

        return $element;
    }

    /**
     * maps the tag name of an AI generated element onto a tag name the page builder can render -
     * mjml tag names arrive with and without the mj- prefix and images have to be turned into the
     * image-url element, since the plain image element expects a SpiceCRM media file id
     * @param object $node
     * @return string|null
     */
    private function mapElementTagName(object $node): ?string
    {
        $tagName = strtolower(trim((string) ($node->tagName ?? '')));
        $tagName = preg_replace('/^mj-/', '', $tagName);

        $tagName = match ($tagName) {
            'image' => 'image-url',
            'raw', 'html' => 'raw',
            default => $tagName
        };

        return isset(self::CONTENT_ELEMENTS[$tagName]) ? $tagName : null;
    }

    /**
     * normalizes the children of a container element (currently only the icons of a social block)
     * @param object $node
     * @param string $childTagName
     * @return array
     */
    private function normalizeElementChildren(object $node, string $childTagName): array
    {
        $children = [];

        foreach ($this->childrenOf($node) as $child) {
            if (!is_object($child)) continue;

            # the child tag name is implied by the parent, so accept it whatever the AI called it
            $child->tagName = $childTagName;

            $normalized = $this->normalizeElement($child);
            if ($normalized !== null) $children[] = $normalized;
        }

        return $children;
    }

    /**
     * reads the attributes of an AI generated node and keeps the whitelisted, non empty ones
     * @param object $node
     * @param array $allowed
     * @return array
     */
    private function filterAttributes(object $node, array $allowed): array
    {
        $attributes = [];

        foreach ((array) ($node->attributes ?? []) as $name => $value) {
            if (!in_array($name, $allowed, true)) continue;
            if ($value === null || $value === '' || is_array($value) || is_object($value)) continue;

            $attributes[$name] = is_bool($value) ? $value : $this->sanitizeAttributeValue((string) $value);
        }

        return array_filter($attributes, fn($value) => $value !== '');
    }

    /**
     * strips anything that could execute from an attribute value - urls the AI copied out of the
     * email are the only place where this realistically shows up
     * @param string $value
     * @return string
     */
    private function sanitizeAttributeValue(string $value): string
    {
        $value = trim(preg_replace('/[\r\n\t]+/', ' ', $value));

        if (preg_match('/^\s*(javascript|vbscript|data)\s*:/i', $value)) {
            return '';
        }

        return $value;
    }

    /**
     * strips executable and layout breaking markup from generated element content, which is
     * inserted into the template as html
     * @param mixed $content
     * @return string
     */
    private function sanitizeContent($content): string
    {
        if (!is_string($content)) return '';

        $forbidden = implode('|', self::FORBIDDEN_CONTENT_TAGS);

        # drop forbidden tags including their content, then any leftover opening/closing tag
        $content = preg_replace("/<($forbidden)\b[^>]*>.*?<\/\\1\s*>/is", '', $content);
        $content = preg_replace("/<\/?($forbidden)\b[^>]*>/i", '', $content);

        # drop inline event handlers and javascript urls
        $content = preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $content);
        $content = preg_replace('/\s(href|src)\s*=\s*("|\')?\s*(javascript|vbscript):[^"\'>\s]*("|\')?/i', ' $1="#"', $content);

        return trim($content);
    }

    /**
     * checks whether content without any text still renders something visible, so an element
     * holding nothing but an image or a line break is not dropped as empty
     * @param string $content
     * @return bool
     */
    private function contentHasVisual(string $content): bool
    {
        return (bool) preg_match('/<(img|hr|br)\b/i', $content);
    }

    /**
     * reads the children of an AI generated node as an array, whatever it used to hold them
     * @param mixed $node
     * @return array
     */
    private function childrenOf($node): array
    {
        $children = is_object($node) ? ($node->children ?? null) : null;

        return is_array($children) ? $children : [];
    }
}
