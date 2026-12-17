/**
 * @module ObjectComponents
 */
import {Component, OnInit, ChangeDetectionStrategy} from '@angular/core';
import {EnumDisplayOptionObject, language} from '../../services/language.service';
import {duplicatedmodels} from "../../services/duplicatedmodels.service";
import {relatedmodels} from "../../services/relatedmodels.service";

/**
 * the footer in the object-duplicates-related-card
 *
 * This triggers a dropdown field which displays/hides duplicates according to their status
 */
@Component({
    selector: 'object-related-duplicates-card-footer',
    templateUrl: '../templates/objectrelatedduplicatescardfooter.html',
    providers: [],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectRelatedDuplicatesCardFooter implements OnInit {

    /**
     * holds the domain validation values
     */
    public duplicateStatusDom: EnumDisplayOptionObject = {};

    constructor(
        public relatedmodels: relatedmodels,
        public language: language,
        public duplicatedModels: duplicatedmodels
    ) {
    }

    public ngOnInit() {
        this.duplicateStatusDom = this.language.getDisplayOptions('duplicate_status_dom');
    }
}
