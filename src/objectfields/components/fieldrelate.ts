/**
 * @module ObjectFields
 */
import {ChangeDetectorRef, Component, ElementRef, OnDestroy, OnInit, Signal, viewChild, ChangeDetectionStrategy} from '@angular/core';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {popup} from '../../services/popup.service';
import {modal} from '../../services/modal.service';
import {Router} from '@angular/router';
import {language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';
import {fieldGeneric} from './fieldgeneric';
import {backend} from '../../services/backend.service';
import {toast} from '../../services/toast.service';
import {relateFilter} from "../../services/interfaces.service";
import {modelutilities} from "../../services/modelutilities.service";
import {SystemDropdownTriggerDirective} from '../../directives/directives/systemdropdowntrigger';

@Component({
    selector: 'field-relate',
    templateUrl: '../templates/fieldrelate.html',
    providers: [popup],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldRelate extends fieldGeneric implements OnInit, OnDestroy {
    public relateIdField: string = '';
    public relateNameField: string = '';
    public relateType: string = '';
    public relateSearchOpen: boolean = false;
    public relateSearchTerm: string = '';
    public isAuthorized: boolean = true;

    /**
     * a relateFilter
     */
    public relateFilter: relateFilter;

    /**
     * the trigger of the lookup dropdown, which renders it outside of the field so that a modal or a scrollable panel
     * around the field cannot clip the list of results
     */
    private relateDropdown: Signal<SystemDropdownTriggerDirective> = viewChild(SystemDropdownTriggerDirective);

    constructor(
        public model: model,
        public view: view,
        public language: language,
        public metadata: metadata,
        public router: Router,
        public elementRef: ElementRef,
        public modal: modal,
        public backend: backend,
        public toast: toast,
        public modelutilities: modelutilities,
        public cdref: ChangeDetectorRef
    ) {
        super(model, view, language, metadata, router);
    }

    /**
     * returns if an icon shoudl be displayed
     */
    get displayicon() {
        return this.fieldconfig.displayicon ? true : false;
    }

    /**
     * retuns if add is disabled for the relate dorpdown
     */
    get disableadd() {
        return this.fieldconfig.disableadd;
    }

    /**
     * determines if the recent hits shall be displayed
     */
    get disablerecent() {
        return this.fieldconfig.disablerecent ? true : false;
    }

    /**
     * determines if the latest search shall be displayed
     */
    get disablesearch() {
        return this.fieldconfig.disablesearch ? true : false;
    }

    /**
     * returns the currently set id;
     */
    get id() {
        return this.model.getField(this.relateIdField);
    }

    /**
     * true if the field may be edited: picking another related record also requires list on the related module
     * @param field
     */
    public isEditable(field: string = this.fieldname): boolean {
        return super.isEditable(field) && (!this.relateType || !!this.metadata.checkModuleAcl(this.relateType, 'list'));
    }

    public ngOnInit() {
        const fieldDefs = this.metadata.getFieldDefs(this.model.module, this.fieldname);
        this.relateIdField = fieldDefs.id_name;
        this.relateNameField = this.fieldname;
        this.relateType = fieldDefs.module;
        this.isAuthorized = this.metadata.canDisplayRelatedRecords(fieldDefs.module);
        this.handleRelateFIlterField();

    }

    /**
     * checks if we have a relate filter field and if yes sets the filter accordingly
     */
    public handleRelateFIlterField() {
        // check if we have a relate filter in the fieldconfig
        if (this.fieldconfig.relatefilterfield) {
            this.createRelateFilter();
            this.subscriptions.add(
                this.model.data$.subscribe(data => {
                    this.updateRelateFilter();
                })
            );

            /*
            this.subscriptions.add(
                this.model.data$.subscribe(data => {
                    this.cdref.detectChanges();
                })
            );
            */

        }
    }

    /**
     * creates the relate filter for the list service
     */
    public createRelateFilter() {
        let fieldDefs = this.metadata.getFieldDefs(this.model.module, this.fieldconfig.relatefilterfield);
        if (fieldDefs) {
            this.relateFilter = {
                module: (this.fieldconfig.relatedfiltermodule ? this.fieldconfig.relatedfiltermodule : this.relateType),
                relationship: this.fieldconfig.relatefilterrelationship,
                id: this.model.getField(fieldDefs.id_name),
                display: this.model.getField(this.fieldconfig.relatefilterfield),
                active: this.model.getField(fieldDefs.id_name) ? true : false,
                required: !!this.fieldconfig.relatedfilterrequired
            };
        }
    }

    /**
     * getter for the placeholder
     */
    get placeholder() {
        // check if we have a relate field and it is required
        if (this.relateFilter && this.fieldconfig.relatedfilterrequired) {
            let fieldDefs = this.metadata.getFieldDefs(this.model.module, this.fieldconfig.relatefilterfield);
            if (!this.model.getField(fieldDefs.id_name)) {
                return this.language.getLabelFormatted('LBL_SELECT_FIELD_FIRST', [this.language.getFieldDisplayName(this.model.module, this.fieldconfig.relatefilterfield)]);
            }
        }

        // return default placeholder
        return this.language.getModuleCombinedLabel('LBL_SEARCH', this.relateType);
    }

    /**
     * returns if the relate filter is required
     */
    get relatedfilterrequired() {
        return this.fieldconfig.relatedfilterrequired;
    }

    /**
     * returns true to set the input to required when a relate filter is set
     */
    get disabled() {
        if (this.relateFilter && this.relatedfilterrequired) {
            let fieldDefs = this.metadata.getFieldDefs(this.model.module, this.fieldconfig.relatefilterfield);
            if (!this.model.getField(fieldDefs.id_name)) return true;
        }

        return false;
    }

    /**
     * updates the relate filter
     */
    public updateRelateFilter() {
        let fieldDefs = this.metadata.getFieldDefs(this.model.module, this.fieldconfig.relatefilterfield);
        this.relateFilter.id = this.model.getField(fieldDefs.id_name);
        this.relateFilter.display = this.model.getField(this.fieldconfig.relatefilterfield);

        // if this is required and id not set reset the field
        if (this.fieldconfig.relatedfilterrequired && !this.relateFilter.id && this.id) {
            this.removeRelated();
        }

        // toggle the active flag
        this.relateFilter.active = !!this.relateFilter.id ? true : false;
    }

    /**
     * closes all dropdowns that might be oipen and clears the searchterm
     */
    public closePopups() {
        if (this.model.getField(this.relateIdField)) {
            this.relateSearchTerm = '';
        }
        this.relateSearchOpen = false;
        this.closeDropdown();
    }

    /**
     * resets the field on the  model
     */
    public clearField() {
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

    /**
     * removes the related field
     */
    public removeRelated() {
        let fields = {};
        fields[this.relateNameField] = '';
        fields[this.relateIdField] = '';
        this.model.setFields(fields);
    }

    /**
     * open the recent items when the feld recievs the focus
     */
    public onFocus() {
        this.relateSearchOpen = true;
        this.openDropdown();
    }

    /**
     * hands the lookup dropdown to its trigger, which moves it out of the field and positions it against the input
     */
    private openDropdown(): void {

        const dropdown = this.relateDropdown();

        // the field focuses more than once while it looks something up, and the trigger moves the dropdown out of
        // the field when it opens it, which it must not do a second time
        if (!dropdown || dropdown.dropDownOpen) return;

        // the dropdown is only rendered while the field looks something up, so the trigger has to look for it again
        dropdown.setDropdownElement();
        dropdown.open();
    }

    /**
     * takes the lookup dropdown back into the field
     */
    private closeDropdown(): void {

        const dropdown = this.relateDropdown();

        if (dropdown?.dropDownOpen) dropdown.close();
    }

    /**
     * set the related item
     *
     * @param related the related record
     */
    public setRelated(related) {
        let newFields = {};
        newFields[this.relateIdField] = related.id;
        newFields[this.relateNameField] = related.text;
        this.model.setFields(newFields);
        if (this.fieldconfig.executeCopyRules == 2) {
            this.executeCopyRules(related.id);
        } else if (this.fieldconfig.executeCopyRules == 1) {
            this.modal.confirm(this.language.getLabel('MSG_COPY_DATA', '', 'long'), this.language.getLabel('MSG_COPY_DATA')).subscribe(answer => answer && this.executeCopyRules(related.id));
        }
        this.closePopups();
    }

    /**
     * if config is set the copy rules are evaluated and data from the related record is copied to the current one
     *
     * @param idRelated the related id
     */
    public executeCopyRules(idRelated) {
        let awaitStopper = this.modal.await('LBL_LOADING');
        this.backend.get(this.relateType, idRelated).subscribe(
            (response: any) => {
                let relateModel = {
                    module: this.relateType,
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

    /**
     * navigates to the related record
     */
    public goRelated() {
        // go to the record
        this.router.navigate(['/module/' + this.relateType + '/' + this.model.getField(this.relateIdField)]);
    }

    /**
     * opens a search modal
     */
    public searchWithModal() {
        this.relateSearchOpen = false;
        this.closeDropdown();
        this.modal.openModal('ObjectModalModuleLookup').subscribe(selectModal => {
            selectModal.instance.module = this.relateType;
            selectModal.instance.modulefilter = this.fieldconfig.modulefilter;
            selectModal.instance.filtercontext = this.handleFilterContext();
            selectModal.instance.multiselect = false;
            selectModal.instance.relatefilter = this.relateFilter;
            this.subscriptions.add(
                selectModal.instance.selectedItems.subscribe(items => {
                    if (items.length) {
                        this.setRelated({id: items[0].id, text: items[0].summary_text, data: items[0]});
                    }
                })
            );
            selectModal.instance.searchTerm = this.relateSearchTerm;
        });
    }

    /**
     * check on optional filtercontextdata
     * and return filtercontext object
     */
    public handleFilterContext(){
        if(this.fieldconfig.filtercontextdata){
            const filterContextConfig = this.fieldconfig.filtercontextdata.split(',');
            let filterContextData = {};
            filterContextConfig.forEach(key => {
                filterContextData[key] = this.modelutilities.spice2backend(this.model.module, key, this.model.getField(key));
            });
            return {id: this.model._id, module: this.model._module, data: filterContextData};
        }
        return {};
    }
}
