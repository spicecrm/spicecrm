/**
 * @module ModuleSpiceUrls
 */
import {Component, inject, ChangeDetectionStrategy} from '@angular/core';
import {language} from "../../../services/language.service";
import {configurationService} from "../../../services/configuration.service";
import {backend} from "../../../services/backend.service";
import {toast} from "../../../services/toast.service";
import {model} from "../../../services/model.service";

/**
 * Display edit fields for spice url
 */
@Component({
    selector: 'spice-urls-edit-modal',
    templateUrl: '../templates/spiceurlseditmodal.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SpiceUrlsEditModal {
    /**
     * passed from the modal trigger
     */
    public url: any = {};

    /**
     * holds the local input data to update the original url after save
     */
    public inputData: {url?: string, url_name?: string, description?: string, icon?: string} = {};

    /**
     * holds references of self to destroy the modal
     */
    public self: any = {};

    /**
     * the configuration service
     */
    public configurationService = inject(configurationService);

    /**
     * sends the notifications on save
     */
    public toast = inject(toast);

    /**
     * resolves the labels for the toasts
     */
    public language = inject(language);

    /**
     * the model of the record the url is linked to
     */
    public model = inject(model);

    /**
     * handles the save request
     */
    public backend = inject(backend);

    /**
     * close the modal
     */
    public close(): void {
        this.self.destroy();
    }

    /**
     * save the url changes
     */
    public save(): void {
        const body = {
            description: this.inputData.description,
            url_name: this.inputData.url_name ? this.inputData.url_name : '',
            icon: this.inputData.icon ? this.inputData.icon : ''
        };

        this.backend.postRequest('common/spiceurls/' + this.url.id, {}, body).subscribe({
            next: (res) => {
                if (!!res && !!res.success) {

                    if (this.inputData.description != this.url.description) {
                        this.url.description = this.inputData.description;
                    }
                    if (this.inputData.url_name != this.url.url_name) {
                        this.url.url_name = this.inputData.url_name;
                    }
                    if (this.inputData.icon != this.url.icon) {
                        this.url.icon = this.inputData.icon;
                    }

                    this.toast.sendToast(this.language.getLabel('LBL_DATA_SAVED'), 'success');
                } else {
                    this.toast.sendToast(this.language.getLabel('ERR_FAILED_TO_EXECUTE'), 'error');
                }
                this.self.destroy();
            }, error: () => {
                this.toast.sendToast(this.language.getLabel('ERR_NETWORK'), 'error');
                this.self.destroy();
            }
        });
    }
}
