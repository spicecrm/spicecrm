/**
 * @module WorkbenchModule
 */
import {ChangeDetectionStrategy, Component, ComponentRef} from '@angular/core';

/**
 * a modal rendering the values of a domain field validation as part of a domain field
 */
@Component({
    selector: 'domain-manager-field-validation-options',
    templateUrl: '../templates/domainmanagerfieldvalidationoptions.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class DomainManagerFieldValidationOptions {
    /**
     * reference to the modal itself
     */
    public self: ComponentRef<this>;
    /**
     * the id of the validation, passed from the trigger component
     */
    public validationId: string;

    /**
     * close the modal
     */
    public close() {
        this.self.destroy();
    }
}
