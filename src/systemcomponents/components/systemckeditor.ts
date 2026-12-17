/**
 * @module SystemComponents
 */
import {DestroyRef} from '@angular/core';
import {
    Alignment,
    AutoImage,
    AutoLink,
    Autoformat,
    Autosave,
    BalloonToolbar,
    BlockQuote,
    BlockToolbar,
    Bold,
    ClassicEditor,
    Code,
    CodeBlock,
    Editor,
    EditorConfig,
    Essentials,
    FindAndReplace,
    FontBackgroundColor,
    FontColor,
    FontFamily,
    GeneralHtmlSupport,
    Heading,
    Highlight,
    HorizontalLine,
    HtmlComment,
    HtmlEmbed,
    Image,
    ImageCaption,
    ImageInsert,
    ImageResize,
    ImageStyle,
    ImageToolbar,
    ImageUpload,
    Indent,
    Italic,
    Link,
    LinkImage,
    List,
    ModelElement,
    ListProperties,
    Markdown,
    MediaEmbed,
    Mention,
    PageBreak,
    Paragraph,
    PasteFromOffice,
    PastePlainText,
    PluginConstructor,
    RemoveFormat,
    SimpleUploadAdapter,
    SourceEditing,
    SpecialCharacters,
    SpecialCharactersEssentials,
    StandardEditingMode,
    Strikethrough,
    Style,
    Subscript,
    Superscript,
    Table,
    TableCaption,
    TableCellProperties,
    TableColumnResize,
    TableProperties,
    TableToolbar,
    TextTransformation,
    Title,
    Underline,
    ViewElement,
    WordCount
} from 'ckeditor5';

/**
 * the ckeditor 5 classic editor with the open source plugins the rich text and markdown editors build on, used under the GPL license
 */
export class SystemCKEditor extends ClassicEditor {

    /**
     * the plugins every editor instance loads, an editor drops the ones it does not need with removePlugins
     */
    public static override builtinPlugins: PluginConstructor[] = [
        Alignment, AutoImage, AutoLink, Autoformat, Autosave, BalloonToolbar, BlockQuote, BlockToolbar, Bold, Code, CodeBlock, Essentials,
        FindAndReplace, FontBackgroundColor, FontColor, FontFamily, GeneralHtmlSupport, Heading, Highlight, HorizontalLine, HtmlComment, HtmlEmbed,
        Image, ImageCaption, ImageInsert, ImageResize, ImageStyle, ImageToolbar, ImageUpload, Indent, Italic, Link, LinkImage, List, ListProperties,
        Markdown, MediaEmbed, Mention, PageBreak, Paragraph, PasteFromOffice, PastePlainText, RemoveFormat, SimpleUploadAdapter, SourceEditing,
        SpecialCharacters, SpecialCharactersEssentials, StandardEditingMode, Strikethrough, Style, Subscript, Superscript, Table, TableCaption,
        TableCellProperties, TableColumnResize, TableProperties, TableToolbar, TextTransformation, Title, Underline, WordCount
    ];

    /**
     * the configuration every editor instance starts from
     */
    public static override defaultConfig: EditorConfig = {
        licenseKey: 'GPL',
        language: 'en',
        table: {contentToolbar: ['tableColumn', 'tableRow', 'mergeTableCells', 'tableCellProperties', 'tableProperties']}
    };

    /**
     * resolves once the element is attached to the document, the editor can only be created then, and never resolves when the component is destroyed before
     * @param element
     * @param destroyRef
     */
    public static whenAttached(element: HTMLElement, destroyRef: DestroyRef): Promise<void> {
        if (element.isConnected) return Promise.resolve();

        return new Promise<void>(resolve => {
            const observer = new MutationObserver(() => {
                if (!element.isConnected) return;
                observer.disconnect();
                resolve();
            });
            observer.observe(document, {childList: true, subtree: true});
            destroyRef.onDestroy(() => observer.disconnect());
        });
    }
}

/**
 * keeps the record a mention points to on the mention link: the bean id and module as data attributes and the record url as href
 * @param editor
 */
export function SystemCKEditorMentionCustomization(editor: Editor): void {
    editor.conversion.for('upcast').elementToAttribute({
        view: {
            name: 'a',
            classes: 'mention',
            attributes: {
                href: true,
                'data-bean-id': true,
                'data-module': true
            }
        },
        model: {
            key: 'mention',
            value: (viewItem: ViewElement) => (editor.plugins.get('Mention') as Mention).toMentionAttribute(viewItem as unknown as ModelElement, {
                link: viewItem.getAttribute('href'),
                beanId: viewItem.getAttribute('data-bean-id'),
                module: viewItem.getAttribute('data-module')
            })
        },
        converterPriority: 'high'
    });

    editor.conversion.for('downcast').attributeToElement({
        model: 'mention',
        view: (modelAttributeValue: {id: string, uid: string, beanId: string, module: string, link: string} | undefined, {writer}) => {
            if (!modelAttributeValue) return;

            return writer.createAttributeElement('a', {
                class: 'mention',
                'data-mention': modelAttributeValue.id,
                'data-bean-id': modelAttributeValue.beanId,
                'data-module': modelAttributeValue.module,
                'href': modelAttributeValue.link
            }, {
                // wrapped by other attribute elements, and mentions are never merged together
                priority: 20,
                id: modelAttributeValue.uid
            });
        },
        converterPriority: 'high'
    });
}
