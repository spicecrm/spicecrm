/**
 * @module ModuleACL
 */
import {Component, computed, DestroyRef, inject, Injector, input, linkedSignal, output} from '@angular/core';
import {outputToObservable, takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {filter, switchMap} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {modal} from '../../../services/modal.service';
import {toast} from '../../../services/toast.service';
import {configurationService} from '../../../services/configuration.service';
import {ACLEligibleLink, ACLLinkedAccessType, ACLModule} from '../interfaces/aclinterfaces';
import {ACLTypesManagerTypesAddLinkedAccessType} from './acltypesmanagertypesaddlinkedaccesstype';

/**
 * lists the linked access types of an acl type and lets them be added and deleted
 */
@Component({
    selector: 'acltypes-manager-types-linked-access-types',
    templateUrl: '../templates/acltypesmanagertypeslinkedaccesstypes.html',
    standalone: false
})
export class ACLTypesManagerTypesLinkedAccessTypes {

    /**
     * the acl type the linked access types belong to
     */
    public aclModule = input<ACLModule>();

    /**
     * the linked access types configured for the acl type
     */
    public linkedAccessTypes = input<ACLLinkedAccessType[]>([]);

    /**
     * the links of the acl type that qualify as linked access type
     */
    public eligibleLinks = input<ACLEligibleLink[]>([]);

    /**
     * emits the number of linked access types after one was added or deleted
     */
    public countChange$ = output<number>();

    /**
     * the linked access types as shown, follows the input and is updated locally on add and delete
     */
    public items = linkedSignal<ACLLinkedAccessType[]>(() => [...(this.linkedAccessTypes() ?? [])].sort((a, b) => a.linkedaccesstype.localeCompare(b.linkedaccesstype)));

    /**
     * the scope the current user may change: all, only custom or nothing
     */
    public changeScope: 'all' | 'custom' | 'none' = inject(configurationService).getCapabilityConfig('core').edit_mode;

    /**
     * true if a linked access type can be added to the current acl type
     */
    public canAdd = computed<boolean>(() => this.changeScope != 'none' && !!this.aclModule()?.id && (this.eligibleLinks() ?? []).length > 0);

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the modal service
     */
    private modal = inject(modal);

    /**
     * the toast service
     */
    private toast = inject(toast);

    /**
     * the injector handed to the add modal
     */
    private injector = inject(Injector);

    /**
     * cleans up the modal subscription on destroy
     */
    private destroyRef = inject(DestroyRef);

    /**
     * true if the user access link may be deleted: it is not used in an acl object and lies within the change scope of the user
     * @param linkedAccessType
     */
    public canDelete(linkedAccessType: ACLLinkedAccessType): boolean {
        if (this.changeScope == 'none' || linkedAccessType.usagecount > 0) return false;

        return linkedAccessType.scope != 'g' || this.changeScope == 'all';
    }

    /**
     * opens the modal to add a linked access type and lists the one it creates
     */
    public add(): void {
        this.modal.openStaticModal(ACLTypesManagerTypesAddLinkedAccessType, true, this.injector).pipe(
            switchMap(modalRef => {
                modalRef.instance.aclModule.set(this.aclModule());
                modalRef.instance.eligibleLinks.set(this.eligibleLinks());
                modalRef.instance.existingNames.set(this.items().map(item => item.linkedaccesstype));
                return outputToObservable<ACLLinkedAccessType>(modalRef.instance.response);
            }),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(linkedAccessType => {
            this.items.update(items => [...items, linkedAccessType].sort((a, b) => a.linkedaccesstype.localeCompare(b.linkedaccesstype)));
            this.countChange$.emit(this.items().length);
        });
    }

    /**
     * deletes a user access link after confirmation, refused by the backend while an acl object uses it
     * @param linkedAccessType
     */
    public deleteLinkedAccessType(linkedAccessType: ACLLinkedAccessType): void {
        this.modal.confirm('MSG_DELETE_LINKEDACCESSTYPE', 'MSG_DELETE_LINKEDACCESSTYPE').pipe(
            filter(answer => !!answer),
            switchMap(() => this.backend.deleteRequest(`module/SpiceACLObjects/modules/${this.aclModule().id}/linkedaccesstypes/${linkedAccessType.scope}/${linkedAccessType.id}`)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe({
            next: () => {
                this.items.update(items => items.filter(item => item.id != linkedAccessType.id));
                this.countChange$.emit(this.items().length);
            },
            error: () => this.toast.sendToast('LBL_ERROR', 'error')
        });
    }
}
