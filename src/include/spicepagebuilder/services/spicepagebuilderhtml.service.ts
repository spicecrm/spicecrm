/**
 * @module ModuleSpicePageBuilder
 */
import {inject, Injectable} from "@angular/core";
import mjml2html from 'mjml-browser';
import {DYNAMIC_FORM_ATTRIBUTES, DynamicFormSubmitStylesI, JSONNodeI, MOBILE_UPLOAD_ATTRIBUTE, TagElementI} from "../interfaces/spicepagebuilder.interfaces";
import {metadata} from "../../../services/metadata.service";
import {language} from "../../../services/language.service";

/**
 * inline style of the box written into a dynamic form fieldset placeholder, replaced by the live fieldset on the landing page
 */
const FIELDSET_PLACEHOLDER_STYLE = 'border: 1px dashed #c9c9c9; border-radius: 4px; padding: 12px; margin: 4px 0; text-align: center; color: #706e6b; font-family: sans-serif; font-size: 13px;';

/**
 * the dynamic form attributes applied to the submit button as they are, all others are mapped by buildSubmitButtonStyles
 */
const SUBMIT_BUTTON_STYLE_ATTRIBUTES = ['color', 'background-color', 'border', 'border-radius', 'font-size', 'font-style', 'font-weight', 'line-height', 'letter-spacing', 'text-decoration', 'text-transform', 'width'];

/**
 * the css variables the theme sets the brand button color with, in order of precedence
 */
const BRAND_COLOR_VARIABLES = ['--slds-c-button-brand-color-background', '--brand-primary'];

/**
 * the SLDS brand color used when the theme sets none
 */
const BRAND_COLOR_FALLBACK = '#0176d3';

/**
 * compiles a page builder structure ("spb") into the email html, by turning the JSON node tree into
 * mjml xml and running it through the mjml compiler
 *
 * this is kept separate from the SpicePageBuilderService because that service is provided on the
 * SpicePageBuilder component and therefore only reachable while the builder is rendered - the html
 * of a generated page has to be produced before the builder is ever opened as well
 */
@Injectable({providedIn: 'root'})
export class SpicePageBuilderHtmlService {

    /**
     * provides the fieldset names written into the dynamic form placeholders
     */
    private metadata = inject(metadata);

    /**
     * translates the placeholder texts
     */
    private language = inject(language);

    /**
     * compiles the given page into html, resolving with the mjml errors instead of rejecting so the caller can decide how to report them
     * @param page
     */
    public async generateHtml(page: TagElementI): Promise<{html?: string, errors?: unknown[]}> {

        if (!page) return {errors: ['no page structure given']};

        const xml = this.json2xml(
            JSON.parse(JSON.stringify(page))
        );

        let htmlRes: {html?: string, errors?: unknown[]};

        try {
            // mjml-browser 5 compiles asynchronously
            htmlRes = await mjml2html(xml, {validationLevel: 'skip'});
        } catch (e) {
            return {errors: [e]};
        }

        if (!htmlRes || htmlRes.errors?.length > 0) {
            return {errors: htmlRes?.errors ?? ['mjml returned no result']};
        }

        return {html: this.modifyHtmlResponse(htmlRes.html)};
    }

    /**
     * Converts a JSON representation of a node into an HTML string.
     * @param {JSONNodeI} node - The JSON representation of the node including tag name, attributes, content, and children.
     * @param {string} [prefix=''] - The optional prefix to be added before the tag name, commonly used for specific tag naming conventions.
     * @return {string} The generated HTML string based on the provided JSON node.
     */
    private json2xml(node: JSONNodeI, prefix: string = ''): string {

        let isGroup = false;

        if (node.attributes) {
            isGroup = node.attributes['is-group'];
            // Remove unwanted attributes
            delete node.attributes['editor-type'];
            delete node.attributes['is-group'];
            delete node.attributes['border_border_values'];
            delete node.attributes['inner-border_border_values'];
            delete node.attributes['isArticleImage'];
        }

        switch (node.tagName) {
            case 'rss':
                this.prepareRSSTag(node);
                break;
            case 'button':
                this.prepareButtonTag(node);
                break;
            case 'heading':
                node.tagName = 'text';
                break;
            case 'dynamic-form':
                this.prepareDynamicFormTag(node);
                break;
            case 'dynamic-form-submit':
                this.prepareDynamicFormSubmitTag(node);
                break;
            case 'mobile-upload':
                this.prepareMobileUploadTag(node);
                break;
            case 'text':
                if (!node.attributes['font-family']) {
                    node.attributes['font-family'] = 'inherit';
                }
                break;
            case 'image-url':
                node.tagName = 'image';
                break;
        }

        const attributesString = this.lineAttributes(node.attributes);

        const innerContent = this.generateInnerContent(node, isGroup)

        return `<${prefix}${node.tagName}${attributesString}>${innerContent}</${prefix}${node.tagName}>`;
    }

