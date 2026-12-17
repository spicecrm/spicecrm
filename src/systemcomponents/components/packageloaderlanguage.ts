/**
 * @module SystemComponents
 */
import {Component, computed, inject, input, InputSignal, Signal, signal, WritableSignal} from '@angular/core';
import {of} from 'rxjs';
import {filter, map, switchMap, tap} from 'rxjs/operators';
import {backend} from '../../services/backend.service';
import {language} from '../../services/language.service';
import {modal} from '../../services/modal.service';
import {toast} from '../../services/toast.service';
import {PackageLoaderService} from '../services/packageloader.service';
import {PackageLoaderLanguageErrorI, PackageLoaderLanguageI} from '../interfaces/systemcomponents.interfaces';

/**
 * card of one language package with the actions to load, reload or remove it and to make it the default language
 */
@Component({
    selector: 'package-loader-language',
    templateUrl: '../templates/packageloaderlanguage.html',
    standalone: false
})
export class PackageLoaderLanguage {

    /**
     * the language package
     */
    public package: InputSignal<PackageLoaderLanguageI> = input.required<PackageLoaderLanguageI>();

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
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the modal service
     */
    private modal = inject(modal);

    /**
     * the toast service
     */
    private toast = inject(toast);

    /**
     * true while a load or remove request is running
     */
    public isBusy: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true for the default language of the system
     */
    public isDefault: Signal<boolean> = computed(() => this.package().language_code == this.packageLoader.defaultLanguage());

    /**
     * true while another package or language is loaded or removed, the card cannot start a load or removal of its own then
     */
    public isOtherTaskRunning: Signal<boolean> = computed(() => this.packageLoader.isBusy() && !this.isBusy());

    /**
     * why the language cannot be removed, null when it can
     */
    public removeBlockedReason: Signal<string | null> = computed(() => {
        if (this.isDefault()) return this.language.getLabel('LBL_LANGUAGE_REASON_DEFAULT');
        if (this.package().language_code == this.language.currentlanguage) return this.language.getLabel('LBL_LANGUAGE_REASON_CURRENT');
        return null;
    });

    /**
     * makes the language the default language of the system
     */
    public setDefault(): void {
        if (!this.isDefault()) this.packageLoader.setDefaultLanguage(this.package().language_code);
    }

    /**
     * loads the language package and, when it is the language currently displayed, reloads the labels; does nothing while another load or removal runs
     */
    public loadLanguage(): void {
        if (this.packageLoader.isBusy()) return;

        const code = this.package().language_code;
        this.setBusy(true);

        this.backend.getRequest('configuration/packages/language/' + code + this.packageLoader.repositoryAddUrl()).pipe(
            switchMap(response => {
                // a 200 with success false carries the reason in errors, it is reported like a failed request
                if (!response?.success) throw response;

                this.language.addAvailableLanguage(response.languages[code]);

                // the labels held in the browser are only stale when the loaded package is the displayed language
                return this.language.currentlanguage == code
                    ? this.language.loadLanguage().pipe(map(() => response))
                    : of(response);
            })
        ).subscribe({
            next: () => {
                this.setBusy(false);
                this.packageLoader.setLanguageInstalled(code, true);
                this.toast.sendToast('LBL_DONE', 'success');
            },
            error: err => this.reportError(err)
        });
    }

    /**
     * removes the language package and its translations after a confirmation; does nothing while another load or removal runs
     */
    public removeLanguage(): void {
        if (this.packageLoader.isBusy()) return;

        const code = this.package().language_code;

        this.modal.confirm(this.language.getLabelFormatted('MSG_LANGUAGE_REMOVE_CONFIRM', [this.package().language_name]), this.language.getLabel('LBL_LANGUAGE_REMOVE')).pipe(
            filter(answer => !!answer && !this.packageLoader.isBusy()),
            tap(() => this.setBusy(true)),
            switchMap(() => this.backend.deleteRequest('configuration/packages/language/' + code))
        ).subscribe({
            next: response => {
                this.setBusy(false);
                if (!response) return;
                this.language.removeAvailableLanguage(code);
                this.packageLoader.setLanguageInstalled(code, false);
                this.toast.sendToast('LBL_DONE', 'success');
            },
            error: err => this.reportError(err)
        });
    }

    /**
     * sets the busy state of the card and tells the package loader whether a load or removal is running
     * @param isBusy
     */
    private setBusy(isBusy: boolean): void {
        if (this.isBusy() != isBusy) this.packageLoader.setTaskRunning(isBusy);
        this.isBusy.set(isBusy);
    }

    /**
     * clears the busy state and reports why a load or remove failed
     * @param err
     */
    private reportError(err: PackageLoaderLanguageErrorI): void {
        this.setBusy(false);
        this.toast.sendToast(err?.error?.error?.message ?? err?.errors?.[0] ?? 'unknown error', 'error');
    }
}
