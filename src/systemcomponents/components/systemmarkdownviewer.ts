/**
 * @module SystemComponents
 */
import {Component, computed, ElementRef, input, Signal, signal, viewChildren} from '@angular/core';
import {Marked, Renderer, RendererObject, Token, Tokens} from 'marked';
import {MarkdownChapterI, MarkdownSectionI, SystemTreeConfigI, SystemTreeItemI} from '../interfaces/systemcomponents.interfaces';

/**
 * the deepest heading level listed in the chapter navigation
 */
const MAX_NAVIGATION_DEPTH = 3;

/**
 * the slds classes of a rendered heading by its level
 */
const HEADING_CLASSES: Record<number, string> = {
    1: 'slds-text-heading_large slds-border_bottom slds-p-bottom_x-small slds-m-top_large slds-m-bottom_small',
    2: 'slds-text-heading_medium slds-border_bottom slds-p-bottom_xx-small slds-m-top_large slds-m-bottom_small',
    3: 'slds-text-heading_small slds-m-top_medium slds-m-bottom_x-small',
    4: 'slds-text-title_bold slds-m-top_medium slds-m-bottom_x-small',
    5: 'slds-text-title_bold slds-m-top_small slds-m-bottom_xx-small',
    6: 'slds-text-title_bold slds-m-top_small slds-m-bottom_xx-small',
};

/**
 * markdown renderer overrides that add slds classes to headings, tables, code blocks and quotes of the default output
 */
const SLDS_MARKDOWN_RENDERER: RendererObject = {

    /**
     * renders a heading with the slds text heading class of its level
     * @param token
     */
    heading(this: Renderer, token: Tokens.Heading): string {
        return Renderer.prototype.heading.call(this, token).replace(`<h${token.depth}>`, `<h${token.depth} class="${HEADING_CLASSES[token.depth]}">`);
    },

    /**
     * renders a table as a bordered slds table whose cells wrap their text, scrolling horizontally only if a single word is still too wide
     * @param token
     */
    table(this: Renderer, token: Tokens.Table): string {
        const table: string = Renderer.prototype.table.call(this, token)
            .replace('<table>', '<table class="slds-table slds-table_bordered slds-table_cell-buffer">')
            .replace(/<(th|td)([ >])/g, '<$1 class="slds-cell-wrap"$2');
        return `<div class="slds-scrollable_x slds-m-bottom_medium">${table}</div>\n`;
    },

    /**
     * renders a code block as a shaded monospace box that scrolls horizontally when a line is wider than the text
     * @param token
     */
    code(this: Renderer, token: Tokens.Code): string {
        return Renderer.prototype.code.call(this, token).replace('<pre>', '<pre class="slds-box slds-box_x-small slds-theme_shade slds-text-font_monospace slds-scrollable_x slds-m-bottom_medium">');
    },

    /**
     * renders a quote as a shaded box
     * @param token
     */
    blockquote(this: Renderer, token: Tokens.Blockquote): string {
        return Renderer.prototype.blockquote.call(this, token).replace('<blockquote>', '<blockquote class="slds-box slds-box_x-small slds-theme_shade slds-m-bottom_medium">');
    },
};

/**
 * renders a markdown text as formatted html with a chapter navigation on the right
 */
@Component({
    selector: 'system-markdown-viewer',
    templateUrl: '../templates/systemmarkdownviewer.html',
    standalone: false
})
export class SystemMarkdownViewer {

    /**
     * the content of the markdown file as the binary string atob() returns, decoded as utf-8
     */
    public data = input<string>('');

    /**
     * the markdown as plain text, shown instead of data when set
     */
    public text = input<string>();

    /**
     * the css height of the viewer, the text and the chapter navigation scroll independently within it
     */
    public height = input<string>('70vh');

    /**
     * shows the chapter navigation next to the text when the markdown has headings
     */
    public showChapters = input<boolean>(true);

    /**
     * the markdown text, the plain text or else decoded from the file content
     */
    public markdown: Signal<string> = computed(() => this.text() ?? this.decodeUtf8(this.data() ?? ''));

    /**
     * the document split into sections at its headings, each rendered as html that the innerHTML binding sanitizes
     */
    public sections: Signal<MarkdownSectionI[]> = computed(() => this.splitIntoSections(this.markdown()));

    /**
     * the chapters listed in the navigation
     */
    public chapters: Signal<MarkdownChapterI[]> = computed(() => this.sections().map(section => section.chapter).filter(chapter => chapter?.depth <= MAX_NAVIGATION_DEPTH));

    /**
     * true when the chapter navigation is shown
     */
    public hasChapterNavigation: Signal<boolean> = computed(() => this.showChapters() && this.chapters().length > 0);

    /**
     * the chapters as items of the navigation tree, each nested under the closest preceding chapter of a higher level
     */
    public chapterTree: Signal<SystemTreeItemI[]> = computed(() => this.buildChapterTree(this.chapters()));

