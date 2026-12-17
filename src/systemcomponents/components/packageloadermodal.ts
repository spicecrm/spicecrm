/**
 * @module SystemComponents
 */
import {Component, ComponentRef, effect, inject, output, OutputEmitterRef, untracked} from '@angular/core';
import {filter} from 'rxjs/operators';
import {language} from '../../services/language.service';
import {modal} from '../../services/modal.service';
import {PackageLoaderService} from '../services/packageloader.service';

/**
 * compact package loader in a dialog, offered right after the initial setup to load packages and languages; emits on close
 */
@Component({
    selector: 'package-loader-modal',
    templateUrl: '../templates/packageloadermodal.html',
    providers: [PackageLoaderService],
    standalone: false
})
export class PackageLoaderModal {

    /**
     * emits true when the dialog is closed
     */
    public response: OutputEmitterRef<boolean> = output<boolean>();

    /**
     * the reference of the dialog, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * the packages and languages shown, shared with the child components
     */
    public packageLoader = inject(PackageLoaderService);

    /**
     * the language service
     */
    private language = inject(language);

    /**
     * the modal service, for the prompt to load the core package
     */
    private modal = inject(modal);

    /**
     * true once the user was asked whether to load the core package
     */
    private isCorePromptShown: boolean = false;

    /**
     * asks once, as soon as the packages are there, whether the core package should be loaded when it is not
     */
    private onPackagesLoaded = effect(() => {
        if (this.packageLoader.isLoading() || this.isCorePromptShown) return;
        const core = this.packageLoader.packages().find(pkg => pkg.package == 'core');
        if (!core || core.installed) return;

        this.isCorePromptShown = true;
        untracked(() => this.promptCoreLoad());
    });

    /**
     * retrieves the repositories, which retrieves the packages when there is at most one
     */
    constructor() {
        this.packageLoader.loadRepositories();
    }

    /**
     * asks whether the core package should be loaded and, when confirmed, loads it right away
     */
    private promptCoreLoad(): void {
        this.modal.confirm(this.language.getLabel('MSG_PACKAGE_LOAD_CORE_CONFIRM'), this.language.getLabel('LBL_PACKAGE_LOAD_CORE')).pipe(
            filter(answer => !!answer)
        ).subscribe(() => this.packageLoader.requestLoad('core'));
    }

    /**
     * closes the dialog and tells the caller; does nothing while a package or language is loading
     */
    public close(): void {
        if (this.packageLoader.isBusy()) return;
        this.response.emit(true);
        this.self.destroy();
    }
}
