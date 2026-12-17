/**
 * @module services
 */
import {HttpClient, HttpHeaders} from "@angular/common/http";
import {Injectable} from '@angular/core';
import { Router } from '@angular/router';
import {Observable, of, Subject} from 'rxjs';
import {finalize, map, switchMap, tap} from 'rxjs/operators';
import {configurationService} from './configuration.service';
import {loader} from './loader.service';
import {session} from './session.service';
import {toast} from './toast.service';
import {helper} from './helper.service';
import {broadcast} from './broadcast.service';
import {modal} from './modal.service';
import {metadata} from './metadata.service';
import {modelutilities} from "./modelutilities.service";
import {backend} from "./backend.service";
import {LoginCredentialsI, TokenObjectI} from "../globalcomponents/interfaces/globalcomponents.interfaces";
import {socket} from "./socket.service";
import {StoreService} from "./store.service";

interface loginAuthDataIf {
    userName: string;
    password: string;
    keepMeLoggedIn: boolean;
    code2fa?: string;
    rememberDevice?: boolean;
}

@Injectable({
    providedIn: 'root'
})
export class loginService {

    /**
     * keeps the url we originally come from so in case the user is not authenticate
     * we can then redirect the user to that URL
     */
    public redirectUrl: string = '';

    /**
     * the auth data
     */
    public authData: loginAuthDataIf = {
        userName: '',
        password: '',
        keepMeLoggedIn: false
    };

    /**
     * an oauthToken passed in
     */
    public tokenObject: TokenObjectI;

    /**
     * the issuing authority for the OAuth Token
     * to be pased to the login so the handler can identify based on the toekn
     */
    public oauthIssuer: string = '';
    /**
     * flag set if the user logs out
     */
    public loggedOut: boolean = false;

    /**
     * true while the open page handles a logout itself and stays open instead of navigating to the login page, e.g. the public docs page
     */
    public isPageKeptOnLogout: boolean = false;

    constructor(
        public configurationService: configurationService,
        public http: HttpClient,
        public router: Router,
        public loader: loader,
        public toast: toast,
        public helper: helper,
        public session: session,
        public socket: socket,
        public broadcast: broadcast,
        public modelutilities: modelutilities,
        public modal: modal,
        public metadata: metadata,
        public backend: backend,
        public storeService: StoreService
    ) {
        this.broadcast.message$.subscribe((message: any) => {
            if (message.messagetype === 'loader.completed' && message.messagedata === 'loadUserData') {
                if (this.session.authData.obtainGDPRconsent) {
                    this.modal.openModal('GlobalObtainGDPRConsentContainer');
                }
            }
        });
    }

    /**
     * logs in again with the session token the browser stored, e.g. after a page reload; emits false when there is none
     */
    public restoreSession(): Observable<boolean> {
        this.session.loadFromStorage();
        if (!this.session.authData.sessionId) return of(false);

        this.tokenObject = {access_token: this.session.authData.sessionId};
        this.oauthIssuer = 'SpiceCRM';

        return this.login(false).pipe(tap({
            error: () => {
                this.tokenObject = null;
                this.oauthIssuer = null;
            }
        }));
    }

    /**
     * logs in with the credentials of the login form, remembering the oauth2 or passkey issuer of a successful token login for the next login
     * @param credentials
     */
    public loginWithCredentials(credentials: LoginCredentialsI): Observable<boolean> {
        if (credentials.type == 'token') {
            this.authData.userName = null;
            this.authData.password = null;
            this.tokenObject = credentials.tokenObject;
            this.oauthIssuer = credentials.issuer;
        } else {
            this.authData.rememberDevice = credentials.rememberDevice;
            this.authData.code2fa = credentials.code2fa;
            this.authData.userName = credentials.username;
            this.authData.password = credentials.password;
            this.authData.keepMeLoggedIn = credentials.keepMeLoggedIn;
            this.tokenObject = null;
            this.oauthIssuer = null;
        }

        return this.login().pipe(tap({
            next: () => {
                if (credentials.type == 'token' && credentials.issuer != 'SpiceCRM') {
                    localStorage.setItem('OAuth-Issuer', credentials.issuer);
                    localStorage.setItem('OAuth-Username', credentials.username ?? this.session.authData.userName);
                }
            },
            error: () => {
                if (credentials.type == 'token' && credentials.issuer == localStorage.getItem('OAuth-Issuer')) {
                    localStorage.removeItem('OAuth-Issuer');
                    localStorage.removeItem('OAuth-Username');
                }
            }
        }));
    }

