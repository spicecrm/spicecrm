/**
 * @module ObjectComponents
 */
import {Component, Injector, OnInit, ChangeDetectionStrategy} from '@angular/core';
import {model} from "../../services/model.service";
import {modal} from "../../services/modal.service";
import {language} from "../../services/language.service";
import {metadata} from "../../services/metadata.service";

/**
 * opens the time capture panel on the record, where the user picks one of the planned activities they may book on
 */
@Component({
    selector: 'object-project-activity-track-time-icon',
    templateUrl: '../templates/objectprojectactivitytracktimeicon.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class ObjectProjectActivityTrackTimeIcon implements OnInit{

    public hidden: boolean = true;

    constructor(
        private model: model,
        private modal: modal,
        private metadata: metadata,
        public language: language,
        private injector: Injector
    ) {
    }

    public ngOnInit() {
        this.hidden = this.isHidden;
    }

    get isHidden(){
        // check that the user can create a finding
        if(!this.metadata.checkModuleAcl('ProjectActivities', 'create')) return true;

        // check that the module is defined as parent
        let findingFieldDefs = this.metadata.getFieldDefs('ProjectActivities', 'parent_name');
        if(!findingFieldDefs) return true;

        // if we find the module as parent return false
        if(findingFieldDefs.parent_modules.indexOf(this.model.module) >= 0) return false;

        return true;
    }

    /**
     * opens the capture panel, which reads the record of this view as the parent the booking is made from
     */
    public addProjectActivity() {

        // do nothing if Bean is being edited
        if (this.model.isEditing) return;
        this.modal.openModal('ProjectTimeCaptureModal', true, this.injector);
    }
}