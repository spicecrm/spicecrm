/**
 * @module ObjectFields
 */
import {Component, inject, ChangeDetectionStrategy} from '@angular/core';
import {userpreferences} from '../../services/userpreferences.service';
import {fieldGeneric} from './fieldgeneric';

@Component({
    selector: 'field-timezone',
    templateUrl: '../templates/fieldtimezone.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldTimeZone extends fieldGeneric {

    /**
     * injected instance of the user perference service
     */
    public userPreferences: userpreferences = inject(userpreferences);
}
