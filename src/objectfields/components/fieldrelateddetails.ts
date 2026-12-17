/**
 * @module ObjectFields
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';
import {fieldGeneric} from './fieldgeneric';
import {Router} from '@angular/router';

@Component({
    templateUrl: '../templates/fieldrelateddetails.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldRelatedDetails extends fieldGeneric {

    constructor(public model: model, public view: view, public language: language, public metadata: metadata, public router: Router) {
        super(model, view, language, metadata, router);
    }

    get module() {
        return this.fieldconfig.module;
    }

    get componentset() {
        return this.fieldconfig.componentset;
    }

}
