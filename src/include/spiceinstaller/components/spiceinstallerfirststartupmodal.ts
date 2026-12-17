/**
 * @module SpiceInstallerModule
 */
import {ChangeDetectionStrategy, Component, ComponentRef, inject, signal} from '@angular/core';
import {catchError, filter, switchMap, take, tap} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {configurationService} from '../../../services/configuration.service';
import {loginService} from '../../../services/login.service';
import {toast} from '../../../services/toast.service';
import {loader} from '../../../services/loader.service';
import {modal} from '../../../services/modal.service';
import {session} from '../../../services/session.service';
import {PackageLoaderModal} from '../../../systemcomponents/components/packageloadermodal';
import {SpiceInstallerAdminUserResultI} from '../interfaces/spiceinstaller.interfaces';

/**
 * modal shown right after installation to collect the licence agreement and the initial administrator credentials, then creates the administrator user, logs in and offers the package loader
 */
@Component({
    selector: 'spice-installer-first-startup-modal',
    templateUrl: '../templates/spiceinstallerfirststartupmodal.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SpiceInstallerFirstStartupModal {

    /**
     * reference to the modal wrapper, assigned externally by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * the currently displayed step
     */
    public step = signal<'licence' | 'credentials'>('licence');

    /**
     * indicator that the administrator user is currently being created
     */
    public creating = signal(false);

    /**
     * the year shown in the licence copyright notice
     */
    public year: number = new Date().getFullYear();

    /**
     * the author shown in the license copyright notice
     */
    public author: string = 'SpiceCRM';

    /**
     * whether the licence terms have been agreed to
     */
    public agreedToLicence: boolean = false;

    /**
     * administrator credential fields
     */
    public username: string = 'admin';
    public password: string = '';
    public rpPassword: string = '';

    /**
     * condition booleans for credential field validation
     */
    public usernameCondition: boolean = true;
    public passwordCondition: boolean = true;
    public rpPasswordCondition: boolean = true;

    /**
     * regex enforcing the password guidelines
     */
    private pwRegexp: RegExp = new RegExp("(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.{6,})");

    private backend = inject(backend);
    private configuration = inject(configurationService);
    private login = inject(loginService);
    private toast = inject(toast);

    /**
     * the loader service, tells when the configuration is loaded after the login
     */
    private loader = inject(loader);

    /**
     * the modal service, opens the package loader once the setup is done
     */
    private modal = inject(modal);

    /**
     * the session service, marks the session as admin after the switch
     */
    private session = inject(session);

    /**
     * moves from the licence step to the credentials step
     */
    public acceptLicence(): void {
        this.step.set('credentials');
    }

    /**
     * goes back to the licence step
     */
    public back(): void {
        this.step.set('licence');
    }

    /**
     * validates the credential fields and, if valid, creates the administrator user
     */
    public submit(): void {
        this.usernameCondition = this.username.length > 0;
        this.passwordCondition = this.password.length > 0 && this.pwRegexp.test(this.password);
        this.rpPasswordCondition = this.rpPassword === this.password;

        if (this.usernameCondition && this.passwordCondition && this.rpPasswordCondition) {
            this.createAdminUser();
        }
    }

    /**
     * posts the collected credentials to create the initial administrator user, which also loads the english language package, then logs in, switches the session to admin and opens the package loader
     */
    private createAdminUser(): void {
        this.creating.set(true);
        const credentials = {
            username: this.username,
            password: this.password
        };

        this.backend.postRequest('admin/user', {}, credentials).pipe(
            catchError((err: any) => {
                this.toast.sendToast('error creating administrator user', 'error', err.error?.error?.message);
                throw err;
            }),
            tap((result: SpiceInstallerAdminUserResultI) => this.reportLanguageResult(result)),
            switchMap(() => {
                this.configuration.data.startupMode = 'normal';
                this.login.authData.userName = credentials.username;
                this.login.authData.password = credentials.password;
                this.login.redirectUrl = '/admin';
                return this.login.login();
            }),
            catchError((err: any) => {
                this.toast.sendToast('error logging in', 'error');
                throw err;
            }),
            // the login starts loading the configuration and answers before it is done; the package loader needs it complete
            switchMap(() => this.loader.loadComplete.pipe(filter(isLoaded => isLoaded === true), take(1))),
            // an administrator logs in as regular user; the package loader routes need the admin session
            switchMap(() => this.backend.postRequest('module/Users/session/admin', null, {}, undefined, this.login.generateReAuthHeaders({
                type: 'credentials',
                username: credentials.username,
                password: credentials.password,
                rememberDevice: false,
                keepMeLoggedIn: false
            }))),
            tap(() => this.session.authData.admin = true),
            // the load task data is acl filtered and differs for the admin
            switchMap(() => this.login.reloadWithProgress()),
            catchError((err: any) => {
                this.toast.sendToast('error switching to admin', 'error');
                throw err;
            })
        ).subscribe({
            next: () => {
                this.self.destroy();
                this.modal.openStaticModal(PackageLoaderModal, false);
            },
            error: () => this.creating.set(false)
        });
    }

    /**
     * reports when the english language package could not be loaded; the setup goes on, the language can be loaded in the package loader
     * @param result
     */
    private reportLanguageResult(result: SpiceInstallerAdminUserResultI): void {
        if (result?.languageLoaded) return;
        this.toast.sendToast('the english language package could not be loaded, load it in the package loader', 'warning', result?.languageError);
    }
}
