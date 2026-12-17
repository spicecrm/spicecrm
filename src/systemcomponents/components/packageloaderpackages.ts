/**
 * @module SystemComponents
 */
import {Component, computed, inject, input, InputSignal, Signal, signal, WritableSignal} from '@angular/core';
import {PackageLoaderService} from '../services/packageloader.service';
import {language} from '../../services/language.service';
import {
    PackageLoaderFilterOptionI,
    PackageLoaderFilterT,
    PackageLoaderGroupDefinitionI,
    PackageLoaderGroupI,
    PackageLoaderPackageViewI
} from '../interfaces/systemcomponents.interfaces';

/**
 * the packages of one package type with a search and a status filter, grouped by status
 */
@Component({
    selector: 'package-loader-packages',
    templateUrl: '../templates/packageloaderpackages.html',
    standalone: false
})
export class PackageLoaderPackages {

    /**
     * the package type to show: essentials, config or content
     */
    public scope: InputSignal<string> = input.required<string>();

    /**
     * true for the compact cards of the package loader modal
     */
    public isCompact: InputSignal<boolean> = input<boolean>(false);

    /**
     * the packages and languages of the package loader
     */
    private packageLoader = inject(PackageLoaderService);

    /**
     * the language service, for the search placeholder
     */
    private language = inject(language);

    /**
     * the placeholder of the search field, shorter in the compact modal
     */
    public searchPlaceholder: Signal<string> = computed(() => this.language.getLabel(this.isCompact() ? 'LBL_PACKAGE_LOADER_SEARCH_SHORT' : 'LBL_PACKAGE_LOADER_SEARCH'));

    /**
     * the search term, matched against name, key and description
     */
    public searchTerm: WritableSignal<string> = signal<string>('');

    /**
     * the status the list is filtered to
     */
    public filter: WritableSignal<PackageLoaderFilterT> = signal<PackageLoaderFilterT>('all');

    /**
     * the groups in the order they are shown, with the label of each
     */
    private groupDefinitions: PackageLoaderGroupDefinitionI[] = [
        {state: 'loaded', label: 'LBL_PACKAGE_STATE_LOADED', filterLabel: 'LBL_PACKAGE_STATE_LOADED'},
        {state: 'available', label: 'LBL_PACKAGE_STATE_AVAILABLE', filterLabel: 'LBL_PACKAGE_STATE_AVAILABLE'},
        {state: 'blocked', label: 'LBL_PACKAGE_GROUP_BLOCKED', filterLabel: 'LBL_PACKAGE_STATE_BLOCKED'}
    ];

    /**
     * the packages of the scope that match the search term
     */
    private matchingViews: Signal<PackageLoaderPackageViewI[]> = computed(() => {
        const term = this.searchTerm().trim().toLowerCase();
        return this.packageLoader.packageViews()
            .filter(view => view.package.type == this.scope())
            .filter(view => !term || [view.package.name, view.package.package, view.package.description].some(text => (text ?? '').toLowerCase().includes(term)));
    });

    /**
     * the buttons of the status filter with the number of matching packages
     */
    public filterOptions: Signal<PackageLoaderFilterOptionI[]> = computed(() => [
        {filter: 'all', label: 'LBL_PACKAGE_FILTER_ALL', count: this.matchingViews().length},
        ...this.groupDefinitions
            .filter(group => group.state != 'loaded' || this.isLoadTracked())
            .map(group => ({filter: group.state, label: group.filterLabel, count: this.matchingViews().filter(view => view.state == group.state).length}))
    ]);

    /**
     * false for content packages, whose loading leaves no trace, so there is no loaded filter
     */
    public isLoadTracked: Signal<boolean> = computed(() => this.scope() != 'content');

    /**
     * the filter that applies: the chosen one, or all once the chosen one matches no package any more
     */
    public activeFilter: Signal<PackageLoaderFilterT> = computed(() => {
        const chosen = this.filterOptions().find(option => option.filter == this.filter());
        return chosen && chosen.count > 0 ? chosen.filter : 'all';
    });

    /**
     * the non-empty groups the filter lets through
     */
    public groups: Signal<PackageLoaderGroupI[]> = computed(() => this.groupDefinitions
        .filter(group => this.activeFilter() == 'all' || this.activeFilter() == group.state)
        .map(group => ({state: group.state, label: group.label, views: this.matchingViews().filter(view => view.state == group.state)}))
        .filter(group => group.views.length > 0));
}
