import {
    Component,
    forwardRef,
    signal,
    WritableSignal,
    ChangeDetectionStrategy,
    OnInit,
    inject,
    computed, model, output
} from '@angular/core';
import {ControlValueAccessor, NG_VALUE_ACCESSOR} from "@angular/forms";
import {metadata} from "../../services/metadata.service";

/**
 * ngModel two way binding component - module/component selector that filters available components by module and emits the selected component name
 */
@Component({
    selector: 'system-input-component',
    templateUrl: '../templates/systeminputcomponent.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    providers: [{
        multi: true,
        provide: NG_VALUE_ACCESSOR,
        useExisting: forwardRef(() => SystemInputComponent)
    }],
    standalone: false
})
export class SystemInputComponent implements ControlValueAccessor, OnInit {

    /**
     * holds the internal value
     */
    public value: WritableSignal<string> = signal(undefined);

    /**
     * angular ngModel emit value function
     * @param {string} val - The new value after the change.
     */
    public onChange: (val: string) => void;

    /**
     * angular ngModel register touched function
     */
    public registerOnTouched = () => null;
    /**
     * stores the angular modules list
     */
    public modules = signal<{id: string; module: string}[]>([]);
    /**
     * stores the angular components list
     */
    public components = signal<{component: string, module: string}[]>([]);
    /**
     * compute the filtered components based on the selected module
     */
    public filteredComponents = computed<string[]>(() =>
        (!this.moduleId() ? this.components() : this.components().filter(c => c.module == this.moduleId()))
            .map(c => c.component)
    );
    /**
     * stores the selected module
     */
    public moduleId = model<string>(undefined);
    /**
     * emits the selected module id
     */
    public module$ = output<{id: string; module: string}>();
    /**
     * reference to the metadata service
     * @private
     */
    private metadata: metadata = inject(metadata);

    /**
     * load the components and modules list
     */
    public ngOnInit(): void {

        this.modules.set(
            this.metadata.getSystemModules()
        );

        this.components.set(
            this.metadata.getSystemComponents()
        );
    }

    /**
     * register the onChange function to the ngModel
     * @param fn
     */
    public registerOnChange(fn: any) {
        this.onChange = fn;
    }

    /**
     * write the input value to the ngModel
     * @param val
     */
    public writeValue(val: string) {
        this.value.set(val);
    }

    /**
     * emit the selected module
     * @param id
     */
    public onModuleChange(id: string) {
        this.module$.emit(
            this.modules().find(m => m.id == id)
        )
    }
}