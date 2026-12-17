/**
 * @module ObjectComponents
 */
import {ChangeDetectionStrategy, Component, computed, DestroyRef, inject, OnInit, signal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {modellist} from '../../services/modellist.service';
import {userpreferences} from '../../services/userpreferences.service';
import {metadata} from '../../services/metadata.service';
import {ListSelectorEntryI} from '../interfaces/objectcomponents.interfaces';

/**
 * renders the dropdown to switch the list component the records of a list are displayed with
 */
@Component({
    selector: 'object-listview-header-list-selector',
    templateUrl: '../templates/objectlistviewheaderlistselector.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class ObjectListViewHeaderListSelector implements OnInit {

    /**
     * the list components that can be selected for the module
     */
    public lists = signal<ListSelectorEntryI[]>([]);

    /**
     * the list component the list is currently rendered with
     */
    public currentListComponent = signal<string>(undefined);

    /**
     * the icon of the list component the list is currently rendered with
     */
    public currentListIcon = computed(() => this.lists().find(list => list.component == this.currentListComponent())?.icon ?? '');

    /**
     * true if there is no alternative list component to switch to
     */
    public disabled = computed(() => this.lists().length <= 1);

    /**
     * the ids of the standard lists that share the list component set in the user preferences
     */
    private standardListIds: string[] = ['all', 'owner'];

    /**
     * the metadata service
     */
    public metadata = inject(metadata);

    /**
     * the user preferences service
     */
    public userpreferences = inject(userpreferences);

    /**
     * the model list service of the list the selector belongs to
     */
    public modellist = inject(modellist);

    /**
     * the destroy ref used to clean up the list component subscription
     */
    private destroyRef = inject(DestroyRef);

    /**
     * call the initialize method
     */
    public ngOnInit() {
        this.initialize();
    }

    /**
     * load the component config, apply the users preferred list component and track the rendered one
     */
    public initialize() {

        this.loadComponentConfig();

        if (!this.modellist.currentList) {
            return;
        }

        this.trackListComponent();

        // set the preferred list component if the current list id is all or owner
        if (this.standardListIds.indexOf(this.modellist.currentList.id) == -1) {
            return;
        }

        let component = this.getDefaultComponent();

        if (!component) {
            return;
        }

        // do not write the preference back, it is where the component was just read from
        this.modellist.updateStandardListsComponent(this.modellist.currentList.id, component, false);
    }

    /**
     * keep the currently rendered list component in sync with the model list service
     */
    private trackListComponent(): void {
        this.currentListComponent.set(this.modellist.currentList.listcomponent);
        this.modellist.listTypeComponent$
            .pipe(takeUntilDestroyed(this.destroyRef))
            .subscribe(component => this.currentListComponent.set(component));
    }

    /**
     * the list component the user prefers for the module, undefined if none is set or it is not available anymore
     */
    public getDefaultComponent(): string {
        let component = this.userpreferences.getPreference('defaultlisttype', this.modellist.module);
        return this.lists().some(list => list.component == component) ? component : undefined;
    }

    /**
     * load the component config and build the list of the available components
     */
    public loadComponentConfig(): void {
        let config = this.metadata.getComponentConfig('ObjectListView', this.modellist.module);
        let items = this.metadata.getComponentSetObjects(config.componentset);
        this.lists.set(items.map(item => ({
            component: item.component,
            icon: item.componentconfig.icon ? item.componentconfig.icon : 'list',
            label: item.componentconfig.name,
            hideOnMobile: item.componentconfig?.hideOnMobile
        })).sort((a, b) => a.hideOnMobile ? 1 : !b.hideOnMobile ? 0 : -1));
    }

    /**
     * sets the list type
     *
     * @param component
     */
    public setListComponent(component: string): void {
        if (!this.modellist.currentList) {
            return;
        }
        if (this.standardListIds.indexOf(this.modellist.currentList.id) != -1) {
            this.modellist.updateStandardListsComponent(this.modellist.currentList.id, component);
        } else {
            this.modellist.updateListTypeComponent(component);
        }
    }
}
