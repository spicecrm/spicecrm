import {InjectionToken, Injector} from '@angular/core';
import {SafeResourceUrl} from "@angular/platform-browser";

/**
 * the html attributes marking the dynamic form placeholders in the landing page html
 */
export const DYNAMIC_FORM_ATTRIBUTES = {
    form: 'data-spice-dynamic-form',
    fieldset: 'data-spice-dynamic-fieldset',
    submit: 'data-spice-dynamic-form-submit'
} as const;

/**
 * the html attribute marking the placeholder a landing page renders the mobile upload into
 */
export const MOBILE_UPLOAD_ATTRIBUTE = 'data-spice-mobile-upload';

/**
 * container element to be rendered in the view
 */
export interface TagElementI {
    tagName: string;
    attributes: any;
    children: any[];
    id?: string;
}
/**
 * body element that will be rendered in the view
 * More details: https://mjml.io/documentation/#mj-body
 */
export interface BodyI extends TagElementI {
    attributes: {
        'background-color'?: string,
        'width'?: string,
        'css-class'?: string,
        'trackinglinkall'?:boolean
    };
}
/**
 * section element to be rendered in the view
 * More details: https://mjml.io/documentation/#mj-section
 */
export interface SectionI extends TagElementI {
    attributes: {
        'background-color'?: string;
        'color'?: string;
        'padding'?: string;
        'css-class'?: string;
        'border'?: string;
        'border-top'?: string;
        'border-right'?: string;
        'border-bottom'?: string;
        'border-left'?: string;
        'border-radius'?: string;
        'background-position'?: string;
        'background-repeat'?: string;
        'background-size'?: string;
        'background-url'?: string;
        'is-group'?:boolean;
        'media-article'?: string
    };
}
/**
 * custom element predefined by user
 */
export interface CustomElement {
    id?: string,
    name: string,
    type: 'section' | 'item',
    content: SectionI | ContentElementI,
    image?: number,
    isSaving?: boolean
}
/**
 * column element to be rendered in the view
 * More details: https://mjml.io/documentation/#mj-column
 */
export interface ColumnI extends TagElementI {
    attributes: {
        'background-color'?: string,
        'border'?: string,
        'border-top'?: string,
        'border-right'?: string,
        'border-bottom'?: string,
        'border-left'?: string,
        'border-radius'?: string,
        'inner-border-radius'?: string,
        'width'?: string,
        'vertical-align'?: string,
        'padding'?: string,
        'css-class'?: string
    };
}
/**
 * content element to be rendered in the view
 */
export interface ContentElementI {
    label?: string,
    tagName: string;
    attributes: any;
    'media-article-part'?: string;
    id?: string;
}
/**
 * divider element to be rendered in the view
 */
export interface DividerI extends ContentElementI {
    attributes: {
        'container-background-color'?: string,
        'border-color'?: string,
        'border-style'?: string,
        'border-width'?: string,
        'padding'?: string,
        'css-class'?: string,
        'width'?: string,
        align?: string
    };
}
/**
 * button element to be rendered in the view
 */
export interface ButtonI extends ContentElementI {
    content: string;
    trackingLink?: string,
    trackByMethod?: 'url' | 'id',
    attributes: {
        'href': string,
        'align': string,
        'background-color'?: string,
        'container-background-color'?: string,
        'color'?: string,
        'border'?: string,
        'border-top'?: string,
        'border-right'?: string,
        'border-bottom'?: string,
        'border-left'?: string,
        'border-radius'?: string,
        'height'?: string,
        'padding'?: string,
        'inner-padding'?: string,
        'text-align'?: string,
        'vertical-align'?: string,
        'css-class'?: string,
        'font-size'?: string,
        'font-style'?: string,
        'font-weight'?: string,
        'letter-spacing'?: string,
        'line-height'?: string,
        'rel'?: string,
        'target'?: string,
        'text-decoration'?: string,
        'text-transform'?: string,
        'width'?: string
    };
}
/**
 * button element to be rendered in the view
 */