    /**
     * logs into the backend
     */
    public login(refresh: boolean = true): Observable<boolean> {

        let loginSuccess = new Subject<any>();

        let loginUrl: string = this.configurationService.getBackendUrl() + '/authentication/login';

        let onBehalfOfUser: string = null;
        const impersonating = this.authData.userName && this.authData.userName.indexOf('#as#') > 0;

        // the owner's credentials stay in authData; the target to impersonate goes in the x-on-behalf-of header
        if (impersonating && this.authData.userName && this.authData.password) {
            const [ownerUser, targetUser] = this.authData.userName.split("#as#");
            onBehalfOfUser = targetUser;
            this.authData.userName = ownerUser;
        }

        const headers = this.generateLoginHeaders(this.authData.password, this.authData.userName, this.tokenObject, onBehalfOfUser);

        this.http.get(loginUrl, { headers })
            .subscribe({
                next: (res: any) => {
                    if (res.result == false) {
                        this.toast.sendToast('error authenticating', 'error', res.error);
                    }

                    let response = res;

                    // stores the initial login oauth issuer name in the browser session so that reloading the page does not lose this info for the global relogin
                    if (!this.session.authData.sessionId) {
                        sessionStorage.setItem('Session-OAuth-Issuer', this.oauthIssuer);
                    }

                    this.session.authData.sessionId = response.id;
                    this.session.authData.userId = response.userid;
                    this.session.authData.companycode_id = response.companycode_id;
                    this.session.authData.parent_id = response.parent_id;
                    this.session.authData.parent_type = response.parent_type;
                    this.session.authData.tenant_id = response.tenant_id;
                    this.session.authData.tenant_name = response.tenant_name;
                    this.session.authData.tenant_accepted_legal_notice = response.tenant_accepted_legal_notice;
                    this.session.authData.tenant_wizard_completed = response.tenant_wizard_completed;
                    this.session.authData.userName = response.user_name;
                    this.session.authData.email = response.email;
                    this.session.authData.admin = response.admin;
                    this.session.authData.can_be_admin = response.can_be_admin;
                    this.session.authData.impersonated = response.impersonated;
                    this.session.authData.impersonating_user_name = response.impersonating_user_name;
                    this.session.authData.can_impersonate = response.can_impersonate;
                    this.session.authData.issuer = response.issuer;
                    this.session.authData.dev = response.dev;
                    this.session.authData.portalOnly = response.portal_only;
                    this.session.authData.googleToken = response.access_token;
                    this.session.authData.obtainGDPRconsent = response.obtainGDPRconsent;
                    this.session.authData.canchangepassword = response.canchangepassword;
                    this.session.authData.is_api_user = response.is_api_user;
                    this.session.authData.user = this.modelutilities.backendModel2spice('Users', response.user);
                    this.session.authData.orgunit = response.orgunit ?? null;

                    if(response.parent){
                        this.session.authData.parent = this.modelutilities.backendModel2spice(response.parent_type, response.parent);
                    }

                    this.session.storeToken(this.authData.keepMeLoggedIn);

                    sessionStorage[btoa(this.session.authData.sessionId + ':backendurl')] =
                        btoa(this.configurationService.getBackendUrl());

                    // broadcast that we have a login
                    this.broadcast.broadcastMessage('login');

                    // load the UI
                    this.load(refresh);

                    loginSuccess.next(true);
                    loginSuccess.complete();
                },
                error: (err: any) => {
                    switch (err.status) {
                        case 401:
                        case 503:
                            loginSuccess.error(err.error.error);
                            break;
                        default:
                            this.toast.sendToast('Application Error', 'error', 'Error Authenticating');
                            loginSuccess.error(err.statusText);
                            break;
                    }
                    loginSuccess.complete();
                }
            });

        return loginSuccess.asObservable();
    }

