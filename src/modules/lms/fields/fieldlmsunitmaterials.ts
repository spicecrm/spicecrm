/**
 * @module ModuleLMS
 */
import {Component, ComponentRef, computed, DestroyRef, inject, Signal} from '@angular/core';
import {takeUntilDestroyed, toSignal} from '@angular/core/rxjs-interop';
import {Observable} from 'rxjs';
import {map, switchMap} from 'rxjs/operators';
import {fieldGeneric} from '../../../objectfields/components/fieldgeneric';
import {modal} from '../../../services/modal.service';
import {ObjectModalModuleLookup} from '../../../objectcomponents/components/objectmodalmodulelookup';
import {LMSLookupRecordI, LMSRecordT, LMSUnitMaterialI} from '../interfaces/lms.interfaces';

/**
 * the materials of a unit, e.g. the presentation of a classroom unit: documents from Document Management an AI assessment can read; the value is the list of materials as JSON
 */
@Component({
    selector: 'field-lms-unit-materials',
    templateUrl: '../templates/fieldlmsunitmaterials.html',
    standalone: false
})
export class fieldLMSUnitMaterials extends fieldGeneric {

    /**
     * the modal service
     */
    private modal = inject(modal);

    /**
     * ends the lookup subscription with the field
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the data of the unit as a copy per change, so the field follows its changes although the model emits the same object
     */
    private unitData: Signal<LMSRecordT> = toSignal(this.model.data$.pipe(map(data => ({...data}))));

    /**
     * the mode of the view, so the field switches between display and edit
     */
    private viewMode: Signal<'view' | 'edit'> = toSignal(this.view.mode$);

    /**
     * the materials of the unit
     */
    public materials: Signal<LMSUnitMaterialI[]> = computed(() => this.parseMaterials(this.unitData()?.[this.fieldname] as string));

    /**
     * true when the field is edited
     */
    public isEditing: Signal<boolean> = computed(() => this.viewMode() === 'edit' && !!this.unitData() && this.isEditable());

    /**
     * opens the lookup of Document Management and adds the selected documents that are not yet materials
     */
    public addMaterials(): void {
        (this.modal.openModal('ObjectModalModuleLookup') as Observable<ComponentRef<ObjectModalModuleLookup>>).pipe(
            switchMap(lookup => {
                lookup.instance.module = 'Documents';
                lookup.instance.multiselect = true;
                return lookup.instance.selectedItems as Observable<LMSLookupRecordI[]>;
            }),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(documents => {
            const materials = this.materials();
            const added = documents.filter(document => !materials.some(material => material.document_id === document.id))
                .map(document => ({document_id: document.id, document_name: document.name ?? document.summary_text ?? ''}));
            this.setMaterials([...materials, ...added]);
        });
    }

    /**
     * removes a material from the unit
     * @param documentId
     */
    public removeMaterial(documentId: string): void {
        this.setMaterials(this.materials().filter(material => material.document_id !== documentId));
    }

    /**
     * writes the materials to the field
     * @param materials
     */
    private setMaterials(materials: LMSUnitMaterialI[]): void {
        this.value = JSON.stringify(materials);
    }

    /**
     * the materials of the JSON value, an empty list for an empty or broken value
     * @param value
     */
    private parseMaterials(value: string): LMSUnitMaterialI[] {
        try {
            const materials: unknown = value ? JSON.parse(value) : [];
            return Array.isArray(materials) ? materials.filter((material): material is LMSUnitMaterialI => typeof material?.document_id === 'string') : [];
        } catch {
            return [];
        }
    }
}
