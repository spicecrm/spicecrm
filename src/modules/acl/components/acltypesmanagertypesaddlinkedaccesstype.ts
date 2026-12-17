/**
 * @module ModuleACL
 */
import {Component, computed, inject, output, signal} from '@angular/core';
import {backend} from '../../../services/backend.service';
import {toast} from '../../../services/toast.service';
import {language, EnumDisplayOptionArray} from '../../../services/language.service';
import {modelutilities} from '../../../services/modelutilities.service';
import {configurationService} from '../../../services/configuration.service';
import {ACLEligibleLink, ACLLinkedAccessType, ACLLinkRoleField, ACLModule} from '../interfaces/aclinterfaces';

/**
 * the characters a linked access type name may consist of, it is also a field name in the fts index
 */
const LINKED_ACCESS_TYPE_NAME_PATTERN = /^[a-z][a-z0-9_]*$/;

/**
 * modal to add a linked access type to an acl type: a link, a name and optionally a role field of the link table with the values granting access
 */
@Component({
    selector: 'acltypes-manager-types-add-linked-access-type',
    templateUrl: '../templates/acltypesmanagertypesaddlinkedaccesstype.html',
    standalone: false
})
export class ACLTypesManagerTypesAddLinkedAccessType {

    /**
     * emits the stored linked access type
     */
    public response = output<ACLLinkedAccessType>();

    /**
     * the acl type the linked access type is added to, set by the component opening the modal
     */
    public aclModule = signal<ACLModule>(undefined);

    /**
     * the links that qualify as linked access type, set by the component opening the modal
     */
    public eligibleLinks = signal<ACLEligibleLink[]>([]);

    /**
     * the names already used by linked access types of the acl type, set by the component opening the modal
     */
    public existingNames = signal<string[]>([]);

    /**
     * reference to the modal wrapper, set by the modal service, enables destroying the modal
     */
    public self: {destroy: () => void};

    /**
     * the scope the current user may change: all, only custom or nothing
     */
    public changeScope: 'all' | 'custom' | 'none' = inject(configurationService).getCapabilityConfig('core').edit_mode;

    /**
     * the scope the linked access type is stored in
     */
    public scope = signal<'g' | 'c'>('c');

    /**
     * the name of the selected link
     */
    public linkName = signal<string>('');

    /**
     * the name of the linked access type
     */
    public name = signal<string>('');

    /**
     * the selected role field of the link table
     */
    public roleField = signal<string>('');

    /**
     * the role field values granting access
     */
    public roleValues = signal<string[]>([]);

    /**
     * the role field values as typed for a role field without options
     */
    public roleValuesText = signal<string>('');

    /**
     * the package of the configuration record
     */
    public package = signal<string>('');

    /**
     * the version of the configuration record
     */
    public version = signal<string>('');

    /**
     * true while the linked access type is being stored
     */
    public isSaving = signal<boolean>(false);

    /**
     * the selected link
     */
    public selectedLink = computed<ACLEligibleLink>(() => this.eligibleLinks().find(link => link.linkname == this.linkName()));

    /**
     * the role fields of the selected link
     */
    public roleFields = computed<ACLLinkRoleField[]>(() => this.selectedLink()?.rolefields ?? []);

    /**
     * the options of the selected role field without the empty one, empty for a role field without options
     */
    public roleOptions = computed<EnumDisplayOptionArray>(() => {
        const options = this.roleFields().find(field => field.name == this.roleField())?.options;
        return options ? this.language.getDisplayOptions(options, true).filter(option => option.value?.trim()) : [];
    });

    /**
     * the role values as stored: the checked options or the typed values
     */
    private storedRoleValues = computed<string>(() => this.roleOptions().length > 0
        ? this.roleValues().join(',')
        : this.roleValuesText().split(',').map(value => value.trim()).filter(value => value).join(','));

    /**
     * true if the name is valid and not used yet
     */
    public isNameValid = computed<boolean>(() => LINKED_ACCESS_TYPE_NAME_PATTERN.test(this.name()) && !this.existingNames().includes(this.name()));

    /**
     * true if the linked access type can be stored
     */
    public canAdd = computed<boolean>(() => !!this.selectedLink() && this.isNameValid() && (!this.roleField() || this.storedRoleValues() != '') && !this.isSaving());

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the toast service
     */
    private toast = inject(toast);

    /**
     * the language service, resolves the role field options
     */
    private language = inject(language);

    /**
     * generates the id of the new linked access type
     */
    private modelutilities = inject(modelutilities);

    /**
     * selects a link and resets the role field that belonged to the previous one
     * @param linkName
     */
    public setLink(linkName: string): void {
        this.linkName.set(linkName);
        this.setRoleField('');
    }

    /**
     * selects a role field and resets its values
     * @param roleField
     */
    public setRoleField(roleField: string): void {
        this.roleField.set(roleField);
        this.roleValues.set([]);
        this.roleValuesText.set('');
    }

    /**
     * checks or unchecks a role field option
     * @param value
     * @param isChecked
     */
    public toggleRoleValue(value: string, isChecked: boolean): void {
        this.roleValues.update(values => isChecked ? [...values, value] : values.filter(current => current != value));
    }

    /**
     * stores the linked access type, emits it and closes the modal
     */
    public add(): void {
        const linkedAccessType: ACLLinkedAccessType = {
            id: this.modelutilities.generateGuid(),
            sysmodule_id: this.aclModule().id,
            scope: this.changeScope == 'all' ? this.scope() : 'c',
            linkname: this.linkName(),
            linkedaccesstype: this.name(),
            rolefield: this.roleField() || undefined,
            rolevalues: this.roleField() ? this.storedRoleValues() : undefined,
            package: this.package() || undefined,
            version: this.version() || undefined
        };

        this.isSaving.set(true);
        this.backend.postRequest(`module/SpiceACLObjects/modules/${linkedAccessType.sysmodule_id}/linkedaccesstypes/${linkedAccessType.id}`, {}, linkedAccessType).subscribe({
            next: (stored: ACLLinkedAccessType) => {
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
