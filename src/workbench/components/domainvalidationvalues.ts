/**
 * @module WorkbenchModule
 */
import {ChangeDetectionStrategy, Component, computed, inject, Injector, input, OnChanges, output, signal} from '@angular/core';
import {CdkDragDrop} from "@angular/cdk/drag-drop";
import {modelutilities} from '../../services/modelutilities.service';
import {modal} from '../../services/modal.service';
import {backend} from '../../services/backend.service';
import {domainmanager} from '../services/domainmanager.service';
import {DomainValidation, DomainValidationValue} from "../interfaces/domainmanager.interfaces";
import {language} from "../../services/language.service";
import {tap} from "rxjs/operators";
import {switchMap} from "rxjs";
import {outputToObservable} from "@angular/core/rxjs-interop";

/**
 * renders the values of a domain field validation as an editable and sortable list
 */
@Component({
    selector: 'domain-validation-values',
    host: {
        '[style.display]': '"block"',
        '[style.height]': '"100%"',
    },
    templateUrl: '../templates/domainvalidationvalues.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class DomainValidationValues implements OnChanges {
    /**
     * the id of the validation whose values are managed
     */
    public validationId = input.required<string>();
    /**
     * false hides the save bar, for a container rendering the save button itself
     */
    public hasSaveBar = input<boolean>(true);
    /**
     * emitted when the values have been saved
     */
    public saved = output<void>();
    /**
     * define which fields are displayed
     */
    public view = signal<'core'|'extended'>('core');
    /**
     * the validation the values belong to, held as a copy until it is saved
     */
    public validation = signal<DomainValidation>(undefined);
    /**
     * the values of the validation in the order they are sorted in
     */
    public validationvalues = signal<DomainValidationValue[]>([]);
    /**
     * the ids of the values whose rows carry the same value as another row
     */
    public duplicates = computed<Set<string>>(() => {

        const seen: {[enumvalue: string]: string[]} = {};

        this.validationvalues().forEach(v => (seen[v.enumvalue] ??= []).push(v.id));

        return new Set(Object.values(seen).filter(ids => ids.length > 1).flat());
    });
    /**
     * no value may be saved twice, the values are the keys of the domain
     */
    public canSave = computed<boolean>(() => this.duplicates().size == 0);
    /**
     * the number of columns the table renders, needed by the footer row spanning all of them
     */
    public columnCount = computed<number>(() => {
        const valueColumn = ['enum', 'options'].includes(this.validation()?.validation_type) ? 1 : 0;
        return 2 + valueColumn + (this.view() == 'core' ? 2 : 5);
    });
    /**
     * keep the deleted ids until save
     */
    public deletedValidationIds: string[] = [];
    /**
     * reference to the domain manager service
     */
    public domainmanager = inject(domainmanager);
    /**
     * reference to the backend service
     */
    public backend = inject(backend);
    /**
     * reference to the model utilities service
     */
    public modelutilities = inject(modelutilities);
    /**
     * reference to the modal service
     */
    public modal = inject(modal);
    /**
     * reference to the injector
     */
    public injector = inject(Injector);
    /**
     * reference to the language service
     */
    private language = inject(language);

    /**
     * loads the validation and its values, also when another validation is handed over
     */
    public ngOnChanges() {
        this.deletedValidationIds = [];
        this.validation.set({...this.domainmanager.getValidationById(this.validationId())});
        this.validationvalues.set(this.domainmanager.getValidationValuesdById(this.validationId()));
        this.sortValues();
    }

    /**
     * switches the view between the core and the extended set of columns
     * @param e
     */
    public switchView(e: MouseEvent) {
        e.preventDefault();
        e.stopPropagation();
        this.view.update(view => view == 'core' ? 'extended' : 'core');
    }

    /**
     * writes the changed value of a row and rechecks the list for duplicates
     * @param validationValue
     * @param enumvalue
     */
    public setEnumValue(validationValue: DomainValidationValue, enumvalue: string) {
        validationValue.enumvalue = enumvalue;
        this.validationvalues.update(values => [...values]);
    }

    /**
     * adds a validation value
     * @param e
     */
    public addValidationValue(e: MouseEvent) {
        e.stopPropagation();
        this.modal.openModal('DomainManagerAddValidationValueModal', true, this.injector).pipe(
            tap(modalRef => {
                modalRef.instance.fieldvalidationvalues = this.validationvalues();
                modalRef.instance.fieldvalidation = this.validation();
            }),
            switchMap(modalRef => outputToObservable(modalRef.instance.validationValue)),
        ).subscribe({
            next: (value: DomainValidationValue) => {
                this.validationvalues.update(values => [...values, value]);
            }
        });
    }

    /**
     * prompts the user and deletes the value, an active value cannot be deleted
     * @param validationValue
     */
    public deleteValidation(validationValue: DomainValidationValue) {
        // no deletion of active ones
        if (validationValue.status == 'a') return;
        // prompt the user
        this.modal.prompt('confirm', 'MSG_DELETE_RECORD', 'MSG_DELETE_RECORD').subscribe(answer => {
            if (answer) {
                this.validationvalues.update(values => {
                    let index = values.findIndex(v => v.id == validationValue.id);
                    if (index >= 0) {
                        // delete the value from the array and if the deleted value was custom restore the customized global value
                        const globalValue = validationValue.scope != 'c' ? undefined : this.domainmanager.domainfieldvalidationvalues.find(v => v.enumvalue == validationValue.enumvalue && v.scope == 'g');
                        this.deletedValidationIds.push(validationValue.id);
                        values.splice(index, 1);
                        if (globalValue) values.splice(index, 0, globalValue);
                    }
                    return [...values];
                });
            }
        });
    }

    /**
     * prompts the user and turns a global value into a custom one that overrides it
     * @param e
     * @param validationValue
     */
    public customizeValidationValue(e: MouseEvent, validationValue: DomainValidationValue) {
        e.stopPropagation();
        if (validationValue.scope == 'g') {
            this.modal.prompt('confirm', 'Customize the Domain?', 'Customize').subscribe(resp => {
                if (resp) {
                    let newValue: DomainValidationValue = {...validationValue};
                    newValue.id = this.modelutilities.generateGuid();
                    newValue.scope = 'c';
                    this.domainmanager.currentDomainScope = newValue.scope;
                    this.validationvalues.update(values => {
                        const idx = values.findIndex(v => v.id == validationValue.id);
                        values.splice(idx, 1, newValue);
                        return [...values];
                    });
                }
            });
        }
    }

    /**
     * handles the drop event and resets the sequence fields
     * @param event
     */
    public drop(event: CdkDragDrop<DomainValidationValue[]>) {
        this.validationvalues.update(values => {
            // get the values and reshuffle
            let previousItem = values.splice(event.previousIndex, 1);
            values.splice(event.currentIndex, 0, previousItem[0]);

            // reindex the array resetting the sequence
            let i = 0;
            for (let item of values) {
                item.sequence = i;
                i++;
            }
            return [...values];
        });
    }

    /**
     * saves the sort order of the validation and all of its values, then emits that it was saved
     */
    public save() {

        this.saveValidationSortedBy();

        this.backend.postRequest(`dictionary/domainvalidation/${this.validationId()}/values`, {}, this.validationvalues()).subscribe({
            next: () => {
                // handle the values
                this.validationvalues().forEach(v => {
                    let cv = this.domainmanager.domainfieldvalidationvalues.find(fv => fv.id == v.id);
                    if (cv) {
                        Object.getOwnPropertyNames(v).forEach(n => cv[n] = v[n]);
                    } else {
                        this.domainmanager.domainfieldvalidationvalues.push(v);
                    }
                });

                this.domainmanager.domainfieldvalidationvalues = this.domainmanager.domainfieldvalidationvalues.filter(v => !this.deletedValidationIds.some(dId => v.id == dId))

                this.deletedValidationIds = [];
                this.domainmanager.reloadLanguageData();
                this.backend.configurationService.reloadTaskData('domainvalidations');
                this.saved.emit();
            }
        })
    }

    /**
     * saves the validation sorted_by field change
     */
    public saveValidationSortedBy() {
        const dbValidation = this.domainmanager.domainfieldvalidations().find(v => v.id == this.validationId());

        if (dbValidation.order_by == this.validation().order_by && dbValidation.sort_flag == this.validation().sort_flag) return;

        this.backend.postRequest(`dictionary/domainvalidation/${this.validation().id}`, {}, this.validation()).subscribe({
            next: () => {
                dbValidation.order_by = this.validation().order_by;
                dbValidation.sort_flag = this.validation().sort_flag;
            }
        });
    }

    /**
     * sorts the values by the field the validation is sorted by
     */
    public sortValues() {
        const sortedBy = {
            field: this.validation().order_by,
            direction: this.validation().sort_flag
        };

        this.validationvalues.update(values => [...values].sort((a, b) => {

            let compareResult: number;
            if (!sortedBy.field) sortedBy.field = 'sequence';

            switch (sortedBy.field) {
                case 'enumvalue':
                    compareResult = a[sortedBy.field].localeCompare(b[sortedBy.field]);
                    break;
                case 'label':
                    compareResult = this.language.getLabel(a[sortedBy.field]).localeCompare(this.language.getLabel(b[sortedBy.field]));
                    break;
                case 'sequence':
                    compareResult = a[sortedBy.field] > b[sortedBy.field] ? 1 : -1;
                    break;
            }

            return sortedBy.direction == 'desc' ? -compareResult : compareResult;
        }));
    }
}
