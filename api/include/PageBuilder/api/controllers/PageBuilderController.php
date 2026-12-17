<?php

namespace SpiceCRM\includes\PageBuilder\api\controllers;

use Exception;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\extensions\includes\mjml\MJMLHandler;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\PageBuilder\PageBuilderEmailImporter;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\modules\OutputTemplates\handlers\pdf\ChromeLocalPdfHandler;
use SpiceCRM\includes\Logger\LoggerManager;
use Throwable;

class PageBuilderController
{
    /**
     * get page builder custom elements
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function getCustomElements(Request $req, Response $res, array $args): Response
    {
        $sections = []; $items = [];
        $db = DBManagerFactory::getInstance();
        $query = $db->query("SELECT * FROM page_builder_custom_elements ORDER BY name");

        while ($element = $db->fetchByAssoc($query)) {
            switch ($element['type']) {
                case 'section':
                    $sections[] = $element;
                    break;
                case 'item':
                    $items[] = $element;
                    break;
            }
        }

        return $res->withJson(['sections' => $sections, 'items' => $items]);
    }

    /**
     * add page builder custom elements
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function addCustomElements(Request $req, Response $res, array $args): Response
    {
        $params = $req->getParsedBody();
        $element = [
            'id' => $params['id'],
            'name' => $params['name'],
            'type' => $params['type'],
            'content' => $params['content'],
            'image' => $this->renderThumbnail($params),
        ];

        $db = DBManagerFactory::getInstance();
        $db->insertQuery('page_builder_custom_elements', $element);

        return $res->withJson(['image' => $element['image']]);
    }

    /**
     * render the thumbnail of a custom element, returning null when the rendering fails
     * @param array $params
     * @return string|null
     */
    private function renderThumbnail(array $params): ?string
    {
        # a thumbnail is a screenshot, which the pdf service handler does not produce, so this runs
        # on the locally configured chrome whatever pdf_handler_class is set to
        try {
            return 'data:image/png;base64,' . ChromeLocalPdfHandler::getScreenshot($this->parseForThumbnail($params), 'body > *');

        } catch (Throwable $th) {
            # the element is worth saving without its thumbnail, but the reason has to be traceable
            LoggerManager::getLogger()->error('pagebuilder', 'PageBuilderController: could not render the custom element thumbnail: ' . $th->getMessage());
            return null;
        }
    }

    /**
     * wrap the element content in a body element and parse it to prepare for the thumbnail
     * @param array $params
     * @return string
     */
    private function parseForThumbnail(array $params): string
    {
        $handler = new MJMLHandler();

        $body = '{"tagName": "mjml", "children": [{"tagName": "body", "children": ['. $params['content'] .']}]}';
        $xml = $handler->json2xml(json_decode($body, true));
        $html = $handler->xmlToHtml($xml)['html'];

        # append the stylesheet if exists
        if ($params['stylesheet']) {
            return str_replace('</head>', "<style>{$params['stylesheet']}</style></head>", $html);
        } else {
            return $html;
        }
    }

    /**
     * reads a dropped email file (.eml / .msg) and returns its html body and css, so the client can
     * preview what would be converted before an AI call is spent on it
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException|Exception
     */
    public function parseEmail(Request $req, Response $res, array $args): Response
    {
        $params = $req->getParsedBody();

        if (empty($params['file'])) {
            throw new BadRequestException('No email file content was submitted.');
        }

        $result = (new PageBuilderEmailImporter())->parseEmailFile(
            $params['file'],
            (string) ($params['filename'] ?? ''),
            $params['filemimetype'] ?? null
        );

        return $res->withJson($result);
    }

    /**
     * converts html into a page builder structure by letting the generative AI
     * prompt maintained in the Generative AI section analyse it, and returns the structure ready to
     * be loaded into the page builder
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws BadRequestException|Exception
     */
    public function generateFromHTML(Request $req, Response $res, array $args): Response
    {
        $params = $req->getParsedBody();

        if (empty($params['html'])) {
            throw new BadRequestException('No html was submitted to convert.');
        }

        $result = (new PageBuilderEmailImporter())->importFromHtml(
            $params['html'],
            $params['subject'] ?? null,
            $params['generated'] ?? null
        );

        return $res->withJson($result);
    }

    /**
     * delete page builder custom elements
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function deleteCustomElements(Request $req, Response $res, array $args): Response
    {
        $id = $args['id'];
        $db = DBManagerFactory::getInstance();
        $db->query("DELETE FROM page_builder_custom_elements WHERE id = '$id'");

        return $res->withJson(true);
    }
}
