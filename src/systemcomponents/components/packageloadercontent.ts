/**
 * @module SystemComponents
 */
import {Component, computed, inject, input, InputSignal, Signal, signal, WritableSignal} from '@angular/core';
import {language} from '../../services/language.service';
import {PackageLoaderService} from '../services/packageloader.service';
import {PackageLoaderTabI} from '../interfaces/systemcomponents.interfaces';

/**
 * the tabs, notices and package lists of the package loader, shared by the admin page and the modal
 */
@Component({
    selector: 'package-loader-content',
    templateUrl: '../templates/packageloadercontent.html',
    standalone: false
})
export class PackageLoaderContent {

    /**
     * true for the compact layout of the package loader modal
     */
    public isCompact: InputSignal<boolean> = input<boolean>(false);

    /**
     * the packages and languages of the package loader
     */
    public packageLoader = inject(PackageLoaderService);

    /**
     * the language service
     */
    private language = inject(language);

    /**
     * the tabs of the loader with the package type resp. languages they show
     */
    public tabs: PackageLoaderTabI[] = [
        {scope: 'essentials', label: 'LBL_ESSENTIALS', isLoadTracked: true},
        {scope: 'config', label: 'LBL_PACKAGES', isLoadTracked: true},
        {scope: 'languages', label: 'LBL_LANGUAGES', isLoadTracked: true},
        {scope: 'content', label: 'LBL_CONTENT', isLoadTracked: false}
    ];

    /**
     * the scope of the active tab
     */
    public scope: WritableSignal<string> = signal<string>('essentials');

    /**
     * true while the list of packages missing in the repository is expanded
     */
    public isErrorListOpen: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the headline of the notice about packages missing in the repository
     */
    public errorSummary: Signal<string> = computed(() => this.language.getLabelFormatted('LBL_PACKAGES_NOT_IN_REPOSITORY', [this.packageLoader.errorPackages().length]));
}
