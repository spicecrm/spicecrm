<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceDictionary;

use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SugarObjects\LanguageManager;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\modules\OutputTemplates\handlers\pdf\PdfHandler;
use SpiceCRM\modules\OutputTemplates\OutputTemplate;

/**
 * builds the PDF documentation of a part of the data model: the ERM diagram as shown in the ERM viewer, then the definitions
 * with all their fields, the domains these fields use and the validations of these domains
 */
class SpiceDictionaryErmDocument
{

    /**
     * the language the labels are translated into
     * @var string
     */
    private string $language;

    /**
     * the ids of the domains used by the documented fields, in the order they were first used
     * @var string[]
     */
    private array $domainIds = [];

    /**
     * all domains by id, loaded on first use
     * @var array<string, array>|null
     */
    private ?array $domainsById = null;

    /**
     * all validations with their values by id, loaded on first use
     * @var array<string, array>|null
     */
    private ?array $validationsById = null;

    /**
     * the translations of the user's language by label, loaded once
     * @var array<string, string>|null
     */
    private ?array $translations = null;

    /**
     * the svg sprite of the utility icons, loaded on first use, empty when it cannot be read
     * @var string|null
     */
    private ?string $utilitySprite = null;

    public function __construct()
    {
        $this->language = AuthenticationController::getInstance()->getCurrentUser()?->getPreference('language') ?: 'en_us';
    }

    /**
     * renders the documentation of the given definitions as PDF with the configured PDF handler
     * @param string[] $definitionIds the definitions to document, the focused one first
     * @param string $svg the diagram as displayed in the ERM viewer
     * @return string the PDF file
     * @throws BadRequestException when none of the definitions exists
     * @throws ServiceUnavailableException when the configured PDF service does not render the document
     */
    public function generatePdf(array $definitionIds, string $svg): string
    {
        $definitions = $this->getDefinitions($definitionIds);
        if (empty($definitions)) {
            throw new BadRequestException('none of the given dictionary definitions exists');
        }

        $handler = $this->createPdfHandler();
        $handler->process($this->buildHtml($definitions, $svg));
        return $handler->__toString();
    }

    /**
     * the existing definitions of the given ids, in the given order
     * @param string[] $definitionIds
     * @return array[]
     */
    private function getDefinitions(array $definitionIds): array
    {
        $definitions = [];
        foreach (array_unique($definitionIds) as $definitionId) {
            $definition = SpiceDictionaryDefinitions::getInstance()->getDefinitionById((string) $definitionId);
            if ($definition) $definitions[] = $definition;
        }
        return $definitions;
    }

    /**
     * the PDF handler configured for the output templates, set to A4 landscape with a narrow margin
     * @return PdfHandler
     */
    private function createPdfHandler(): PdfHandler
    {
        /** @var OutputTemplate $template */
        $template = BeanFactory::newBean('OutputTemplates');
        $template->page_size = 'A4';
        $template->page_orientation = 'L';
        $template->margin_top = 12;
        $template->margin_bottom = 14;
        $template->margin_left = 10;
        $template->margin_right = 10;

        $class = SpiceConfig::getInstance()->config['outputtemplates']['pdf_handler_class'] ?? null;
        if (!$class) $class = '\SpiceCRM\modules\OutputTemplates\handlers\pdf\DomPdfHandler';
        return new $class($template);
    }

    /**
     * the complete HTML document: diagram, definitions, domains and validations
     * @param array[] $definitions
     * @param string $svg
     * @return string
     */
    private function buildHtml(array $definitions, string $svg): string
    {
        $title = $this->escape($this->label('LBL_ERM_VIEWER') . ': ' . $definitions[0]['name']);
        $date = $this->escape(TimeDate::getInstance()->getNow(true)->format('Y-m-d H:i'));

        $body = "<h1>$title</h1><div class=\"meta\">$date</div>";
        $body .= '<div class="diagram">' . $this->sanitizeSvg($svg) . '</div>';
        foreach ($definitions as $definition) {
            $body .= $this->buildDefinitionHtml($definition);
        }
        $body .= $this->buildDomainsHtml();
        $body .= $this->buildValidationsHtml();

        $footer = "<div style=\"font-size: 8px; width: 100%; padding: 0 10mm; display: flex; justify-content: space-between\"><span>$title</span><span><span class=\"pageNumber\"></span> / <span class=\"totalPages\"></span></span></div>";

        return '<html><head><meta charset="utf-8"><style>' . $this->getStyle() . '</style></head><body><header><span></span></header><footer>' . $footer . '</footer><main>' . $body . '</main></body></html>';
    }

