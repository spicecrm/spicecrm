/**
 * @module SystemComponents
 */
import {Component, computed, ElementRef, inject, OnInit, Signal, signal, viewChild, WritableSignal} from '@angular/core';
import {backend} from '../../services/backend.service';
import {language} from '../../services/language.service';
import {toast} from '../../services/toast.service';
import {metadata} from '../../services/metadata.service';
import {modal} from "../../services/modal.service";
import {configurationService} from "../../services/configuration.service";
import {PackageLoaderReloadLoadedModal} from "./packageloaderreloadloadedmodal";
import {PackageValidationResultModal} from "./packagevalidationresultmodal";
import {PackageLoaderService} from "../services/packageloader.service";
import {PackageLoaderRepositoryI} from "../interfaces/systemcomponents.interfaces";

/**
 * admin page that lists the packages and languages of a repository grouped by status and loads, reloads or removes them
 */
@Component({
    selector: 'package-loader',
    templateUrl: '../templates/packageloader.html',
    providers: [PackageLoaderService],
    standalone: false
})
export class PackageLoader implements OnInit {

    /**
     * the id of the admin component
     */
    public admincomponentid: string = null;

    /**
     * the packages and languages shown, shared with the child components
     */
    public packageLoader = inject(PackageLoaderService);

    /**
     * the language service
     */
    public language = inject(language);

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the toast service
     */
    private toast = inject(toast);

    /**
     * the metadata service, for the capability configuration
     */
    private metadata = inject(metadata);

    /**
     * the configuration service, for the capability configuration
     */
    private configurationService = inject(configurationService);

    /**
     * the modal service
     */
    private modal = inject(modal);

    /**
     * true when the validate packages action is available for this admin component
     */
    public validatePackagesVisible: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the subtitle with the number of loaded packages and languages
     */
    public summary: Signal<string> = computed(() => this.language.getLabelFormatted('LBL_PACKAGE_LOADER_SUMMARY', [this.packageLoader.loadedPackageCount(), this.packageLoader.loadedLanguageCount()]));

    /**
     * filename used for the exported system package download
     */
    public fileName: string = 'system-package.gz';

    /**
     * native anchor used to trigger the system package download
     */
    private downloadLink = viewChild<ElementRef<HTMLAnchorElement>>('downloadlink');

    /**
     * retrieves the repositories, which retrieves the packages when there is at most one
     */
    constructor() {
        this.packageLoader.loadRepositories();
    }

    /**
     * shows or hides the notice of the packages missing in the repository
     */
    public toggleErrorNotice(): void {
        this.packageLoader.isErrorNoticeOpen.update(isOpen => !isOpen);
    }

    /**
     * checks whether the validate packages action is available for this admin component
     */
    public ngOnInit(): void {
        this.backend.getRequest(`configuration/configurator/editor/${this.admincomponentid}`).subscribe({
            next: (res) => this.validatePackagesVisible.set(Object.keys(res).length != 0)
        });
    }

    /**
     * true when the reload of the system package is offered
     */
    get systemPackageVisible(): boolean {
        return !!this.metadata.configuration.getCapabilityConfig('adminpackages')?.system_package_visible;
    }

    /**
     * true when the export of the system package is offered
     */
    get exportSystemPackageVisible(): boolean {
        return !!this.configurationService.getCapabilityConfig('adminpackages')?.export_system_package_enabled;
    }

    /**
     * switches to the repository with the given id
     * @param repositoryId
     */
    public selectRepository(repositoryId: string): void {
        const repository: PackageLoaderRepositoryI = this.packageLoader.repositories().find(repo => repo.id == repositoryId);
        if (repository) this.packageLoader.selectRepository(repository);
    }

    /**
     * validates the loaded packages and shows the result
     */
    public validatePackages(): void {
        const awaitModal = this.modal.await('LBL_VALIDATING_PACKAGES');
        this.backend.getRequest('config/packages/validate').subscribe({
            next: (res) => {
                awaitModal.next(true);
                if (res.length == 0) {
                    this.toast.sendToast('LBL_NO_ERRORS_FOUND', 'success');
                    return;
                }
                this.modal.openStaticModal(PackageValidationResultModal).subscribe(ref => {
                    ref.instance.erroneousPackages = res;
                });
            },
            error: () => awaitModal.next(true)
        });
    }

    /**
     * opens the dialog that reloads all loaded packages and languages; does nothing while a package or language is loaded or removed
     */
    public reloadLoadedPackages(): void {
        if (this.packageLoader.isBusy()) return;

        this.modal.openStaticModal(PackageLoaderReloadLoadedModal).subscribe(ref => {
            ref.instance.packages = this.packageLoader.packages().filter(p => p.installed && p.type != 'content').map(p => ({...p})).sort((a, b) => a.package != 'core' ? 1 : a.package.localeCompare(b.package));
            ref.instance.languages = this.packageLoader.languages().filter(lang => lang.installed).map(lang => ({...lang}));
            ref.instance.repositoryAddUrl = this.packageLoader.repositoryAddUrl();
        });
    }

    /**
     * reloads the system package after a confirmation; does nothing while a package or language is loaded or removed
     */
    public reloadSystemPackage(): void {
        if (this.packageLoader.isBusy()) return;

        this.modal.confirm('MSG_RELOAD_SYSTEM_PACKAGE', 'MSG_RELOAD_SYSTEM_PACKAGE').subscribe(answer => {
            if (!answer || this.packageLoader.isBusy()) return;

            const loading = this.modal.await('LBL_LOADING');
            this.backend.getRequest('configuration/package/system').subscribe({
                next: () => {
                    loading.next(true);
                    loading.complete();
                    this.toast.sendToast('LBL_DATA_RELOADED', 'success');
                },
                error: () => {
                    loading.next(true);
                    loading.complete();
                    this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
                }
            });
        });
    }

    /**
     * export the system package as a downloadable gz file
     */
    public exportSystemPackage(): void {
        this.fileName = 'system-package.gz';

        const loading = this.modal.await('LBL_DOWNLOADING');

        this.backend.getDownloadPostRequestFile('configuration/package/system/generate').subscribe({
            next: (res): void => {
                this.downloadLink().nativeElement.href = res;
                this.downloadLink().nativeElement.click();
                loading.next(true);
                loading.complete();
            },
            error: (err): void => {
                loading.next(false);
                loading.complete();
                this.toast.sendToast(this.language.getLabel('ERR_EXPORT_FAILED'), 'error', err.error.message);
            }
        });
    }
}
