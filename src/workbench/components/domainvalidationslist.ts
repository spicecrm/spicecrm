/**
 * @module WorkbenchModule
 */
import {ChangeDetectionStrategy, Component, computed, effect, ElementRef, inject, Injector, model, viewChildren} from '@angular/core';
import {domainmanager} from "../services/domainmanager.service";
import {DomainValidation} from "../interfaces/domainmanager.interfaces";
import {modal} from "../../services/modal.service";
import {DomainManagerEditValidation} from "./domainmanagereditvalidation";
import {switchMap} from "rxjs";
import {outputToObservable} from "@angular/core/rxjs-interop";
import {filter, tap} from "rxjs/operators";
import {backend} from "../../services/backend.service";
import {toast} from "../../services/toast.service";
import {DomainValidationUsageModal} from "./domainvalidationusagemodal";

/**
 * lists the domain validations maintained in the system and selects the one the details panel renders
 */
@Component({
    selector: 'domain-validations-list',
    templateUrl: '../templates/domainvalidationslist.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class DomainValidationsList {
    /**
     * stores the search term
     */
    public searchterm = model<string>();
    /**
     * stores the scope of the filter
     */
    public filterScope = model<'g'|'c'>(undefined);
    /**
     * stores the validation type of the filter
     */
    public filterType = model<string>('');
    /**
     * the validation types found in the maintained validations, sorted alphabetically
     */
    public validationTypes = computed<string[]>(() =>
        [...new Set(this.domainmanager.domainfieldvalidations().map(v => v.validation_type).filter(t => !!t))].sort()
    );
    /**
     * stores the filtered validations
     */
    public filteredValidations = computed<DomainValidation[]>(() =>
        this.domainmanager.domainfieldvalidations().filter(v =>
            (!this.filterScope() || this.filterScope() == v.scope) &&
            (!this.filterType() || this.filterType() == v.validation_type) &&
            (!this.searchterm() || v.name.toLowerCase().indexOf(this.searchterm().toLowerCase()) >= 0)
        )
    );
    /**
     * returns the number of domain fields each validation is used by, keyed by validation id
     */
    public validationsInUse = computed<{[key: string]: number}>(() => {

        const validationsInUse = {};

        this.domainmanager.domainfields().forEach(field => {
            if (!field.sysdomainfieldvalidation_id) return;
            validationsInUse[field.sysdomainfieldvalidation_id] = (validationsInUse[field.sysdomainfieldvalidation_id] ?? 0) + 1;
        });

        return validationsInUse;
    });
    /**
     * reference to the domain manager service
     */
    public domainmanager = inject(domainmanager);
    /**
     * reference to the modal service
     */
    private modal = inject(modal);
    /**
     * reference to the injector
     */
    private injector = inject(Injector);
    /**
     * reference to the backend service
     */
    private backend = inject(backend);
    /**
     * reference to the toast service
     */
    private toast = inject(toast);
    /**
     * the rendered rows, in the order the filtered validations are listed in
     */
    private rows = viewChildren<ElementRef>('row');
    /**
     * the rows of the previous rendering, to tell a changed filter from a changed selection
     */
    private renderedRows: readonly ElementRef[];
    /**
     * drops the selection as soon as the filters no longer list the selected validation and scrolls a selection that survives the filter into the middle of the list
     */
    private trackSelectionInList = effect(() => {

        const currentValidation = this.domainmanager.currentDomainValidation();
        const rows = this.rows();
        const listChanged = !!this.renderedRows && this.renderedRows !== rows;

        this.renderedRows = rows;

        if (!currentValidation) return;

        const index = this.filteredValidations().findIndex(v => v.id == currentValidation);

        if (index == -1) {
            this.domainmanager.currentDomainValidation.set(undefined);
        } else if (listChanged) {
            rows.at(index)?.nativeElement.scrollIntoView({block: 'center'});
        }
    });

    /**
     * selects the validation the details panel renders
     * @param validationId
     */
    public setCurrentValidation(validationId: string) {
        this.domainmanager.currentDomainValidation.set(validationId);
    }

    /**
     * opens the modal editing the name, the scope and the type of a validation, on a copy so a cancelled edit leaves the list untouched
     * @param event
     * @param validation
     */
    public openEditModal(event: MouseEvent, validation: DomainValidation) {
        event.stopPropagation();
        this.modal.openStaticModal(DomainManagerEditValidation, true, this.injector).pipe(
            tap(modalRef => modalRef.instance.fieldValidation.set({...validation})),
            switchMap(modalRef => outputToObservable(modalRef.instance.validationId))
        ).subscribe();
    }

    /**
     * adds a validation and selects it
     */
    public addValidation() {
        this.modal.openStaticModal(DomainManagerEditValidation, true, this.injector).pipe(
            switchMap(modalRef => outputToObservable(modalRef.instance.validationId))
        ).subscribe(validationId => this.setCurrentValidation(validationId));
    }

    /**
     * prompts the user and deletes the validation with all of its values
     * @param event
     * @param id
     */
    public deleteValidation(event: MouseEvent, id: string) {
        event.stopPropagation();

        this.modal.confirmDeleteRecord().pipe(
            filter(answer => !!answer),
            switchMap(() => this.backend.deleteRequest(`dictionary/domainvalidation/${id}`, null))
        ).subscribe({
            next: () => {
                this.domainmanager.domainfieldvalidations.update(arr => arr.filter(v => v.id != id));
                if (this.domainmanager.currentDomainValidation() == id) this.setCurrentValidation(undefined);
                this.toast.sendToast('MSG_SUCCESSFULLY_DELETED', 'success');
            },
            error: () => this.toast.sendError('ERR_FAILED_TO_EXECUTE')
        })
    }

    /**
     * shows the domain fields the validation is used by
     * @param event
     * @param id
     */
    public showUsedIn(event: MouseEvent, id: string) {
        event.stopPropagation();
        this.modal.openStaticModal(DomainValidationUsageModal, true, this.injector).subscribe(modalRef => {
            modalRef.instance.validationId.set(id);
        })
    }
}