    /**
     * Generates the inner content for a given JSON node based on its properties.
     *
     * @param {JSONNodeI} node - The JSON node object containing content, children, and other properties.
     * @param {boolean} isGroup - Indicates if the content belongs to a group.
     * @return {string} Returns the generated inner content as a string.
     */
    private generateInnerContent(node: JSONNodeI, isGroup: boolean): string {
        let innerContent = '';

        if (node.content) {
            innerContent = node.tagName !== 'raw'
                ? node.content
                : `<!-- htmlmin:ignore --><div style="font-size: initial;">${node.content.replace(/[\r\n]/g, '')}</div><!-- htmlmin:ignore -->`;
        } else if (node.children) {
            innerContent = node.children.map(child => this.json2xml(child, 'mj-')).join('');
        }

        // Handle section group
        if (node.tagName === 'section' && isGroup) {
            innerContent = `<mj-group>${innerContent}</mj-group>`;
        }

        return innerContent;
    }

    /**
     * turns a dynamic form element into a text block holding the placeholders the landing page renders the form into, each showing a box naming its fieldset
     * @param node
     */
    private prepareDynamicFormTag(node: JSONNodeI): void {
        const fieldsetPlaceholders = (node.fieldsets ?? [])
            .map(fieldsetId => `<div ${DYNAMIC_FORM_ATTRIBUTES.fieldset}="${this.escapeHtml(fieldsetId)}">${this.buildFieldsetPlaceholderBox(fieldsetId)}</div>`)
            .join('');

        this.toTextBlock(node, `<div ${DYNAMIC_FORM_ATTRIBUTES.form}>${fieldsetPlaceholders}</div>`);
        delete node.module;
        delete node.fieldsets;
    }

    /**
     * turns a dynamic form submit button element into a text block holding the placeholder the landing page renders the button into, showing the styled button
     * @param node
     */
    private prepareDynamicFormSubmitTag(node: JSONNodeI): void {
        const submitText = node.content ?? '';
        const submitStyles = this.buildSubmitButtonStyles(node.attributes ?? {});
        const submitBox = `<div style="${this.escapeHtml(this.toCss(submitStyles.button))}">${this.escapeHtml(submitText || this.language.getLabel('LBL_SEND'))}</div>`;

        this.toTextBlock(node, `<div ${DYNAMIC_FORM_ATTRIBUTES.submit}="${this.escapeHtml(submitText)}" style="${this.escapeHtml(this.toCss(submitStyles.container))}">${submitBox}</div>`);
    }

    /**
     * turns a mobile upload element into a text block holding the placeholder the landing page renders the upload buttons into
     * @param node
     */
    private prepareMobileUploadTag(node: JSONNodeI): void {
        const padding = node.attributes?.padding;
        this.toTextBlock(node, `<div ${MOBILE_UPLOAD_ATTRIBUTE}>${this.escapeHtml(this.language.getLabel('LBL_MOBILE_UPLOAD'))}</div>`);
        if (padding) node.attributes['padding'] = padding;
    }

    /**
     * turns the node into a text block holding the given html
     * @param node
     * @param html
     */
    private toTextBlock(node: JSONNodeI, html: string): void {
        // mj-text wraps its content in a table row, raw html would sit directly in the column table and get moved before it by the html parser
        node.tagName = 'text';
        // typography is left to the mj-text defaults like any text block, inheriting would take the font-size 0 mjml sets on the column
        node.attributes = {'font-family': 'inherit', 'padding': '4px'};
        node.content = html;
    }

    /**
     * returns the inline styles of a dynamic form submit button and its container from the attributes of the submit button element, the background falling back to the theme brand color
     * @param attributes
     */
    public buildSubmitButtonStyles(attributes: Record<string, string>): DynamicFormSubmitStylesI {
        const button: Record<string, string> = {'display': 'inline-block', 'font-family': 'inherit', 'cursor': 'pointer'};

        SUBMIT_BUTTON_STYLE_ATTRIBUTES.filter(name => !!attributes[name]).forEach(name => button[name] = attributes[name]);
        button['background-color'] = attributes['background-color'] || this.getBrandColor();
        if (attributes['inner-padding']) button['padding'] = attributes['inner-padding'];

        const container: Record<string, string> = {'text-align': attributes['align'] || 'left'};
        if (attributes['padding']) container['padding'] = attributes['padding'];

        return {container, button};
    }

    /**
     * returns the given styles as an inline css declaration list
     * @param styles
     */
    private toCss(styles: Record<string, string>): string {
        return Object.entries(styles).map(([name, value]) => `${name}: ${value};`).join(' ');
    }

