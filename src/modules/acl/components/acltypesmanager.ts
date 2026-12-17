/**
 * @module ModuleACL
 */
import {Component, ElementRef, ViewChild, ViewContainerRef, ChangeDetectionStrategy, signal} from '@angular/core';
import {modelutilities} from '../../../services/modelutilities.service';
import {backend} from '../../../services/backend.service';
import {ACLAction, ACLType} from "../interfaces/aclinterfaces";
import {modal} from "../../../services/modal.service";

/**
 * renders theACL types Manager as part of the admin section
 */
@Component({
    selector: 'acl-types-manager',
    templateUrl: '../templates/acltypesmanager.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ACLTypesManager {

    @ViewChild('managercontent', {read: ViewContainerRef, static: true})

    public elementmanagercontent: ViewContainerRef;
    public activeType: ACLType = {
        acltype: undefined,
        aclactions: [],
        aclfields: [],
        acllinks: [],
        eligiblelinks: [],
        aclreferences: [],
        eligiblereferences: []
    };
    public activeModule: string = '';

    /**
     * the tabs of the configuration of the selected acl type
     */
    public tabs: {tab: 'fields' | 'links' | 'references' | 'actions', label: string}[] = [
        {tab: 'fields', label: 'LBL_FIELDS'},
        {tab: 'links', label: 'LBL_LINKEDACCESSTYPES'},
        {tab: 'references', label: 'LBL_ACL_REFERENCES'},
        {tab: 'actions', label: 'LBL_ACTIONS'}
    ];

    /**
     * the tab shown for the selected acl type
     */
    public activeTab = signal<'fields' | 'links' | 'references' | 'actions'>('fields');

    /**
     * the number of user access links of the selected acl type, kept current while links are added and deleted
     */
    public linkCount = signal<number>(0);

    /**
     * the number of references of the selected acl type, kept current while references are added and deleted
     */
    public referenceCount = signal<number>(0);

    constructor(public backend: backend, public modal: modal, public elementRef: ElementRef) {

    }

    public setType(acltype) {
        this.activeType.acltype = acltype
        this.activeType.aclfields =  [];
        this.activeType.aclactions = [];
        this.activeType.acllinks = [];
        this.activeType.eligiblelinks = [];
        this.activeType.aclreferences = [];
        this.activeType.eligiblereferences = [];
        this.linkCount.set(0);
        this.referenceCount.set(0);

        let awaitModal = this.modal.await('LBL_LOADING')
        this.backend.getRequest('module/SpiceACLObjects/modules/'+acltype.id).subscribe({
            next: (typedata) => {
                this.activeType.aclfields = typedata.authtypefields ? typedata.authtypefields : [];
                this.activeType.aclactions = typedata.authtypeactions;
                this.activeType.acllinks = typedata.authtypelinks ?? [];
                this.activeType.eligiblelinks = typedata.eligiblelinks ?? [];
                this.activeType.aclreferences = typedata.authtypereferences ?? [];
                this.activeType.eligiblereferences = typedata.eligiblereferences ?? [];
                this.linkCount.set(this.activeType.acllinks.length);
                this.referenceCount.set(this.activeType.aclreferences.length);

                // sort the arrays
                this.sortType();

                // close the modal
                awaitModal.emit(true)
            },
            error: (e) => {
                awaitModal.emit(true);
            }
        });
    }



    public sortType() {
        this.activeType.aclfields.sort((a, b) => {
            return a.name.localeCompare(b.name);
        });
        this.activeType.aclactions.sort((a, b) => {
            return a.action.localeCompare(b.action)
        });
    }

}
