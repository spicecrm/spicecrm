/**
 * @module ModuleACL
 */
import {Component, computed, inject, input, Signal} from '@angular/core';
import {toSignal} from '@angular/core/rxjs-interop';
import {map} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {view} from '../../../services/view.service';
import {language} from '../../../services/language.service';
import {ACLModuleReference, ACLObjectReferenceI, ACLSelectOptionI} from '../interfaces/aclinterfaces';

/**
 * the conditions an acl object sets on the record an acl reference points at: ownership, user access links and field values
 */
@Component({
    selector: 'aclobjects-manager-object-reference',
    templateUrl: '../templates/aclobjectsmanagerobjectreference.html',
    standalone: false
})
export class ACLObjectsManagerObjectReference {

    /**
     * the acl reference the conditions are evaluated on
     */
    public reference = input.required<ACLModuleReference>();

    /**
     * the acl object being edited
     */
    private model = inject(model);

    /**
     * the view of the acl object, tells whether it is in edit mode
     */
    private view = inject(view);

    /**
     * the language service, resolves the labels of the ownership flags
     */
    private language = inject(language);

    /**
     * the ownership flags of the acl object, labelled as on the record itself
     */
    public flags: ACLSelectOptionI[] = ['spiceaclowner', 'spiceaclreportees', 'spiceaclcreator', 'spiceaclorgunit'].map(flag => ({
        value: flag,
        display: this.language.getFieldDisplayName('SpiceACLObjects', flag)
    }));

    /**
     * the ownership flags per reference as stored in the acl object, copied since the model emits the same data object on every change
     */
    private objectReferences: Signal<ACLObjectReferenceI[]> = toSignal(this.model.data$.pipe(
        map((data: Record<string, unknown>) => Array.isArray(data?.objectreferences) ? [...data.objectreferences] as ACLObjectReferenceI[] : [])
    ), {initialValue: [] as ACLObjectReferenceI[]});

    /**
     * the ownership flags of this reference, an empty set if none is set yet
     */
    public referenceFlags = computed<ACLObjectReferenceI | undefined>(() => this.objectReferences().find(objectReference => objectReference.spiceaclmodulereference_id == this.reference().id));

    /**
     * true while the acl object is in edit mode
     */
    public isEditMode: Signal<boolean> = toSignal(this.view.mode$.pipe(map(mode => mode == 'edit')), {initialValue: false});

    /**
     * true if a flag is set for this reference
     * @param flag
     */
    public isFlagSet(flag: string): boolean {
        const value = this.referenceFlags()?.[flag];
        return value === true || value == 1;
    }

    /**
     * sets or clears a flag for this reference
     * @param flag
     * @param isSet
     */
    public setFlag(flag: string, isSet: boolean): void {
        const objectReferences = this.objectReferences().map(objectReference => ({...objectReference}));
        let objectReference = objectReferences.find(item => item.spiceaclmodulereference_id == this.reference().id);
        if (!objectReference) {
            objectReference = {spiceaclobject_id: this.model.id, spiceaclmodulereference_id: this.reference().id, spiceaclowner: false, spiceaclcreator: false, spiceaclreportees: false, spiceaclorgunit: false};
            objectReferences.push(objectReference);
        }
        objectReference[flag] = isSet;

        this.model.setField('objectreferences', objectReferences);
    }
}
