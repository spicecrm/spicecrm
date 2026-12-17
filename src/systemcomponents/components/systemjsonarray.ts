import {
    afterNextRender,
    ChangeDetectionStrategy,
    Component,
    computed,
    effect,
    inject,
    input,
    Injector,
    untracked,
    viewChildren,
} from '@angular/core';
import {CdkDragDrop, moveItemInArray} from '@angular/cdk/drag-drop';
import {modal} from '../../services/modal.service';
import {SystemJsonArrayOptionsEditorModal} from './systemjsonarrayoptionseditormodal';
import {SystemJsonArrayObjectEditorModal} from './systemjsonarrayobjecteditormodal';
import {ngModelProvider, SystemInputGeneric} from "./systeminputgeneric";
import {SystemJsonObject} from "./systemjsonobject";
import {language} from "../../services/language.service";
import {metadata} from "../../services/metadata.service";
import {userpreferences} from "../../services/userpreferences.service";
import {SystemJsonArrayCellKindT, SystemJsonObjectPropertyOptionI} from "../interfaces/systemcomponents.interfaces";

declare var moment: any;

/**
 * ngModel two way binding component - schema-driven table editor that renders an array of objects, or an array of primitive values, as editable rows with add/remove controls
 */
@Component({
    selector: 'system-json-array',
    templateUrl: '../templates/systemjsonarray.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    styles: [
        '.cdk-drag-preview {display: table; table-layout: fixed; width: 100%; background-color: #fff; box-shadow: 0 0 0.25rem rgba(0, 0, 0, 0.3)}',
        '.cdk-drag-placeholder {opacity: 0.3}',
        '.cdk-drag-animating {transition: transform 200ms cubic-bezier(0, 0, 0.2, 1)}'
    ],
    host: {style: 'display:block'},
    providers: [
        ngModelProvider(SystemJsonArray)
    ],
    standalone: false
})
export class SystemJsonArray extends SystemInputGeneric {

    /**
     * JSON schema describing the array items — reads properties from schema.properties or schema.items.properties
     */
    public schema = input<any>({});

    /**
     * when true the ngModel is a raw JSON string — writeValue parses it and emit serialises it back
     */
    public useRawValue = input(false);

    /**
     * when true the required cells that are empty are marked as errors, set by the form after a failed validation
     */
    public showRequiredErrors = input<boolean>(false);

    /**
     * true when the schema's items are a primitive type rather than an object with properties, so each row edits a single value directly
     */
    public readonly isPrimitiveItems = computed<boolean>(() => {
        const itemsSchema = this.schema()?.items;
        return !!itemsSchema?.type && itemsSchema.type !== 'object' && !itemsSchema.properties;
    });
    /**
     * true when the table holds as many rows as the maxItems keyword of the schema allows, so no row can be added
     */
    public readonly isAtMaxItems = computed<boolean>(() => {
        const maxItems = this.schema()?.maxItems;
        return typeof maxItems == 'number' && (this.value() ?? []).length >= maxItems;
    });

    /**
     * true when the table holds no more rows than the minItems keyword of the schema asks for, so no row can be removed
     */
    public readonly isAtMinItems = computed<boolean>(() => {
        const minItems = this.schema()?.minItems;
        return typeof minItems == 'number' && (this.value() ?? []).length <= minItems;
    });

    /**
     * in edit mode fills the table up with empty rows to the minItems of the schema and hands them on
     */
    private fillMinItems = effect(() => {
        const minItems = this.schema()?.minItems;
        const rowCount = (this.value() ?? []).length;
        if (this.disabled() || typeof minItems != 'number' || rowCount >= minItems) return;

        untracked(() => {
            this.value.update(items => [...(items ?? []), ...Array.from({length: minItems - rowCount}, () => this.createEmptyRow())]);
            this.emit();
        });
    });