    /**
     * the navigation tree shows all chapters expanded
     */
    public readonly chapterTreeConfig: SystemTreeConfigI = {expandall: true};

    /**
     * the tree item id of the chapter last navigated to
     */
    public activeChapterId = signal<string>('');

    /**
     * the rendered section elements, in document order
     */
    private sectionElements = viewChildren<ElementRef<HTMLElement>>('sectionElement');

    /**
     * the markdown parser with the slds renderer
     */
    private markdownParser = new Marked({renderer: SLDS_MARKDOWN_RENDERER});

    /**
     * scrolls the chapter of the given tree item id to the top and marks it active
     * @param chapterId
     */
    public scrollToChapter(chapterId: string): void {
        this.activeChapterId.set(chapterId);
        this.sectionElements()[Number(chapterId)]?.nativeElement.scrollIntoView({behavior: 'smooth', block: 'start'});
    }

    /**
     * keeps an in-document link from changing the app route and scrolls to the heading it points to instead
     * @param event
     */
    public handleContentClick(event: MouseEvent): void {
        const href: string = (event.target as HTMLElement).closest('a')?.getAttribute('href');
        if (!href?.startsWith('#')) return;

        event.preventDefault();
        const anchor: string = decodeURIComponent(href.substring(1)).toLowerCase();
        const chapter: MarkdownChapterI = this.sections().find(section => section.chapter?.anchor == anchor)?.chapter;
        if (chapter) this.scrollToChapter(String(chapter.sectionIndex));
    }

    /**
     * builds the navigation tree items of the chapters, identified by their section index
     * @param chapters
     */
    private buildChapterTree(chapters: MarkdownChapterI[]): SystemTreeItemI[] {
        const ancestors: MarkdownChapterI[] = [];

        return chapters.map(chapter => {
            while (ancestors.length > 0 && ancestors.at(-1).depth >= chapter.depth) ancestors.pop();
            const parent: MarkdownChapterI = ancestors.at(-1);
            ancestors.push(chapter);
            // the tree only orders by a truthy sequence, so the first section must not be 0
            return {id: String(chapter.sectionIndex), name: chapter.title, parent_id: parent ? String(parent.sectionIndex) : '', parent_sequence: String(chapter.sectionIndex + 1)};
        });
    }

    /**
     * decodes the binary string atob() returns as utf-8 text
     * @param binary
     */
    private decodeUtf8(binary: string): string {
        return new TextDecoder().decode(Uint8Array.from(binary, character => character.charCodeAt(0)));
    }

    /**
     * splits the markdown at its headings and renders every part
     * @param markdown
     */
    private splitIntoSections(markdown: string): MarkdownSectionI[] {
        const tokenGroups: {chapter?: MarkdownChapterI, tokens: Token[]}[] = [{tokens: []}];
        const anchorCounts = new Map<string, number>();

        for (const token of this.markdownParser.lexer(markdown)) {
            if (token.type == 'heading') tokenGroups.push({chapter: this.toChapter(token as Tokens.Heading, anchorCounts), tokens: []});
            tokenGroups.at(-1).tokens.push(token);
        }

        return tokenGroups.filter(group => group.tokens.length > 0).map((group, index) => {
            if (group.chapter) group.chapter.sectionIndex = index;
            return {chapter: group.chapter, html: this.markdownParser.parser(group.tokens)};
        });
    }

    /**
     * builds the chapter of a heading, with links and emphasis reduced to plain text
     * @param heading
     * @param anchorCounts how often each anchor was generated so far, to number duplicates
     */
    private toChapter(heading: Tokens.Heading, anchorCounts: Map<string, number>): MarkdownChapterI {
        const title: string = this.toPlainText(heading.tokens).trim();
        return {title, depth: heading.depth, anchor: this.toAnchor(title, anchorCounts), sectionIndex: undefined};
    }

    /**
     * joins the text of inline tokens without their formatting, keeping the literal text of code spans
     * @param tokens
     */
    private toPlainText(tokens: Token[]): string {
        return tokens.map(token => 'tokens' in token && token.tokens ? this.toPlainText(token.tokens) : ('text' in token ? token.text : '')).join('');
    }

    /**
     * generates the github style anchor of a heading title, numbering repeated titles
     * @param title
     * @param anchorCounts how often each anchor was generated so far, updated by this call
     */
    private toAnchor(title: string, anchorCounts: Map<string, number>): string {
        const anchor: string = title.toLowerCase().replace(/[^\p{L}\p{N}\s_-]/gu, '').replace(/\s/g, '-');
        const count: number = anchorCounts.get(anchor) ?? 0;
        anchorCounts.set(anchor, count + 1);
        return count > 0 ? `${anchor}-${count}` : anchor;
    }
}
