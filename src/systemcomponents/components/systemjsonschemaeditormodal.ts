/**
 * @module SystemComponents
 */
import {Component, ComponentRef, output, signal, WritableSignal} from '@angular/core';

/**
 * modal to edit an object json schema with the visual json schema editor or as json source, handing the schema back as json string when confirmed
 */
@Component({
    selector: 'system-json-schema-editor-modal',
    templateUrl: '../templates/systemjsonschemaeditormodal.html',
    standalone: false
})
export class SystemJsonSchemaEditorModal {

    /**
     * emits the edited schema as json string when the modal is confirmed
     */
    public response = output<string>();

    /**
     * the reference of the modal, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * the schema being edited as json string
     */
    public schemaDefinition: WritableSignal<string> = signal<string>('');

    /**
     * hands the edited schema back and closes the modal
     */
    public confirm(): void {
        this.response.emit(this.schemaDefinition());
        this.close();
    }

    /**
     * closes the modal without handing the schema back
     */
    public close(): void {
        this.self.destroy();
    }
}