    /**
     * the primitive type of the array items when isPrimitiveItems is true
     */
    public readonly primitiveItemType = computed<string>(() => this.schema()?.items?.type ?? 'string');
    /**
     * column definitions derived from the schema — recomputed automatically when schema changes
     */
    public readonly fields = computed<{name: string; type: string; enum?: any[]; properties?: any; isRequired: boolean; kind?: SystemJsonArrayCellKindT; options?: SystemJsonObjectPropertyOptionI[]}[]>(() => {
        const props = this.schema()?.properties ?? this.schema()?.items?.properties ?? {};
        const required: string[] = this.schema()?.required ?? this.schema()?.items?.required ?? [];
        return Object.keys(props).map(key => ({
            name: key,
            type: props[key].type || 'string',
            enum: props[key].enum,
            properties: props[key].properties,
            isRequired: required.includes(key),
            kind: this.readCellKind(props[key]),
            options: props[key].enum ? undefined : SystemJsonObject.readOptions(props[key], this.language, this.metadata),
        }));
    });

    /**
     * the read only text of every cell with a date, a time, a date and time or a value list, per row and keyed by field name
     */
    public readonly displayCells = computed<{[field: string]: string}[]>(() => {
        const formatted = this.fields().filter(field => field.kind || field.options);

        return (this.value() ?? []).map(row => Object.fromEntries(formatted.map(field => [field.name, this.formatCell(row?.[field.name], field)])));
    });
    /**
     * reference to the modal service
     * @private
     */
    private modal = inject(modal);
    /**
     * reference to the injector service
     * @private
     */
    private injector = inject(Injector);
    /**
     * translates the titles of the value lists
     */
    private language = inject(language);
    /**
     * resolves the domain validations of the value lists
     */
    private metadata = inject(metadata);
    /**
     * the date and time format of the user for the read only cells
     */
    private userpreferences = inject(userpreferences);
    /**
     * the moments handed to the time inputs, kept per stored value so an input is not handed a new object on every check
     */
    private momentCache: Map<string, unknown> = new Map();
    /**
     * queries every rendered cell editor's focus target, in document order — one per row for primitive items, or one per row per field for object items
     * @private
     */
    private inputElements = viewChildren<{focus: () => void}>('input');

    /**
     * writes an incoming ngModel value into the items signal — parses a JSON string when useRawValue is set, and turns rows that are no objects into empty object rows
     * @param val
     */
    public writeValue(val: any[] | string): void {
        if (this.useRawValue() && typeof val === 'string') {
            try {
                const parsed = JSON.parse(val);
                this.value.set(Array.isArray(parsed) ? parsed : []);
            } catch {
                this.value.set([]);
            }
        } else {
            this.value.set(Array.isArray(val) ? [...(val as any[])] : []);
        }

        // an empty object row comes back from the backend as an empty list, where a cell value would not be serialised
        if (!this.isPrimitiveItems()) {
            this.value.update(items => items.map(row => row && typeof row == 'object' && !Array.isArray(row) ? row : {}));
        }
    }

    /**
     * appends a new empty row initialised from the current field definitions, or a default primitive value when isPrimitiveItems is true; nothing at the maxItems of the schema
     */
    public addRow(): void {
        if (this.isAtMaxItems()) return;

        this.value.update(items => [...items, this.createEmptyRow()]);
        this.emit();
        this.focusNewRow();
    }

    /**
     * a new empty row initialised from the current field definitions, or a default primitive value when isPrimitiveItems is true
     */
    private createEmptyRow(): unknown {
        if (this.isPrimitiveItems()) return this.defaultPrimitiveValue();

        const newRow: {[field: string]: unknown} = {};
        this.fields().forEach(f => { newRow[f.name] = f.type === 'object' ? {} : undefined; });
        return newRow;
    }

    /**
     * focuses the new row's editor once it has rendered — the first column's editor for multi-field rows, or the single editor for primitive rows
     * @private
     */
    private focusNewRow(): void {
        const fieldsPerRow = this.isPrimitiveItems() ? 1 : this.fields().length;
        const targetIndex = (this.value().length - 1) * fieldsPerRow;
        afterNextRender(() => this.inputElements()[targetIndex]?.focus?.(), {injector: this.injector});
    }

    /**
     * moves the dragged row to its drop position and propagates the new order
     * @param event
     */
    public dropRow(event: CdkDragDrop<any[]>): void {
        if (event.previousIndex == event.currentIndex) return;
        this.value.update(items => {
            const copy = [...items];
            moveItemInArray(copy, event.previousIndex, event.currentIndex);
            return copy;
        });
        this.emit();
    }

