/**
 * @module ObjectComponents
 */
import {ChangeDetectionStrategy, Component, inject, output, signal} from '@angular/core';
import {Observable, of} from 'rxjs';
import {map} from 'rxjs/operators';
import {model} from '../../services/model.service';
import {modellist} from '../../services/modellist.service';
import {view} from '../../services/view.service';
import {backend} from '../../services/backend.service';
import {toast} from '../../services/toast.service';
import {ObjectModalModuleLookup} from './objectmodalmodulelookup';
import {ObjectListFilterI} from '../interfaces/objectcomponents.interfaces';
import {UserLinkDataI} from '../../objectfields/interfaces/objectfields.interfaces';

/**
 * lookup modal to pick a user through its parent object (e.g. the employee) or as a user without parent, the parent module is switched in the footer, emits the user of the picked record
 */
@Component({
    selector: 'object-modal-user-lookup',
    templateUrl: '../templates/objectmodaluserlookup.html',
    providers: [view, modellist, model],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectModalUserLookup extends ObjectModalModuleLookup {

    /**
     * emits the user of the picked record
     */
    public response = output<UserLinkDataI>();

    /**
     * the modules a user can be picked through, set by the component opening the modal
     */
    public parentModules = signal<string[]>([]);

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the toast service
     */
    private toast = inject(toast);

    /**
     * sets the modules a user can be picked through and starts with the first of them, to be called before the modal initializes
     * @param modules
     */
    public setParentModules(modules: string[]): void {
        this.parentModules.set(modules);
        this.module = modules[0] ?? 'Users';
        this.filter.set(this.buildUserFilter(this.module));
    }

    /**
     * switches the list to the given module, keeping the search term
     * @param module
     */
    public selectModule(module: string): void {
        if (module == this.module) return;

        this.module = module;
        this.filter.set(this.buildUserFilter(module));
        this.modellist.filter.set(this.filter());
        // the list type id stays 'all', so the list of the previous module would be kept with its name and columns
        this.modellist.currentList = undefined;
        this.modellist.initialize(module);
        this.model.module = module;
        this.modellist.getListData();
    }

    /**
     * no records are created from this lookup
     */
    get canAdd(): boolean {
        return false;
    }

    /**
     * emits the user of the clicked record and closes the modal, a record whose user cannot be found is reported with a toast
     * @param event
     * @param item
     */
    public clickRow(event: MouseEvent, item: UserLinkDataI): void {
        this.resolveUser(item).subscribe(user => {
            if (!user) {
                this.toast.sendToast(this.language.getLabel('MSG_NO_RECORDS_FOUND'), 'warning');
                return;
            }
            this.response.emit(user);
            this.self.destroy();
        });
    }

    /**
     * the filter limiting the list to records with a user, or for the users to users without parent
     * @param module
     */
    private buildUserFilter(module: string): ObjectListFilterI {
        return {
            logicaloperator: 'and',
            groupscope: 'all',
            conditions: [module == 'Users' ? {field: '_parent_id', operator: 'empty'} : {field: '_user.id', operator: 'notempty'}]
        };
    }

    /**
     * the user of a picked record: the record itself for the users, else its active user or, without one, its first user
     * @param item
     */
    private resolveUser(item: UserLinkDataI): Observable<UserLinkDataI | null> {
        if (this.module == 'Users') return of(item);

        return this.backend.getRequest('module/Users', {
            limit: -99,
            filter: JSON.stringify({
                logicaloperator: 'and',
                groupscope: 'all',
                conditions: [
                    {field: 'parent_type', operator: 'equals', filtervalue: this.module},
                    {field: 'parent_id', operator: 'equals', filtervalue: item.id}
                ]
            })
        }).pipe(
            map((response: {list: (UserLinkDataI & {status?: string})[]}) => {
                const users = response.list ?? [];
                return users.find(user => user.status == 'Active') ?? users[0] ?? null;
            })
        );
    }
}
