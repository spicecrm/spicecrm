/**
 * @module WorkbenchModule
 */
import {
    ChangeDetectionStrategy,
    Component,
    ComponentRef, inject, output,
} from '@angular/core';
import {FieldsetI} from "../interfaces/systemui.interfaces";
import {FieldsetManagerService} from "../services/fieldsetmanager.service";

/**
 * modal dialog for creating a brand-new fieldset
 */
@Component({
    selector: 'fieldsetmanager-create-fieldset-modal',
    templateUrl: '../templates/fieldsetmanagercreatefieldsetmodal.html',
    standalone: false,
    changeDetection: ChangeDetectionStrategy.OnPush
})
export class FieldsetManagerCreateFieldsetModal {
    /**
     * emits the confirmed fieldset once the user saves
     */
    public response = output<FieldsetI>();

    /**
     * fieldset data
     */
    public fieldset: FieldsetI;
    /**
     * reference to this dialog's own component, used to destroy it
     */
    public self: ComponentRef<FieldsetManagerCreateFieldsetModal>;

    public fieldsetManager = inject(FieldsetManagerService);

    /**
     * close the dialog
     */
    public closeDialog() {
        this.self.destroy();
    }

    /**
     * confirm the changes
     */
    public add() {
        this.response.emit(this.fieldset);
        this.closeDialog();
    }
}
