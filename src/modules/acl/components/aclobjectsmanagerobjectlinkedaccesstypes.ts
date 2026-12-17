/**
 * @module ModuleACL
 */
import {Component, computed, inject, input, Signal} from '@angular/core';
import {toObservable, toSignal} from '@angular/core/rxjs-interop';
import {distinctUntilChanged, map, switchMap} from 'rxjs/operators';
import {of} from 'rxjs';
import {backend} from '../../../services/backend.service';
import {model} from '../../../services/model.service';
import {view} from '../../../services/view.service';
import {ACLLinkedAccessType, ACLModuleReference, ACLObjectLinkedAccessType} from '../interfaces/aclinterfaces';

/**
 * lists the linked access types of the acl type of an acl object to select the ones that grant access, next to owner, creator, reportees and orgunit
 */
@Component({
    selector: 'aclobjects-manager-object-linked-access-types',
    templateUrl: '../templates/aclobjectsmanagerobjectlinkedaccesstypes.html',
    standalone: false
})
export class ACLObjectsManagerObjectLinkedAccessTypes {

    /**
     * the acl reference whose referenced record the user access links are evaluated on, unset for the record itself
     */
    public reference = input<ACLModuleReference>();

    /**
     * the acl object being edited
     */
    private model = inject(model);

    /**
     * the view of the acl object, tells whether it is in edit mode
     */
    private view = inject(view);

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the acl type and the selection of the acl object as they change, copied since the model emits the same data object on every change
     */
    private modelData = toSignal<{sysmoduleId: string, selection: unknown}>(this.model.data$.pipe(
        map((data: Record<string, unknown>) => ({sysmoduleId: data?.sysmodule_id as string, selection: data?.objectlinkedaccesstypes}))
    ));

    /**
     * the acl type the user access links are offered from: the referenced acl type for a reference, the acl type of the acl object otherwise
     */
    private sysmoduleId = computed<string>(() => this.reference() ? this.reference().sysmodule_reference_id : this.modelData()?.sysmoduleId);

    /**
     * the id of the reference the selection is made for, empty for the record itself
     */
    private referenceId = computed<string>(() => this.reference()?.id ?? '');

    /**
     * the linked access types configured for the acl type of the acl object
     */
    public linkedAccessTypes: Signal<ACLLinkedAccessType[]> = toSignal(toObservable(this.sysmoduleId).pipe(
        distinctUntilChanged(),
        switchMap(sysmoduleId => sysmoduleId ? this.backend.getRequest(`module/SpiceACLObjects/modules/${sysmoduleId}/linkedaccesstypes`) : of([])),
        map((linkedAccessTypes: ACLLinkedAccessType[]) => [...(linkedAccessTypes ?? [])].sort((a, b) => a.linkedaccesstype.localeCompare(b.linkedaccesstype)))
    ), {initialValue: [] as ACLLinkedAccessType[]});

    /**
     * the ids of the linked access types selected in the acl object for the record itself or for the reference
     */
    public selectedIds = computed<string[]>(() => this.getSelection().filter(selection => this.isOwnSelection(selection)).map(selection => selection.spiceaclmodulelink_id));

    /**
     * true while the acl object is in edit mode
     */
    public isEditMode: Signal<boolean> = toSignal(this.view.mode$.pipe(map(mode => mode == 'edit')), {initialValue: false});

    /**
     * selects or deselects a linked access type in the acl object
     * @param linkId
     * @param isSelected
     */
    public setSelected(linkId: string, isSelected: boolean): void {
        const selection = this.getSelection().filter(item => !this.isOwnSelection(item) || item.spiceaclmodulelink_id != linkId);
        if (isSelected) {
            selection.push({spiceaclobject_id: this.model.id, spiceaclmodulelink_id: linkId, spiceaclmodulereference_id: this.referenceId() || undefined});
        }

        this.model.setField('objectlinkedaccesstypes', selection);
    }

    /**
     * true if a selected user access link belongs to the record or reference this panel shows
     * @param selection
     */
    private isOwnSelection(selection: ACLObjectLinkedAccessType): boolean {
        return (selection.spiceaclmodulereference_id || '') == this.referenceId();
    }

    /**
     * returns the selection stored in the acl object, an empty one for a new object
     */
    private getSelection(): ACLObjectLinkedAccessType[] {
        const selection = this.modelData()?.selection;

        return Array.isArray(selection) ? [...selection] as ACLObjectLinkedAccessType[] : [];
    }
}
