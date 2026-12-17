/**
 * @module SystemComponents
 */
import {ChangeDetectionStrategy, Component, computed, effect, inject, input, signal, viewChildren, WritableSignal} from '@angular/core';
import {Observable, of} from 'rxjs';
import {catchError, shareReplay} from 'rxjs/operators';
import {ngModelProvider, SystemInputGeneric} from "./systeminputgeneric";
import {
    SystemJsonObjectPropertyI,
    SystemJsonObjectPropertyKindT,
    SystemJsonObjectPropertyOptionI, SystemJsonRelateValueI, SystemJsonForeignKeyI, SystemJsonObjectMessageI} from "../interfaces/systemcomponents.interfaces";
import {language} from "../../services/language.service";
import {metadata} from "../../services/metadata.service";
import {userpreferences} from "../../services/userpreferences.service";
import {backend} from "../../services/backend.service";
import {configurationService} from "../../services/configuration.service";

declare var moment: any;

/**
 * the rows of the tables foreign key properties take their values from, requested once per table and session
 */
const FOREIGN_KEY_ROWS: Map<string, Observable<{[column: string]: unknown}[]>> = new Map();

/**
 * ngModel two way binding component - schema-driven editor that renders the properties of a json object as labeled inputs, the counterpart of system-json-array for a single object
 */
@Component({
    selector: 'system-json-object',
    templateUrl: '../templates/systemjsonobject.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    host: {style: 'display:block'},
    providers: [
        ngModelProvider(SystemJsonObject)
    ],
    standalone: false
})
export class SystemJsonObject extends SystemInputGeneric<{[property: string]: unknown}> {

    /**
     * json schema of the object, the inputs are rendered from schema.properties
     */
    public schema = input<{properties?: {[property: string]: {[keyword: string]: unknown}}, required?: string[]}>({});

    /**
     * when true the required properties that are empty are marked as errors, set by the field after a failed validation
     */
    public showRequiredErrors = input<boolean>(false);

    /**
     * when true the ngModel is a raw json string, writeValue parses it and emit serialises it back
     */
    public useRawValue = input<boolean>(false);

    /**
     * the properties of the schema to render, recomputed when the schema changes
     */
    public readonly properties = computed<SystemJsonObjectPropertyI[]>(() => {
        const required = this.schema()?.required ?? [];

        return Object.entries(this.schema()?.properties ?? {}).map(([name, definition]) => {
            const type = (definition.type as string) || 'string';
            const items = definition.items as {[keyword: string]: unknown} | undefined;
            const isMultiselect = type === 'array' && !!items && items.type !== 'object';
            const options = SystemJsonObject.readOptions(isMultiselect ? items : definition, this.language, this.metadata);
            const kind = isMultiselect ? 'multiselect' : this.readKind(type, definition.format as string, options);

            return {
                name,
                type,
                title: definition.title as string,
                default: definition.default,
                definition,
                kind,
                options,
                modules: (definition['x-modules'] as string[] ?? []).filter(module => !!module),
                defaultModule: definition['x-default-module'] as string,
                foreignKey: definition['x-foreignkey'] as SystemJsonForeignKeyI,
                isHalfWidth: !['array', 'object', 'textarea', 'html', 'multiselect', 'address'].includes(kind),
                isRequired: required.includes(name)
            };
        });
    });

    /**
     * the names of the required properties that are empty, only while showRequiredErrors is set
     */
    public readonly missingProperties = computed<Set<string>>(() =>
        new Set(this.showRequiredErrors() ? SystemJsonObject.findMissingRequired(this.schema(), this.value()).filter(path => !path.includes('.')) : [])
    );

    /**
     * the rows of the tables the foreign key properties reference, keyed by table, filled as they arrive
     */
    private readonly foreignKeyRows: WritableSignal<{[table: string]: {[column: string]: unknown}[]}> = signal<{[table: string]: {[column: string]: unknown}[]}>({});

    /**
     * the values every foreign key property may take, keyed by property name, sorted by their display text
     */
    public readonly foreignKeyOptions = computed<{[property: string]: SystemJsonObjectPropertyOptionI[]}>(() =>
        Object.fromEntries(this.properties().filter(property => property.kind === 'foreignkey').map(property => [property.name, this.buildForeignKeyOptions(property.foreignKey)]))
    );

