import {ChangeDetectionStrategy, Component, ComponentRef, output, signal} from '@angular/core';

/**
 * modal for editing an options array (e.g. enum choices) with dynamic columns defined by the schema's properties list
 */
@Component({
    selector: 'system-json-array-options-editor-modal',
    templateUrl: '../templates/systemjsonarrayoptionseditormodal.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SystemJsonArrayOptionsEditorModal {

    /**
     * reference to this component
     */
    public self: ComponentRef<this>;

    /**
     * emits the updated options as a JSON string on save
     */
    public options$ = output<string>();

    /**
     * property names for the columns — set by the opener from the schema field definition
     */
    public properties: string[] = [];

    /**
     * the list of options being edited
     */
    public options = signal<any[]>([]);

    /**
     * set from the opener — raw JSON string representing the options array
     * @param val
     */
    set sourceValue(val: string) {
        try {
            const parsed = JSON.parse(val);
            this.options.set(Array.isArray(parsed) ? parsed : []);
        } catch {
            this.options.set([]);
        }
    }

    /**
     * appends a new empty option row initialised from the current properties
     */
    public addOption(): void {
        const row: any = {};
        this.properties.forEach(p => { row[p] = ''; });
        this.options.update(opts => [...opts, row]);
    }

    /**
     * removes the option at the given index
     * @param index
     */
    public removeOption(index: number): void {
        this.options.update(opts => opts.filter((_, i) => i !== index));
    }

    /**
     * emits the serialised options and closes the modal
     */
    public save(): void {
        this.options$.emit(JSON.stringify(this.options()));
        this.self.destroy();
    }

    /**
     * closes the modal without saving
     */
    public close(): void {
        this.self.destroy();
    }
}