    /**
     * returns the brand button color of the current theme
     */
    private getBrandColor(): string {
        const rootStyle = getComputedStyle(document.documentElement);
        return BRAND_COLOR_VARIABLES.map(variable => rootStyle.getPropertyValue(variable).trim()).find(color => !!color) ?? BRAND_COLOR_FALLBACK;
    }

    /**
     * returns the box naming the fieldset that the landing page renders in its place
     * @param fieldsetId
     */
    private buildFieldsetPlaceholderBox(fieldsetId: string): string {
        const fieldsetName = this.metadata.fieldSets[fieldsetId]?.name ?? fieldsetId;
        return `<div style="${FIELDSET_PLACEHOLDER_STYLE}">${this.escapeHtml(`${this.language.getLabel('LBL_FIELDSET')}: ${fieldsetName}`)}</div>`;
    }

    /**
     * escapes text for use in html content and attribute values
     * @param text
     */
    private escapeHtml(text: string): string {
        return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    /**
     * Modifies the 'href' attribute of the provided JSONNodeI object to include a tracking identifier if a tracking link is present.
     * @param {JSONNodeI} node - The JSON node object containing attributes and tracking information.
     * @return {void} Does not return any value.
     */
    private prepareButtonTag(node: JSONNodeI): void {
        if (!node.trackingLink) return;
        node.attributes['href'] += `#trackable-by-${node.trackByMethod}::${node.trackingLink}`;
    }

    /**
     * Replaces specific tracking link patterns in the provided HTML string with data attributes.
     *
     * @param {string} html - The HTML string containing tracking link patterns to be replaced.
     * @return {string} The modified HTML string with replaced tracking link attributes.
     */
    private modifyHtmlResponse(html: string): string {

        if (!html) return undefined;

        const borderRemoval = 'border:0;border-collapse:collapse;mso-table-lspace:0pt;mso-table-rspace:0pt;';

        // Replace table and td style blocks and the default border
        html = html.replace(/(table,\s*td\s*\{)[^}]*\}/, `$1${borderRemoval}}`)
            .replace(/border="0"/g, '');

        // Replace pattern: #trackable-by-id::<UUID>"
        html = html.replace(/#trackable-by-id::(.{36})"/gi, '" data-trackinglink="$1"');

        // Replace pattern: #trackable-by-url::"
        html = html.replace('#trackable-by-url::"', '" data-trackinglink=""');

        return html;
    }

    /**
     * Prepares and modifies an RSS tag structure based on the given JSON node.
     * @param {JSONNodeI} node - The JSON node object to be processed and prepared as an RSS tag.
     */
    private prepareRSSTag(node: JSONNodeI) {

        node.tagName = 'section';

        if (node.showDate === '0') {
            this.removeDateItem(node.children);
        }

        if (node.count && node.count > 1 && node.children?.length) {
            for (let i = 1; i < node.count; i++) {
                node.children.push(node.children[0]);
            }
        }

        if (node.href && node.count) {
            node.children?.push(this.generateRSSMetadataElement(node.href, node.count));
        }

        node.content = undefined;
    }

    /**
     * Removes items with a CSS class of 'rss-date' from the child elements of the provided nodes.
     * This method processes the first row of children from the provided array, identifying specific columns
     * and modifying their children based on a filter condition.
     *
     * @param {JSONNodeI[] | undefined} children
     */
    private removeDateItem(children: JSONNodeI[] | undefined): void {

        const firstRow = children[0]?.children?.[0]?.children;

        firstRow.forEach((col, colIdx) => {
            if (col.attributes?.['css-class'] !== 'rss-item-content-column') return;

            firstRow[colIdx].children = (col.children ?? []).filter(
                item => item.attributes?.['css-class'] !== 'rss-date'
            );
        });
    }

    /**
     * Generates a JSONNodeI object representing an RSS metadata element.
     * @param {string} href The URL to be used in the RSS metadata.
     * @param {number} count The count or string to be included in the RSS metadata.
     * @return {JSONNodeI} The generated metadata element as a JSONNodeI object.
     */
    private generateRSSMetadataElement(href: string, count: number): JSONNodeI {
        return {
            tagName: 'column',
            children: [
                {
                    tagName: 'raw',
                    content: `<div data-spice-rss="${href}" data-spice-rss-count="${count}"></div>`
                }
            ]
        };
    }

    /**
     * Constructs a string representation of attributes based on the provided key-value pairs.
     * @param {Record<string, any>} attributes - An object containing key-value pairs where the key is the attribute name and the value is the attribute value.
     * @return {string} A formatted string of attributes that can be used in an HTML element. Each key-value pair is formatted as `key="value"` and separated by a space.
     */
    private lineAttributes(attributes: Record<string, any>): string {

        if (!attributes) return '';

        let res = '';

        Object.entries(attributes).forEach(([key, value]) => {
            if (!value) return;
            res += `${key}="${value}" `;
        });

        return ` ${res.trim()}`;
    }
}
