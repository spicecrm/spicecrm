/**
 * @module SystemComponents
 */
import {Component, ComponentRef, input, output, viewChild} from '@angular/core';
import {SystemMarkdownEditor} from './systemmarkdowneditor';

/**
 * modal editing a markdown text in the markdown editor, emits the edited markdown on save
 */
@Component({
    selector: 'system-markdown-editor-modal',
    templateUrl: '../templates/systemmarkdowneditormodal.html',
    standalone: false
})
export class SystemMarkdownEditorModal {

    /**
     * the markdown loaded into the editor
     */
    public markdown = input<string>('');

    /**
     * the label key of the modal header
     */
    public title = input<string>('LBL_EDIT');

    /**
     * emits the edited markdown when saved
     */
    public response = output<string>();

    /**
     * reference to the modal itself
     */
    public self: ComponentRef<this>;

    /**
     * the markdown editor in the modal
     */
    private markdownEditor = viewChild.required(SystemMarkdownEditor);

    /**
     * emits the edited markdown and closes the modal
     */
    public save(): void {
        this.response.emit(this.markdownEditor().getMarkdown());
        this.close();
    }

    /**
     * closes the modal without saving
     */
    public close(): void {
        this.self.destroy();
    }
}
