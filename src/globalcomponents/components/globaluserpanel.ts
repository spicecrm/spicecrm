/**
 * @module GlobalComponents
 */
import {Router} from "@angular/router";
import {Component, EventEmitter, inject, Injector, Output, ChangeDetectionStrategy} from "@angular/core";
import {loginService} from "../../services/login.service";
import {session} from "../../services/session.service";
import {metadata} from "../../services/metadata.service";
import {backend} from "../../services/backend.service";
import {configurationService} from "../../services/configuration.service";
import {modal} from "../../services/modal.service";
import {userpreferences} from '../../services/userpreferences.service';
import {toast} from '../../services/toast.service';
import {socket} from '../../services/socket.service';
import {language} from '../../services/language.service';
import {loader} from '../../services/loader.service';
import {model} from "../../services/model.service";
import {PersonVCard} from "../../modules/persons/components/personvcard";
import {GlobalReAuthModal} from "./globalreauthmodal";
import {catchError, exhaustMap, filter, map, switchMap, take, tap} from "rxjs/operators";
import {EMPTY, Observable} from "rxjs";
import {HttpErrorResponse} from "@angular/common/http";
import {outputToObservable} from "@angular/core/rxjs-interop";
import {SldsColorScheme, SldsService} from "../../services/slds.service";

/**
 * the gloabl user panale rendered when the users clicks ont eh iamge or avatar in the top right corner
 */
