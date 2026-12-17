/**
 * @module ObjectFields
 */
import {Component, ElementRef, Renderer2, ViewChild, ViewContainerRef, OnInit, SkipSelf, ChangeDetectionStrategy} from '@angular/core';
import {Router} from '@angular/router';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {backend} from '../../services/backend.service';
import {toast} from '../../services/toast.service';
import {language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';
import {broadcast} from '../../services/broadcast.service';
import {fieldGeneric} from './fieldgeneric';
import {modal} from '../../services/modal.service';


@Component({
    selector: 'field-parent',
    templateUrl: '../templates/fieldparent.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldParent extends fieldGeneric implements OnInit {
    public clickListener: any;

    public parentTypeSelectOpen: boolean = false;
    public parentSearchOpen: boolean = false;
    public parentSearchTerm: string = '';

    public recentItems: any[] = [];

    public parentTypes: string[] = [];

    constructor(
        public model: model,
        public view: view,
        public backend: backend,
        public toast: toast,
        public broadcast: broadcast,
        public language: language,
        public metadata: metadata,
        public router: Router,
        public elementRef: ElementRef,
        public renderer: Renderer2,
        public modal: modal
    ) {
        super(model, view, language, metadata, router);

        // subscriber to the broadcast when new model is added from the model
        this.broadcast.message$.subscribe(message => this.handleMessage(message));
    }

    get parentIdField() {
        let fielddefs = this.metadata.getFieldDefs(this.model.module, this.fieldname);
        return this.fieldconfig.parentIdField ? this.fieldconfig.parentIdField : (fielddefs?.id_name ? fielddefs.id_name : 'parent_id');
    }

    get parentTypeField() {
        let fielddefs = this.metadata.getFieldDefs(this.model.module, this.fieldname);
        return this.fieldconfig.parentTypeField ? this.fieldconfig.parentTypeField : (fielddefs?.type_name ? fielddefs.type_name : 'parent_type');
    }

    get parentName() {
        return this.model.getField(this.fieldname);
    }

    get parentType() {
        return this.model.getField(this.parentTypeField);
    }

    get parentId() {
        return this.model.getField(this.parentIdField);
    }

    get displayModuleIcon() {
        return !this.fieldconfig.hidemoduleicon;
    }

    public ngOnInit() {
        super.ngOnInit();
        // determine the valid types
        this.determineParentTypes();
        // initialize the parenttype
        if (this.view.isEditMode() && (!this.model.getField(this.parentTypeField) || this.model.getField(this.parentTypeField) == '')) {
            // check if we have a parent
            if(this.model.parentmodel && this.parentTypes.indexOf(this.model.parentmodel.module) >= 0){
                this.model.setFields({
                    [this.parentTypeField]: this.model.parentmodel.module,
                    [this.parentIdField]: this.model.parentmodel.id,
                    [this.fieldname]: this.model.parentmodel.getField('summary_text')
                });
            } else {
                this.model.setField(this.parentTypeField, this.parentTypes[0], false);
            }

        }

    }

    /**
     * gets a style for the dropdown that sets it to the middle and to the full width of the dropdown box
     */
    get dropdownStyle(){
        let rect = this.elementRef.nativeElement.getBoundingClientRect();
        return {
            'max-width': 'initial',
            'left': 'initial',
            'width': (rect.width - 5) + 'px',
            'right': '-' + (rect.width / 2  - 5) + 'px'
        }
    }

    /**
     * handle the view mode change and set the parent type if it is not set yet
     * @param mode
     */
    public handleViewModeChange(mode) {
        if (mode == 'edit' && this.view.editfieldid && this.view.editfieldid == this.fieldid) {
            this.setFocus();
        }

        if (mode == 'edit' && (!this.model.getField(this.parentTypeField) || this.model.getField(this.parentTypeField) == '')) {
            this.model.setField(this.parentTypeField, this.parentTypes[0]);
        }
    }


    /**
     * get the valid parent types from the metadata or the field config
     */
    public determineParentTypes() {
        let parenttypes = [];
        if (this.fieldconfig.parenttypes) {
            parenttypes = this.fieldconfig.parenttypes.replace(/\s/g, '').split(',');
        } else if(this.field_defs.parent_modules){
            parenttypes = this.field_defs.parent_modules;
        }

        if (!this.fieldconfig.sortbyparenttypes){
            parenttypes.sort((a, b) => this.language.getModuleName(a).toLowerCase() > this.language.getModuleName(b).toLowerCase() ? 1 : -1);
        }
        this.parentTypes = parenttypes;
    }

    public handleMessage(message: any) {
        if (message.messagedata.reference) {
            switch (message.messagetype) {
                case 'model.save':
                    if (this.fieldid === message.messagedata.reference) {
                        // clear the searchterm
                        this.parentSearchTerm = '';

                        // set the model
                        let modelFields: any = {};
                        modelFields[this.parentIdField] = message.messagedata.data.id;
                        modelFields[this.fieldname] = message.messagedata.data.summary_text;
                        this.model.setFields(modelFields, true);
                    }
                    break;
            }
        }
    }

    public onClick(event: MouseEvent): void {
        const clickedInside = this.elementRef.nativeElement.contains(event.target);
        if (!clickedInside) {
            this.closePopups();
        }
    }

    public closePopups() {
        if (this.model.getField(this.parentIdField)) {
            this.parentSearchTerm = '';
        }

        this.parentSearchOpen = false;
        this.parentTypeSelectOpen = false;

        this.clickListener();
    }

    public setParent(parent) {
        this.model.setField(this.fieldname, parent.text);
        this.model.setField(this.parentIdField, parent.id);
        if (this.fieldconfig.executeCopyRules == 2) {
            this.executeCopyRules(parent.id);
        } else if (this.fieldconfig.executeCopyRules == 1) {
            this.modal.confirm(this.language.getLabel('MSG_COPY_DATA', '', 'long'), this.language.getLabel('MSG_COPY_DATA')).subscribe(answer => answer && this.executeCopyRules(parent.id));
        }
    }


    /**
     * if config is set the copy rules are evaluated and data from the related record is copied to the current one
     *
     * @param idRelated the related id
     */
    public executeCopyRules(idRelated) {
        let awaitStopper = this.modal.await('LBL_LOADING');
        this.backend.get(this.parentType, idRelated).subscribe(
            (response: any) => {
                let relateModel = {
                    module: this.parentType,
                    id: response.id,
                    data: response
                };
                this.model.executeCopyRulesParent(relateModel);
                awaitStopper.emit();
            },
            () => {
                this.toast.sendToast('ERR_LOADING_RECORD', 'error');
                awaitStopper.emit();
            });
    }

    public toggleParentTypeSelect() {
        this.parentTypeSelectOpen = !this.parentTypeSelectOpen;
        this.parentSearchOpen = false;
    }

    public setParentType(parentType) {
        this.parentSearchTerm = '';

        this.model.setField(this.parentTypeField, parentType);
        this.parentTypeSelectOpen = false;
    }

    public clearParent() {
        if (this.fieldconfig.promptondelete) {
            this.modal.confirm(
                this.language.getLabelFormatted('LBL_PROMPT_DELETE_RELATIONSHIP', [this.language.getFieldDisplayName(this.model.module, this.fieldname, this.fieldconfig)], 'long'),
                this.language.getLabelFormatted('LBL_PROMPT_DELETE_RELATIONSHIP', [this.language.getFieldDisplayName(this.model.module, this.fieldname, this.fieldconfig)])
            ).subscribe(response => {
                if (response) {
                    this.removeRelated();
                }
            });
        } else {
            this.removeRelated();
        }
    }

    public removeRelated() {
        this.model.setField(this.fieldname, '');
        this.model.setField(this.parentIdField, '');
    }

    public openParentTypes() {
        this.parentTypeSelectOpen = true;
        this.parentSearchOpen = false;
        this.clickListener = this.renderer.listen('document', 'click', (event) => this.onClick(event));
    }

    public onFocusParent() {
        this.parentTypeSelectOpen = false;
        this.parentSearchOpen = true;
        this.clickListener = this.renderer.listen('document', 'click', (event) => this.onClick(event));
    }

    public searchWithModal() {
        this.parentSearchOpen = false;
        this.modal.openModal('ObjectModalModuleLookup').subscribe(selectModal => {
            selectModal.instance.module = this.parentType;
            selectModal.instance.multiselect = false;
            selectModal.instance.selectedItems.subscribe(items => {
                if (items.length) {
                    this.setParent({
                        id: items[0].id,
                        text: items[0].summary_text,
                        data: items[0]
                    });
                }
            });
            selectModal.instance.searchTerm = this.parentSearchTerm;
        });
    }

}
