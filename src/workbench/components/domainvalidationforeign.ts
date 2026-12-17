/**
 * @module WorkbenchModule
 */
import {ChangeDetectionStrategy, Component, computed, inject, input, OnChanges, output, signal} from '@angular/core';
import {backend} from '../../services/backend.service';
import {domainmanager} from '../services/domainmanager.service';
import {dictionarymanager} from '../services/dictionarymanager.service';
import {DomainValidation} from "../interfaces/domainmanager.interfaces";
import {DictionaryDefinition, DictionaryItem} from "../interfaces/dictionarymanager.interfaces";

/**
 * renders a domain field validation whose values are looked up from a field in another dictionary table
 */
@Component({
    selector: 'domain-validation-foreign',
    host: {
        '[style.display]': '"block"',
        '[style.height]': '"100%"',
    },
    templateUrl: '../templates/domainvalidationforeign.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    providers: [dictionarymanager],
    standalone: false
})
export class DomainValidationForeign implements OnChanges {
    /**
     * the id of the validation whose parameters are managed
     */
    public validationId = input.required<string>();
    /**
     * false hides the save bar, for a container rendering the save button itself
     */
    public hasSaveBar = input<boolean>(true);
    /**
     * emitted when the parameters have been saved
     */
    public saved = output<void>();
    /**
     * the validation, held as a copy until it is saved
     */
    public validation = signal<DomainValidation>(undefined);
    /**
     * the dictionary table the values are looked up from
     */
    public dictionarydefinition_id = signal<string>(undefined);
    /**
     * the field of the dictionary table holding the value
     */
    public item_value_id = signal<string>(undefined);
    /**
     * the field of the dictionary table holding the label
     */
    public item_label_id = signal<string>(undefined);
    /**
     * the field of the dictionary table holding the color
     */
    public item_color_id = signal<string>(undefined);
    /**
     * the table and both of the fields it is read by have to be set
     */
    public canSave = computed<boolean>(() => !!this.dictionarydefinition_id() && !!this.item_value_id() && !!this.item_label_id());
    /**
     * the dictionary tables that can be used as the source of the validation values
     */
    public foreignDefinitions = computed<DictionaryDefinition[]>(() =>
        !this.dictionarymanager.isLoaded() ? [] : this.dictionarymanager.dictionarydefinitions.filter(d => d.sysdictionary_type != 'template').sort((a, b) => a.name.localeCompare(b.name))
    );
    /**
     * the fields of the selected dictionary table
     */
    public foreignFields = computed<DictionaryItem[]>(() =>
        !this.dictionarymanager.isLoaded() || !this.dictionarydefinition_id() ? [] : this.dictionarymanager.getDictionaryDefinitionItems(this.dictionarydefinition_id()).sort((a, b) => a.name.localeCompare(b.name))
    );
    /**
     * reference to the domain manager service
     */
    public domainmanager = inject(domainmanager);
    /**
     * reference to the dictionary manager service
     */
    public dictionarymanager = inject(dictionarymanager);
    /**
     * reference to the backend service
     */
    public backend = inject(backend);

    /**
     * loads the validation and its parameters, also when another validation is handed over
     */
    public ngOnChanges() {
        this.validation.set({...this.domainmanager.getValidationById(this.validationId())});

        const parameters = this.validation().validation_parameters ? JSON.parse(this.validation().validation_parameters) : {};

        this.dictionarydefinition_id.set(parameters.dictionarydefinition_id);
        this.item_value_id.set(parameters.item_value_id);
        this.item_label_id.set(parameters.item_label_id);
        this.item_color_id.set(parameters.item_color_id);
    }

    /**
     * saves the parameters on the validation and emits that it was saved
     */
    public save() {
        this.validation().validation_parameters = JSON.stringify({
            dictionarydefinition_id: this.dictionarydefinition_id(),
            item_value_id: this.item_value_id(),
            item_label_id: this.item_label_id(),
            item_color_id: this.item_color_id()
        });

        this.backend.postRequest(`dictionary/domainvalidation/${this.validation().id}`, {}, this.validation()).subscribe({
            next: () => {
                const dbValidation = this.domainmanager.domainfieldvalidations().find(v => v.id == this.validation().id);
                Object.assign(dbValidation, this.validation());
                this.saved.emit();
            }
        });
    }
}
