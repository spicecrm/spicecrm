/**
 * @module ObjectComponents
 */

import {ChangeDetectionStrategy, Component, DestroyRef, inject, OnInit, signal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {metadata} from '../../services/metadata.service';
import {model} from '../../services/model.service';
import {territories} from '../../services/territories.service';
import {AdministrationTabConfigI} from '../interfaces/objectcomponents.interfaces';

/**
 * administration panel of a record: territories, additional users, the assigned user and org unit, created and modified by
 */
@Component({
    selector: 'object-record-administration-tab',
    templateUrl: '../templates/objectrecordadministrationtab.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectRecordAdministrationTab implements OnInit {

    /**
     * the componentconfig, set by the dynamic component that renders the tab
     */
    public componentconfig: AdministrationTabConfigI = {};

    /**
     * whether the tab is expanded
     */
    public expanded = signal<boolean>(true);

    /**
     * whether the module has an assigned user
     */
    public hasFieldAssignedUser = signal<boolean>(false);

    /**
     * whether the module has an assigned org unit
     */
    public hasFieldAssignedOrgunit = signal<boolean>(false);

    /**
     * whether the module is territory managed
     */
    public isTerritoryManaged = signal<boolean>(false);

    /**
     * whether the module manages multiple territories per record
     */
    public hasMultipleTerritories = signal<boolean>(false);

    /**
     * whether the module manages additional users per record
     */
    public hasMultipleUsers = signal<boolean>(false);

    /**
     * the fields the tab renders
     */
    public fields = {
        spiceacl_primary_territory: {field: 'spiceacl_primary_territory', fieldconfig: {}},
        spiceacl_territories_hash: {field: 'spiceacl_territories_hash', fieldconfig: {}},
        spiceacl_users_hash: {field: 'spiceacl_users_hash', fieldconfig: {}},
        assigned_user: {field: 'assigned_user', fieldconfig: {linkorgunit: false}},
        assigned_orgunit: {field: 'assigned_orgunit', fieldconfig: {fieldtype: 'linked', modulefilter: ''}},
        created_by_user: {field: 'created_by_user', fieldconfig: {fieldtype: 'modifiedby', field_date: 'date_entered'}},
        modified_by_user: {field: 'modified_by_user', fieldconfig: {fieldtype: 'modifiedby', field_date: 'date_modified'}}
    };

    /**
     * the metadata service
     */
    public metadata = inject(metadata);

    /**
     * the model of the record
     */
    public model = inject(model);

    /**
     * the territories service
     */
    public territories = inject(territories);

    /**
     * ends the subscription on the model data when the tab is destroyed
     */
    private destroyRef = inject(DestroyRef);

    /**
     * reads the module settings and links the assigned org unit to the assigned user
     */
    public ngOnInit(): void {
        this.expanded.set(!this.componentconfig.collapsed);

        this.hasFieldAssignedUser.set(!!this.metadata.hasField(this.model.module, 'assigned_user_id'));
        this.hasFieldAssignedOrgunit.set(!!this.metadata.hasField(this.model.module, 'assigned_orgunit_id'));
        this.isTerritoryManaged.set(!!this.territories.checkModuleManaged(this.model.module));
        this.hasMultipleTerritories.set(this.isTerritoryManaged() && this.territories.getModuleParamaters(this.model.module)?.multipleobjects == 1);
        this.hasMultipleUsers.set(this.metadata.getModuleDefs(this.model.module)?.acl_multipleusers == 1);

        if (this.hasFieldAssignedOrgunit() && !this.componentconfig.unlinkorgunit) {
            this.linkOrgunitToAssignedUser();
        }
    }

    /**
     * true when the componentconfig requires a model state the record is not in
     */
    get hidden(): boolean {
        return !!this.componentconfig.requiredmodelstate && !this.model.checkModelState(this.componentconfig.requiredmodelstate);
    }

    /**
     * keeps the assigned org unit read only while a user is assigned, the assigned user field sets it from the user's employee
     */
    private linkOrgunitToAssignedUser(): void {
        this.fields.assigned_user.fieldconfig.linkorgunit = true;
        this.updateOrgunitReadonly();
        this.model.data$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => this.updateOrgunitReadonly());
    }

    /**
     * makes the assigned org unit read only while a user is assigned
     */
    private updateOrgunitReadonly(): void {
        const orgunitState = this.model.fieldStates?.assigned_orgunit;
        if (orgunitState) orgunitState.readonly = !!this.model.getField('assigned_user_id');
    }
}
