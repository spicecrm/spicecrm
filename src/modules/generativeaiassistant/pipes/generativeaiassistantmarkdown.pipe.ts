/**
 * @module ModuleGenerativeAIAssistant
 */
import {inject, Pipe, PipeTransform} from '@angular/core';
import {GenerativeAIAssistantService} from '../services/generativeaiassistant.service';

/**
 * renders a text block of an answer of the AI agents (headings, bold, italic, inline code, record, documentation and web links, bullet and numbered lists, tables, paragraphs) as HTML; the text is escaped first, so it can not inject markup; code, diagrams and screenshots are blocks of their own
 */
@Pipe({
    name: 'generativeAIAssistantMarkdown',
    standalone: false
})
export class GenerativeAIAssistantMarkdownPipe implements PipeTransform {

    /**
     * characters escaped before the markdown is applied
     */
    private static readonly HTML_ESCAPES: Record<string, string> = {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'};

    /**
     * the assistant service, parses and checks the record links
     */
    private assistantService = inject(GenerativeAIAssistantService);

    /**
     * converts markdown text to HTML
     * @param text
     * @param linkHosts the hosts web links may point to, other web links show their text only
     */
    public transform(text: string | null | undefined, linkHosts: string[] = []): string {
        if (!text) return '';

        const blocks: string[] = [];
        let listItems: string[] = [];
        let listTag = '';
        // the number of the first item of an ordered list, a list split by a screenshot goes on with the number of its next item
        let listStart = 1;

        let tableLines: string[] = [];

        const closeList = () => {
            const start = listTag === 'ol' && listStart > 1 ? ` start="${listStart}"` : '';
            if (listItems.length) blocks.push(`<${listTag}${start} class="slds-list_${listTag === 'ol' ? 'ordered' : 'dotted'} slds-m-vertical_xx-small">${listItems.join('')}</${listTag}>`);
            listItems = [];
        };

        const closeTable = () => {
            if (tableLines.length) blocks.push(this.table(tableLines, linkHosts));
            tableLines = [];
        };

        for (const line of this.escape(text).split('\n')) {
            if (/^\s*\|/.test(line)) {
                closeList();
                tableLines.push(line);
                continue;
            }

            closeTable();

            const bullet = line.match(/^\s*[-*]\s+(.*)$/);
            const numbered = line.match(/^\s*(\d+)[.)]\s+(.*)$/);
            const heading = line.match(/^\s*#{1,6}\s+(.*)$/);

            if (bullet || numbered) {
                const tag = bullet ? 'ul' : 'ol';
                if (listTag !== tag || !listItems.length) {
                    closeList();
                    listStart = numbered ? Number(numbered[1]) : 1;
                }
                listTag = tag;
                listItems.push(`<li>${this.inline(bullet ? bullet[1] : numbered[2], linkHosts)}</li>`);
                continue;
            }

            closeList();

            if (heading) {
                blocks.push(`<p class="slds-text-title_bold slds-m-top_x-small">${this.inline(heading[1], linkHosts)}</p>`);
            } else if (line.trim()) {
                blocks.push(`<p>${this.inline(line, linkHosts)}</p>`);
            }
        }

        closeList();
        closeTable();

        return blocks.join('');
    }

    /**
     * the HTML of the lines of a markdown table: a header row, a separator row that may align the columns with colons and the data rows; lines without a separator row stay paragraphs
     * @param lines escaped lines that start with a pipe
     * @param linkHosts the hosts web links may point to
     */
    private table(lines: string[], linkHosts: string[]): string {
        const separator = this.cells(lines[1] ?? '');
        if (lines.length < 2 || !separator.every(cell => /^:?-+:?$/.test(cell))) {
            return lines.map(line => `<p>${this.inline(line, linkHosts)}</p>`).join('');
        }

        const alignments = separator.map(cell => cell.endsWith(':') ? (cell.startsWith(':') ? ' slds-text-align_center' : ' slds-text-align_right') : '');
        const row = (line: string, tag: 'th' | 'td'): string =>
            `<tr>${this.cells(line).map((cell, index) => `<${tag} class="slds-cell-wrap${alignments[index] ?? ''}">${this.inline(cell, linkHosts)}</${tag}>`).join('')}</tr>`;

        return `<div class="slds-scrollable_x slds-m-vertical_x-small"><table class="slds-table slds-table_bordered slds-table_cell-buffer">`
            + `<thead>${row(lines[0], 'th')}</thead><tbody>${lines.slice(2).map(line => row(line, 'td')).join('')}</tbody></table></div>`;
    }

    /**
     * the trimmed cells of a table line, the pipes at its start and end are no cells
     * @param line
     */
    private cells(line: string): string[] {
        return line.trim().replace(/^\|/, '').replace(/\|$/, '').split('|').map(cell => cell.trim());
    }

    /**
     * applies the inline formats: inline code, bold and italic, then record, documentation and web links; a record link the user may not open and a web link to a host that is not allowed show their label only, a web address with markup in it is no link
     * @param text escaped text of one line
     * @param linkHosts the hosts web links may point to
     */
    private inline(text: string, linkHosts: string[]): string {
        return text
            .replace(/`([^`]+)`/g, '<code class="slds-text-font_monospace">$1</code>')
            .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
            .replace(/(^|[^*])\*([^*\s][^*]*)\*/g, '$1<em>$2</em>')
            .replace(GenerativeAIAssistantService.RECORD_LINK_PATTERN, (link, label, module, id) =>
                this.assistantService.isLinkableModule(module) ? `<a href="#/module/${module}/${id}">${label}</a>` : label)
            .replace(/\[([^\]]+)\]\(docs:([A-Za-z0-9-]+)\)/g, '<a href="#/docs/$2">$1</a>')
            .replace(/\[([^\]]+)\]\((https?:\/\/[^\s)<>"'`]+)\)/g, (link, label, url) =>
                this.assistantService.isLinkableUrl(url, linkHosts) ? `<a href="${url}" target="_blank" rel="noopener noreferrer">${label}</a>` : label);
    }

    /**
     * escapes the HTML special characters
     * @param text
     */
    private escape(text: string): string {
        return text.replace(/[&<>"']/g, character => GenerativeAIAssistantMarkdownPipe.HTML_ESCAPES[character]);
    }
}