    /**
     * generate login headers
     * @param password
     * @param username
     * @param tokenObject
     * @param onBehalfOfUser the username of the target user to impersonate, if any
     * @private
     */
    private generateLoginHeaders(password?: string, username?: string, tokenObject?: TokenObjectI, onBehalfOfUser?: string): HttpHeaders {

        /**
         * the headers to be passed in
         */
        let headers = new HttpHeaders();

        if (username && password) {

            headers = headers.set(
                'Authorization',
                'Basic ' + this.helper.encodeBase64(username + ':' + password)
            );

            if (!!this.authData.code2fa){
                headers = headers.set('code2fa', this.authData.code2fa);
            }

            if (!!this.session.deviceID){
                headers = headers.set('device-id', this.session.deviceID);
            }

            if (!!this.authData.rememberDevice){
                headers = headers.set('remember-device', this.session.deviceID);
            }

            if (!!this.session.authData.tenant_id){
                headers = headers.set('tenant-id', this.session.authData.tenant_id);
            }

            if (!!onBehalfOfUser){
                headers = headers.set('x-on-behalf-of', onBehalfOfUser);
            }

        } else if (tokenObject) {
            headers = headers.set(
                'OAuth-Token',
                tokenObject.access_token
            ).set(
                'OAuth-Issuer',
                this.oauthIssuer
            ).set(
                'OAuth-Refresh-Token',
                tokenObject.refresh_token ?? ''
            ).set(
                'OAuth-Token-Valid-Until',
                tokenObject.valid_until ?? ''
            );

            if (!!this.session.authData.tenant_id){
                headers = headers.set('tenant-id', this.session.authData.tenant_id);
            }

        } else {
            throw new Error('Cannot Log In');
        }

        return headers;
    }

    /**
     * reload the load tasks while showing the reload progress modal, e.g. after the session admin mode changed
     */
    public reloadWithProgress(): Observable<boolean> {
        return this.modal.openModal('GlobalHeaderReloadModal', false).pipe(
            switchMap(reloadModalRef => this.loader.load().pipe(finalize(() => reloadModalRef.instance.self.destroy()))),
            tap(() => this.broadcast.broadcastMessage('loader.reloaded'))
        );
    }

    /**
     * generate the spice-reauth-* headers to re-authenticate the current user with the given credentials including the 2FA code
     * @param credentials
     */
    public generateReAuthHeaders(credentials: LoginCredentialsI): Record<string, string> {
        if (credentials.type == 'token') {
            return {'spice-reauth-token': credentials.tokenObject.access_token};
        }
        const headers: Record<string, string> = {'spice-reauth-password': this.helper.encodeBase64(credentials.password)};
        if (credentials.code2fa) {
            headers['spice-reauth-code2fa'] = credentials.code2fa;
        }
        return headers;
    }

    /**
     * logs back into the backend, a token relogin also sets the oauth issuer to the given issuer
     * @param password
     * @param tokenObject
     * @param issuer the issuer of the token
     */
    public relogin(password: string, tokenObject: TokenObjectI, issuer?: string): Observable<boolean> {
        let loginUrl: string = this.configurationService.getBackendUrl() + '/authentication/login';

        let loginSuccess = new Subject<boolean>();

        if (tokenObject) this.oauthIssuer = issuer;

        const headers = this.generateLoginHeaders(password, this.session.authData.userName, tokenObject);

        this.http.get(loginUrl, {headers})
            .subscribe({
                next: (res: any) => {
                    let response = res;
                    // the new session starts in its own admin mode, e.g. regular user although the expired one was switched to admin
                    const isAdminModeChanged = !!this.session.authData.admin !== !!response.admin;
                    this.session.authData.sessionId = response.id;
                    this.session.authData.admin = response.admin;
                    this.session.authData.can_be_admin = response.can_be_admin;

                    this.session.storeToken(this.authData.keepMeLoggedIn);

                    // resolve the promise
                    loginSuccess.next(true);
                    loginSuccess.complete();

                    // broadcast that we have a relogin
                    this.broadcast.broadcastMessage('relogin');

                    if (isAdminModeChanged) this.reloadWithProgress().subscribe();
                },
                error: (err: any) => {
                    switch (err.status) {
                        case 401:
                        case 503:
                            this.toast.sendToast(err.error?.error?.message, "error");
                            loginSuccess.error(err.error.error);
                            break;
                        default:
                            this.toast.sendToast('Application Error', 'error', 'Error Authenticating');
                            loginSuccess.error(err.statusText);
                            break;
                    }
                    loginSuccess.complete();
                }
            });
        return loginSuccess.asObservable();
    }