    /**
     * the label and its values shown below every missing property: the number of entries a table or multiselect needs when it has too few, otherwise that the input is required
     */
    public readonly missingMessages = computed<{[property: string]: SystemJsonObjectMessageI}>(() => {
        const value = this.value() ?? {};
        const messages: {[property: string]: SystemJsonObjectMessageI} = {};

        for (const property of this.properties().filter(candidate => this.missingProperties().has(candidate.name))) {
            const {minItems, maxItems} = property.definition as {minItems?: number, maxItems?: number};
            const isTooFew = ['array', 'multiselect'].includes(property.kind) && typeof minItems == 'number' && SystemJsonObject.countFilledEntries(value[property.name]) < minItems;

            if (!isTooFew) {
                messages[property.name] = {label: 'MSG_INPUT_REQUIRED'};
            } else if (typeof maxItems == 'number') {
                messages[property.name] = {label: 'MSG_ENTRIES_BETWEEN', nestedValues: [`${minItems}`, `${maxItems}`]};
            } else {
                messages[property.name] = {label: 'MSG_MIN_ENTRIES_REQUIRED', nestedValues: [`${minItems}`]};
            }
        }

        return messages;
    });

    /**
     * the values of the time and date time properties as the moments the time and date inputs work with, a date time in the time zone of the user, keyed by property name
     */
    public readonly momentValues = computed<{[property: string]: unknown}>(() => {
        const value = this.value() ?? {};
        const moments: {[property: string]: unknown} = {};

        for (const property of this.properties().filter(candidate => candidate.kind === 'time' || candidate.kind === 'datetime')) {
            const stored = value[property.name] ?? property.default;
            if (!stored) continue;

            moments[property.name] = property.kind === 'time' ? moment(stored, 'HH:mm') : moment(stored);
        }

        return moments;
    });

    /**
     * the names of the multiselect properties holding as many values as their maxItems allows, so no further value can be picked
     */
    public readonly fullMultiselects = computed<Set<string>>(() => {
        const value = this.value() ?? {};

        return new Set(this.properties()
            .filter(property => property.kind === 'multiselect' && typeof property.definition.maxItems == 'number')
            .filter(property => (Array.isArray(value[property.name]) ? (value[property.name] as unknown[]).length : 0) >= (property.definition.maxItems as number))
            .map(property => property.name));
    });

    /**
     * the read only text of every property, the translated title of an enum value and the date in the user's format
     */
    public readonly displayValues = computed<{[property: string]: string}>(() => {
        const value = this.value() ?? {};

        return Object.fromEntries(this.properties().map(property => [property.name, this.formatDisplayValue(property, value[property.name] ?? property.default)]));
    });

    /**
     * the translations of the property and enum value titles
     */
    private language = inject(language);

    /**
     * the domain validations a property can take its values from
     */
    private metadata = inject(metadata);

    /**
     * the user's preferences, for the date format of date properties
     */
    private userpreferences = inject(userpreferences);

    /**
     * the focus targets of the rendered property inputs in document order
     */
    private inputElements = viewChildren<{focus: () => void}>('input');

    /**
     * requests the rows of the tables foreign key properties reference
     */
    private backend = inject(backend);

    /**
     * the data of the load tasks, a referenced table a load task already holds is not requested again
     */
    private configurationService = inject(configurationService);

    /**
     * loads the rows of every table a foreign key property of the schema references and is not loaded yet
     */
    private loadForeignKeyTables = effect(() => {
        const tables = this.properties().filter(property => property.kind === 'foreignkey' && property.foreignKey?.table).map(property => property.foreignKey.table);

        for (const table of new Set(tables)) {
            this.getForeignKeyRows(table).subscribe(rows => this.foreignKeyRows.update(loaded => ({...loaded, [table]: rows})));
        }
    });

    /**
     * the paths (e.g. contract.start_date) of the required properties of the schema that are empty in the value and of the incomplete tables, nested objects included
     * @param schema
     * @param value
     */
    public static findMissingRequired(schema: {properties?: {[property: string]: {[keyword: string]: unknown}}, required?: string[]} | undefined, value: {[property: string]: unknown} | undefined): string[] {
        const missing: string[] = [];

        for (const [name, definition] of Object.entries(schema?.properties ?? {})) {
            const propertyValue = value?.[name] ?? definition.default;

            const isIncompleteTable = definition.type == 'array' && SystemJsonObject.isIncompleteTable(definition, propertyValue);
            if ((schema.required?.includes(name) && SystemJsonObject.isEmptyValue(propertyValue)) || isIncompleteTable) missing.push(name);

            if (definition.type == 'object' && definition.format != 'relate' && definition.format != 'address') {
                const nested = SystemJsonObject.findMissingRequired(definition, propertyValue as {[property: string]: unknown});
                missing.push(...nested.map(path => `${name}.${path}`));
            }
        }

        return missing;
    }

