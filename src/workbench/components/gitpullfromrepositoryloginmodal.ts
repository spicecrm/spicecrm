import {Component, ComponentRef, ChangeDetectionStrategy} from '@angular/core';
import {ModalComponentI} from "../../objectcomponents/interfaces/objectcomponents.interfaces";
import {Subject} from "rxjs";

@Component({
    selector: 'git-pull-from-repository-login-modal',
    templateUrl: '../templates/gitpullfromrepositoryloginmodal.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class GitPullFromRepositoryLoginModal implements ModalComponentI {

    /**
     * reference of the modal wrapper, set by the modal service when opened
     */
    public self: ComponentRef<GitPullFromRepositoryLoginModal>;

    /**
     * emits the credentials to use for the git pull once confirmed
     */
    public credentials$ = new Subject<{username?: string, password?: string, token?: string}>();

    /**
     * details for logging in
     */
    public loginDetails: any = {
        username: '',
        password: '',
        token: '',
        loginOption: 'token'
    };

    /**
     * Regex for password
     */
    public pwRegexp: RegExp = new RegExp("(?=.*[a-z])(?=.*[A-Z])(?=.*[0-9])(?=.{6,})");
    public gitHubTokenRegexp: RegExp = new RegExp("^ghp_[a-zA-Z0-9]{36}$");
    public userRegexp: RegExp = new RegExp("^[a-zA-Z0-9-]+$");
    public emailRegexp: RegExp = new RegExp("^\\w+([.-]?\\w+)*@\\w+([.-]?\\w+)*(\\.\\w{2,3})+$");

    constructor() {
    }

    /**
     * close the modal
     */
    public close() {
        this.self.destroy();
    }

    /**
     * whether the entered token is valid
     */
    public get tokenValid(): boolean {
        return this.loginDetails.token.length > 0 && (this.gitHubTokenRegexp.test(this.loginDetails.token) || this.pwRegexp.test(this.loginDetails.token));
    }

    /**
     * whether the entered username is valid
     */
    public get usernameValid(): boolean {
        return this.userRegexp.test(this.loginDetails.username) || this.emailRegexp.test(this.loginDetails.username);
    }

    /**
     * whether the entered password is valid
     */
    public get passwordValid(): boolean {
        return this.loginDetails.password.length > 0 && this.pwRegexp.test(this.loginDetails.password);
    }

    /**
     * whether the currently selected login option has valid credentials entered
     */
    public get canSubmit(): boolean {
        return this.loginDetails.loginOption == 'token' ? this.tokenValid : (this.usernameValid && this.passwordValid);
    }

    /**
     * emit the credentials to the caller
     */
    public confirm() {
        if (!this.canSubmit) return;

        if (this.loginDetails.loginOption == 'token') {
            this.credentials$.next({token: this.loginDetails.token});
        } else {
            this.credentials$.next({username: this.loginDetails.username, password: this.loginDetails.password});
        }
        this.credentials$.complete();
        this.self.destroy();
    }
}
