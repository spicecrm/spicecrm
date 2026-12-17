/**
 * @module ObjectFields
 */
import {ChangeDetectionStrategy, Component} from '@angular/core';
import {fieldGeneric} from './fieldgeneric';

/**
 * password field that always masks its value and renders it through the password input, independent of the field's is_sensitive dictionary flag
 */
@Component({
    selector: 'field-password',
    templateUrl: '../templates/fieldpassword.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class fieldPassword extends fieldGeneric {
    /**
     * always masks the value unless the user has toggled it visible, independent of the field's is_sensitive dictionary flag
     */
    override get maskedValue() {
        return this.value && !this.showSensitiveValue ? fieldGeneric.SENSITIVE_MASK : this.value;
    }
}