    /**
     * whether a table holds fewer filled rows than its minItems, or a row lacks one of the required fields of the rows
     * @param definition
     * @param rows
     */
    private static isIncompleteTable(definition: {[keyword: string]: unknown}, rows: unknown): boolean {
        const items: unknown[] = Array.isArray(rows) ? rows : [];
        const itemsSchema = definition.items as {required?: string[]} | undefined;
        const required: string[] = itemsSchema?.required ?? [];
        if (typeof definition.minItems == 'number' && SystemJsonObject.countFilledEntries(items) < definition.minItems) return true;

        return items.some(row => required.some(field => SystemJsonObject.isEmptyValue((row as {[field: string]: unknown})?.[field])));
    }

    /**
     * the number of entries of a table or multiselect that hold a value, empty rows not counted
     * @param entries
     */
    private static countFilledEntries(entries: unknown): number {
        return (Array.isArray(entries) ? entries : []).filter(entry => !SystemJsonObject.isEmptyRow(entry)).length;
    }

    /**
     * whether a table row holds no value at all, an object row counts as empty when all of its fields are
     * @param row
     */
    private static isEmptyRow(row: unknown): boolean {
        if (row && typeof row == 'object' && !Array.isArray(row)) return Object.values(row).every(value => SystemJsonObject.isEmptyValue(value));

        return SystemJsonObject.isEmptyValue(row);
    }

    /**
     * whether a property value counts as not filled in: nothing, an empty text, an empty list or an object without any value, e.g. an empty address; false and 0 are values
     * @param propertyValue
     */
    public static isEmptyValue(propertyValue: unknown): boolean {
        if (propertyValue && typeof propertyValue == 'object' && !Array.isArray(propertyValue)) return Object.values(propertyValue).every(value => SystemJsonObject.isEmptyValue(value));

        return propertyValue === undefined || propertyValue === null || propertyValue === '' || (Array.isArray(propertyValue) && propertyValue.length == 0);
    }

    /**
     * writes an incoming ngModel value into the value signal, parses a json string when useRawValue is set
     * @param val
     */
    public writeValue(val: {[property: string]: unknown} | string): void {
        let parsed: unknown = val;

        if (this.useRawValue() && typeof val === 'string') {
            try {
                parsed = JSON.parse(val);
            } catch {
                parsed = {};
            }
        }

        this.value.set(parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? {...parsed as {[property: string]: unknown}} : {});
    }

    /**
     * set a property of the object, keeping the other properties, and propagate the change
     * @param property
     * @param propertyValue
     */
    public setProperty(property: string, propertyValue: unknown): void {
        this.value.update(current => ({...current, [property]: propertyValue}));
        this.emit();
    }

    /**
     * sets a date property, stored as YYYY-MM-DD whether the date input hands over a moment or a formatted date
     * @param property
     * @param date
     */
    public setDateProperty(property: string, date: {format?: (format: string) => string} | string | null): void {
        this.setProperty(property, date && typeof date === 'object' && date.format ? date.format('YYYY-MM-DD') : (date || null));
    }

    /**
     * sets a time property, stored as HH:mm
     * @param property
     * @param time the moment the time input hands over
     */
    public setTimeProperty(property: string, time: {format?: (format: string) => string, isValid?: () => boolean} | null): void {
        this.setProperty(property, time?.format && (time.isValid?.() ?? true) ? time.format('HH:mm') : null);
    }

    /**
     * sets a date and time property entered in the time zone of the user, stored as an iso timestamp in utc
     * @param property
     * @param dateTime the moment the date or the time input hands over
     */
    public setDateTimeProperty(property: string, dateTime: {clone?: () => {utc: () => {format: (format: string) => string}}, isValid?: () => boolean} | null): void {
        this.setProperty(property, dateTime?.clone && (dateTime.isValid?.() ?? true) ? dateTime.clone().utc().format('YYYY-MM-DDTHH:mm:ss[Z]') : null);
    }

    /**
     * focuses the input of the first property
     */
    public focus(): void {
        this.inputElements()[0]?.focus?.();
    }

