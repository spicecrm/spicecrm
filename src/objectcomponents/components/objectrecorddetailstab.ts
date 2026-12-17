/**
 * @module ObjectComponents
 */

import {Component, OnInit, ChangeDetectionStrategy} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {model} from '../../services/model.service';
import {language} from '../../services/language.service';

/**
 * renders a tab item with a fieldset as part of the details view on a model
 *
 * in any case requires a component that provides a view and a model
 */
@Component({
    selector: 'object-record-details-tab',
    templateUrl: '../templates/objectrecorddetailstab.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectRecordDetailsTab implements OnInit {

    /**
     * @ignore
     */
    public componentconfig: any = {};

    /**
     * defines if the panel is expanded or collapsed. Expanded by default
     */
    public expanded: boolean = true;

    /**
     * set if tab shoudl be collapsable
     */
    public collapsable: boolean = true;

    constructor(public metadata: metadata, public model: model, public language: language) {
    }

    /**
     * @ignore
     */
    public ngOnInit() {
        if (this.componentconfig.collapsed) {
            this.expanded = false;
        }

        if (this.componentconfig.notcollapsable) {
            this.collapsable = false;
        }
    }

    /**
     * simple getter to get the fieldset id from teh componentconfig
     */
    get fieldSet() {
        try {
            return this.componentconfig.fieldset;
        } catch (e) {
            return '';
        }
    }

    /**
     * a simple getter for the componentconfig to determine if the label should be shown or hidden
     */
    get showTitle() {
        try {
            return !this.componentconfig.hidelabel;
        } catch (e) {
            return false;
        }
    }

    /**
     * determine if the panel as such is hidden
     *
     * this is mainly driven by the required model state
     */
    get hidden() {
        // check that we have acl access
        if(this.componentconfig.acl && !this.model.checkAccess(this.componentconfig.acl)) return true;

        // check that we have model state access
        return (this.componentconfig.requiredmodelstate && !this.model.checkModelState(this.componentconfig.requiredmodelstate));
    }
}
