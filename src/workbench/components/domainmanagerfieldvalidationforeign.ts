/**
 * @module WorkbenchModule
 */
import {ChangeDetectionStrategy, Component, ComponentRef} from '@angular/core';

/**
 * a modal rendering a domain field validation whose values are looked up from a field in another dictionary table
 */
@Component({
    selector: 'domain-manager-field-validation-foreign',
    templateUrl: '../templates/domainmanagerfieldvalidationforeign.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class DomainManagerFieldValidationForeign {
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
