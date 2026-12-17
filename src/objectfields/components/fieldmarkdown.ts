/**
 * @module ObjectFields
 */
import {ChangeDetectionStrategy, Component} from '@angular/core';
import {fieldGeneric} from './fieldgeneric';

/**
 * markdown field that renders its value as formatted markdown and edits it in the markdown editor
 */
@Component({
    selector: 'field-markdown',
    templateUrl: '../templates/fieldmarkdown.html',
    // fieldGeneric reads model and view state through plain getters, not signals, so OnPush would never see the record load or the view mode change
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldMarkdown extends fieldGeneric {

    /**
     * the css height of the rendered markdown, from the field config height, grows with the text when not set
     */
    get displayHeight(): string {
        return this.fieldconfig.height || 'auto';
    }

    /**
     * the css height of the markdown editor, from the field config innerheight, 300px when not set
     */
    get editorHeight(): string {
        return this.fieldconfig.innerheight || '300px';
    }

    /**
     * true if the chapter navigation is shown next to the rendered markdown, from the field config showChapters
     */
    get showChapters(): boolean {
        return !!this.fieldconfig.showChapters;
    }

    /**
     * true if the field is to be displayed truncated to one line, e.g. in a list view
     */
    get truncated(): boolean {
        return !!this.fieldconfig.truncate;
    }
}
