/**
 * @module SystemComponents
 */
import {Component, computed, effect, inject, input, InputSignal, Signal, signal, untracked, WritableSignal} from '@angular/core';
import {filter, switchMap, tap} from 'rxjs/operators';
import {language} from '../../services/language.service';
import {loader} from '../../services/loader.service';
import {broadcast} from '../../services/broadcast.service';
import {modal} from "../../services/modal.service";
import {toast} from "../../services/toast.service";
import {
    DictionaryManagerFixDBFieldsMismatchModal
} from "../../workbench/components/dictionarymanagerfixdbfieldsmismatchmodal";
import {PackageLoaderService} from '../services/packageloader.service';
import {PackageLoaderLoadErrorI, PackageLoaderPackageViewI, PackageLoaderStepT} from '../interfaces/systemcomponents.interfaces';

/**
 * card of one package with its status, requirements and the actions to load, reload or remove it
 */
@Component({
    selector: 'package-loader-package',
    templateUrl: '../templates/packageloaderpackage.html',
    standalone: false
})
export class PackageLoaderPackage {

    /**
     * the package with its state, requirements and block reasons
     */
    public view: InputSignal<PackageLoaderPackageViewI> = input.required<PackageLoaderPackageViewI>();

    /**
     * true for the compact card of the package loader modal
     */
    public isCompact: InputSignal<boolean> = input<boolean>(false);

    /**
     * the packages and languages of the package loader
     */
    private packageLoader = inject(PackageLoaderService);

    /**
     * the language service
     */
    private language = inject(language);

    /**
     * the loader service, reloads the configuration after a package changed
     */
    private loader = inject(loader);

    /**
     * the broadcast service
     */
    private broadcast = inject(broadcast);

    /**
     * the modal service
     */
    private modal = inject(modal);

    /**
     * the toast service
     */
    private toast = inject(toast);

    /**
     * the step the card is in while it loads or removes its package
     */
    public step: WritableSignal<PackageLoaderStepT> = signal<PackageLoaderStepT>('');

    /**
     * the label telling which step is running
     */
    public stepLabel: Signal<string> = computed(() => ({
        package: 'LBL_PACKAGE_LOADING',
        removing: 'LBL_PACKAGE_REMOVING',
        configuration: 'LBL_PACKAGE_RELOADING_CONFIGURATION'
    })[this.step()] ?? '');

    /**
     * true for the core package, which cannot be removed
     */
    public isCore: Signal<boolean> = computed(() => this.view().package.package == 'core');

    /**
     * true for the core package while it is not loaded, its card is highlighted because every other package builds on it
     */
    public isCoreToLoad: Signal<boolean> = computed(() => this.isCore() && this.view().state != 'loaded');

    /**
     * true while another package or language is loaded or removed, the card cannot start a load or removal of its own then
     */
    public isOtherTaskRunning: Signal<boolean> = computed(() => this.packageLoader.isBusy() && !this.step());

    /**
     * loads the package when another component asked for it through the package loader service
     */
    private onLoadRequest = effect(() => {
        if (this.packageLoader.loadRequest() != this.view().package.package) return;
        untracked(() => {
            this.packageLoader.loadRequest.set(null);
            this.loadPackage();
        });
    });

    /**
     * the requirements shown as chips
     */
    public hasRequirements: Signal<boolean> = computed(() => this.view().requirements.length > 0);

    /**
     * loads or reloads the package, offering the field fix dialog when the database does not match the dictionary; does nothing while another load or removal runs
     */
    public loadPackage(): void {
        if (this.packageLoader.isBusy()) return;

        const key = this.view().package.package;
        this.setStep('package');
        this.packageLoader.loadPackage(key).pipe(
            tap(() => {
                this.toast.sendToast('LBL_DONE', 'success');
                this.setStep('configuration');
            }),
            switchMap(() => this.loader.load())
        ).subscribe({
            next: () => this.finish(true),
            error: err => this.handleLoadError(err)
        });
    }

    /**
     * removes the package after a confirmation, then reloads the configuration; does nothing while another load or removal runs
     */
    public removePackage(): void {
        if (this.packageLoader.isBusy()) return;

        const pkg = this.view().package;
        this.modal.confirm(this.language.getLabelFormatted('MSG_PACKAGE_REMOVE_CONFIRM', [pkg.name]), this.language.getLabel('LBL_PACKAGE_REMOVE')).pipe(
            filter(answer => !!answer && !this.packageLoader.isBusy()),
            tap(() => this.setStep('removing')),
            switchMap(() => this.packageLoader.removePackage(pkg.package)),
            tap(() => this.setStep('configuration')),
            switchMap(() => this.loader.load())
        ).subscribe({
            next: () => this.finish(false),
            error: () => {
                this.setStep('');
                this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
            }
        });
    }

    /**
     * sets the step of the card and tells the package loader whether a load or removal is running
     * @param step
     */
    private setStep(step: PackageLoaderStepT): void {
        const wasRunning = this.step() !== '';
        this.step.set(step);
        if (wasRunning != (step !== '')) this.packageLoader.setTaskRunning(step !== '');
    }

    /**
     * marks the package as loaded or removed once the configuration is reloaded
     * @param isInstalled
     */
    private finish(isInstalled: boolean): void {
        this.setStep('');
        this.broadcast.broadcastMessage('loader.reloaded');
        this.packageLoader.setPackageInstalled(this.view().package.package, isInstalled);
    }

    /**
     * reports a failed load and opens the field fix dialog for dictionaries that do not match the database
     * @param err
     */
    private handleLoadError(err: PackageLoaderLoadErrorI): void {
        this.setStep('');
        this.toast.sendToast(err?.error?.error?.message ?? 'unknown error', 'error');

        const erroneousDictionaries = err?.error?.error?.details?.filter(detail => detail.scope == 'dictionary' && detail.mismatch) ?? [];
        if (erroneousDictionaries.length == 0) return;

        this.modal.openStaticModal(DictionaryManagerFixDBFieldsMismatchModal).subscribe(modalRef => {
            modalRef.instance.dictionaries = erroneousDictionaries.map(dictionary => dictionary.name);
            modalRef.instance.dictionaryName = modalRef.instance.dictionaries[0];
            erroneousDictionaries.forEach(dictionary => modalRef.instance.mismatch[dictionary.name] = dictionary.mismatch[dictionary.name] as DictionaryManagerFixDBFieldsMismatchModal['mismatch'][string]);
            modalRef.instance.response.subscribe({
                next: success => {
                    if (success) this.loadPackage();
                }
            });
        });
    }
}