    /**
     * removes the row at the given index; nothing at the minItems of the schema
     * @param index
     */
    public removeRow(index: number): void {
        if (this.isAtMinItems()) return;

        this.value.update(items => items.filter((_, i) => i !== index));
        this.emit();
    }

    /**
     * marks the row at the given index in a radio column and clears that column on every other row
     * @param index
     * @param fieldName
     */
    public selectRadio(index: number, fieldName: string): void {
        this.value.update(items => items.map((item, itemIndex) => ({...item, [fieldName]: itemIndex === index})));
        this.emit();
    }

    /**
     * called by cell ngModelChange to propagate edits to the form
     */
    public onCellChange(): void {
        this.emit();
    }

    /**
     * sets the value of a cell and propagates the change
     * @param item
     * @param fieldName
     * @param cellValue
     */
    public setCell(item: {[field: string]: unknown}, fieldName: string, cellValue: unknown): void {
        item[fieldName] = cellValue;
        this.emit();
    }

    /**
     * sets a date cell, stored as YYYY-MM-DD whether the date input hands over a moment or a formatted date
     * @param item
     * @param fieldName
     * @param date
     */
    public setCellDate(item: {[field: string]: unknown}, fieldName: string, date: {format?: (format: string) => string} | string | null): void {
        this.setCell(item, fieldName, date && typeof date === 'object' && date.format ? date.format('YYYY-MM-DD') : (date || null));
    }

    /**
     * sets a time cell as HH:mm or a date and time cell, entered in the time zone of the user, as iso timestamp in utc
     * @param item
     * @param fieldName
     * @param value the moment the date or time input hands over
     * @param kind
     */
    public setCellMoment(item: {[field: string]: unknown}, fieldName: string, value: {format?: (format: string) => string, clone?: () => {utc: () => {format: (format: string) => string}}, isValid?: () => boolean} | null, kind: 'time' | 'datetime'): void {
        const isValid = !!value?.format && (value.isValid?.() ?? true);
        this.setCell(item, fieldName, isValid ? (kind == 'time' ? value.format('HH:mm') : value.clone().utc().format('YYYY-MM-DDTHH:mm:ss[Z]')) : null);
    }

    /**
     * the moment a time or date and time input works with for a stored cell value, the same object for the same value
     * @param cellValue
     * @param kind
     */
    public momentOf(cellValue: unknown, kind: 'time' | 'datetime'): unknown {
        if (!cellValue) return undefined;

        const key = `${kind}:${cellValue}`;
        if (!this.momentCache.has(key)) this.momentCache.set(key, kind == 'time' ? moment(cellValue, 'HH:mm') : moment(cellValue));
        return this.momentCache.get(key);
    }

    /**
     * the kind of input a column needs beyond its type: a date, a time or a date and time from the format of its schema
     * @param definition
     */
    private readCellKind(definition: {format?: string}): SystemJsonArrayCellKindT | undefined {
        if (definition?.format == 'date') return 'date';
        if (definition?.format == 'time') return 'time';
        if (definition?.format == 'date-time') return 'datetime';

        return undefined;
    }

    /**
     * the read only text of a cell: the date or time in the user's format, the translated title of a listed value
     * @param cellValue
     * @param field
     */
    private formatCell(cellValue: unknown, field: {kind?: SystemJsonArrayCellKindT, options?: SystemJsonObjectPropertyOptionI[]}): string {
        if (cellValue === undefined || cellValue === null || cellValue === '') return '';

        switch (field.kind) {
            case 'date':
                return moment(cellValue).format(this.userpreferences.getDateFormat());
            case 'time':
                return moment(cellValue, 'HH:mm').format(this.userpreferences.getTimeFormat());
            case 'datetime':
                return moment(cellValue).format(`${this.userpreferences.getDateFormat()} ${this.userpreferences.getTimeFormat()}`);
        }

        return field.options?.find(option => option.value === String(cellValue))?.display ?? String(cellValue);
    }

