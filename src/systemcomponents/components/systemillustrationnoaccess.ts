/**
 * @module SystemComponents
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';
import {language} from '../../services/language.service';

@Component({
    selector: 'system-illustration-no-access',
    templateUrl: '../templates/systemillustrationnoaccess.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemIllustrationNoAccess {

    constructor(public language: language) {

    }

}
