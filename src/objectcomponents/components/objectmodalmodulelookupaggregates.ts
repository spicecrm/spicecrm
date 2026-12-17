/**
 * @module ObjectComponents
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';
import {modellist} from '../../services/modellist.service';
import {metadata} from '../../services/metadata.service';

/**
 * provides an aggregate panel sliding over the list of a lookup modal, with a button to clear all aggregate filters; pinning the aggregates in the list view does not apply to it
 */
@Component({
    selector: 'object-modal-module-lookup-aggregates',
    templateUrl: '../templates/objectmodalmodulelookupaggregates.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectModalModuleLookupAggregates {

    constructor(public modellist: modellist, public metadata: metadata) {

    }

    /**
     * returns true if the aggregtaes have a tag element
     */
    get hasTags(): boolean {
        return this.metadata.checkTagging(this.modellist.module);
    }

    /**
     * a getter for the aggregates
     */
    public getAggregates() {
        return this.modellist.moduleAggregates;
    }

    /**
     * removes all aggregate filters and reloads the list
     */
    public clearAggregates(): void {
        this.modellist.removeAllAggregates(true);
        this.modellist.reLoadList();
    }
}