    /**
     * whether a required cell is marked as error: only after a failed validation and while it is empty
     * @param isRequired
     * @param cellValue
     */
    public isMissingCell(isRequired: boolean, cellValue: unknown): boolean {
        return this.showRequiredErrors() && isRequired && SystemJsonObject.isEmptyValue(cellValue);
    }

    /**
     * update the primitive value at the given index and propagate the change, used when isPrimitiveItems is true
     * @param index
     * @param value
     */
    public setPrimitiveItem(index: number, value: any): void {
        this.value.update(items => {
            const copy = [...items];
            copy[index] = value;
            return copy;
        });
        this.emit();
    }

    /**
     * the default value for a new primitive row, based on the primitive item type
     * @private
     */
    private defaultPrimitiveValue(): any {
        switch (this.primitiveItemType()) {
            case 'number':
                return null;
            case 'boolean':
                return false;
            default:
                return '';
        }
    }

    /**
     * opens the options editor modal for a cell of type 'options'
     * @param item
     * @param field
     */
    public openOptionsEditor(item: any, field: {name: string; properties?: string[]}): void {
        this.modal.openStaticModal(SystemJsonArrayOptionsEditorModal, true, this.injector)
            .subscribe(componentRef => {
                componentRef.instance.properties = field.properties ?? [];
                componentRef.instance.sourceValue = this.getOptionsJson(item, field);
                componentRef.instance.options$.subscribe(json => {
                    item[field.name] = typeof item[field.name] === 'string' ? json : JSON.parse(json);
                    this.emit();
                });
            });
    }

    /**
     * the raw JSON representation of a cell of type 'options', whether it is stored as a JSON string or as an array
     * @param item
     * @param field
     */
    public getOptionsJson(item: any, field: {name: string}): string {
        const options = item[field.name];
        if (typeof options === 'string') return options;
        return JSON.stringify(options ?? []);
    }

    /**
     * writes the raw JSON typed into the inline text input back in the cell's stored form — a string stays a string, an array is parsed back into an array
     * @param item
     * @param field
     * @param json
     */
    public setOptionsJson(item: any, field: {name: string}, json: string): void {
        if (item[field.name] === undefined || typeof item[field.name] === 'string') {
            item[field.name] = json;
        } else {
            try {
                item[field.name] = JSON.parse(json);
            } catch {
                // ignore invalid JSON while the user is still typing
            }
        }
        this.onCellChange();
    }

    /**
     * property names to render as labeled inputs in the object editor modal for a cell of type 'object' — nested properties (ones that carry their own properties definition) are ignored
     * @param field
     */
    public getObjectProperties(field: {properties?: Record<string, any>}): string[] {
        const props = field.properties ?? {};
        return Object.keys(props).filter(key => !props[key]?.properties);
    }

    /**
     * the raw JSON representation of a cell of type 'object', for the inline text input
     * @param item
     * @param field
     */
    public getObjectJson(item: any, field: {name: string}): string {
        return JSON.stringify(item[field.name] ?? {});
    }

    /**
     * parses the raw JSON typed into the inline text input and writes it back as an object
     * @param item
     * @param field
     * @param json
     */
    public setObjectJson(item: any, field: {name: string}, json: string): void {
        try {
            item[field.name] = JSON.parse(json);
        } catch {
            // ignore invalid JSON while the user is still typing
        }
        this.onCellChange();
    }

    /**
     * opens the object editor modal for a cell of type 'object'
     * @param item
     * @param field
     */
    public openObjectEditor(item: any, field: {name: string; properties?: Record<string, any>}): void {
        this.modal.openStaticModal(SystemJsonArrayObjectEditorModal, true, this.injector)
            .subscribe(componentRef => {
                componentRef.instance.properties = this.getObjectProperties(field);
                componentRef.instance.sourceValue = this.getObjectJson(item, field);
                componentRef.instance.object$.subscribe(json => {
                    item[field.name] = JSON.parse(json);
                    this.emit();
                });
            });
    }

    /**
     * emits the current items — serialises to a JSON string when useRawValue is set
     */
    private emit(): void {
        this.onChange(
            this.useRawValue() ? JSON.stringify(this.value()) : this.value()
        );
    }
}