    /**
     * the styles of the document
     * @return string
     */
    private function getStyle(): string
    {
        return 'body{font-family:Helvetica,Arial,sans-serif;font-size:9px;color:#181818}'
            . 'h1{font-size:18px;margin:0 0 2px}h2{font-size:14px;margin:0 0 4px;padding-top:4px;border-bottom:2px solid #0176d3}'
            . 'h3{font-size:11px;margin:10px 0 4px}.meta{color:#5c5c5c;margin-bottom:8px}'
            . '.diagram{page-break-after:always;text-align:center}.diagram svg{max-width:100%;max-height:170mm;height:auto}'
            . '.section{page-break-before:always}.block{page-break-inside:avoid;margin-bottom:10px}'
            . 'table{border-collapse:collapse;width:100%;margin-bottom:6px;table-layout:fixed}td{word-wrap:break-word}'
            . '.swatch{display:inline-block;width:10px;height:10px;border-radius:2px;vertical-align:middle;margin-right:4px;border:1px solid #c9c9c9}.icon{width:12px;height:12px;vertical-align:middle}'
            . 'th,td{border:1px solid #dddbda;padding:2px 4px;text-align:left;vertical-align:top}'
            . 'th{background:#f3f3f3}tr{page-break-inside:avoid}.weak{color:#747474}dl{margin:0 0 6px}dt{float:left;clear:left;width:90px;color:#5c5c5c}dd{margin-left:95px}';
    }

    /**
     * the SVG without scripts and event handlers, with a viewBox so it scales to the page
     * @param string $svg
     * @return string
     */
    private function sanitizeSvg(string $svg): string
    {
        $svg = preg_replace('#<script\b.*?</script>#is', '', $svg);
        $svg = preg_replace('#\son\w+\s*=\s*("[^"]*"|\'[^\']*\')#i', '', $svg);
        return preg_replace('#<(?!svg\b)(foreignObject|iframe)\b.*?</\1>#is', '', $svg);
    }

    /**
     * the section of a definition: its properties, templates, fields and indexes
     * @param array $definition
     * @return string
     */
    private function buildDefinitionHtml(array $definition): string
    {
        $html = '<div class="section"><h2>' . $this->escape($definition['name']) . '</h2><dl>';
        $properties = [
            'LBL_TABLE' => $definition['tablename'],
            'LBL_TYPE' => $definition['sysdictionary_type'],
            'LBL_CONTENT_TYPE' => $definition['sysdictionary_contenttype'],
            'LBL_PACKAGE' => $definition['package'],
            'LBL_VERSION' => $definition['version'],
            'LBL_DESCRIPTION' => $definition['description'],
        ];
        foreach ($properties as $label => $value) {
            if (!empty($value)) $html .= '<dt>' . $this->label($label) . '</dt><dd>' . $this->escape($value) . '</dd>';
        }
        $html .= '</dl>';

        $templates = $this->getTemplateNames($definition['id']);
        if (!empty($templates)) {
            $html .= '<h3>' . $this->label('LBL_TEMPLATES') . '</h3><div>' . $this->escape(implode(', ', $templates)) . '</div>';
        }

        $html .= $this->buildFieldsHtml($this->resolveFields($definition['id']));
        $html .= $this->buildIndexesHtml($definition['id']);
        return $html . '</div>';
    }

    /**
     * the names of the templates a definition uses, the ones nested in templates included
     * @param string $definitionId
     * @param int $depth
     * @return string[]
     */
    private function getTemplateNames(string $definitionId, int $depth = 0): array
    {
        if ($depth > 5) return [];
        $names = [];
        foreach (SpiceDictionaryItems::getInstance()->getItemsForTemplateDictionary($definitionId) as $item) {
            $template = SpiceDictionaryDefinitions::getInstance()->getDefinitionById($item['sysdictionary_ref_id']);
            if (!$template) continue;
            $names[] = $template['name'];
            $names = array_merge($names, $this->getTemplateNames($template['id'], $depth + 1));
        }
        return array_values(array_unique($names));
    }

