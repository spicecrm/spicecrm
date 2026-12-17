/**
 * @module ModuleEmails
 */
import {Component} from '@angular/core';
import {fieldGeneric} from '../../../objectfields/components/fieldgeneric';

/**
 * display of the email text, scaled down to the width of the field and as high as its content
 */
@Component({
    selector: 'field-email-body',
    templateUrl: '../templates/fieldemailbody.html',
    standalone: false
})
export class fieldEmailBody extends fieldGeneric {
}
