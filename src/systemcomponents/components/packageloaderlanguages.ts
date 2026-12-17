/**
 * @module SystemComponents
 */
import {Component, computed, inject, input, InputSignal, Signal} from '@angular/core';
import {PackageLoaderService} from '../services/packageloader.service';
import {PackageLoaderLanguageGroupI} from '../interfaces/systemcomponents.interfaces';

/**
 * the language packages of the repository, grouped into loaded and available
 */
@Component({
    selector: 'package-loader-languages',
    templateUrl: '../templates/packageloaderlanguages.html',
    standalone: false
})
export class PackageLoaderLanguages {

    /**
     * true for the compact cards of the package loader modal
     */
    public isCompact: InputSignal<boolean> = input<boolean>(false);

    /**
     * the packages and languages of the package loader
     */
    private packageLoader = inject(PackageLoaderService);

    /**
     * the non-empty groups of languages
     */
    public groups: Signal<PackageLoaderLanguageGroupI[]> = computed(() => {
        const languages = this.packageLoader.languages();
        const groups: PackageLoaderLanguageGroupI[] = [
            {state: 'loaded', label: 'LBL_PACKAGE_STATE_LOADED', languages: languages.filter(lang => lang.installed), gridColumns: this.getGridColumns(640)},
            {state: 'available', label: 'LBL_PACKAGE_STATE_AVAILABLE', languages: languages.filter(lang => !lang.installed), gridColumns: this.getGridColumns(320)}
        ];
        return groups.filter(group => group.languages.length > 0);
    });

    /**
     * the grid columns of a group: two per row in the compact modal, otherwise as many as fit with the given minimum card width
     * @param minWidth the minimum width of a card in pixels
     */
    private getGridColumns(minWidth: number): string {
        return this.isCompact() ? 'repeat(2, minmax(0, 1fr))' : `repeat(auto-fill, minmax(${minWidth}px, 1fr))`;
    }
}
