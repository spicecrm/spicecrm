/**
 * @module ObjectFields
 */
import {ChangeDetectionStrategy, Component, inject, Injector, OnInit, signal} from '@angular/core';
import {outputToObservable} from '@angular/core/rxjs-interop';
import {Observable, of} from 'rxjs';
import {catchError, distinctUntilChanged, map, shareReplay, switchMap, tap} from 'rxjs/operators';
import {fieldGeneric} from './fieldgeneric';
import {modal} from '../../services/modal.service';
import {backend} from '../../services/backend.service';
import {UserLinkDataI, UserLinkDisplayI, UserLinkRecordDataI} from '../interfaces/objectfields.interfaces';
import {AssignedOrgunitI} from '../../objectcomponents/interfaces/objectcomponents.interfaces';
import {ObjectModalUserLookup} from '../../objectcomponents/components/objectmodaluserlookup';

/**
 * the records loaded to display a linked user, shared by all linked user fields and kept for the session
 */
const loadedRecords = new Map<string, Observable<UserLinkRecordDataI | null>>();

/**
 * linked user field that shows the user as its parent object (e.g. the employee) and reassigns it through a modal picking the parent, with fieldconfig.linkorgunit also the org unit of the employee
 */
@Component({
    selector: 'field-linked-user',
    templateUrl: '../templates/fieldlinkeduser.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldLinkedUser extends fieldGeneric implements OnInit {

    /**
     * the field holding the id of the linked user
     */
    public relateIdField: string = '';

    /**
     * true when the current user may display the linked users
     */
    public isAuthorized: boolean = true;

    /**
     * the modules a user can be picked through: the parent modules of the user plus the user module itself, before limiting them to the ones in use
     */
    public userParentModules: string[] = [];

    /**
     * true when the current user may list at least one of the modules a user can be picked through, else the reassign button is disabled
     */
    public hasListableParentModules: boolean = false;

    /**
     * the record shown in place of the user: its parent object (e.g. the employee), or the user itself when it has no parent
     */
    public displayRecord = signal<UserLinkDisplayI | null>(null);

    /**
     * the fieldset the displayed record is rendered with, from the fieldLinkedUser config of its module
     */
    public displayFieldset = signal<string | undefined>(undefined);

    /**
     * the data of the displayed record for the fieldset, null without a fieldset or while it loads
     */
    public displayData = signal<UserLinkRecordDataI | null>(null);

    /**
     * the modal service
     */
    private modal = inject(modal);

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the injector the assign modal is opened with, so it shares the record's services
     */
    private injector = inject(Injector);

    /**
     * reads the id field of the link and the modules a user can be picked through
     */
    public ngOnInit(): void {
        super.ngOnInit();
        this.relateIdField = this.fielddefs.id_name;
        this.isAuthorized = this.metadata.canDisplayRelatedRecords('Users');
        this.userParentModules = [...(this.metadata.getFieldDefs('Users', 'parent_name')?.parent_modules ?? []), 'Users'];
        this.hasListableParentModules = this.userParentModules.some(module => this.metadata.checkModuleAcl(module, 'list'));

        this.subscriptions.add(
            this.model.data$.pipe(
                map(() => this.user),
                distinctUntilChanged((previous, current) => previous?.id == current?.id && previous?.parent_id == current?.parent_id),
                tap(user => this.setDisplayRecord(user)),
                switchMap(user => this.loadDisplayData(user))
            ).subscribe(data => this.displayData.set(data))
        );
    }

    /**
     * sets the record shown in place of the user and the fieldset it is rendered with
     * @param user
     */
    private setDisplayRecord(user: UserLinkDataI): void {
        let record: UserLinkDisplayI | null = null;
        if (user?.id) {
            record = user.parent_type && user.parent_id
                ? {module: user.parent_type, id: user.parent_id, name: user.parent_name || user.full_name || user.user_name}
                : {module: 'Users', id: user.id, name: user.full_name || user.user_name};
        }
        this.displayRecord.set(record);
        this.displayFieldset.set(record ? this.metadata.getComponentConfig('fieldLinkedUser', record.module)?.fieldset : undefined);
        this.displayData.set(null);
    }

    /**
     * the data of the displayed record for its fieldset: the linked user itself, or its parent loaded once per session
     * @param user
     */
    private loadDisplayData(user: UserLinkDataI): Observable<UserLinkRecordDataI | null> {
        const record = this.displayRecord();
        if (!record || !this.displayFieldset()) return of(null);
        if (record.module == 'Users') return of(user as UserLinkRecordDataI);

        const key = `${record.module}/${record.id}`;
        if (!loadedRecords.has(key)) {
            loadedRecords.set(key, this.backend.getRequest(`module/${key}`).pipe(
                catchError(() => of(null)),
                shareReplay(1)
            ));
        }
        return loadedRecords.get(key);
    }

    /**
     * the linked user
     */
    get user(): UserLinkDataI {
        return this.model.getField(this.fieldname) ?? {};
    }

    /**
     * opens the lookup to pick a user through its parent object and assigns the picked user, only when the field is editable and a parent module may be listed; outside of editing the record is saved right away
     */
    public openAssignModal(): void {
        if (!this.isEditable() || !this.hasListableParentModules) return;

        this.loadUsedParentModules().pipe(
            switchMap(modules => this.modal.openStaticModal(ObjectModalUserLookup, true, this.injector).pipe(
                switchMap(ref => {
                    ref.instance.setParentModules(modules);
                    return outputToObservable(ref.instance.response);
                })
            )),
            switchMap(user => this.assignUser(user))
        ).subscribe();
    }

    /**
     * the modules a user can be picked through that active users are linked to and the current user may list, asked from the backend once per session; all of them when the request fails
     */
    private loadUsedParentModules(): Observable<string[]> {
        const cachedModules = this.configurationService.getData('usedUserParentModules') as string[] | false;
        const usedModules$ = cachedModules ? of(cachedModules) : this.backend.getRequest('module/Users/parentmodules').pipe(
            tap((modules: string[]) => this.configurationService.setVolatileData('usedUserParentModules', modules))
        );

        return usedModules$.pipe(
            map(usedModules => this.userParentModules.filter(module => usedModules.includes(module))),
            catchError(() => of(this.userParentModules)),
            map(modules => modules.filter(module => this.metadata.checkModuleAcl(module, 'list')))
        );
    }

    /**
     * assigns the user, with fieldconfig.linkorgunit also the org unit of its employee; outside of editing the record is saved right away
     * @param user
     */
    private assignUser(user: UserLinkDataI): Observable<boolean> {
        return (this.fieldconfig.linkorgunit ? this.loadUserOrgunit(user) : of(undefined)).pipe(
            switchMap(orgunit => {
                const isEditing = this.model.isEditing;
                if (!isEditing) this.model.startEdit();

                const fields = {[this.relateIdField]: user.id, [this.fieldname]: user};
                if (orgunit !== undefined) Object.assign(fields, {assigned_orgunit_id: orgunit?.id ?? '', assigned_orgunit: orgunit ?? {}});
                this.model.setFields(fields);

                return isEditing ? of(true) : this.model.save(true);
            })
        );
    }

    /**
     * loads the org unit of the user: the primary org unit of its employee as the backend resolves it, or the user's own one when it is no employee
     * @param user
     */
    private loadUserOrgunit(user: UserLinkDataI & {orgunit_id?: string, orgunit?: {name?: string}}): Observable<AssignedOrgunitI | null> {
        if (user.parent_type != 'Employees' || !user.parent_id) {
            return of(user.orgunit_id ? {id: user.orgunit_id, name: user.orgunit?.name ?? ''} : null);
        }

        return this.backend.getRequest(`module/Employees/${user.parent_id}`).pipe(
            switchMap((employee: {orgunit_id?: string}) => employee?.orgunit_id ? this.backend.getRequest(`module/OrgUnits/${employee.orgunit_id}`) : of(null)),
            map((orgunit: AssignedOrgunitI | null) => orgunit?.id ? {id: orgunit.id, name: orgunit.name} : null)
        );
    }
}
