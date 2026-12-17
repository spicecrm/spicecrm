/**
 * @module WorkbenchModule
 */
import {Component, ComponentRef, input} from '@angular/core';

/**
 * shows the ERM viewer in a modal, focused on a dictionary definition of the dictionary manager
 */
@Component({
    selector: 'dictionary-manager-erm-modal',
    templateUrl: '../templates/dictionarymanagerermmodal.html',
    standalone: false
})
export class DictionaryManagerErmModal {
    /**
     * the dictionary definition opened in the focus view
     */
    public definitionId = input<string>();
    /**
     * modal wrapper, set by the modal service when the component is created
     */
    public self: ComponentRef<this>;

    /**
     * closes the modal
     */
    public close(): void {
        this.self.destroy();
    }
}
