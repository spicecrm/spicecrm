/**
 * @module ModuleACL
 */
import {Component, ComponentRef, computed, inject, output, signal} from '@angular/core';
import {backend} from '../../../services/backend.service';
import {toast} from '../../../services/toast.service';
import {modelutilities} from '../../../services/modelutilities.service';
import {configurationService} from '../../../services/configuration.service';
import {ACLEligibleReference, ACLModule, ACLModuleReference} from '../interfaces/aclinterfaces';

/**
 * modal to add an acl reference to an acl type: a many-to-one link whose referenced record acl objects can set conditions on
 */
@Component({
    selector: 'acltypes-manager-types-add-reference',
    templateUrl: '../templates/acltypesmanagertypesaddreference.html',
    standalone: false
})
export class ACLTypesManagerTypesAddReference {

    /**
     * emits the stored reference
     */
    public response = output<ACLModuleReference>();

    /**
     * the acl type the reference is added to, set by the component opening the modal
     */
    public aclModule = signal<ACLModule>(undefined);

    /**
     * the links that qualify as reference and are not referenced yet, set by the component opening the modal
     */
    public eligibleReferences = signal<ACLEligibleReference[]>([]);

    /**
     * reference to the modal, set by the modal service, enables destroying the modal
     */
    public self: ComponentRef<this>;

    /**
     * the scope the current user may change: all, only custom or nothing
     */
    public changeScope: 'all' | 'custom' | 'none' = inject(configurationService).getCapabilityConfig('core').edit_mode;

    /**
     * the scope the reference is stored in
     */
    public scope = signal<'g' | 'c'>('c');

    /**
     * the name of the selected link
     */
    public linkName = signal<string>('');

    /**
     * the package of the configuration record
     */
    public package = signal<string>('');

    /**
     * the version of the configuration record
     */
    public version = signal<string>('');

    /**
     * true while the reference is being stored
     */
    public isSaving = signal<boolean>(false);

    /**
     * the selected link
     */
    public selectedReference = computed<ACLEligibleReference>(() => this.eligibleReferences().find(link => link.linkname == this.linkName()));

    /**
     * true if the reference can be stored
     */
    public canAdd = computed<boolean>(() => !!this.selectedReference() && !this.isSaving());

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the toast service
     */
    private toast = inject(toast);

    /**
     * generates the id of the new reference
     */
    private modelutilities = inject(modelutilities);

    /**
     * stores the reference, emits it and closes the modal
     */
    public add(): void {
        const reference: ACLModuleReference = {
            id: this.modelutilities.generateGuid(),
            sysmodule_id: this.aclModule().id,
            scope: this.changeScope == 'all' ? this.scope() : 'c',
            linkname: this.linkName(),
            package: this.package() || undefined,
            version: this.version() || undefined
        };

        this.isSaving.set(true);
        this.backend.postRequest(`module/SpiceACLObjects/modules/${reference.sysmodule_id}/references/${reference.id}`, {}, reference).subscribe({
            next: (stored: ACLModuleReference) => {
                this.response.emit(stored);
                this.close();
            },
            error: () => {
                this.isSaving.set(false);
                this.toast.sendToast('LBL_ERROR', 'error');
            }
        });
    }

    /**
     * closes the modal
     */
    public close(): void {
        this.self.destroy();
    }
}
