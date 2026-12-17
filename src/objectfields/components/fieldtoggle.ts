import {Component, OnInit, ChangeDetectionStrategy} from "@angular/core";
import {fieldGeneric} from "./fieldgeneric";
import {model} from "../../services/model.service";
import {Router} from "@angular/router";
import {view} from "../../services/view.service";
import {language} from "../../services/language.service";
import {metadata} from "../../services/metadata.service";
import {modal} from "../../services/modal.service";

@Component({
    selector: 'field-toggle',
    templateUrl: '../templates/fieldtoggle.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

/**
 * renders checkbox toggle in a field
 */

export class fieldToggle extends fieldGeneric implements OnInit{

    /**
     * holds the current user id
     * @private
     */
    private currentUser: string = '';

    /**
     * holds the assigned_user_id
     * @private
     */
    private assignedUser: string = '';

    /**
     * holds the created by user id
     * @private
     */
    private createdBy: string = '';

    constructor(
        public model: model,
        public view: view,
        public language: language,
        public metadata: metadata,
        public router: Router,
        public modal: modal,
    ) {
        super(model, view, language, metadata, router);
    }

    public ngOnInit(): void {
        this.currentUser = this.metadata.session.authData.user.id;
        this.currentUser = this.model.data.assigned_user_id;

        // check if are in edit mode
        if(this.model.isNew) {
            this.createdBy = this.model.data.created_by_id;
        } else {
            this.createdBy = this.model.data.created_by;
        }
    }

    /**
     * manages visibility of the toggle
     * default: visible if the current_user is the created_by user of the bean
     * visibility for assigned_user can be set up in the field config
     * @return boolean
     */
    get hidden(): boolean {
        if (this.fieldconfig.acl && !this.model.checkAccess(this.fieldconfig.acl)) {
            return true;
        }
        if (this.fieldconfig.assignedUserAccess) {
            return this.currentUser !== this.assignedUser;
        }
        return this.currentUser !== this.createdBy;
    }

    /**
     * disables the field
     * @return boolean
     * */
    get disabled(): boolean {
        return !this.model.checkAccess('edit') && !this.relatedmodels?.canEditRelationshipMappedField(this.fieldname, this.model);
    }

    /**
     * sets the new field value
     * @param value
     */
    public setValue(value: boolean): void {
        this.model.setField(this.fieldname, value);

        // allow to save automatically only if configured
        if(this.fieldconfig.autoSave) this.save();
    }

    /**
     * saves the new field value
     */
    public save() {
        let updateEmitter = this.modal.await('LBL_UPDATING');

        this.model.save(true).subscribe({
            next: (data) => {
                updateEmitter.emit(true);
            }, error: () => {
                updateEmitter.emit(true);
            }, complete: () => {
                updateEmitter.emit(true);
            }
        });
    }

}