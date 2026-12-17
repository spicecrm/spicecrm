/**
 * @module PortalComponents
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';


@Component({
    selector: 'portal-cases',
    templateUrl: '../templates/portalcases.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class PortalCases  {
    componentconfig: any = {};

    constructor(public language: language, public metadata: metadata) {

    }
}