    /**
     * the values a property may take, from a domain validation, from a oneOf list of const and title or from a plain enum, undefined for a property without a value list
     * @param definition
     * @param languageService translates the titles
     * @param metadataService resolves the domain validation
     */
    public static readOptions(definition: {[keyword: string]: unknown}, languageService: language, metadataService: metadata): SystemJsonObjectPropertyOptionI[] | undefined {
        const buildOption = (value: string, title: string): SystemJsonObjectPropertyOptionI => ({value, title, display: languageService.getLabel(title)});

        if (typeof definition['x-domainvalidation'] === 'string') {
            const domainValidation = definition['x-domainvalidation'];
            if (!metadataService.getDomainValidationByName(domainValidation)) return [];

            return languageService.getDisplayOptions(domainValidation, true).map(option => ({value: option.value, title: option.display, display: option.display}));
        }

        if (Array.isArray(definition.oneOf)) {
            return (definition.oneOf as {const?: unknown, title?: string}[])
                .filter(option => option.const !== undefined)
                .map(option => buildOption(String(option.const), option.title || String(option.const)));
        }

        return Array.isArray(definition.enum) ? definition.enum.map(option => buildOption(String(option), String(option))) : undefined;
    }

    /**
     * the input a property is rendered with
     * @param type
     * @param format
     * @param options
     */
    private readKind(type: string, format: string, options: SystemJsonObjectPropertyOptionI[] | undefined): SystemJsonObjectPropertyKindT {
        if (format === 'foreignkey') return 'foreignkey';
        if (format === 'address') return 'address';
        if (format === 'time') return 'time';
        if (format === 'date-time') return 'datetime';
        if (options) return 'enum';
        if (format === 'relate') return 'relate';
        if (type === 'string' && ['date', 'textarea', 'html'].includes(format)) return format as SystemJsonObjectPropertyKindT;
        if (['boolean', 'number', 'integer', 'label', 'array', 'object'].includes(type)) return type as SystemJsonObjectPropertyKindT;

        return 'text';
    }

    /**
     * the read only text of a property value
     * @param property
     * @param propertyValue
     */
    private formatDisplayValue(property: SystemJsonObjectPropertyI, propertyValue: unknown): string {
        if (propertyValue === undefined || propertyValue === null || propertyValue === '') return '';

        if (property.kind === 'enum') {
            const option = property.options.find(o => o.value === String(propertyValue));
            return option ? option.display : String(propertyValue);
        }

        if (property.kind === 'multiselect') {
            const values: unknown[] = Array.isArray(propertyValue) ? propertyValue : [];
            return values.map(entry => property.options?.find(o => o.value === String(entry))?.display ?? String(entry)).join(', ');
        }

        if (property.kind === 'foreignkey') {
            const option = this.buildForeignKeyOptions(property.foreignKey).find(o => o.value === String(propertyValue));
            return option ? option.display : String(propertyValue);
        }

        if (property.kind === 'relate') return (propertyValue as SystemJsonRelateValueI).summary_text ?? '';

        if (property.kind === 'date') return moment(propertyValue).format(this.userpreferences.getDateFormat());

        if (property.kind === 'time') return moment(propertyValue, 'HH:mm').format(this.userpreferences.getTimeFormat());

        if (property.kind === 'datetime') return moment(propertyValue).format(`${this.userpreferences.getDateFormat()} ${this.userpreferences.getTimeFormat()}`);

        return String(propertyValue);
    }

    /**
     * the rows of a table, taken from the load task that holds it or requested once per session from the configurator
     * @param table
     */
    private getForeignKeyRows(table: string): Observable<{[column: string]: unknown}[]> {
        const loaded = this.configurationService.getData(table);
        if (loaded) return of(Array.isArray(loaded) ? loaded : Object.values(loaded));

        if (!FOREIGN_KEY_ROWS.has(table)) {
            FOREIGN_KEY_ROWS.set(table, this.backend.getRequest(`configuration/configurator/entries/${table}`).pipe(
                catchError(() => of([])),
                shareReplay(1)
            ));
        }

        return FOREIGN_KEY_ROWS.get(table);
    }

    /**
     * the values a foreign key property may take, one per loaded row of its table, sorted by their display text
     * @param foreignKey
     */
    private buildForeignKeyOptions(foreignKey: SystemJsonForeignKeyI | undefined): SystemJsonObjectPropertyOptionI[] {
        const rows = foreignKey?.table ? this.foreignKeyRows()[foreignKey.table] ?? [] : [];

        return rows
            .map(row => {
                const value = String(row[foreignKey.value || 'id'] ?? '');
                const display = String(row[foreignKey.display || 'name'] ?? value);
                return {value, title: display, display};
            })
            .filter(option => option.value !== '')
            .sort((a, b) => a.display.localeCompare(b.display));
    }

    /**
     * emits the current object, serialised to a json string when useRawValue is set
     */
    private emit(): void {
        this.onChange(this.useRawValue() ? JSON.stringify(this.value()) as unknown as {[property: string]: unknown} : this.value());
    }
}
