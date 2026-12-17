/**
 * @module WorkbenchModule
 */
import {ChangeDetectionStrategy, Component, computed, inject, Type} from '@angular/core';
import {domainmanager} from "../services/domainmanager.service";
import {DomainValidation} from "../interfaces/domainmanager.interfaces";

/**
 * manages the domain validations maintained in the system, the list on the left and the details of the selected one on the right
 */
@Component({
    selector: 'domain-validations',
    templateUrl: '../templates/domainvalidations.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false,
    providers: [domainmanager]
})
export class DomainValidations {
    /**
     * the validation the details panel renders
     */
    public currentValidation = computed<DomainValidation>(() => this.domainmanager.getValidationById(this.domainmanager.currentDomainValidation()));
    /**
     * the component rendering the details of the current validation, resolved by its validation type
     */
    public detailComponent = computed<Type<unknown>>(() => this.domainmanager.getValidationDetailComponent(this.domainmanager.currentDomainValidation()));
    /**
     * the inputs handed over to the details component, a stable object as long as the same validation is selected
     */
    public detailInputs = computed<{validationId: string}>(() => ({validationId: this.domainmanager.currentDomainValidation()}));
    /**
     * reference to the domain manager service
     */
    public domainmanager = inject(domainmanager);
}
