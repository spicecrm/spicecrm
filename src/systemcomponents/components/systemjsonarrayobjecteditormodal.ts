import {ChangeDetectionStrategy, Component, ComponentRef, output, signal} from '@angular/core';

/**
 * modal for editing a fixed set of named properties on a single object, with property names defined by the schema
 */
@Component({
    selector: 'system-json-array-object-editor-modal',
    templateUrl: '../templates/systemjsonarrayobjecteditormodal.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SystemJsonArrayObjectEditorModal {

    /**
     * reference to this component
     */
    public self: ComponentRef<this>;

    /**
     * emits the updated object as a JSON string on save
     */
    public object$ = output<string>();

    /**
     * property names to render as labeled inputs — set by the opener from the schema field definition
     */
    public properties: string[] = [];

    /**
     * the object being edited
     */
    public object = signal<any>({});

    /**
     * set from the opener — raw JSON string representing the object
     * @param val
     */
    set sourceValue(val: string) {
        try {
            const parsed = JSON.parse(val);
            this.object.set(parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : {});
        } catch {
            this.object.set({});
        }
    }

    /**
     * updates a single named property on the object being edited
     * @param key
     * @param value
     */
    public setValue(key: string, value: any): void {
        this.object.update(obj => ({...obj, [key]: value}));
    }

    /**
     * emits the serialised object and closes the modal
     */
    public save(): void {
        this.object$.emit(JSON.stringify(this.object()));
        this.self.destroy();
    }

    /**
     * closes the modal without saving
     */
    public close(): void {
        this.self.destroy();
    }
}