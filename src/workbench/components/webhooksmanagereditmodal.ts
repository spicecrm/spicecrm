/**
 * @module WorkbenchModule
 */
import {
  Component, ComponentRef, OnInit,
  ChangeDetectionStrategy
} from '@angular/core';
import {backend} from "../../services/backend.service";
import {language} from "../../services/language.service";
import {metadata} from "../../services/metadata.service";
import {modelutilities} from "../../services/modelutilities.service";
import {WebHookI} from "../interfaces/systemui.interfaces";
import {toast} from "../../services/toast.service";
import {Subject, Subscription} from "rxjs";
import {modal} from "../../services/modal.service";
import {relatedmodels} from "../../services/relatedmodels.service";
import {model} from "../../services/model.service";
import {WebHooksManager} from "./webhooksmanager";
import {HooksManager} from "./hooksmanager";

@Component({
    selector: 'web-hooks-manager-edit-modal',
    templateUrl: '../templates/webhooksmanagereditmodal.html',
    providers: [WebHooksManager, HooksManager],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class WebHooksManagerEditModal implements OnInit {

    public self: ComponentRef<WebHooksManagerEditModal>;

    public hooks: WebHookI[] = [];
    public events: string[] = ['create', 'update', 'delete'];

    /**
     * conditions for login details
     */
    public urlCondition: boolean = true;

    /**
     * Regex for password
     */
    public urlRegexp: RegExp = new RegExp("^https?:\\/\\/[a-zA-Z0-9._:-]+(\\/[a-zA-Z0-9._~:/?#\\[\\]@!$&'()*+,;=\\-]*)?$");

    /**
     * the array for the custom headers
     */
    public customHeaders: { name?: string, value?: string }[] = [];

    public newWebHook: WebHookI = {
        id: '',
        module: '',
        event: 'create',
        url: '',
        active: 1,
        send_data: false,
        modulefilter_id: '',
        fieldset_id: '',
        ssl_verifypeer: true,
        ssl_verifyhost: true,
        custom_headers: '',
    };
    public save$ = new Subject<WebHookI>();

    constructor(
        public backend: backend,
        public language: language,
        public metadata: metadata,
        public modelutilities: modelutilities,
        public toast: toast,
        public modal: modal,
        public WebHooksManager: WebHooksManager,
    ) {

    }

    public ngOnInit() {
        // parse the headers
        this.customHeaders = this.newWebHook.custom_headers ? JSON.parse(this.newWebHook.custom_headers) : [];
    }

    /**
     * close the modal
     */
    public close() {
        this.self.destroy();
    }

    public canSave() {
        this.urlCondition = this.newWebHook.url.length > 0 && this.urlRegexp.test(this.newWebHook.url);
        if (!this.newWebHook.module || !this.newWebHook.event || !this.newWebHook.url || !this.urlCondition) {
            return false;
        }
        return true;
    }

    /**
     * save web hook
     */
    public saveHook() {
        if (!this.newWebHook.id) {
            this.newWebHook.id = this.modelutilities.generateGuid();
        }

        // json stringify the headers
        this.newWebHook.custom_headers = JSON.stringify(this.customHeaders);

        const table = 'syswebhooks';
        let loadingModal = this.modal.await('LBL_LOADING');
        this.backend.postRequest(`configuration/configurator/${table}/${this.newWebHook.id}`, null, {config: this.newWebHook}).subscribe({
            next: () => {
                this.save$.next(this.newWebHook);
                this.save$.complete();
                loadingModal.emit(true);
                this.toast.sendToast('LBL_DATA_SAVED', 'success');
            }
        });
        this.self.destroy();
    }


    public addCustomHeader() {
        this.customHeaders.push({name: undefined, value: undefined})
    }

    public deleteCustomHeader(index) {
        this.customHeaders.splice(index, 1);
    }
}