    /**
     * the active fields of a definition in their sequence, the fields of a template at the position the template is used
     * @param string $definitionId
     * @param string $source the name of the template the fields come from, empty for the definition's own fields
     * @param int $depth
     * @return array[] the items, each with the template name in 'source'
     */
    private function resolveFields(string $definitionId, string $source = '', int $depth = 0): array
    {
        if ($depth > 5) return [];
        $fields = [];
        foreach (SpiceDictionaryItems::getInstance()->getItemsForDictionary($definitionId) as $item) {
            if (empty($item['sysdictionary_ref_id'])) {
                $fields[] = $item + ['source' => $source];
                continue;
            }
            $template = SpiceDictionaryDefinitions::getInstance()->getDefinitionById($item['sysdictionary_ref_id']);
            if ($template) $fields = array_merge($fields, $this->resolveFields($template['id'], $template['name'], $depth + 1));
        }
        return $fields;
    }

    /**
     * the table of the fields, remembering their domains for the domain section
     * @param array[] $fields
     * @return string
     */
    private function buildFieldsHtml(array $fields): string
    {
        $html = '<h3>' . $this->label('LBL_FIELDS') . ' (' . count($fields) . ')</h3><table>'
            . $this->buildTableHead(['LBL_NAME' => 15, 'LBL_LABEL' => 16, 'LBL_DOMAIN' => 13, 'LBL_REQUIRED' => 7, 'LBL_NON_DB' => 5, 'LBL_DEFAULT_VALUE' => 8, 'LBL_INHERITED' => 11, 'LBL_DESCRIPTION' => 25])
            . '<tbody>';
        foreach ($fields as $field) {
            $domain = $this->useDomain((string) $field['sysdomaindefinition_id']);
            $html .= '<tr><td>' . $this->escape($field['name']) . '</td>'
                . '<td>' . $this->escape($this->translate((string) $field['label'])) . '</td>'
                . '<td>' . $this->escape($domain['name'] ?? '') . '</td>'
                . '<td>' . ($field['required'] ? '✓' : '') . '</td>'
                . '<td>' . ($field['non_db'] ? '✓' : '') . '</td>'
                . '<td>' . $this->escape((string) $field['default_value']) . '</td>'
                . '<td class="weak">' . $this->escape($field['source']) . '</td>'
                . '<td>' . $this->escape((string) $field['description']) . '</td></tr>';
        }
        return $html . '</tbody></table>';
    }

    /**
     * registers a domain for the domain section
     * @param string $domainId
     * @return array|null the domain, null when it does not exist
     */
    private function useDomain(string $domainId): ?array
    {
        $this->domainsById ??= array_column(SpiceDictionaryDomains::getInstance()->getDomains(), null, 'id');
        $domain = $this->domainsById[$domainId] ?? null;
        if (!$domain) return null;
        if (!in_array($domainId, $this->domainIds)) $this->domainIds[] = $domainId;
        return $domain;
    }

    /**
     * the table of the active indexes of a definition, empty when it has none
     * @param string $definitionId
     * @return string
     */
    private function buildIndexesHtml(string $definitionId): string
    {
        $indexes = SpiceDictionaryIndexes::getInstance()->getDictionaryIndexes($definitionId);
        if (empty($indexes)) return '';

        $html = '<h3>' . $this->label('LBL_INDEXES') . ' (' . count($indexes) . ')</h3><table>' . $this->buildTableHead(['LBL_NAME' => 35, 'LBL_TYPE' => 15, 'LBL_FIELDS' => 50]) . '<tbody>';
        foreach ($indexes as $index) {
            $indexItems = SpiceDictionaryIndexes::getInstance()->getIndexItems($index['id']);
            usort($indexItems, fn(array $a, array $b): int => (int) $a['sequence'] <=> (int) $b['sequence']);
            $fieldNames = array_filter(array_map(fn(array $indexItem): ?string => SpiceDictionaryItems::getInstance()->getItem($indexItem['sysdictionaryitem_id'])['name'] ?? null, $indexItems));
            $html .= '<tr><td>' . $this->escape($index['name']) . '</td><td>' . $this->escape($index['indextype']) . '</td><td>' . $this->escape(implode(', ', $fieldNames)) . '</td></tr>';
        }
        return $html . '</tbody></table>';
    }

