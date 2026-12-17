import {Component, forwardRef, input, Input, ChangeDetectionStrategy} from '@angular/core';
import {DictionaryDefinition} from "../../workbench/interfaces/dictionarymanager.interfaces";
import {configurationService} from "../../services/configuration.service";
import {ControlValueAccessor, NG_VALUE_ACCESSOR} from "@angular/forms";

/**
 * ngModel two way binding component - select input bound to the configured dictionary list, emits either the dictionary id or its table name depending on useName
 */
@Component({
    selector: 'system-input-dictionary',
    templateUrl: '../templates/systeminputdictionary.html',
    providers: [{
            multi: true,
            provide: NG_VALUE_ACCESSOR,
            useExisting: forwardRef(() => SystemInputDictionary)
        }],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class SystemInputDictionary implements ControlValueAccessor {

    /**
     * holds the disabled flag
     */
    @Input() public disabled: boolean = false;
    /**
     * holds the dictionaries array
     */
    public dictionaries: DictionaryDefinition[] = [];
    /**
     * holds the selected dictionary id
     */
    public dictionary: DictionaryDefinition;

    public onChange: (id: string) => void;
    /**
     * if true, the dictionary name will be used for the two way binding
     */
    public useName = input<boolean>(false);

    constructor(private configurationService: configurationService) {
        this.loadDictionaries();
    }

    /**
     * load dictionaries from backend
     * @private
     */
    private loadDictionaries() {

        this.dictionaries = this.configurationService.getData('sysdictionarydefinitions');
    }

    /**
     * register the on change function for ngModel
     * @param fn
     */
    registerOnChange(fn: any): void {
        this.onChange = (id: string) => fn(id);
    }

    registerOnTouched(): void {}

    /**
     * write the input value to the local property
     * @param idOrName
     */
    writeValue(idOrName: string): void {

        this.dictionary = this.dictionaries.find(d =>
            d.id == idOrName || d.name == idOrName
        );
    }

    /**
     * emit the selected dictionary id or table name
     * @param dic
     */
    public emitValue(dic: DictionaryDefinition) {
        this.onChange(
            this.useName() ? dic?.name : dic?.id
        );
    }
}