export interface RSSI extends ContentElementI {
    content: string;
    href: string,
    count: string,
    showDate: '1' | '0',
    children: [{tagName: 'column', children: SectionI[]}],
    attributes: {
        'count': string,
        'href': string,
        'background-color'?: string,
        'color'?: string,
        'border'?: string,
        'border-top'?: string,
        'border-right'?: string,
        'border-bottom'?: string,
        'border-left'?: string,
        'border-radius'?: string,
        'height'?: string,
        'padding'?: string,
        'text-align'?: string,
        'css-class'?: string,
        'font-size'?: string,
        'font-style'?: string,
        'font-weight'?: string,
        'letter-spacing'?: string,
        'line-height'?: string,
        'text-decoration'?: string,
        'text-transform'?: string,
        'width'?: string
    };
}
/**
 * image element to be rendered in the view
 */
export interface ImageI extends ContentElementI {
    attributes: {
        href?: string,
        align?: string,
        alt?: string,
        src: string,
        title?: string,
        border?: string,
        'border-radius'?: string,
        'container-background-color'?: string,
        height?: string,
        padding?: string,
        'css-class'?: string,
        'fluid-on-mobile'?: 'true' | 'false',
        rel?: string,
        srcset?: string,
        target?: string,
        width?: string,
        isArticleImage?: boolean
    };
}

export interface ImageUrlI extends ImageI {
    content: string
}
/**
 * spacer element to be rendered in the view
 */
export interface SpacerI extends ContentElementI {
    attributes: {
        'container-background-color'?: string,
        'height': string,
        'padding': string,
        'css-class': string,
        'vertical-align': string,
        'width'?: string
    };
}
/**
 * text element to be rendered in the view
 */
export interface TextI extends ContentElementI {
    content: string;
    attributes: {
        'color'?: string,
        'container-background-color'?: string,
        'font-size'?: string,
        'font-style'?: string,
        'font-weight'?: string,
        'line-height'?: string,
        'letter-spacing'?: string,
        'height'?: string,
        'text-decoration'?: string,
        'text-transform'?: string,
        'align'?: string,
        'padding'?: string,
        'css-class'?: string,
        'line-height-auto'?: boolean;
    };
}
/**
 * spacer element to be rendered in the view
 */
export interface HTMLCodeI extends ContentElementI {
    content: string;
}
/**
 * spacer element to be rendered in the view
 */
export interface SocialMediaI extends TagElementI {
    children: SocialMediaElementI[];
    attributes: {
        'attribute'?: string,
        'align'?: string,
        'border-radius'?: string,
        'color'?: string,
        'css-class'?: string,
        'container-background-color'?: string,
        'font-family'?: string,
        'font-size'?: string,
        'font-style'?: string,
        'font-weight'?: string,
        'icon-height'?: string,
        'icon-size'?: string,
        'inner-padding'?: string,
        'line-height'?: string,
        'mode'?: 'vertical' | 'horizontal',
        'padding'?: string,
        'padding-bottom'?: string,
        'padding-left'?: string,
        'padding-right'?: string,
        'padding-top'?: string,
        'icon-padding'?: string,
        'text-padding'?: string,
        'text-decoration'?: string,
    }
}
/**
 * spacer element to be rendered in the view
 */
export interface SocialMediaElementI extends ContentElementI {
    content: string;
    attributes: {
        'src': string;
        'href': string;
        'align'?: string;
        'alt'?: string;
        'background-color'?: string;
        'border-radius'?: string;
        'color'?: string;
        'css-class'?: string;
        'font-family'?: string;
        'font-size'?: string;
        'font-style'?: string;
        'font-weight'?: string;
        'icon-height'?: string;
        'icon-size'?: string;
        'line-height'?: string;
        'name'?: string;
        'padding'?: string;
        'padding-bottom'?: string;
        'padding-left'?: string;
        'padding-right'?: string;
        'padding-top'?: string;
        'icon-padding'?: string;
        'icon-position'?: string;
        'text-padding'?: string;
        'sizes'?: string;
        'srcset'?: string;
        'rel'?: string;
        'target'?: string;
        'title'?: string;
        'text-decoration'?: string;
        'vertical-align'?: string;
    }
}
/**
 * dynamic form element creating a new record of a module from the fieldsets rendered on a landing page
 */
