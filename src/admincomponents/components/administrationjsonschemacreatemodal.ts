import {Component, ComponentRef, computed, inject, output, signal, WritableSignal} from '@angular/core';
import {configurationService} from '../../services/configuration.service';
import {AdministrationJsonSchemaI, AdministrationJsonSchemaNewI} from '../interfaces/admincomponents.interfaces';

/**
 * dialog asking for the name, the scope, the package and the version of a new json schema
 */
@Component({
    selector: 'administration-json-schema-create-modal',
    templateUrl: '../templates/administrationjsonschemacreatemodal.html',
    standalone: false
})
export class AdministrationJsonSchemaCreateModal {
    /**
     * emits the entries once the user saves
     */
    public response = output<AdministrationJsonSchemaNewI>();

    /**
     * the name of the new schema
     */
    public label: WritableSignal<string> = signal<string>('');

    /**
     * the table the new schema is stored in, custom unless the user picks global
     */
    public table: WritableSignal<AdministrationJsonSchemaI['table']> = signal<AdministrationJsonSchemaI['table']>('syscustomjsonschemas');

    /**
     * the package of the new schema
     */
    public package: WritableSignal<string> = signal<string>('');

    /**
     * the version of the new schema
     */
    public version: WritableSignal<string> = signal<string>('');

    /**
     * true if global schemas may be edited, only then global can be picked
     */
    public readonly canEditGlobal: boolean = inject(configurationService).getCapabilityConfig('core').edit_mode == 'all';

    /**
     * true if the new schema is a global one, which then needs a package and a version
     */
    public readonly isGlobal = computed<boolean>(() => this.table() == 'sysjsonschemas');

    /**
     * true once the name is entered and, for a global schema, the package and the version
     */
    public readonly canSave = computed<boolean>(() => !!this.label() && (!this.isGlobal() || (!!this.package() && !!this.version())));

    /**
     * the reference the modal service sets on the modal
     */
    public self: ComponentRef<this>;

    /**
     * hands the entries to the caller and closes the dialog
     */
    public save(): void {
        if (!this.canSave()) return;

        this.response.emit({label: this.label(), table: this.table(), package: this.package(), version: this.version()});
        this.close();
    }

    /**
     * closes the dialog
     */
    public close(): void {
        this.self.destroy();
    }
}
