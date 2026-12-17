/**
 * @module AdminComponentsModule
 */
import {Component, OnInit, ChangeDetectionStrategy} from "@angular/core";
import {backend} from "../../services/backend.service";
import {modal} from "../../services/modal.service";
import {toast} from "../../services/toast.service";
import {language} from "../../services/language.service";
import {view} from "../../services/view.service";
import {configurationService} from "../../services/configuration.service";

/**
 * render the default preferences modal
 */
@Component({
    selector: 'administration-default-preferences',
    templateUrl: '../templates/administrationdefaultpreferences.html',
    providers: [view],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class AdministrationDefaultPreferences implements OnInit {

    /**
     * the id of the admin component
     */
    public admincomponentid: string = null;

    /**
     * holds the loaded preferences
     * @private
     */
    public preferences: any = {};

    constructor(public backend: backend,
                public toast: toast,
                public language: language,
                public configuration: configurationService,
                public view: view,
                public modal: modal) {
    }

    public ngOnInit() {
        this.loadPreferences();
    }

    /**
     * load default preferences from backeend
     * @private
     */
    public loadPreferences() {
        const loadingModal = this.modal.await('LBL_LOADING');

        this.backend.getRequest(`configuration/configurator/editor/${this.admincomponentid}`).subscribe(data => {
            this.preferences = data;
            loadingModal.emit();
            loadingModal.complete();
        });
    }

    /**
     * save changes
     * @private
     */
    public save() {
        const loadingModal = this.modal.await('LBL_SAVING_DATA');

        this.backend.postRequest(`configuration/configurator/editor/${this.admincomponentid}`, [], { config: this.preferences }).subscribe(data => {
            this.configuration.reloadTaskData('defaultuserpreferences');
            this.toast.sendToast(this.language.getLabel('LBL_DATA_SAVED'), 'success');
            this.view.setViewMode();
            loadingModal.emit();
            loadingModal.complete();
        });

    }
}