@Component({
    selector: "global-user-panel",
    templateUrl: "../templates/globaluserpanel.html",
    providers: [model],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class GlobaUserPanel {

    /**
     * emits that the popup shoudl be closed
     */
    @Output()public closepopup: EventEmitter<boolean> = new EventEmitter<boolean>();

    /**
     * a boolean if the user can open the linked employee record
     */
    public canOpenUser: boolean = false;

    /**
     * renders the application in the chosen colour scheme
     */
    public slds = inject(SldsService);

    /**
     * the colour schemes the user can choose from in the appearance button group
     */
    public colorSchemes = SldsColorScheme;

    /**
     * the loading modal shown while the session of the impersonated user is created
     */
    private spinner: EventEmitter<boolean>;

    /**
     * the route of the employee master record linked to the user via parent_id
     */
    private detailsRoute: string;

    constructor(
       public loginService: loginService,
       public session: session,
       public router: Router,
       public metadata: metadata,
       public backend: backend,
       public config: configurationService,
       public modal: modal,
       public userprefs: userpreferences,
       public toast: toast,
       public socket: socket,
       public language: language,
       public loader: loader,
       public model: model,
       public injector: Injector
    ) {
        // load the model from teh user data
        this.model.module = 'Users';
        this.model.id = this.session.authData.userId;
        this.model.setData(this.session.authData.user);
        this.resolveDetailsRoute();
    }

    /**
     * sets detailsRoute to the linked employee, the name is only clickable if an employee is linked and may be viewed
     */
    private resolveDetailsRoute(): void {
        const parentType: string = this.session.authData.parent_type;
        const parentId: string = this.session.authData.parent_id;
        if (parentType != 'Employees' || !parentId) return;
        this.detailsRoute = `/module/${parentType}/${parentId}`;
        this.canOpenUser = !!this.metadata.checkModuleAcl(parentType, 'view');
    }

    /**
     * true if the user is allowed to impersonate and to view the users module, the system has impersonation enabled and the session is not impersonated already
     */
    get canImpersonate(): boolean {
        return !!this.session.authData.can_impersonate && !!this.config.getCapabilityConfig('login').impersonation_enabled && !this.session.isImpersonated && this.metadata.checkModuleAcl('Users', 'view');
    }

    /**
     * lets the user select another user, asks for confirmation and then continues with a new session as the selected user
     */
    public impersonateUser(): void {
        this.close();

        this.modal.openModal('ObjectModalModuleLookup').pipe(
            switchMap(lookupModal => {
                lookupModal.instance.module = 'Users';
                lookupModal.instance.multiselect = false;
                return lookupModal.instance.selectedItems;
            }),
            take(1),
            map((items: {id: string, summary_text: string}[]) => items[0]),
            switchMap(user => this.modal.prompt(
                'confirm',
                `${this.language.getLabel('MSG_CONFIRM_IMPERSONATE_USER', '', 'long')}\n${user.summary_text}`,
                this.language.getLabel('LBL_IMPERSONATE_USER')
            ).pipe(
                filter(confirmed => !!confirmed),
                map(() => user)
            )),
            tap(() => this.spinner = this.modal.await('LBL_PROCESSING')),
            switchMap(user => this.loginService.impersonate(user.id))
        ).subscribe({
            error: () => {
                this.spinner?.emit(true);
                this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
            }
        });
    }

   public logoff() {
        this.loginService.logout();
    }

    /**
     * tooltip of the impersonation icon: the translated label followed by the impersonating username
     */
    get impersonatingTitle(): string {
        return `${this.language.getLabel('LBL_IMPERSONATING_USER')}: ${this.session.authData.impersonating_user_name ?? ''}`.trim();
    }

    get displayName() {
        return this.session.authData.user.full_name ? this.session.authData.user.full_name : this.session.authData.userName;
    }

    /**
     * returns the username
     */
    get userName() {
        return this.session.authData.userName;
    }

    /**
     * navigates to the employee master record linked to the user
     */
   public goDetails(): void {
       if(this.canOpenUser) {
           this.router.navigate([this.detailsRoute]);
           this.close();
       }
    }

    /**
     * check if we can create a VCard
     */
    get canSetPreferences(){
        return this.metadata.checkComponent('UserPreferencesModal');
    }

    /**
     * opens the user preferences Panel
     */
    public openPreferences() {
        this.modal.openModal('UserPreferencesModal');
    }


    /**
     * check if we can create a VCard
     */
    get canEditSignature(){
        return this.metadata.checkComponent('UserSignatureModal');
    }

    /**
     * opens the signature modal
     */
    public editSignature() {
        this.modal.openModal('UserSignatureModal');
    }


    /**
     * check if we can create a VCard
     */
    get canCreateVCard(){
        return this.metadata.checkComponent('PersonVCard');
    }

    /**
     * opens the signature modal
     */
    public createVCard() {
        this.modal.openModal('PersonVCard').subscribe({
            next: (cRef) => {
                cRef.instance.parent_type = this.model.getField('parent_type');
                cRef.instance.parent_id = this.model.getField('parent_id');
            }
        });
    }

    /**
     * open user settings modal
     */
    public openUserSettingsModal() {
        this.modal.openModal('UserSecuritySettingsModal', true, this.injector);
    }

    // /**
    //  * @deprecated since 2023.03.001
    //  * returns if the logged in user is an admin
    //  */
    get displayDeveloperMode(){
        return this.session.authData.admin;
    }

    get hasAdminAccess(){
        return this.session.authData.admin || this.session.authData.can_be_admin || this.metadata.checkModuleAcl('Administration');
    }

    //
    // /**
    //  * @deprecated since 2023.03.001
    //  * returns if we can set the developermode
    //  */
    // get canSetDeveloperMode(){
    //     return this.config.data.systemparameters.developermode == '2';
    // }
    //
    // /**
    //  * @deprecated since 2023.03.001
    //  * gets the developermode
    //  */
    // get developermode(){
    //     return (this.config.data.systemparameters.developermode == '1' || this.config.data.systemparameters.developermode === true) || (this.canSetDeveloperMode && this.session.developerMode);
    // }
    //
    // /**
    //  * @deprecated since 2023.03.001
    //  * sets the developermode
    //  *
    //  * @param value
    //  */
    // set developermode(value){
    //     if(this.canSetDeveloperMode) this.session.developerMode = value;
    // }

    /**
     * changes the users timezone
     *
     * @param value
     * @private
     */
   public set currentTz(value) {
        if (this.userprefs.unchangedPreferences.global && this.userprefs.unchangedPreferences.global.timezone === value) return;
        this.userprefs.setPreference('timezone', value, true).subscribe((data: any) => {
            this.toast.sendToast(this.language.getLabel('LBL_TIMEZONE_WAS_SET_TO')+': '+data.timezone, 'success');
        }, () => {
            this.toast.sendToast('Error setting timezone.', 'error');
        });
        this.session.setTimezone(value); // Let the UI together with all the models and components know about the new configured timezone.
    }

    /**
     * loads the current timezone
     *
     * @private
     */
   public get currentTz(): string {
        if (this.userprefs.unchangedPreferences && this.userprefs.unchangedPreferences.global) {
            return this.userprefs.unchangedPreferences.global.timezone;
        } else {
            return '';
        }
    }

    /**
     * the colour scheme the application renders in
     */
    public get colorScheme(): SldsColorScheme {
        return this.slds.colorScheme();
    }

    /**
     * renders the application in the chosen colour scheme and stores it in the user preferences
     * @param colorScheme
     */
    public set colorScheme(colorScheme: SldsColorScheme) {
        this.userprefs.setColorScheme(colorScheme).subscribe({
            error: () => this.toast.sendToast(this.language.getLabel('LBL_ERROR'), 'error')
        });
    }

    /**
     * asks for confirmation, then resets the server cache and reloads all load tasks
     */
    public clearCache(): void {
        this.modal.confirm('MSG_RESET_CACHE', 'MSG_RESET_CACHE').pipe(
            filter((isConfirmed: boolean) => !!isConfirmed),
            switchMap(() => this.loader.resetAndReload())
        ).subscribe();
    }

    /**
     * navigates to the admin section, an admin working as regular user is prompted to switch to admin first
     */
    public goAdmin(){
        if (!this.canSwitchToAdmin) {
            this.router.navigate(['/admin']);
            return;
        }

        this.openSwitchToAdminModal().subscribe(() => this.router.navigate(['/admin']));
    }

    /**
     * true when the session is switched to admin
     */
    get isAdminSession(): boolean {
        return !!this.session.authData.admin;
    }

    /**
     * true when the user works as regular user and can switch the session to admin
     */
    get canSwitchToAdmin(): boolean {
        return !this.session.authData.admin && !!this.session.authData.can_be_admin;
    }

    /**
     * prompt to re-authenticate and switch the session to admin
     */
    public switchToAdmin(): void {
        this.openSwitchToAdminModal().subscribe();
    }

    /**
     * switch the session back to regular user and reload the load tasks
     */
    public switchToRegularUser(): void {
        this.backend.deleteRequest('module/Users/session/admin').pipe(
            tap(() => this.session.authData.admin = false),
            switchMap(() => this.loginService.reloadWithProgress())
        ).subscribe();
    }

    /**
     * prompt to re-authenticate, switch the session to admin and reload the load tasks with the reload progress modal, emits once the session was switched to admin
     */
    private openSwitchToAdminModal(): Observable<boolean> {
        return this.modal.openStaticModal(GlobalReAuthModal, true, this.injector).pipe(
            switchMap(ref => {
                ref.instance.titleLabel = 'LBL_SWITCH_TO_ADMIN';
                ref.instance.messageLabel = 'MSG_SWITCH_TO_ADMIN_REAUTHENTICATE';
                ref.instance.submitLabel = 'LBL_SWITCH_TO_ADMIN';

                return outputToObservable(ref.instance.credentialsSubmitted$).pipe(
                    exhaustMap(reAuthHeaders => this.backend.postRequest('module/Users/session/admin', null, {}, undefined, reAuthHeaders).pipe(
                        tap(() => ref.instance.close()),
                        catchError((error: HttpErrorResponse) => {
                            if (!ref.instance.handleError(error)) {
                                this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
                                ref.instance.close();
                            }
                            return EMPTY;
                        })
                    ))
                );
            }),
            tap(() => this.session.authData.admin = true),
            // the load task data (modules, acl, ...) is acl filtered and differs for the admin
            switchMap(() => this.loginService.reloadWithProgress()),
            map(() => true)
        );
    }

    /**
     * closes the popup
     */
   public close() {
        this.closepopup.emit(true);
    }

}
