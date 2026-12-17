/**
 * @module WorkbenchModule
 */
import {ChangeDetectionStrategy, Component, ComponentRef, inject, output, signal} from '@angular/core';

import {modelutilities} from '../../services/modelutilities.service';
import {FieldsetItemI} from "../interfaces/systemui.interfaces";
import {FieldsetManagerService} from "../services/fieldsetmanager.service";

/**
 * modal dialog for adding a new field, new sub-fieldset, or existing fieldset reference to the currently open
 * fieldset. Opened dynamically via modal.openModal() and configured through plain property assignment on the
 * resulting ComponentRef.instance (not through template input bindings), so module/parent/etc. below are plain
 * properties rather than input()s.
 */
@Component({
    selector: 'fieldsetmanager-add-dialog',
    templateUrl: '../templates/fieldsetmanageradddialog.html',
    standalone: false,
    changeDetection: ChangeDetectionStrategy.OnPush
})
export class FieldsetManagerAddDialog {

    /**
     * emits once the new item has been added and the dialog is about to close
     */
    public closedialog = output<boolean>();

    public modelutilities = inject(modelutilities);
    public fieldsetManager = inject(FieldsetManagerService);

    /**
     * the module the new item belongs to
     */
    public module: string = '*';
    /**
     * the id of the fieldset the new item is added under
     */
    public parent: string = '';
    /**
     * which kind of item is being added
     */
    public addType: string = 'fieldsetadd';
    /**
     * the name of the new field or fieldset
     */
    public addName: string = '';
    /**
     * the id of the existing fieldset selected for a 'fieldsetselect' add
     */
    public addFieldset: string = '';
    /**
     * the scope of the new sub-fieldset
     */
    public fieldsettype: 'custom' | 'global' = 'custom';
    /**
     * the version the new item is tagged with
     */
    public version: string;
    /**
     * the package the new item is tagged with
     */
    public package: string;
    /**
     * reference to this dialog's own component, used to destroy it
     */
    public self: ComponentRef<FieldsetManagerAddDialog>;
    /**
     * the tree depth the new item is added at
     */
    public level: number = 0;
    /**
     * the sequence position the new item is added at
     */
    public sequence: number;
    /**
     * if this is set hide the add type selector and apply this
     */
    public hasFixedAddType = signal<boolean>(false);

    /**
     * close the dialog without adding anything
     */
    public closeDialog() {
        this.self.destroy();
    }

    /**
     * close the dialog when the user presses escape
     */
    public onModalEscX() {
        this.closeDialog();
    }

    /**
     * create and track the new field/fieldset item according to the selected addType, then close the dialog
     */
    public add() {

        const item: FieldsetItemI = {
            id: this.modelutilities.generateGuid(),
            fieldset_id: this.parent,
            version: this.version,
            package: this.package,
            fieldconfig: {},
            sequence: 0,
            scope: this.fieldsettype
        };

        if (this.fieldsetManager.currentDisplayItems().length > 0) {
            // length, not length - 1: appending past the current last item, not colliding with it
            item.sequence = this.sequence ?? this.fieldsetManager.currentDisplayItems().length;
        }

        // batched so a 'fieldsetadd' - which also creates a new fieldset record via addNewSubFieldset() below,
        // separately from the fieldset item itself - lands as one undo step, not two
        this.fieldsetManager.batch(() => {
            switch (this.addType) {
                case 'fieldsetadd':
                    item.fieldset = this.modelutilities.generateGuid();
                    this.fieldsetManager.addNewSubFieldset(item.fieldset, this.addName, this.module, this.fieldsettype, this.version, this.package);

                    break;
                case 'fieldsetselect':
                    item.fieldset = this.addFieldset;
                    this.fieldsetManager.addUntrackedSubFieldsetWithItems(item.fieldset);
                    break;
                case 'field':
                    item.field = this.addName;
                    break;
            }

            this.fieldsetManager.addNewFieldsetItem(item);
        });

        this.closedialog.emit(true);
        this.self.destroy();
    }
}
