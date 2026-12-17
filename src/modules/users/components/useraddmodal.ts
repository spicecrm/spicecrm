/**
 * @module ModuleUsers
 */
import {ChangeDetectorRef, Component, OnInit, SkipSelf, ViewChild, ViewContainerRef, ChangeDetectionStrategy} from "@angular/core";
import {model} from "../../../services/model.service";
import {modelutilities} from "../../../services/modelutilities.service";
import {view} from "../../../services/view.service";
import {language} from "../../../services/language.service";
import {toast} from "../../../services/toast.service";
import {backend} from "../../../services/backend.service";
import {Observable, Subject} from "rxjs";
import {metadata} from "../../../services/metadata.service";
import {configurationService} from "../../../services/configuration.service";
import {helper} from '../../../services/helper.service';

/**
 * @ignore
 */
declare var moment: any;

@Component({
    templateUrl: "../templates/useraddmodal.html",
    providers: [model, view],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class UserAddModal implements OnInit {
    @ViewChild("addcontainer", {read: ViewContainerRef, static: true}) public addcontainer: ViewContainerRef;
    public self: any;
    public informationFieldset: string;
    public profileFieldset: string;
    public hideGotoDetailButton: boolean = false;
    public response: Observable<object> = null;
    public responseSubject: Subject<any> = null;

    public password: string;
    public repeatPassword: string;
    public pwdCheck: RegExp = new RegExp("//");
    public userNameCheck: RegExp = new RegExp("^(?![_.])(?!.*[_.]{2})[@a-zA-Z0-9._-]{1,60}$");
    public pwdGuideline: string;
    public autogenerate: boolean = false;
    public sendBySystem: boolean = false;
    public forceReset: boolean = true;
    public externalAuthOnly: boolean = false;
    public showPassword: boolean = false;
    public saveTriggered: boolean = false;

    constructor(
        public language: language,
        public model: model,
        @SkipSelf() public parent: model,
        public modelutilities: modelutilities,
        public toast: toast,
        public backend: backend,
        public view: view,
        public cdr: ChangeDetectorRef,
        public metadata: metadata,
        public configuration: configurationService,
        public helper: helper
    ) {
        this.model.module = "Users";
        this.view.isEditable = true;
        this.view.setEditMode();
        this.responseSubject = new Subject<object>();
        this.response = this.responseSubject.asObservable();
    }

    get PwdFieldType() {
        return this.showPassword ? 'text' : 'password';
    }

    /**
     * the options the ngModel of the inputs is bound with, held as one object rather than
     * built on every check, which would hand NgModel a new input each cycle and make it set
     * the control up again
     */
    public readonly modelOptions: {updateOn: string} = {updateOn: 'change'};

    get passwordMsg() {
        if (this.pwdFieldEmpty) {
            return [{type: 'error', message: this.language.getLabel('MSG_INPUT_REQUIRED')}];
        } else if (this.pwdNotMatchGuide) {
            return [{type: 'error', message: this.language.getLabel('MSG_PWD_NOT_LEGAL')}];
        }
        return [];
    }

    get rePasswordMsg() {
        if (this.rePwdFieldEmpty) {
            return [{type: 'error', message: this.language.getLabel('MSG_INPUT_REQUIRED')}];
        } else if (this.rePwdNotSame) {
            return [{type: 'error', message: this.language.getLabel('MSG_PWDS_DONT_MATCH')}];
        }
        return [];
    }

    get pwdFieldEmpty() {
        return this.saveTriggered && !this.password;
    }

    get rePwdFieldEmpty() {
        return this.saveTriggered && !this.repeatPassword;
    }

    get pwdNotMatchGuide() {
        return !this.autoGenerate && this.password && !this.pwdCheck.test(this.password);
    }

    get rePwdNotSame() {
        return !this.autoGenerate && this.repeatPassword && this.password != this.repeatPassword;
    }

    get pwdFieldStyle() {
        return (!this.externalAuthOnly && (this.pwdFieldEmpty || this.pwdNotMatchGuide)) ? 'slds-has-error' : '';
    }

    get rePwdFieldStyle() {
        return (!this.externalAuthOnly && (this.rePwdFieldEmpty || this.rePwdNotSame)) ? 'slds-has-error' : '';
    }

    get hasError() {
        let isValid = true;
        if (!this.externalAuthOnly && !this.autoGenerate && this.pwdGuideline && this.pwdNotMatchGuide) {
            isValid = false;
        }
        if (!this.externalAuthOnly && !this.autoGenerate && (!this.password || this.rePwdNotSame)) {
            isValid = false;
        }

        if (!this.model.validate()) {
            isValid = false;
        }

        let userName = this.model.getField('user_name');

        if (userName && !this.userNameCheck.test(userName)) {
            this.model.setFieldMessage("error", this.language.getLabel("MSG_USERNAME_NOT_LEGAL"), "user_name", "validation");
            isValid = false;
        }
        return !isValid;
    }

    get autoGenerate() {
        return this.autogenerate;
    }

    set autoGenerate(value) {
        this.autogenerate = value;
        if ( value ) {
            this.password = this.helper.generatePassword(this.configuration.getCapabilityConfig('userpassword'));
            this.repeatPassword = this.password;
        }
    }

    public ngOnInit() {
        this.model.initialize(this.parent);
        this.model.setFields({
            UserType: "RegularUser",
            status: "Active",
        })
        this.getFieldSets();
        this.getPassInfo();
    }

    /**
     * set required channel fields for send credentials
     */
    public setSendCredentialsRequiredFields() {
        const config = this.configuration.getCapabilityConfig('userpassword');
        const channels = {sms: 'phone_mobile', email: 'user_email'};
        this.model.setFieldState(channels[config.sendPasswordChannel], 'required', this.sendBySystem && !this.externalAuthOnly);
        this.model.setFieldState(channels[config.sendUsernameChannel], 'required', this.sendBySystem && !this.externalAuthOnly);
    }

    public getFieldSets() {
        if(!this.profileFieldset && !this.informationFieldset) {
            let conf = this.metadata.getComponentConfig("UserAddModal", "Users");
            this.profileFieldset = conf && conf.profile ? conf.profile : this.profileFieldset;
            this.informationFieldset = conf && conf.information ? conf.information : this.informationFieldset;
        }
    }


    public toggleShowPassword() {
        this.showPassword = !this.showPassword;
    }

    public getPassInfo() {
        let extConf = this.configuration.getCapabilityConfig('userpassword');
        this.pwdCheck = new RegExp(extConf.regex);

        let requArray = [];
        if(extConf.onelower) requArray.push(this.language.getLabel('MSG_PASSWORD_ONELOWER'));
        if(extConf.oneupper) requArray.push(this.language.getLabel('MSG_PASSWORD_ONEUPPER'));
        if(extConf.onenumber) requArray.push(this.language.getLabel('MSG_PASSWORD_ONENUMBER'));
        if(extConf.onespecial) requArray.push(this.language.getLabel('MSG_PASSWORD_ONESPECIAL'));
        if(extConf.minpwdlength) requArray.push(this.language.getLabel('MSG_PASSWORD_LENGTH') + ' ' + extConf.minpwdlength);

        this.pwdGuideline = requArray.join(', ');

    }

    public copyPassword() {
        navigator.clipboard.writeText(this.password);
        this.toast.sendToast(this.language.getLabel("MSG_PASSWORD_COPIED"), "success");
    }

    public cancel() {
        this.responseSubject.next(false);
        this.responseSubject.complete();
        this.self.destroy();
    }

    public save(goDetail: boolean = false) {
        this.saveTriggered = true;
        if (this.hasError) {
            return;
        }

        this.model.setFields({
            system_generated_password: this.externalAuthOnly ? false : this.autoGenerate,
            pwd_last_changed: new moment(),
            external_auth_only: this.externalAuthOnly
        });

        const saveData = {
            ...this.modelutilities.spiceModel2backend("Users", this.model.data),
            credentials: {
                newPassword: this.password,
                forceReset: this.forceReset,
                sendBySystem: this.sendBySystem,
            }
        };

        this.backend.postRequest("module/Users/" + this.model.id, {}, saveData)
            .subscribe({
                next: (response) => {

                    this.toast.sendToast(this.language.getLabel("LBL_DATA_SAVED"), "success");

                    if (this.sendBySystem) {
                        this.toast.sendToast(this.language.getLabel("MSG_NEW_PASSWORD_EMAIL_SENT"), "success", "", 10);
                    }

                    for (let fieldName in response) {
                        if (response.hasOwnProperty(fieldName)) {
                            response[fieldName] = this.modelutilities.backend2spice("Users", fieldName, response[fieldName]);
                        }
                    }
                    this.model.setData(response);
                    this.model.endEdit();

                    // emit and complete the subject
                    this.responseSubject.next(true);
                    this.responseSubject.complete();

                    if(goDetail) this.model.goDetail();
                    this.self.destroy();


                },
                error: (resErr) => {
                    if (resErr.error.error.message) {
                        this.addcontainer.element.nativeElement.scrollTop = 0;
                        if (resErr.error.error.errorCode == 'duplicateUsername') {
                            this.model.setFieldMessage("error", resErr.error.error.message, "user_name", "validation");
                        }
                        if (resErr.error.error.errorCode == 'duplicateEmail1') {
                            this.model.setFieldMessage("error", resErr.error.error.message, "user_email", "validation");
                            this.model.setFieldMessage("error", resErr.error.error.message, "email1", "validation");
                        }
                    }
                }
                });
    }
}