export interface DynamicFormElementI extends ContentElementI {
    /**
     * the module of the record the form creates
     */
    module: string;
    /**
     * the ids of the fieldsets rendered in the form, in display order
     */
    fieldsets: string[];
}

/**
 * submit button of the nearest dynamic form above it on a landing page, styled with the attributes of the button element
 */
export interface DynamicFormSubmitElementI extends ContentElementI {
    /**
     * the button text
     */
    content: string;
}

/**
 * the inline styles of a dynamic form submit button and of the container aligning it
 */
export interface DynamicFormSubmitStylesI {
    /**
     * the alignment and spacing of the container around the button
     */
    container: Record<string, string>;
    /**
     * the styles of the button itself
     */
    button: Record<string, string>;
}

/**
 * available panel element
 */
export interface PanelElementI extends ContentElementI {
    icon: string;
    label: string;
    group?: 'basics' | 'media' | 'forms';
    content?: string;
    count?: string,
    href?: string,
    showDate?: '0' | '1',
    children?: ContentElementI|SectionI|ColumnI[],
    module?: string,
    fieldsets?: string[]
}
/**
 * spacer element to be rendered in the view
 */
export interface EditorAttributeI {
    name: string;
    type: string;
    label?: string;
}
/**
 * spacer element to be rendered in the view
 */
export interface AttributeObjectI {
    name: string;
    type: 'color'|'text'|'sides'|'padding'|'textSuffix'|'width'|'halign'|'valign'|'textdecoration'|'texttransform'|'border'|'borders'|'fontstyle'|'fontweight'|'direction'|'options'|'bool';
    class?: string;
    options?: {value: string, label?: string}[]
}

export interface StylesheetObjI {
    fieldName: string;
    id: string;
    content?: string;
    contentResourceUrl?: string;
    contentSafeResourceUrl?: SafeResourceUrl
}

export interface JSONNodeI {
    tagName?: string;
    module?: string;
    fieldsets?: string[];
    children?: JSONNodeI[];
    content?: string;
    attributes?: any;
    showDate?: string;
    count?: number;
    href?: string;
    trackingLink?: string;
    trackByMethod?: string;
}

/**
 * what the email import dialog answers with: the html to convert plus the subject it came from, or
 * an empty object when the user confirmed without loading a file
 */
export interface EmailImportHtmlI {
    html?: string;
    subject?: string;
}

/**
 * the metadata a generative AI agent returns next to the generated page when an email was converted
 */
export interface EmailImportResultI {
    name?: string;
    subject?: string;
    notes?: string;
    /** the html stylesheet created from the email's own css, absent when it carried none */
    stylesheet?: {id: string, name: string, csscode: string};
}

export interface MediaArticleI {
    id: string;
    name: string;
    mediafiles: [
        {
            id: string,
            name: string,
            media_article_image_size: string
        }
    ]
}
/**
 * the element currently selected on the canvas, together with what the chrome and the inspector need to render for it
 */
export interface SelectionI {
    element: TagElementI | ContentElementI | SectionI | ColumnI;
    tagName: string;
    label: string;
    icon: string;
    injector: Injector;
}

/**
 * one node of the outline tree, carrying the page objects the drag and drop works on
 */
export interface TreeNodeI {
    element: TagElementI | ContentElementI | SectionI | ColumnI;
    children: Array<TagElementI | ContentElementI | SectionI | ColumnI>;
    nodes: TreeNodeI[];
    tagName: string;
    label: string;
    icon: string;
    description?: string;
}

/**
 * a named group of draggable elements in the builder panel
 */
export interface PanelGroupI {
    label: string;
    listId: string;
    items: PanelElementI[];
}

/**
 * marks an editor working on a copy of an element, as the edit modal does, so its changes are not
 * applied to the canvas while the user types
 */
export const PAGE_BUILDER_EDITING_COPY = new InjectionToken<boolean>('PAGE_BUILDER_EDITING_COPY');

/**
 * the four sides of a css spacing shorthand, as the values the element carries them in
 */
export interface SpacingSidesI {
    top: string;
    right: string;
    bottom: string;
    left: string;
}
