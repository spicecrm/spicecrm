/**
 * @module ObjectComponents
 */
import {
  Component,
  Input,
  ChangeDetectionStrategy,
  inject,
  signal
} from '@angular/core';
import {model} from '../../services/model.service';
import {language} from '../../services/language.service';
import {modellist} from '../../services/modellist.service';
import {ObjectListViewAggregate} from './objectlistviewaggregate';
import {metadata} from "../../services/metadata.service";
import {userpreferences} from '../../services/userpreferences.service';
import {SystemWordCloudItemI} from '../../systemcomponents/interfaces/systemcomponents.interfaces';
import {ObjectListViewAggregateBucketI} from '../interfaces/objectcomponents.interfaces';

/**
 * renders the tags returned as aggregates from the elastic query as a word cloud with a search field and an or/and switch, clicking a tag filters by it
 */
@Component({
    selector: 'object-listview-tags-aggregate',
    templateUrl: '../templates/objectlistviewtagsaggregate.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectListViewTagsAggregate extends ObjectListViewAggregate {

    public aggregate = {
        indexfieldname: 'tags'
    }

    /**
     * the selection entry that asks the backend for records holding all selected tags instead of any of them
     */
    private static readonly MATCH_ALL_AGGDATA = btoa(JSON.stringify({operator: 'and'}));

    /**
     * the user preferences, holding whether the tag panel is collapsed per module
     */
    private userPreferences = inject(userpreferences);

    /**
     * true when the user collapsed the tag panel of the module, read from the preferences once
     */
    private isCollapsedByUser: boolean;

    /**
     * the search term the tags in the word cloud are narrowed by, selected tags stay visible
     */
    public searchTerm = signal<string>('');

    /**
     * the buckets, selection and search term the word cloud items were last built from
     */
    private cloudSource: {buckets: ObjectListViewAggregateBucketI[]; selection: string; searchTerm: string} = {buckets: null, selection: null, searchTerm: null};

    /**
     * the word cloud items built from the tag buckets
     */
    private builtCloudItems: SystemWordCloudItemI[] = [];

    constructor(public language: language, public modellist: modellist, public model: model, public metadata: metadata) {
        super(language, modellist, model, metadata);
    }

    /**
     * getter for indicator that all should be shown
     * This specific aggregate is a tag cloud
     */
    get showall(){
        return true;
    }


    /**
     * a simple getter to check if there are any buckets on teh aggegarete. If not a message is renderesd that no records are tagged
     */
    get hasItems() {
        try {
            return this.aggregateBuckets.length > 0;
        } catch (e) {
            return false;
        }
    }

    /**
     * the tags matching the search term as word cloud items, rebuilt only when the search result, the selected tags or the search term changed
     */
    get cloudItems(): SystemWordCloudItemI[] {
        const buckets: ObjectListViewAggregateBucketI[] = this.modellist.searchAggregates?.tags?.buckets ?? [];
        const selection = this.modellist.selectedAggregates.filter(selected => selected.startsWith('tags::')).join('|');
        const searchTerm = this.searchTerm().trim().toLowerCase();

        if (buckets !== this.cloudSource.buckets || selection !== this.cloudSource.selection || searchTerm !== this.cloudSource.searchTerm) {
            this.cloudSource = {buckets, selection, searchTerm};
            this.builtCloudItems = buckets
                .map(bucket => ({key: bucket.aggdata, label: bucket.displayName, weight: bucket.doc_count, isActive: this.isactive(bucket)}))
                .filter(item => item.isActive || item.label.toLowerCase().includes(searchTerm));
        }

        return this.builtCloudItems;
    }

    /**
     * toggles the tag of a word clicked in the word cloud
     * @param item
     */
    public toggleCloudItem(item: SystemWordCloudItemI): void {
        const bucket = (this.modellist.searchAggregates?.tags?.buckets ?? []).find((tagBucket: ObjectListViewAggregateBucketI) => tagBucket.aggdata == item.key);
        if (bucket) this.toggle(bucket);
    }

    /**
     * returns if the current item (tag) is active
     * @param tag the item record from the elastic response
     */
    public isactive(tag) {
        return this.modellist.checkAggregate('tags', tag.aggdata);
    }

    /**
     * true when all selected tags have to apply, false when any of them does
     */
    get isMatchAll(): boolean {
        return this.modellist.checkAggregate('tags', ObjectListViewTagsAggregate.MATCH_ALL_AGGDATA);
    }

    /**
     * switches between all selected tags and any of them having to apply, reloading the list when tags are selected
     * @param matchAll
     */
    public setMatchAll(matchAll: boolean): void {
        if (matchAll == this.isMatchAll) return;

        if (matchAll) {
            this.modellist.setAggregate('tags', ObjectListViewTagsAggregate.MATCH_ALL_AGGDATA);
        } else {
            this.modellist.removeAggregate('tags', ObjectListViewTagsAggregate.MATCH_ALL_AGGDATA);
        }

        if (this.hasSelectedTags) this.modellist.scheduleReloadList();
    }

    /**
     * true when the panel is collapsed: always while no tags were found, otherwise as the user left it in the preferences
     */
    get collapsed(): boolean {
        if (!this.hasItems) return true;
        this.isCollapsedByUser ??= !!this.userPreferences.getPreference(this.modellist.module)?.tagsCollapsed;
        return this.isCollapsedByUser;
    }

    /**
     * collapses or expands the panel and stores the state in the preferences of the module; does nothing while no tags were found
     */
    public toggleCollapsed(): void {
        if (!this.hasItems) return;

        this.isCollapsedByUser = !this.collapsed;
        const modulePreferences = this.userPreferences.getPreference(this.modellist.module) ?? {};
        modulePreferences.tagsCollapsed = this.isCollapsedByUser;
        this.userPreferences.setPreference(this.modellist.module, modulePreferences);
    }

    /**
     * the number of tags found for the current list
     */
    get tagCount(): number {
        return this.modellist.searchAggregates?.tags?.buckets?.length ?? 0;
    }

    /**
     * the number of selected tags, the and/or setting not counted; shown in the header while collapsed
     */
    get selectedTagCount(): number {
        const matchAllEntry = 'tags::' + ObjectListViewTagsAggregate.MATCH_ALL_AGGDATA;
        return this.modellist.selectedAggregates.filter(selected => selected.startsWith('tags::') && selected != matchAllEntry).length;
    }

    /**
     * true when any tag is selected, the and/or setting not counted; enables the or/and switch
     */
    get hasSelectedTags(): boolean {
        const matchAllEntry = 'tags::' + ObjectListViewTagsAggregate.MATCH_ALL_AGGDATA;
        return this.modellist.selectedAggregates.some(selected => selected.startsWith('tags::') && selected != matchAllEntry);
    }

    /**
     * toggles a tag active or inactive, dropping the and/or setting once the last tag is deselected
     *
     * @param tag the item record from the elastic response
     */
    public toggle(tag) {
        if (!this.isactive(tag)) {
            this.modellist.setAggregate('tags', tag.aggdata);
            this.modellist.scheduleReloadList();
        } else {
            const removed = this.modellist.removeAggregate('tags', tag.aggdata);
            if (removed && !this.hasSelectedTags) this.modellist.removeAggregate('tags', ObjectListViewTagsAggregate.MATCH_ALL_AGGDATA);
            if (removed) this.modellist.scheduleReloadList();
        }
    }
}
