/**
 * @module ObjectFields
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';
import {Router} from '@angular/router';
import {fieldEnum} from "./fieldenum";

/**
 * renders a module selection field, displaying the module name prefixed with the module icon
 */
@Component({
    selector: 'field-enum-modules',
    templateUrl: '../templates/fieldenummodules.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class FieldEnumModulesComponent extends fieldEnum {

    constructor(public model: model, public view: view, public language: language, public metadata: metadata, public router: Router) {
        super(model, view, language, metadata, router);
    }

    /**
     * true if the generic '*' option shall be offered in the edit mode select
     */
    get displayAsterisk(): boolean {
        return !!this.fieldconfig.displayAsterisk;
    }

    /**
     * true if the module icon shall be rendered in front of the module name in the display mode
     */
    get displayModuleIcon(): boolean {
        return !this.fieldconfig.hidemoduleicon;
    }
}
