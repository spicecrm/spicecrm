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
import {ACLEligibleReference, ACLModule, ACLModuleReference} from '../interfaces/aclinterfaces';
import {ACLTypesManagerTypesAddReference} from './acltypesmanagertypesaddreference';

/**
 * lists the acl references of an acl type and lets them be added and deleted
 */
@Component({
    selector: 'acltypes-manager-types-references',
    templateUrl: '../templates/acltypesmanagertypesreferences.html',
    standalone: false
})
export class ACLTypesManagerTypesReferences {

    /**
     * the acl type the references belong to
     */
    public aclModule = input<ACLModule>();

    /**
     * the references configured for the acl type
     */
    public references = input<ACLModuleReference[]>([]);

    /**
     * the links of the acl type that qualify as reference
     */
    public eligibleReferences = input<ACLEligibleReference[]>([]);

    /**
     * emits the number of references after one was added or deleted
     */
    public countChange$ = output<number>();

    /**
     * the references as shown, follows the input and is updated locally on add and delete
     */
    public items = linkedSignal<ACLModuleReference[]>(() => [...(this.references() ?? [])].sort((a, b) => a.linkname.localeCompare(b.linkname)));

    /**
     * the scope the current user may change: all, only custom or nothing
     */
    public changeScope: 'all' | 'custom' | 'none' = inject(configurationService).getCapabilityConfig('core').edit_mode;

    /**
     * the eligible links not referenced yet
     */
    public availableReferences = computed<ACLEligibleReference[]>(() => (this.eligibleReferences() ?? []).filter(link => !this.items().some(item => item.linkname == link.linkname)));

    /**
     * true if a reference can be added to the current acl type
     */
    public canAdd = computed<boolean>(() => this.changeScope != 'none' && !!this.aclModule()?.id && this.availableReferences().length > 0);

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
     * true if the reference may be deleted: no acl object sets a condition on it and it lies within the change scope of the user
     * @param reference
     */
    public canDelete(reference: ACLModuleReference): boolean {
        if (this.changeScope == 'none' || reference.usagecount > 0) return false;

        return reference.scope != 'g' || this.changeScope == 'all';
    }

    /**
     * opens the modal to add a reference and lists the one it creates
     */
    public add(): void {
        this.modal.openStaticModal(ACLTypesManagerTypesAddReference, true, this.injector).pipe(
            switchMap(modalRef => {
                modalRef.instance.aclModule.set(this.aclModule());
                modalRef.instance.eligibleReferences.set(this.availableReferences());
                return outputToObservable<ACLModuleReference>(modalRef.instance.response);
            }),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(reference => {
            this.items.update(items => [...items, reference].sort((a, b) => a.linkname.localeCompare(b.linkname)));
            this.countChange$.emit(this.items().length);
        });
    }

    /**
     * deletes a reference after confirmation, refused by the backend while an acl object sets a condition on it
     * @param reference
     */
    public deleteReference(reference: ACLModuleReference): void {
        this.modal.confirm('MSG_DELETE_ACL_REFERENCE', 'MSG_DELETE_ACL_REFERENCE').pipe(
            filter(answer => !!answer),
            switchMap(() => this.backend.deleteRequest(`module/SpiceACLObjects/modules/${this.aclModule().id}/references/${reference.scope}/${reference.id}`)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe({
            next: () => {
                this.items.update(items => items.filter(item => item.id != reference.id));
                this.countChange$.emit(this.items().length);
            },
            error: () => this.toast.sendToast('LBL_ERROR', 'error')
        });
    }
}