    /**
     * renew the password for the current user
     *
     * @param newPassword
     */
    public renewPassword(newPassword) {
        let renewUrl: string = this.configurationService.getBackendUrl() + '/user/password/change';

        /**
         * the headers to be passed in
         */
        if (this.authData.userName && this.authData.password) {
            let headers = new HttpHeaders();
            headers = headers.set(
                'Authorization',
                'Basic ' + this.helper.encodeBase64(this.authData.userName + ':' + this.authData.password)
            );
            this.http.post(renewUrl, {newpwd: newPassword}, {headers}).subscribe({
                next: res => {
                    // do nmothing
                }
            });
        }
    }

    /**
     * starts the loaded upon successful login
     */
    public load(refresh: boolean = true) {
        this.loader.load(refresh).subscribe((val) => {
            this.redirect(val);
        });
    }

    public redirect(val) {
        if (val === true) {
            this.session.authData.loaded = true;
            this.broadcast.broadcastMessage('login.loaded');

            // clear all toasts
            this.toast.clearAll();

            // see if we came from a logout and go back or go to home
            if (this.redirectUrl) {
                this.router.navigate([this.redirectUrl]);
                this.redirectUrl = '';
            } else {
                // this.router.navigate(['/module/Home']);
                this.router.navigate(['/']);
            }
        }
    }

    /**
     * closes the current session on the backend, removes everything the browser holds for it and reloads the app with the session of the impersonated user
     * @param userId id of the user to be impersonated
     */
    public impersonate(userId: string): Observable<void> {
        const keepMeLoggedIn = !!localStorage.getItem('OAuth-Token');
        const tenantId = this.session.authData.tenant_id;

        return this.backend.postRequest(`authentication/login/impersonate/${userId}`).pipe(
            map(response => {
                this.socket.disconnectAll();
                this.broadcast.broadcastMessage('logout');
                this.session.endSession();
                ['OAuth-Issuer', 'OAuth-Username', 'tenant-id'].forEach(key => localStorage.removeItem(key));
                this.storeService.clearAllDBs();

                this.session.authData.sessionId = response.id;
                this.session.authData.tenant_id = tenantId;
                this.session.storeToken(keepMeLoggedIn);

                window.location.reload();
            })
        );
    }

    /**
     * logs out from the backend and cleans up all data internally
     * broadcasts a an ebvenmt that sevrices can subscriber and listen to to cleanup and data that might occur
     */
    public logout(localonly: boolean = false) {

        this.loggedOut = true;

        // check if we shoudl also logout on the server
        if(!localonly) {
            this.backend.deleteRequest('authentication/login', {session_id: this.session.authData.sessionId});
        }
        this.session.endSession();
        this.loader.reset();

        // disconnect all sockets
        this.socket.disconnectAll();

        // broadcast that the user loged out
        this.broadcast.broadcastMessage('logout');

        if (!this.isPageKeptOnLogout) this.router.navigate(['/login']);
    }
}

// tslint:disable-next-line:max-classes-per-file
@Injectable({
    providedIn: 'root'
})
export class loginCheck  {
    constructor(public login: loginService, public session: session, public modal: modal, public router: Router, public loader: loader, private metadata: metadata) {
    }

    public canActivate(route, state) {
        if (!this.session || !this.session.authData.sessionId) {
            if (state.url != '/') {
                this.login.redirectUrl = state.url;
            }
            this.metadata.initialRouteUrl = state.url;
            this.router.navigate(['/login']);
            return false;
        } else {
            return true;
        }
    }
}
