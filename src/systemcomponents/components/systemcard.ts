/**
 * @module SystemComponents
 */
import {Component, Directive, EventEmitter, Input, Output, ChangeDetectionStrategy} from '@angular/core';
import {language} from "../../services/language.service";

@Component({
    selector: 'system-card',
    templateUrl: '../templates/systemcard.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemCard {

}
