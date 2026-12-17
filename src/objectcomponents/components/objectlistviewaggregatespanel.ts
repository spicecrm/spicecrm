/**
 * @module ObjectComponents
 */
import {ChangeDetectionStrategy, Component, inject} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {modellist} from '../../services/modellist.service';

/**
 * renders a panel with the actual aggregates retrieved for the current search, as overlay or pinned beside the list
 */
@Component({
    selector: 'object-listview-aggregates-panel',
    templateUrl: '../templates/objectlistviewaggregatespanel.html',
    host: {
        '[class.slds-is-fixed]': '!modellist.aggregatesPinned'
    },
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectListViewAggregatesPanel {

    /**
     * the metadata service, to check the tagging of the module
     */
    public metadata = inject(metadata);

    /**
     * the list the aggregates belong to
     */
    public modellist = inject(modellist);

    /**
     * a getter for the aggregates
     */
    get aggregates() {
        return this.modellist.moduleAggregates;
    }

    /**
     * returns true if the aggregtaes have a tag element
     */
    get hasTags(): boolean {
        return this.metadata.checkTagging(this.modellist.module);
    }

    /**
     * reset all aggregate filters
     */
    public clearAggregates() {
        this.modellist.removeAllAggregates(true);
        this.modellist.reLoadList();
    }

    /**
     * pins the aggregates beside the list or releases them, remembered for the module in the user preferences
     */
    public togglePinned(): void {
        this.modellist.setAggregatesPinned(!this.modellist.aggregatesPinned);
    }
}
