/**
 * @module WorkbenchModule
 */
import {ChangeDetectionStrategy, Component, ComponentRef, inject, OnInit, output, signal} from '@angular/core';
import {modelutilities} from '../../services/modelutilities.service';
import {backend} from '../../services/backend.service';
import {domainmanager} from '../services/domainmanager.service';
import {DomainField, DomainValidation} from "../interfaces/domainmanager.interfaces";
import {toast} from "../../services/toast.service";

/**
 * a modal window to add a new validation or edit an existing one
 */
@Component({
    selector: 'domain-manager-edit-validation',
    templateUrl: '../templates/domainmanagereditvalidation.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class DomainManagerEditValidation implements OnInit {
    /**
     * reference to the modal itself
     */
    public self: ComponentRef<this>;
    /**
     *  an empty validation record
     */
    public fieldValidation = signal<DomainValidation>(undefined);
    /**
     * stores the domain field definition
     */
    public domainField = signal<DomainField>(undefined);
    /**
     * true when the modal creates a new validation rather than editing an existing one
     */
    public isNew = signal<boolean>(false);
    /**
     * output to emit the validation id
     */
    public validationId = output<string>();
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
     * reference to the toast service
     */
    public toast = inject(toast);

    public ngOnInit() {
        this.initializeValidation();
    }

    /**
     * saves the validation, adds it to or updates it in the loaded list and closes the modal
     */
    public save() {
        this.backend.postRequest(`dictionary/domainvalidation/${this.fieldValidation().id}`, {}, this.fieldValidation()).subscribe({
            next: () => {
                this.pushToLoadedValidations();
                this.validationId.emit(this.fieldValidation().id);
                this.close();
            },
            error: () => this.toast.sendError('ERR_FAILED_TO_EXECUTE')
        });
    }

    /**
     * close the modal
     */
    public close() {
        this.self.destroy();
    }

    /**
     * adds the saved validation to the loaded list or replaces the entry it was edited from, keeping the list sorted by name
     * @private
     */
    private pushToLoadedValidations() {
        this.domainmanager.domainfieldvalidations.update(validations => {
            const index = validations.findIndex(v => v.id == this.fieldValidation().id);
            if (index == -1) {
                validations.push(this.fieldValidation());
            } else {
                validations[index] = this.fieldValidation();
            }
            return [...validations].sort((a, b) => a.name > b.name ? 1 : -1);
        });
    }

    /**
     * initializes the validation record and flags the modal as an add when none was handed over
     * @private
     */
    private initializeValidation() {

        if (this.fieldValidation()) return;

        this.isNew.set(true);

        this.fieldValidation.set({
            name: "",
            order_by: 'sequence',
            sort_flag: undefined,
            status: 'a',
            validation_type: "enum",
            scope: 'c',
            id: this.modelutilities.generateGuid(),
            version: this.domainmanager.getCurrentReleaseVersion(),
            package: this.domainField()?.package
        });
    }
}
