/**
 * @module ModuleLMS
 */
import {Component, ComponentRef, computed, DestroyRef, inject, Signal} from '@angular/core';
import {CdkDragDrop, moveItemInArray} from '@angular/cdk/drag-drop';
import {takeUntilDestroyed, toSignal} from '@angular/core/rxjs-interop';
import {forkJoin, Observable, of} from 'rxjs';
import {catchError, map, switchMap} from 'rxjs/operators';
import {fieldGeneric} from '../../../objectfields/components/fieldgeneric';
import {modal} from '../../../services/modal.service';
import {backend} from '../../../services/backend.service';
import {ObjectModalModuleLookup} from '../../../objectcomponents/components/objectmodalmodulelookup';
import {LMSDocumentRecordI, LMSLookupRecordI, LMSRecordT, LMSSelfStudyDocumentI, LMSSelfStudyDocumentRowI} from '../interfaces/lms.interfaces';

/**
 * the documents of a self-study unit from Document Management in their sequence, each confirmed as read by the participant; the value is the list of documents as JSON
 */
@Component({
    selector: 'field-lms-self-study-documents',
    templateUrl: '../templates/fieldlmsselfstudydocuments.html',
    standalone: false
})
export class fieldLMSSelfStudyDocuments extends fieldGeneric {

    /**
     * the modal service
     */
    private modal = inject(modal);

    /**
     * the backend service, loads the file names of added documents
     */
    private backend = inject(backend);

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
     * the documents of the unit in their sequence
     */
    public documents: Signal<LMSSelfStudyDocumentI[]> = computed(() => this.parseDocuments(this.unitData()?.[this.fieldname] as string));

    /**
     * the documents prepared for the table
     */
    public rows: Signal<LMSSelfStudyDocumentRowI[]> = computed(() => this.documents().map(document => ({document, folderPath: (document.folder_path ?? []).join(' › ')})));

    /**
     * true when the field is edited
     */
    public isEditing: Signal<boolean> = computed(() => this.viewMode() === 'edit' && !!this.unitData() && this.isEditable());

    /**
     * true when the participant has to work through the documents in their sequence
     */
    public isSequenceEnforced: Signal<boolean> = computed(() => this.isTrue(this.unitData()?.[this.fieldconfig.enforcesequencefield]));

    /**
     * sets whether the participant has to work through the documents in their sequence
     * @param isEnforced
     */
    public setSequenceEnforced(isEnforced: boolean): void {
        this.model.setField(this.fieldconfig.enforcesequencefield, isEnforced ? 1 : 0);
    }

    /**
     * opens the lookup of Document Management and appends the selected documents that are not yet in the unit
     */
    public linkDocuments(): void {
        (this.modal.openModal('ObjectModalModuleLookup') as Observable<ComponentRef<ObjectModalModuleLookup>>).pipe(
            switchMap(lookup => {
                lookup.instance.module = 'Documents';
                lookup.instance.multiselect = true;
                return lookup.instance.selectedItems as Observable<LMSLookupRecordI[]>;
            }),
            map(records => records.filter(record => !this.documents().some(document => document.document_id === record.id))),
            switchMap(records => records.length > 0 ? forkJoin(records.map(record => this.loadDocument(record))) : of([])),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(added => {
            if (added.length > 0) this.setDocuments([...this.documents(), ...added]);
        });
    }

    /**
     * moves a dropped document to its new position in the sequence
     * @param event
     */
    public dropDocument(event: CdkDragDrop<LMSSelfStudyDocumentI[]>): void {
        if (event.previousIndex === event.currentIndex) return;
        const documents = [...this.documents()];
        moveItemInArray(documents, event.previousIndex, event.currentIndex);
        this.setDocuments(documents);
    }

    /**
     * removes a document from the unit
     * @param documentId
     */
    public removeDocument(documentId: string): void {
        this.setDocuments(this.documents().filter(document => document.document_id !== documentId));
    }

    /**
     * a new unit document of a selected record, with the file type from the file name of the document
     * @param record
     */
    private loadDocument(record: LMSLookupRecordI): Observable<LMSSelfStudyDocumentI> {
        const document: LMSSelfStudyDocumentI = {document_id: record.id, document_name: record.name ?? record.summary_text ?? ''};
        return (this.backend.getRequest(`module/Documents/${record.id}`) as Observable<LMSDocumentRecordI>).pipe(
            map(loaded => ({...document, file_type: (loaded.file_name ?? '').match(/\.([a-z0-9]+)$/i)?.[1]?.toUpperCase() ?? ''})),
            catchError(() => of(document))
        );
    }

    /**
     * writes the documents to the field
     * @param documents
     */
    private setDocuments(documents: LMSSelfStudyDocumentI[]): void {
        this.value = JSON.stringify(documents);
    }

    /**
     * true for the stored values of a checked bool field
     * @param value
     */
    private isTrue(value: unknown): boolean {
        return value === true || value === 1 || value === '1';
    }

    /**
     * the documents of the JSON value, an empty list for an empty or broken value
     * @param value
     */
    private parseDocuments(value: string): LMSSelfStudyDocumentI[] {
        try {
            const documents: unknown = value ? JSON.parse(value) : [];
            return Array.isArray(documents) ? documents.filter((document): document is LMSSelfStudyDocumentI => typeof document?.document_id === 'string') : [];
        } catch {
            return [];
        }
    }
}
