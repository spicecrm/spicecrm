/**
 * @module SystemComponents
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';
import {language} from '../../services/language.service';

@Component({
    selector: 'system-illustration-no-task',
    templateUrl: '../templates/systemillustrationnotask.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemIllustrationNoTask {

    constructor(public language: language) {

    }

}