    /**
     * the section of the domains the documented fields use, with the columns each domain creates
     * @return string
     */
    private function buildDomainsHtml(): string
    {
        if (empty($this->domainIds)) return '';

        $domains = array_map(fn(string $domainId): array => $this->domainsById[$domainId], $this->domainIds);
        usort($domains, fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        $html = '<div class="section"><h2>' . $this->label('LBL_ERM_DOMAINS') . ' (' . count($domains) . ')</h2>';
        foreach ($domains as $domain) {
            $html .= $this->buildDomainHtml($domain);
        }
        return $html . '</div>';
    }

    /**
     * the block of a domain: its properties and its columns
     * @param array $domain
     * @return string
     */
    private function buildDomainHtml(array $domain): string
    {
        $html = '<div class="block"><h3>' . $this->escape($domain['name']) . '</h3><dl><dt>' . $this->label('LBL_FIELDTYPE') . '</dt><dd>' . $this->escape((string) $domain['fieldtype']) . '</dd>';
        if (!empty($domain['description'])) $html .= '<dt>' . $this->label('LBL_DESCRIPTION') . '</dt><dd>' . $this->escape($domain['description']) . '</dd>';
        $html .= '</dl><table>' . $this->buildTableHead(['LBL_NAME' => 20, 'LBL_DBTYPE' => 9, 'LBL_LENGTH' => 6, 'LBL_FIELDTYPE' => 11, 'LBL_REQUIRED' => 12, 'LBL_VALIDATION' => 16, 'LBL_DESCRIPTION' => 26]) . '<tbody>';
        foreach (SpiceDictionaryDomainFields::getInstance()->getDomainFields($domain['id']) as $domainField) {
            if ($domainField['status'] !== 'a') continue;
            $validation = $this->getValidation((string) $domainField['sysdomainfieldvalidation_id']);
            $html .= '<tr><td>' . $this->escape(str_replace('{sysdictionaryitems.name}', '‹field›', (string) $domainField['name'])) . '</td>'
                . '<td>' . $this->escape((string) $domainField['dbtype']) . '</td>'
                . '<td>' . $this->escape((string) $domainField['len']) . '</td>'
                . '<td>' . $this->escape((string) $domainField['fieldtype']) . '</td>'
                . '<td>' . $this->label(['LBL_INHERITED', 'LBL_ALWAYS_REQUIRED', 'LBL_NEVER_REQUIRED'][(int) $domainField['required']] ?? 'LBL_INHERITED') . '</td>'
                . '<td>' . $this->escape($validation['name'] ?? '') . '</td>'
                . '<td>' . $this->escape((string) $domainField['description']) . '</td></tr>';
        }
        return $html . '</tbody></table></div>';
    }

    /**
     * the section of the validations the documented domains use, with their values
     * @return string
     */
    private function buildValidationsHtml(): string
    {
        $validations = [];
        foreach ($this->domainIds as $domainId) {
            foreach (SpiceDictionaryDomainFields::getInstance()->getDomainFields($domainId) as $domainField) {
                $validation = $this->getValidation((string) $domainField['sysdomainfieldvalidation_id']);
                if ($validation) $validations[$validation['id']] = $validation;
            }
        }
        if (empty($validations)) return '';
        usort($validations, fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        $html = '<div class="section"><h2>' . $this->label('LBL_ERM_DOMAIN_VALIDATIONS') . ' (' . count($validations) . ')</h2>';
        foreach ($validations as $validation) {
            $html .= $this->buildValidationHtml($validation);
        }
        return $html . '</div>';
    }

    /**
     * the block of a validation: its type, parameters and values
     * @param array $validation
     * @return string
     */
    private function buildValidationHtml(array $validation): string
    {
        $html = '<div class="block"><h3>' . $this->escape($validation['name']) . '</h3><dl><dt>' . $this->label('LBL_TYPE') . '</dt><dd>' . $this->escape(trim($validation['validation_type'] . ' ' . $validation['order_by'] . ' ' . $validation['sort_flag'])) . '</dd>';
        if (!empty($validation['validation_parameters'])) $html .= '<dt>' . $this->label('LBL_PARAMETERS') . '</dt><dd>' . $this->escape($validation['validation_parameters']) . '</dd>';
        if (!empty($validation['description'])) $html .= '<dt>' . $this->label('LBL_DESCRIPTION') . '</dt><dd>' . $this->escape($validation['description']) . '</dd>';
        $html .= '</dl>';

        $values = array_values($validation['validationvalues'] ?? []);
        if (empty($values)) return $html . '</div>';

        usort($values, fn(array $a, array $b): int => (int) $a['sequence'] <=> (int) $b['sequence']);
        $html .= '<table>' . $this->buildTableHead(['LBL_VALUE' => 25, 'LBL_LABEL' => 35, 'LBL_ICON' => 15, 'LBL_COLOR' => 15, 'LBL_SEQUENCE' => 10]) . '<tbody>';
        foreach ($values as $value) {
            $color = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $value['color']) ? $value['color'] : '';
            $html .= '<tr><td>' . $this->escape((string) $value['enumvalue']) . '</td>'
                . '<td>' . $this->escape($this->translate((string) $value['label'])) . '</td>'
                . '<td>' . $this->buildIconHtml((string) $value['icon'], $color) . '</td>'
                . '<td>' . ($color ? '<span class="swatch" style="background:' . $color . '"></span>' . $color : '') . '</td>'
                . '<td>' . (int) $value['sequence'] . '</td></tr>';
        }
        return $html . '</tbody></table></div>';
    }

    /**
     * the head of a table with fixed column widths
     * @param array<string, int> $columns the label of each column with its width in percent
     * @return string
     */
    private function buildTableHead(array $columns): string
    {
        $html = '<colgroup>';
        foreach ($columns as $width) {
            $html .= '<col style="width:' . $width . '%">';
        }
        $html .= '</colgroup><thead><tr>';
        foreach (array_keys($columns) as $label) {
            $html .= '<th>' . $this->label($label) . '</th>';
        }
        return $html . '</tr></thead>';
    }

    /**
     * an icon of the utility sprite as inline svg in the given color, followed by its name; only the name when the sprite has no such icon
     * @param string $icon the name of the icon, e.g. success
     * @param string $color
     * @return string
     */
    private function buildIconHtml(string $icon, string $color): string
    {
        if (empty($icon)) return '';
        $spritePath = '../vendor/sldassets/icons/utility-sprite/svg/symbols.svg';
        $this->utilitySprite ??= is_readable($spritePath) ? (string) file_get_contents($spritePath) : '';
        $iconName = preg_quote(preg_replace('/^utility:/', '', $icon), '#');
        if (!preg_match('#<symbol\b[^>]*\bid="' . $iconName . '"[^>]*>(.*?)</symbol>#s', $this->utilitySprite, $symbol)) {
            return $this->escape($icon);
        }
        preg_match('#viewBox="([^"]+)"#', $symbol[0], $viewBox);
        return '<svg class="icon" viewBox="' . ($viewBox[1] ?? '0 0 52 52') . '" fill="' . ($color ?: '#5c5c5c') . '">' . $symbol[1] . '</svg> ' . $this->escape($icon);
    }

    /**
     * a validation with its values by id
     * @param string $validationId
     * @return array|null
     */
    private function getValidation(string $validationId): ?array
    {
        $this->validationsById ??= array_column(SpiceDictionaryDomainValidations::getInstance()->getValidationsWithValues(), null, 'id');
        return $this->validationsById[$validationId] ?? null;
    }

    /**
     * the escaped translation of a label
     * @param string $label
     * @return string
     */
    private function label(string $label): string
    {
        return $this->escape($this->translate($label));
    }

    /**
     * the translation of a label in the user's language with its nested labels, the text itself when it is no label; the language is loaded once, from the cache when it holds it
     * @param string $label
     * @param int $depth how deep the label is nested in another one, labels nested as {LABEL:NAME} are resolved up to five levels
     * @return string
     */
    private function translate(string $label, int $depth = 0): string
    {
        if (empty($label)) return '';
        $this->translations ??= array_map(fn($translation): string => (string) ($translation['default'] ?? ''), LanguageManager::loadDatabaseLanguage($this->language) ?: []);
        $translation = ($this->translations[$label] ?? '') ?: $label;
        if ($depth >= 5) return $translation;
        return preg_replace_callback('/\{LABEL:([A-Za-z0-9_]+)\}/', fn(array $match): string => $this->translate($match[1], $depth + 1), $translation);
    }

    /**
     * the text without markup, escaped for HTML
     * @param string|null $text
     * @return string
     */
    private function escape(?string $text): string
    {
        return htmlspecialchars(html_entity_decode(strip_tags((string) $text), ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
    }
}
