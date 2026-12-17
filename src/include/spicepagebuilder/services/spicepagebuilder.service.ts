import {ChangeDetectorRef, EventEmitter, Injectable, Injector, signal, WritableSignal} from "@angular/core";
import {CdkDropList} from "@angular/cdk/drag-drop";
import {Observable, Subject} from "rxjs";
import {modal} from "../../../services/modal.service";
import {
    ColumnI,
    ContentElementI,
    CustomElement, ImageI,
    PanelElementI,
    SectionI,
    SelectionI,
    StylesheetObjI,
    TagElementI, TextI
} from "../interfaces/spicepagebuilder.interfaces";
import {InputRadioOptionI} from "../../../systemcomponents/interfaces/systemcomponents.interfaces";
import {backend} from "../../../services/backend.service";
import {toast} from "../../../services/toast.service";
import {helper} from "../../../services/helper.service";
import {configurationService} from "../../../services/configuration.service";
import {language} from "../../../services/language.service";
import {SpicePageBuilderMediaArticleService} from "./spicepagebuildermediaarticle.service";
import {SpicePageBuilderHtmlService} from "./spicepagebuilderhtml.service";

/** @ignore */
declare var _;

@Injectable()
export class SpicePageBuilderService {
    /**
     * loading flag for data retrieve
     */
    public isLoading: boolean = false;
    /**
     * user predefined sections
     */
    public customSections: WritableSignal<CustomElement[]> = signal([]);
    /**
     * user predefined items
     */
    public customItems: WritableSignal<CustomElement[]> = signal([]);
    /**
     * hold a response subject to emit the data to the page builder modal listener
     */
    public response = new EventEmitter<{obj: TagElementI, html: string, stylesheetId?: string}>();
    /**
     * emits when the page object itself was replaced (and not only modified), so the renderer can
     * rebuild its element tree from the new page
     */
    public pageReload$ = new Subject<void>();
    /**
     * hold the drag placeholder node to keep element in place while dragging
     */
    public dragPlaceholderNode: Node;
    /**
     * hold the drag placeholder node to keep element in place while dragging
     */
    public defaultPlaceholderHeight: number = 200;
    /**
     * hold the current hovered item type
     */
    public isMouseIn: 'section' | 'content';
    /**
     * holds the stylesheet data
     */
    public stylesheet: StylesheetObjI;
    /**
     * predefined social media with icons
     */
    public predefinedSocialMedia = [
        { name: 'whatsapp', background: '#26d366', icon: 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMzYwIiBoZWlnaHQ9IjM2MiIgdmlld0JveD0iMCAwIDM2MCAzNjIiIGZpbGw9Im5vbmUiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+CjxwYXRoIGZpbGwtcnVsZT0iZXZlbm9kZCIgY2xpcC1ydWxlPSJldmVub2RkIiBkPSJNMzA3LjU0NiA1Mi41NjU1QzI3My43MDkgMTguNjg1IDIyOC43MDYgMC4wMTcxODk1IDE4MC43NTYgMEM4MS45NTEgMCAxLjUzODQ2IDgwLjQwNCAxLjUwNDA4IDE3OS4yMzVDMS40ODY4OSAyMTAuODI5IDkuNzQ2NDYgMjQxLjY2NyAyNS40MzE5IDI2OC44NDRMMCAzNjEuNzM2TDk1LjAyMzYgMzM2LjgxMUMxMjEuMjAzIDM1MS4wOTYgMTUwLjY4MyAzNTguNjE2IDE4MC42NzkgMzU4LjYyNUgxODAuNzU2QzI3OS41NDQgMzU4LjYyNSAzNTkuOTY2IDI3OC4yMTIgMzYwIDE3OS4zODFDMzYwLjAxNyAxMzEuNDgzIDM0MS4zOTIgODYuNDU0NyAzMDcuNTQ2IDUyLjU3NDFWNTIuNTY1NVpNMTgwLjc1NiAzMjguMzU0SDE4MC42OTZDMTUzLjk2NiAzMjguMzQ2IDEyNy43NDQgMzIxLjE2IDEwNC44NjUgMzA3LjU4OUw5OS40MjQyIDMwNC4zNThMNDMuMDM0IDMxOS4xNDlMNTguMDgzNCAyNjQuMTY4TDU0LjU0MjMgMjU4LjUzQzM5LjYzMDQgMjM0LjgwOSAzMS43NDkgMjA3LjM5MSAzMS43NjYyIDE3OS4yNDRDMzEuODAwNiA5Ny4xMDM2IDk4LjYzMzQgMzAuMjcwNyAxODAuODE3IDMwLjI3MDdDMjIwLjYxIDMwLjI4NzkgMjU4LjAxNSA0NS44MDE1IDI4Ni4xNDUgNzMuOTY2NUMzMTQuMjc2IDEwMi4xMjMgMzI5Ljc1NSAxMzkuNTYyIDMyOS43MzggMTc5LjM2NEMzMjkuNzAzIDI2MS41MTMgMjYyLjg3MSAzMjguMzQ2IDE4MC43NTYgMzI4LjM0NlYzMjguMzU0Wk0yNjIuNDc1IDIxNi43NzdDMjU3Ljk5NyAyMTQuNTM0IDIzNS45NzggMjAzLjcwNCAyMzEuODY5IDIwMi4yMDlDMjI3Ljc2MSAyMDAuNzEzIDIyNC43NzkgMTk5Ljk2NiAyMjEuNzk2IDIwNC40NTJDMjE4LjgxNCAyMDguOTM5IDIxMC4yMjggMjE5LjAyOSAyMDcuNjE1IDIyMi4wMTFDMjA1LjAwMiAyMjUuMDAyIDIwMi4zODkgMjI1LjM3MiAxOTcuOTExIDIyMy4xMjhDMTkzLjQzNCAyMjAuODg1IDE3OS4wMDMgMjE2LjE1OCAxNjEuODkxIDIwMC45MDJDMTQ4LjU3OCAxODkuMDI0IDEzOS41ODcgMTc0LjM2MiAxMzYuOTc1IDE2OS44NzVDMTM0LjM2MiAxNjUuMzg5IDEzNi43IDE2Mi45NjUgMTM4LjkzNCAxNjAuNzM5QzE0MC45NDUgMTU4LjcyOCAxNDMuNDEyIDE1NS41MDUgMTQ1LjY1NSAxNTIuODkyQzE0Ny44OTkgMTUwLjI3OSAxNDguNjM4IDE0OC40MDYgMTUwLjEzMyAxNDUuNDIzQzE1MS42MjkgMTQyLjQzMiAxNTAuODgxIDEzOS44MiAxNDkuNzY0IDEzNy41NzZDMTQ4LjY0NiAxMzUuMzMzIDEzOS42OTEgMTEzLjI4NyAxMzUuOTUyIDEwNC4zMjNDMTMyLjMxNiA5NS41OTA5IDEyOC42MjEgOTYuNzc3IDEyNS44NzkgOTYuNjMwOUMxMjMuMjY2IDk2LjUwMTkgMTIwLjI4NCA5Ni40NzYyIDExNy4yOTMgOTYuNDc2MkMxMTQuMzAyIDk2LjQ3NjIgMTA5LjQ1NCA5Ny41OTM1IDEwNS4zNDYgMTAyLjA4QzEwMS4yMzggMTA2LjU2NiA4OS42NjkxIDExNy40MDQgODkuNjY5MSAxMzkuNDQxQzg5LjY2OTEgMTYxLjQ3OCAxMDUuNzE2IDE4Mi43ODUgMTA3Ljk1OSAxODUuNzc2QzExMC4yMDIgMTg4Ljc2NyAxMzkuNTQ0IDIzNC4wMDEgMTg0LjQ2OSAyNTMuNDA4QzE5NS4xNTMgMjU4LjAyMyAyMDMuNDk4IDI2MC43ODIgMjEwLjAwNCAyNjIuODQ1QzIyMC43MzEgMjY2LjI1NyAyMzAuNDk0IDI2NS43NzYgMjM4LjIxMiAyNjQuNjI0QzI0Ni44MTYgMjYzLjMzNSAyNjQuNzEgMjUzLjc4NiAyNjguNDQgMjQzLjMyNkMyNzIuMTcgMjMyLjg2NiAyNzIuMTcgMjIzLjg5MyAyNzEuMDUzIDIyMi4wMjhDMjY5LjkzNiAyMjAuMTYzIDI2Ni45NDUgMjE5LjAzNyAyNjIuNDY3IDIxNi43OTRMMjYyLjQ3NSAyMTYuNzc3WiIgZmlsbD0id2hpdGUiLz4KPC9zdmc+Cg==' },
        { name: 'facebook-noshare', background: '#3b5998', icon: 'https://www.mailjet.com/images/theme/v1/icons/ico-social/facebook.png'},
        { name: 'twitter-noshare', background: '#55acee', icon: 'https://www.mailjet.com/images/theme/v1/icons/ico-social/twitter.png'},
        { name: 'google-noshare', background: '#dc4e41', icon: 'https://www.mailjet.com/images/theme/v1/icons/ico-social/google-plus.png'},
        { name: 'pinterest-noshare', background: '#bd081c', icon: 'https://www.mailjet.com/images/theme/v1/icons/ico-social/pinterest.png'},
        { name: 'linkedin-noshare', background: '#0077b5', icon: 'https://www.mailjet.com/images/theme/v1/icons/ico-social/linkedin.png'},
        { name: 'tumblr-noshare', background: '#344356', icon: 'https://www.mailjet.com/images/theme/v1/icons/ico-social/tumblr.png'},
        { name: 'xing-noshare', background: '#296366', icon: 'https://www.mailjet.com/images/theme/v1/icons/ico-social/xing.png'},
        { name: 'instagram-noshare', background: '#3f729b', icon: 'https://www.mailjet.com/images/theme/v1/icons/ico-social/instagram.png'},
        { name: 'youtube-noshare', background: '#EB3323', icon: 'https://www.mailjet.com/images/theme/v1/icons/ico-social/youtube.png'},
        { name: 'snapchat-noshare', background: '#FFFA54', icon: 'https://www.mailjet.com/images/theme/v1/icons/ico-social/snapchat.png'},
        { name: 'web-noshare', background: '#4BADE9', icon: 'https://www.mailjet.com/images/theme/v1/icons/ico-social/web.png'},
        { name: 'github-noshare', background: '#000000', icon: 'https://www.mailjet.com/images/theme/v1/icons/ico-social/github.png'},
        { name: 'vimeo-noshare', background: '#53B4E7', icon: 'https://www.mailjet.com/images/theme/v1/icons/ico-social/vimeo.png'},
        { name: 'custom', icon: ''},
    ];
    /**
     * page structure object
     */
    public _page: TagElementI = {
        tagName: 'mjml',
        attributes: {},
        children: [
            {
                tagName: 'body',
                attributes: {
                    'background-color': '#ffffff',
                    'width': '550px'
                },
                children: []
            },
            {
                tagName: 'head',
                children: [
                    {
                        tagName: 'html-attributes',
                        children: []
                    },
                ]
            }
        ]
    };


    public rssDateItem = {
        tagName: 'text',
        content: 'RSS-ITEM-DATE-PLACEHOLDER',
        attributes: {
            'css-class': 'rss-date',
            'font-size': '10px',
            'line-height': '14px',
            'padding': '4px',
            'container-background-color': '#ffffff'
        }
    };
    /**
     * icon and label of every kind of block, used where a block is rendered outside its own template
     */
    public readonly elementMeta: {[tagName: string]: {icon: string, label: string}} = {
        'body': {icon: 'email', label: 'LBL_PAGE'},
        'section': {icon: 'full_width_view', label: 'LBL_SECTION'},
        'column': {icon: 'layout', label: 'LBL_COLUMN'},
        'text': {icon: 'text', label: 'LBL_TEXT'},
        'heading': {icon: 'type_tool', label: 'LBL_HEADING'},
        'image': {icon: 'image', label: 'LBL_IMAGE'},
        'image-url': {icon: 'link', label: 'LBL_IMAGE'},
        'button': {icon: 'button_choice', label: 'LBL_BUTTON'},
        'divider': {icon: 'rows', label: 'LBL_DIVIDER'},
        'spacer': {icon: 'spacer', label: 'LBL_SPACER'},
        'raw': {icon: 'apex', label: 'LBL_HTML_CODE'},
        'rss': {icon: 'feed', label: 'LBL_RSS_FEED'},
        'social': {icon: 'share', label: 'LBL_SOCIAL_MEDIA'},
        'dynamic-form': {icon: 'form', label: 'LBL_DYNAMIC_FORM'},
        'dynamic-form-submit': {icon: 'button_choice', label: 'LBL_SUBMIT_BUTTON'},
        'mobile-upload': {icon: 'phone_portrait', label: 'LBL_MOBILE_UPLOAD'}
    };
    /**
     * hold the available content elements
     */
    public readonly panelElements: PanelElementI[] = [
        {
            tagName: 'social',
            label: 'LBL_SOCIAL_MEDIA',
            group: 'media',
            icon: 'socialshare',
            attributes: {
                'mode': 'horizontal',
                'padding': '4px',
                'align': 'center',
                'text-padding': '4px 4px 4px 0px',
                'icon-size': '20px',
                'icon-padding': '4px',
                'inner-padding': '4px',
            },
            children: []
        },
        {
            tagName: 'heading',
            label: 'LBL_HEADING',
            group: 'basics',
            content: 'Heading text here...',
            icon: 'type_tool',
            attributes: {
                'font-size': '16px',
                'line-height': '24px',
                'padding': '4px'
            }
        },
        {
            tagName: 'text',
            label: 'LBL_TEXT',
            group: 'basics',
            content: 'Write text here...',
            icon: 'text',
            attributes: {
                'font-size': '13px',
                'line-height': '14px',
                'padding': '4px'
            }
        },
        {
            tagName: 'image',
            label: 'LBL_MEDIA_FILE_IMAGE',
            group: 'basics',
            icon: 'image',
            attributes: {
                align: 'center',
                padding: '0px',
                target: '_blank'
            }
        },
        {
            tagName: 'image',
            label: 'LBL_MEDIA_ARTICLE_IMAGE',
            group: 'media',
            icon: 'toggle_panel_top',
            attributes: {
                align: 'center',
                padding: '0px',
                target: '_blank',
                isArticleImage: true
            }
        },
        {
            tagName: 'image-url',
            label: 'LBL_IMAGE_URL',
            group: 'media',
            content: 'Paste an Image URL...',
            icon: 'image',
            attributes: {
                align: 'center',
                padding: '0px',
                target: '_blank'
            }
        },
        {
            tagName: 'divider',
            label: 'LBL_DIVIDER',
            group: 'basics',
            icon: 'dash',
            attributes: {
                'padding': '8px',
                'border-width': '2px',
                'width': '100%',
                'border-color': '#a2a2a2'
            }
        },
        {
            tagName: 'spacer',
            label: 'LBL_SPACER',
            group: 'basics',
            icon: 'steps',
            attributes: {
                'height': '50px',
            }
        },
        {
            tagName: 'button',
            label: 'LBL_BUTTON',
            group: 'basics',
            content: 'New Button',
            icon: 'button_choice',
            attributes: {
                'border-radius': '4px',
                'background-color': '#ca1b21',
                'color': '#ffffff',
                'padding': '4px',
                'inner-padding': '4px',
                'width': '100px',
                'align': 'center',
                'font-size': '13px',
                'text-align': 'center',
                'line-height': '14px',
                'target': '_blank',
                'vertical-align': 'middle',
                'href': '#',
            }
        },
        {
            tagName: 'dynamic-form',
            label: 'LBL_DYNAMIC_FORM',
            group: 'forms',
            icon: 'form',
            module: '',
            fieldsets: [],
            attributes: {}
        },
        {
            tagName: 'dynamic-form-submit',
            label: 'LBL_SUBMIT_BUTTON',
            group: 'forms',
            icon: 'button_choice',
            content: '',
            attributes: {
                'color': '#ffffff',
                'font-size': '13px',
                'line-height': '30px',
                'border-radius': '4px',
                'inner-padding': '0px 16px',
                'padding': '12px 0px 0px 0px',
                'align': 'left'
            }
        },
        {
            tagName: 'mobile-upload',
            label: 'LBL_MOBILE_UPLOAD',
            group: 'forms',
            icon: 'phone_portrait',
            attributes: {
                'padding': '4px'
            }
        },
        {
            tagName: 'raw',
            label: 'LBL_HTML_CODE',
            group: 'media',
            content: 'Write code here...',
            icon: 'insert_tag_field',
            attributes: {}
        },
        {
            tagName: 'rss',
            label: 'LBL_RSS_FEED',
            group: 'media',
            icon: 'news',
            content: 'Enter RSS name here...',
            href: '#',
            showDate: '1',
            count: '3',
            attributes: {
                'font-size': '16px',
                'css-class': 'rss-container'
            },
            children: [
                {
                    tagName: 'column',
                    attributes: { 'width': '100%' },
                    children: [
                        {
                            tagName: 'section',
                            attributes: {
                                'css-class': 'rss-item',
                                'padding': '0'
                            },
                            children: [
                                {
                                    tagName: 'column',
                                    attributes: {
                                        'css-class': 'rss-item-image-column',
                                        'width': '35%',
                                        'padding': '0 0 5px 0',
                                    },
                                    children: [
                                        {
                                            tagName: 'image',
                                            attributes: {
                                                'css-class': 'rss-image',
                                                'align': 'right',
                                                'width': '100%',
                                                'padding': '4px',
                                                "fluid-on-mobile": "true",
                                                'target': '_blank',
                                                'src': 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAGQAAABkCAMAAABHPGVmAAAAaVBMVEVHcEzhWgDhWgDhWgDhWgDhWgDhWgDhWgDhWgDhWgDhWgDhWgDhWgD////hWADiXwfjZA/kahnlcCHmdSnnejHogDrphUPqi0zhVwD2zLDun2r86+H++vf64M/sklfxroHzvJf99O3418HwywNDAAAADHRSTlMAPut1Cqe90RIRVSoKNZleAAAEvUlEQVRo3u2a13arMBBF47jFDh6BqBKd///IK+wAGjXTkqc7K0/Y8da0MwLx8fHfttjp9rXRbic34HA8X66b7XI+Hmyg0/3y6e1kn5e7EfN99na187fOOFzlbwB4Hplldsr1oDHkSAHxaRQnSZq8LH5Z9LLwafRpQSD+evN9nfepUL5lP0iYpJWw9GUGkMR5IXqK4Ki+oIidzpIXYaoCEAE5MjCeCD14Zzn79+l6kIwEqw908uHlwotgSNBdcuQyXhVuGAjRKoKwy0nPOolm5YHKBN9VZFLuj8O1aCnhXRl7xxFyHmO1wgfibkk1JUGyM0FOyu3VJCTem9C3yu0H8vWChLsTesgXgvjxrIbwFxB0CEUASpc1xDwIiSbZiDiv0jgKtxJUCPhTlGiSP4o2LztW8yQM1hM0T6iUhzh/DNbmrK5Cfx1Bh0iZjibI0wQo9vs5thFC5GIKFUjvUVdHZAUHQ6hUTGH5MFjLqmAxRocMtUSNEGFlHXqwBSJVa2CDiPQsxGCI3NN+93g4MHRB0BSIpBpOiAga92EdRBYmwh5uY/HcmKmQqanfQh5tPdMZRbukpiacsa7M28LlTARrIPL2rk8MjVLesNxGyqs5IVOkXjUAyDIgQVKz3EgpagJbIROLhJy1JkwTwD6Q3rKMRLWpQRmF3SBPhwJuwHTvKIsgNsw7igPSp1zXDgDatAspdggRu+6I+oKl/AB4iaY4zJl9KwT88jnjn4NX8QiCRm2cxlXJTshPK4iBmODBC16ltk3tbYI8QWUd48EbK/kvKtgKeQ7eVA4JhEpicruOzYeIxSIMUEWmmVWTHRDD0CqE7MKUfjYzLcsg/dyd1gsUf6WNYR8ImiGgbJtsAbM3o3XG5+k4QyDBlcx3gzxaPuY/46grS7O8rIGgSdXMyL1Du6q6YZ158E4UCNBa8hAWqrCoVp8m3DR4i3HJkCJNbtbNeCC00gdvwc0BM7oyZ2hBRmJthrTJEDC8M69hw2SMmZKdqZI4umyYLLMhQHiujhBj2/INEJGeqDOLOyBXGNm0kRAD0RgwLNitLvnLtkS+pfW4O/XLtkTgM9OcAiqnq9Nk8i2k75TpnzLc4EPrQeOMlxvSd2IcR/60dYc4N7QeJIWrvpwQIBUTNyht2UQTxhR/XMVafbkgYooPC8xHdce/N7Qe1LJ/aj+6BFKerkJ3R0WUQlOkmR6vIpkPwTeNU+uh683QQnKr8Gw2JMViVY6VWZmkijn03gFRNjxDZDxPXvUQmowb1/Nut6I99qiNE6Q2FHFO50K0R1FjELKq0OoVNX0Rz4VQKwR99FOvWCSrbHu4SGcQEWYvL0fiGzXxk7Y0+qqhsQuxHYL1CIkrKqWfVaOeb+Y3I3KlTSUtrvRVIzCbLyvyrUHBbU42BnBH5gtkMG6Eygp9ELXaqtdC+pvppszbvOO4uyBstR8UzSPM3PJvJmMmNqphoD4LBr/io6WD20l/StUfTXJeWTy5OcavaVM5GuiXssxySCOdAO5u0xng+fcgZ/0IcH87mo+wdzXpMPP3kiIdy8oHzPva3XxUvm/aT9ZD/93s+u14fWH/rBtfxNjFj8Nvv1ICxPRKyd+8HPM3r/n80QtL/+2d/QNYM8VY/rzpWAAAAABJRU5ErkJggg=='
                                            }
                                        }
                                    ]
                                },
                                {
                                    tagName: 'column',
                                    attributes: {
                                        'css-class': 'rss-item-content-column',
                                        'width': '65%',
                                        'padding': '0 0 5px 0'
                                    },
                                    children: [
                                        {
                                            tagName: 'button',
                                            content: 'RSS-ITEM-HEADER-PLACEHOLDER',
                                            attributes: {
                                                'css-class': 'rss-header',
                                                'align': 'left',
                                                'inner-padding': '0',
                                                'background-color': '#ffffff',
                                                'color': '#000000',
                                                'href': 'RSS_ITEM_HEADER_HREF_PLACEHOLDER',
                                                'font-size': '22px',
                                                'line-height': '22px',
                                                'font-weight': '500',
                                                'text-align': 'left',
                                                'padding': '4px',
                                                'container-background-color': '#ffffff'
                                            }
                                        },
                                        this.rssDateItem,
                                        {
                                            tagName: 'text',
                                            content: 'RSS-ITEM-DESCRIPTION-PLACEHOLDER',
                                            attributes: {
                                                'css-class': 'rss-description',
                                                'font-size': '14px',
                                                'line-height': '14px',
                                                'padding': '4px',
                                                'container-background-color': '#ffffff'
                                            }
                                        },
                                    ]
                                }

                            ]
                        }
                    ]
                }
            ]
        }

    ];
    /**
     * holds the panel default section
     */
    public readonly panelDefaultSection: SectionI = {
        tagName: 'section',
        children: [],
        attributes: {padding: '0px'}
    };
    /**
     * holds the panel default column
     */
    public readonly panelDefaultColumn: ColumnI = {
        tagName: 'column',
        children: [],
        attributes: {}
    };
    /**
     * align radio options
     */
    public alignOptions: InputRadioOptionI[] = [
        {
            title: 'LBL_LEFT_ALIGN',
            icon: 'left_align_text',
            value: 'left',
        },
        {
            title: 'LBL_CENTER_ALIGN',
            icon: 'center_align_text',
            value: 'center',
        },
        {
            title: 'LBL_RIGHT_ALIGN',
            icon: 'right_align_text',
            value: 'right',
        }
    ];
    /**
     * holds the drop list group reference
     */
    public dropListGroup: any;
    /**
     * holds the default suffix
     */
    public defaultSuffix: 'px' | 'rem' = 'px';
    /**
     * true when the edited page is a landing page that may hold dynamic forms
     */
    public allowDynamicForms: WritableSignal<boolean> = signal<boolean>(false);
    /**
     * the field types a landing page dynamic form leaves out, as defined by the backend, undefined until loaded
     */
    public deniedFieldTypes: WritableSignal<string[]> = signal<string[]>(undefined);
    /**
     * true while the denied field types are requested
     */
    private isLoadingDeniedFieldTypes: boolean = false;
    /**
     * the element currently selected on the canvas, drives the block chrome and the inspector
     */
    public selection: WritableSignal<SelectionI> = signal(undefined);
    /**
     * true while an undo step is available
     */
    public canUndo: WritableSignal<boolean> = signal(false);
    /**
     * true while a redo step is available
     */
    public canRedo: WritableSignal<boolean> = signal(false);
    /**
     * emits the element whose attributes were changed from the inspector, so its rendered
     * component can regenerate its style
     */
    public elementChange$ = new Subject<TagElementI | ContentElementI | SectionI | ColumnI>();
    /**
     * serialized page states to step back through
     */
    private undoStack: string[] = [];
    /**
     * serialized page states to step forward through
     */
    private redoStack: string[] = [];
    /**
     * the serialized page as it was before the change currently being emitted
     */
    private lastSnapshot: string;
    /**
     * blocks history recording while a snapshot is being applied
     */
    private suspendHistory: boolean = false;
    /**
     * how many steps the undo stack keeps
     */
    private readonly maxHistorySteps: number = 50;
    /**
     * injectors of the blocks rendered on the canvas, so a block selected from the outline still
     * builds its editor where its dependencies resolve
     */
    private blockInjectors = new WeakMap<object, Injector>();
    /**
     * pending page emit while the inspector is being used
     */
    private emitTimer: ReturnType<typeof setTimeout>;
    /**
     * counts the page emits, so a compile that finishes after a newer emit started is dropped
     */
    private emitSequence: number = 0;
    /**
     * how long an inspector change waits before the page is compiled and emitted
     */
    private readonly emitDebounce: number = 400;

    constructor(public modal: modal,
                private toast: toast,
                private helper: helper,
                private language: language,
                private configurationService: configurationService,
                private cdRef: ChangeDetectorRef,
                private htmlService: SpicePageBuilderHtmlService,
                private backend: backend) {
    }

    /**
     * loads the field types a landing page dynamic form leaves out from the backend, once per page builder
     */
    public loadDeniedFieldTypes(): void {
        if (this.deniedFieldTypes() || this.isLoadingDeniedFieldTypes) return;

        this.isLoadingDeniedFieldTypes = true;
        this.backend.getRequest('module/LandingPages/dynamicforms/deniedfieldtypes').subscribe({
            next: (fieldTypes: string[]) => {
                this.isLoadingDeniedFieldTypes = false;
                this.deniedFieldTypes.set(fieldTypes);
            },
            error: () => this.isLoadingDeniedFieldTypes = false
        });
    }

    set page(value) {
        this.emitData();
        this._page = value;
    }

    get page() {
        return this._page;
    }

    /**
     * replaces the whole page with a generated one, emits the new data to the page builder field
     * and notifies the renderer to rebuild itself
     * @param page
     * @param stylesheetId id of a stylesheet the generated page brought along, to be stored on the record
     */
    public replacePage(page: TagElementI, stylesheetId?: string) {
        this._page = page;
        this.emitData(false, stylesheetId);
        this.pageReload$.next();
    }

    /**
     * appends the sections of a generated page to the sections already on the current page, emits
     * the new data to the page builder field and notifies the renderer to rebuild itself
     * @param page
     * @param stylesheetId id of a stylesheet the generated page brought along, to be stored on the record
     */
    public appendPageSections(page: TagElementI, stylesheetId?: string) {

        const body = this._page.children.find(child => child.tagName == 'body');
        const generatedBody = page.children.find(child => child.tagName == 'body');

        if (!body || !generatedBody) return;

        body.children = [...body.children, ...generatedBody.children];

        this.emitData(false, stylesheetId);
        this.pageReload$.next();
    }

    /**
     * add drop list to group
     * @param dropList
     */
    public addDropListToGroup(dropList: CdkDropList) {
        if (this.dropListGroup && !this.dropListGroup._items.has(dropList)) {
            this.dropListGroup._items.add(dropList);
            this.dropListGroup._items.forEach(list => list._group = this.dropListGroup);
        }
    }

    /**
     * open media file picker modal and return the src of the image
     * @return src: string
     */
    public openMediaFilePicker(isArticleImage?: boolean): Observable<string> {

        const response: Subject<string> = new Subject();

        if (isArticleImage) {
            const options = this.language.getDisplayOptions('media_article_image_sizes', true);
            this.modal.prompt('input', '', 'LBL_MAKE_SELECTION', null, null, options, 'radio')
                .subscribe(answer => {
                    if (!answer) {
                        response.next(undefined);
                        response.complete();
                    }

                    response.next(answer);
                    response.complete();
                });
        } else {
            this.modal.openModal('MediaFilePicker').subscribe(componentRef => {
                componentRef.instance.answer.subscribe(image => {

                    if (!image) {
                        response.next(undefined);
                        response.complete();
                    }

                    const mediaFileConfig: {public_url: string} = this.configurationService.getCapabilityConfig('mediafiles');

                    if (image.upload) {
                        this.modal.openModal('MediaFileUploader').subscribe(uploadComponentRef => {
                            uploadComponentRef.instance.answer.subscribe(uploadimage => {
                                response.next(!uploadimage ? undefined : mediaFileConfig.public_url + uploadimage);
                                response.complete();
                            });
                        });
                    } else {
                        response.next(!image.id ? undefined : mediaFileConfig.public_url + image.id);
                        response.complete();
                    }
                });
            });
        }

        return response.asObservable();
    }

    /**
     * emits the page data to the page builder listener once its html is compiled and records the previous page state for undo
     * @param isNull
     * @param stylesheetId
     */
    public emitData(isNull?: boolean, stylesheetId?: string): void {

        this.recordHistory();

        const emitId = ++this.emitSequence;

        if (isNull) {
            this.response.next(undefined);
            return;
        }

        this.generateHtml().then(html => {
            if (emitId != this.emitSequence) return;
            this.response.next({obj: this.page, html, stylesheetId});
        });
    }

    /**
     * remember where a rendered block sits in the injector tree
     * @param element
     * @param injector
     */
    public registerBlock(element: TagElementI | ContentElementI | SectionI | ColumnI, injector: Injector): void {
        this.blockInjectors.set(element, injector);
    }

    /**
     * forget a block that is no longer rendered, clearing the selection when it was the selected one - with an injector given only when the block is still registered with it
     * @param element
     * @param injector
     */
    public unregisterBlock(element: TagElementI | ContentElementI | SectionI | ColumnI, injector?: Injector): void {

        if (injector && this.blockInjectors.get(element) !== injector) return;

        this.blockInjectors.delete(element);

        if (this.isSelected(element)) this.clearSelection();
    }

    /**
     * select a block, replacing any previous selection
     * @param element
     * @param tagName
     * @param label
     * @param icon
     */
    public selectElement(element: TagElementI | ContentElementI | SectionI | ColumnI, tagName: string, label: string, icon: string): void {

        this.selection.set({
            element: element,
            tagName: tagName,
            label: label,
            icon: icon,
            injector: this.blockInjectors.get(element)
        });
    }

    /**
     * clear the current canvas selection
     */
    public clearSelection(): void {
        this.selection.set(undefined);
    }

    /**
     * whether the given element is the one currently selected
     * @param element
     */
    public isSelected(element: TagElementI | ContentElementI | SectionI | ColumnI): boolean {
        return this.selection()?.element === element;
    }

    /**
     * notify the rendered component of an element that its attributes changed, and emit the page
     * @param element
     */
    public notifyElementChange(element: TagElementI | ContentElementI | SectionI | ColumnI): void {

        this.elementChange$.next(element);

        // the canvas follows every keystroke, while compiling the page html is worth waiting for
        clearTimeout(this.emitTimer);
        this.emitTimer = setTimeout(() => this.emitData(), this.emitDebounce);
    }

    /**
     * step back to the page state before the last change
     */
    public undo(): void {

        if (!this.undoStack.length) return;

        this.redoStack.push(JSON.stringify(this._page));
        this.applySnapshot(this.undoStack.pop());
    }

    /**
     * step forward to the page state undone last
     */
    public redo(): void {

        if (!this.redoStack.length) return;

        this.undoStack.push(JSON.stringify(this._page));
        this.applySnapshot(this.redoStack.pop());
    }

    /**
     * push the page state from before the current change onto the undo stack, dropping any redo steps
     */
    private recordHistory(): void {

        const current = JSON.stringify(this._page);

        if (this.suspendHistory || current == this.lastSnapshot) return;

        if (this.lastSnapshot !== undefined) {

            this.undoStack.push(this.lastSnapshot);

            if (this.undoStack.length > this.maxHistorySteps) this.undoStack.shift();

            this.redoStack = [];
        }

        this.lastSnapshot = current;
        this.updateHistoryFlags();
    }

    /**
     * replace the page with a recorded state without recording that replacement itself
     * @param snapshot
     */
    private applySnapshot(snapshot: string): void {

        this.suspendHistory = true;
        this.lastSnapshot = snapshot;

        this.clearSelection();
        this.replacePage(JSON.parse(snapshot));

        this.suspendHistory = false;
        this.updateHistoryFlags();
    }

    /**
     * publish whether undo and redo steps are available
     */
    private updateHistoryFlags(): void {
        this.canUndo.set(this.undoStack.length > 0);
        this.canRedo.set(this.redoStack.length > 0);
    }

    /**
     * load user predefined elements
     */
    public loadCustomElements() {

        this.isLoading = true;

        this.backend.getRequest('common/PageBuilder/customElements').subscribe(res => {

            this.isLoading = false;

            res.sections.forEach(s => s.content = JSON.parse(s.content));
            this.customSections.set(res.sections);

            res.items.forEach(item => item.content = JSON.parse(item.content));
            this.customItems.set(res.items);

            this.cdRef.detectChanges();
        });
    }

    /**
     * append a custom element to the panel list its type belongs to
     * @param element
     */
    private addCustomElement(element: CustomElement): void {

        const list = element.type == 'item' ? this.customItems : this.customSections;

        list.update(elements => [...elements, element]);
    }

    /**
     * put the saved state of a custom element in place of the one the panel is showing
     * @param element
     */
    private replaceCustomElement(element: CustomElement): void {

        const list = element.type == 'item' ? this.customItems : this.customSections;

        list.update(elements => elements.map(current => current.id == element.id ? element : current));
    }

    /**
     * drop a custom element from the panel list its type belongs to
     * @param id
     * @param type
     */
    private removeCustomElement(id: string, type: 'section' | 'item'): void {

        const list = type == 'item' ? this.customItems : this.customSections;

        list.update(elements => elements.filter(element => element.id != id));
    }

    /**
     * load user predefined elements
     * @param content
     * @param type
     */
    public saveCustomElement(content: SectionI | ContentElementI, type: 'section' | 'item') {

        this.isMouseIn = undefined;

        this.modal.input(null, 'LBL_NAME').subscribe(name => {

            if (!name) return;

            const element: CustomElement = {
                id: this.helper.generateGuid(),
                name: name,
                type: type,
                content: content
            };

            const body = {
                ...element,
                content: JSON.stringify(element.content),
                stylesheet: this.stylesheet?.content
            };

            // the element joins the panel right away, marked as saving, so the wait is visible where it happens
            this.addCustomElement({...element, isSaving: true});

            this.backend.postRequest('common/PageBuilder/customElements', null, body).subscribe({
                next: res => {

                    this.replaceCustomElement({...element, image: res.image, isSaving: false});

                    this.toast.sendToast('LBL_DATA_SAVED', 'success');
                },
                error: () => {

                    this.removeCustomElement(element.id, type);

                    this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
                }
            });
        })
    }

    /**
     * delete custom element
     * @param id
     * @param type
     */
    public deleteCustomElement(id: string, type: 'section' | 'item') {

        switch (type) {
            case 'item':
                this.customItems.update(items => items.filter(item => item.id != id));
                break;
            case 'section':
                this.customSections.update(sections => sections.filter(section => section.id != id));
                break;
        }

        this.cdRef.detectChanges();

        this.backend.deleteRequest('common/PageBuilder/customElements/' + id).subscribe({
            next: () => this.toast.sendToast('LBL_DATA_SAVED', 'success'),
            error: () => this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error')
        });
    }

    /**
     * set the current editing element
     */
    public openEditModal(element: ContentElementI | SectionI, grow: boolean = true, injector: Injector) {

        this.isMouseIn = undefined;
        this.cdRef.detectChanges();
        const subject = new Subject();

        this.modal.openModal('SpicePageBuilderEditor', true, injector).subscribe(modalRef => {
            modalRef.instance.element = JSON.parse(JSON.stringify(element));
            modalRef.instance.grow = grow;
            modalRef.instance.response.subscribe(res => {
                subject.next(res);
                if (!!res) {
                    subject.complete();
                }
            });
        });

        return subject.asObservable();
    }

    /**
     * compiles the current page into the email html, resolving with undefined and reporting it to the user when mjml fails
     */
    private async generateHtml(): Promise<string> {

        const res = await this.htmlService.generateHtml(this.page);

        if (!res.html) {
            this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
            console.error('mjml', res.errors);
            return undefined;
        }

        return res.html;
    }

    /**
     * handle media article data attributes for compiler
     * @param element
     * @param attribute
     */
    public handleMediaArticleAttribute(element: ContentElementI | SectionI | ColumnI, attribute: "media-article-part" | "media-article") {

        if (!!element.attributes[attribute]) {
            this.appendElementCustomAttribute(element, attribute, element.attributes[attribute]);
        } else {
            this.removeElementCustomAttribute(element, attribute);
        }
    }

    /**
     * append custom attribute to element
     * @param element
     * @param attribute
     * @param value
     */
    public appendElementCustomAttribute(element: TagElementI | ContentElementI, attribute: string, value: string | boolean) {

        let elementCustomAttributes = this.getElementCustomAttributes(element);

        if (!element.id || !elementCustomAttributes) {
            elementCustomAttributes = this.setElementIdAttribute(element);
        }

        elementCustomAttributes.children.push(
            {
                tagName: 'html-attribute',
                attributes: {name: `data-${attribute}`},
                content: value
            });
    }

    /**
     * get element custom attributes
     * @param element
     * @private
     */
    private getElementCustomAttributes(element: TagElementI | ContentElementI) {
        const head = this._page.children.find(c => c.tagName == 'head');
        if (!head) return undefined;
        const customAttributes = head.children.find(c => c.tagName == 'html-attributes');
        return customAttributes.children.find(c => c.attributes.path == `.element-id-${element.id}`);
    }

    /**
     * remove element custom attribute
     * @param element
     * @param attribute
     */
    public removeElementCustomAttribute(element: TagElementI | ContentElementI, attribute: string) {

        const elementCustomAttributes = this.getElementCustomAttributes(element);

        if (!elementCustomAttributes) return;

        elementCustomAttributes.children = elementCustomAttributes.children
            .filter(c => c.attributes.name !== `data-${attribute}`);

        if (elementCustomAttributes.children.length == 0) {
            const head = this._page.children.find(c => c.tagName == 'head');
            const customAttributes = head.children.find(c => c.tagName == 'html-attributes');
            customAttributes.children = customAttributes.children.filter(c => c != elementCustomAttributes);
        }
    }

    /**
     * set element id attribute
     * @param element
     * @private
     */
    public setElementIdAttribute(element: TagElementI | ContentElementI) {

        element.id = this.helper.generateGuid();

        if (!element.attributes['css-class']) {
            element.attributes['css-class'] = `element-id-${element.id}`;
        } else {
            element.attributes['css-class'] += ` element-id-${element.id}`;
        }

        const head = this._page.children.find(c => c.tagName == 'head');
        const attributes = head.children.find(c => c.tagName == 'html-attributes');

        const elementCustomAttributes = {
            tagName: 'selector',
            attributes: {path: `.element-id-${element.id}`},
            children: []
        };

        attributes.children.push(elementCustomAttributes);

        return elementCustomAttributes;
    }
}
