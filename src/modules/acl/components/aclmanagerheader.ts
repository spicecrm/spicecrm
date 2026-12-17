/**
 * @module ModuleACL
 */
import {Component, Input, ChangeDetectionStrategy} from '@angular/core';
import {language} from '../../../services/language.service';

@Component({
    selector: 'acl-manager-header',
    templateUrl: '../templates/aclmanagerheader.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ACLManagerHeader {

    @Input() displaylabel: string = '';

    @Input() displayicon: string;

    @Input() displaymodule: string = 'SpiceACLObjects';

    constructor(public language: language) {

    }

}
