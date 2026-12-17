/**
 * @module ModuleACL
 */
import {
  Component,
  ViewChild,
  ViewContainerRef,
  Input,
  OnChanges, SimpleChanges,
  ChangeDetectionStrategy
} from '@angular/core';
import {model} from '../../../services/model.service';
import {view} from '../../../services/view.service';
import {metadata} from '../../../services/metadata.service';
import {language} from '../../../services/language.service';
import {backend} from '../../../services/backend.service';
import {aclobjectsmanager} from "../services/aclobjectsmanager.service";
import {ACLModuleReference} from "../interfaces/aclinterfaces";

@Component({
    selector: 'aclobjects-manager-object',
    templateUrl: '../templates/aclobjectsmanagerobject.html',
    providers: [view],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ACLObjectsManagerObject implements OnChanges {

    /**
     * the id of the object
     */
    @Input() public objectid: string = '';

    /**
     * the status of the object
     */
    @Input() public objectstatus: string = '';

    /**
     * if we are loaded or not
     */
    public loaded: boolean = false;

    public tabs: any[] = [
        // {tab: 'details', label: 'LBL_DETAILS', component: 'ACLObjectsManagerObjectDetails'},
        // {tab: 'fieldvalues', label: 'LBL_FIELDVALUES', component: 'ACLObjectsManagerObjectFieldvalues'},
        // {tab: 'fieldcontrols', label: 'LBL_FIELDCONTROLS', component: 'ACLObjectsManagerObjectFields'},
        // {tab: 'territory', label: 'LBL_SPICEACLTERRITORY'}
    ];
    public activeTab: string = '';

    /**
     * one tab per acl reference of the acl type of the object, holding the conditions on the referenced record
     */
    public referenceTabs: {tab: string, title: string, reference: ACLModuleReference}[] = [];

    /**
     * the acl type the references were loaded for
     */
    private referenceTabsType: string = '';

    /**
     * the references of the acl type of the object, loaded once per type
     */
    private typeReferences: ACLModuleReference[] = [];

    @ViewChild('header', {read: ViewContainerRef, static: true}) public header: ViewContainerRef;

    constructor(public aclobjectsmanager: aclobjectsmanager, public metadata: metadata, public backend: backend, public model: model, public view: view, public language: language) {


        // get config
        let componentConfig = this.metadata.getComponentConfig('ACLObjectsManagerObject', this.model.module);
        if (componentConfig.componentset) {
            let componentsetObjects = this.metadata.getComponentSetObjects(componentConfig.componentset);
            for (let componentsetObject of componentsetObjects) {
                this.tabs.push({
                    tab: componentsetObject.id,
                    label: componentsetObject.componentconfig.name,
                    component: componentsetObject.component
                });

                // select the first one as active tab
                if (!this.activeTab) {
                    this.activeTab = componentsetObject.id;
                }
            }
        }
    }

    private setEditMode(){
        switch (this.model.getField('status')){
            case 'r':
                this.view.isEditable = false;
                this.view.setViewMode();
                break;
            default:
                this.view.isEditable = true;
                this.view.setEditMode();
                break;
        }
    }

    public switchTab(tab) {
        this.activeTab = tab;
    }

    public ngOnChanges(changes: SimpleChanges) {
        this.loaded = false;
        if (this.objectid || changes['objectid']) {
            this.model.id = this.objectid;
            this.model.initialize();

            let data = this.aclobjectsmanager.aclobjects.find(t => t.id == this.objectid);
            this.model.setData(data);

            // set the edit mode on the view
            this.setEditMode();

            if(this.view.isEditMode()) {
                this.model.startEdit();
            }

            this.loadReferenceTabs(this.model.getField('sysmodule_id'));

            this.loaded = true;
        } else if(changes['objectstatus']){
            // set the edit mode on the view
            this.setEditMode();

            if(this.view.isEditMode()) {
                this.model.startEdit();
            } else {
                this.model.cancelEdit();
            }
        }
    }

    /**
     * loads the acl references of the acl type once per type and shows a tab for the reference the object is set up for, none for an object on the record itself only
     * @param sysmoduleId
     */
    private loadReferenceTabs(sysmoduleId: string): void {
        if (this.activeTab.startsWith('reference_')) this.activeTab = this.tabs[0]?.tab ?? '';

        if (sysmoduleId == this.referenceTabsType) {
            this.buildReferenceTabs();
            return;
        }

        this.referenceTabsType = sysmoduleId;
        this.typeReferences = [];
        this.referenceTabs = [];
        if (!sysmoduleId) return;

        this.backend.getRequest('module/SpiceACLObjects/modules/' + sysmoduleId).subscribe((typedata: {authtypereferences?: ACLModuleReference[]}) => {
            // a response for a type the user has already left is dropped
            if (sysmoduleId != this.referenceTabsType) return;

            this.typeReferences = typedata.authtypereferences ?? [];
            this.buildReferenceTabs();
        });
    }

    /**
     * builds the tab of the reference the current object is set up for
     */
    private buildReferenceTabs(): void {
        const referenceId = this.model.getField('spiceaclmodulereference_id');
        this.referenceTabs = this.typeReferences.filter(reference => reference.id == referenceId).map(reference => ({
            tab: 'reference_' + reference.id,
            title: `${this.language.getModuleName(reference.module)} (${reference.linkname})`,
            reference
        }));
    }

    get canSave(){
        return this.model.isDirty();
    }

    public save() {
        this.model.save(true);
    }

}
