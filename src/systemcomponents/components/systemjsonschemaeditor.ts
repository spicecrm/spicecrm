/**
 * @module SystemComponents
 */
import {Component, computed, DestroyRef, inject, Injector, model, signal, WritableSignal} from '@angular/core';
import {ngModelProvider, SystemInputGeneric} from "./systeminputgeneric";
import {
    SystemJsonSchemaDefinitionI,
    SystemJsonSchemaEditorNodeI,
    SystemJsonSchemaEditorPaneT,
    SystemJsonSchemaFieldTypeOptionI,
    SystemJsonSchemaFieldTypeT,
    SystemJsonSchemaOptionI,
    SystemJsonSchemaOptionSourceT,
    SystemJsonForeignKeyI
} from "../interfaces/systemcomponents.interfaces";
import {language} from "../../services/language.service";
import {metadata} from "../../services/metadata.service";
import {modelutilities} from "../../services/modelutilities.service";
import {CdkDragDrop, moveItemInArray} from "@angular/cdk/drag-drop";
import {outputToObservable, takeUntilDestroyed} from "@angular/core/rxjs-interop";
import {switchMap} from "rxjs/operators";
import {modal} from "../../services/modal.service";
import {JSON_SCHEMA_FIELD_TYPES, SystemJsonSchemaEditorAddModal} from "./systemjsonschemaeditoraddmodal";

/**
 * ngModel two way binding component - visual editor for an object json schema held as json string: a structure tree of sections and fields, the attributes of the selected entry and a live preview of the form in edit and display mode
 */
/**
 * the parts of an address field, written into its schema so the schema describes the stored address on its own
 */
const ADDRESS_PROPERTIES: {[property: string]: SystemJsonSchemaDefinitionI} = {
    street: {type: 'string', title: 'LBL_STREET'},
    street_number: {type: 'string', title: 'LBL_STREET_NUMBER'},
    street_number_suffix: {type: 'string', title: 'LBL_STREET_NUMBER_SUFFIX'},
    attn: {type: 'string', title: 'LBL_ATTN'},
    postalcode: {type: 'string', title: 'LBL_POSTALCODE'},
    city: {type: 'string', title: 'LBL_CITY'},
    district: {type: 'string', title: 'LBL_DISTRICT'},
    state: {type: 'string', title: 'LBL_STATE'},
    country: {type: 'string', title: 'LBL_COUNTRY'},
    latitude: {type: 'number', title: 'LBL_LATITUDE'},
    longitude: {type: 'number', title: 'LBL_LONGITUDE'}
};

/**
 * the parts of a relate field: the module, the id and the summary text of the picked record, as the relate input stores them
 */
const RELATE_PROPERTIES: {[property: string]: SystemJsonSchemaDefinitionI} = {
    module: {type: 'string', title: 'LBL_MODULE'},
    id: {type: 'string', title: 'LBL_ID'},
    summary_text: {type: 'string', title: 'LBL_NAME'}
};

@Component({
    selector: 'system-json-schema-editor',
    templateUrl: '../templates/systemjsonschemaeditor.html',
    providers: [ngModelProvider(SystemJsonSchemaEditor)],
    host: {style: 'display:block; height:100%'},
    standalone: false
})
export class SystemJsonSchemaEditor extends SystemInputGeneric<string> {

    /**
     * what the right pane shows
     */
    public pane = model<SystemJsonSchemaEditorPaneT>('field');

    /**
     * the field types the editor offers, with their translated names for the field type list, sorted alphabetically by them
     */
    public readonly fieldTypes: (SystemJsonSchemaFieldTypeOptionI & {display: string})[];

    /**
     * unique id prefix for the radio inputs of the template
     */
    public readonly componentId: string = inject(modelutilities).generateGuid();

    /**
     * the names of the domain validations a dropdown field can take its values from, sorted
     */
    public readonly domainValidationNames: string[];

    /**
     * the schema being edited
     */
    public schema: WritableSignal<SystemJsonSchemaDefinitionI> = signal<SystemJsonSchemaDefinitionI>({type: 'object', properties: {}});

    /**
     * the path of the selected entry, empty while the root object is selected
     */
    public selectedPath: WritableSignal<string[]> = signal<string[]>([]);


    /**
     * the values entered in the preview, never written to the schema
     */
    public previewValues: WritableSignal<{[property: string]: unknown}> = signal<{[property: string]: unknown}>({});

    /**
     * whether the preview shows the form in edit mode rather than read only
     */
    public isPreviewEditMode: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * whether the preview marks the required fields that are empty and the tables with too few rows, as a failed save does
     */
    public isPreviewValidated: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * whether the preview shows the entered values as the json they are stored as next to the form
     */
    public isPreviewJsonShown: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the values entered in the preview as formatted json
     */
    public readonly previewJson = computed<string>(() => JSON.stringify(this.previewValues() ?? {}, null, 2));

    /**
     * the description of the schema, what it captures and why
     */
    public readonly description = computed<string>(() => (this.schema().description as string) ?? '');

    /**
     * the entries of the structure tree in display order
     */
    public readonly nodes = computed<SystemJsonSchemaEditorNodeI[]>(() => this.buildNodes(this.schema(), [], 0));

    /**
     * the schema of the selected entry, undefined while the root object is selected
     */
    public readonly selectedDefinition = computed<SystemJsonSchemaDefinitionI | undefined>(() =>
        this.selectedPath().length ? this.getDefinition(this.schema(), this.selectedPath()) : undefined
    );

    /**
     * the property name of the selected entry
     */
    public readonly selectedName = computed<string>(() => this.selectedPath().at(-1) ?? '');

    /**
     * the field type of the selected entry
     */
    public readonly selectedFieldType = computed<SystemJsonSchemaFieldTypeT | undefined>(() =>
        this.selectedDefinition() ? this.readFieldType(this.selectedDefinition()) : undefined
    );

    /**
     * whether the selected field must be filled in, listed in the required keyword of the object holding it
     */
    public readonly selectedIsRequired = computed<boolean>(() => {
        const path = this.selectedPath();
        return !!path.length && !!this.getContainer(this.schema(), path)?.required?.includes(path.at(-1));
    });

    /**
     * the modules of the selected relate field in the order they are offered
     */
    public readonly selectedRelateModules = computed<string[]>(() => this.selectedDefinition()?.['x-modules'] ?? []);

    /**
     * the module the selected relate field offers first, the first module when none is set
     */
    public readonly selectedDefaultRelateModule = computed<string>(() => this.selectedDefinition()?.['x-default-module'] || this.selectedRelateModules()[0]);

    /**
     * the values of the selected dropdown or multiselect field
     */
    public readonly selectedOptions = computed<SystemJsonSchemaOptionI[]>(() => this.readOptionsHolder(this.selectedDefinition())?.oneOf ?? []);

    /**
     * where the values of the selected dropdown or multiselect field come from
     */
    public readonly selectedOptionSource = computed<SystemJsonSchemaOptionSourceT>(() => this.readOptionsHolder(this.selectedDefinition())?.['x-domainvalidation'] !== undefined ? 'domain' : 'manual');

    /**
     * the domain validation the selected dropdown or multiselect field takes its values from
     */
    public readonly selectedDomainValidation = computed<string | undefined>(() => this.readOptionsHolder(this.selectedDefinition())?.['x-domainvalidation']);

    /**
     * the values of the selected dropdown field with their translated labels, for the default value list
     */
    public readonly selectedOptionDisplays = computed<{value: string, display: string}[]>(() => {
        const domainValidation = this.selectedDomainValidation();
        if (domainValidation !== undefined) {
            return this.metadata.getDomainValidationByName(domainValidation) ? this.language.getDisplayOptions(domainValidation, true) : [];
        }

        return this.selectedOptions().map(option => ({value: option.const, display: option.title ? this.language.getLabel(option.title) : option.const}));
    });

    /**
     * the translations of the field type names and the option labels
     */
    private language = inject(language);

    /**
     * the domain validations a dropdown field can take its values from
     */
    private metadata = inject(metadata);

    /**
     * opens the prompt for the type of a new field
     */
    private modal = inject(modal);

    /**
     * the injector the prompt is opened with
     */
    private injector = inject(Injector);

    /**
     * ends the prompt subscriptions with the component
     */
    private destroyRef = inject(DestroyRef);

    constructor() {
        super();
        this.fieldTypes = JSON_SCHEMA_FIELD_TYPES.map(fieldType => ({...fieldType, display: this.language.getLabel(fieldType.label)})).sort((a, b) => a.display.localeCompare(b.display));
        this.domainValidationNames = this.metadata.getDomainValidationNames();
    }

    /**
     * reads the schema from a json string, starting with an empty object schema when the string holds none
     * @param val
     */
    public writeValue(val: string): void {
        this.schema.set(this.parseSchema(val) ?? {type: 'object', properties: {}});
        this.selectedPath.set([]);
        this.previewValues.set({});
        this.value.set(val);
    }

    /**
     * takes over the schema edited as json: the text is handed on as it is, the structure follows whenever the text is a valid json object
     * @param source
     */
    public setSource(source: string): void {
        const schema = this.parseSchema(source);
        if (schema) this.schema.set(schema);

        this.value.set(source);
        this.onChange(source);
    }

    /**
     * the object schema in a json string, undefined when the string holds no json object
     * @param source
     */
    private parseSchema(source: string): SystemJsonSchemaDefinitionI | undefined {
        let parsed: unknown;

        try {
            parsed = typeof source === 'string' && source ? JSON.parse(source) : source;
        } catch {
            return undefined;
        }

        if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) return undefined;

        const definition = parsed as SystemJsonSchemaDefinitionI;
        return definition.type === 'object' && definition.properties ? definition : {...definition, type: 'object', properties: {}};
    }

    /**
     * selects an entry of the structure tree and shows its attributes, an empty path selects the root object
     * @param path
     */
    public select(path: string[]): void {
        this.selectedPath.set(path);
        this.pane.set('field');
    }

    /**
     * asks for the type of a new field and adds it underneath the node, at the top level without a node
     * @param node
     */
    public promptAddField(node?: SystemJsonSchemaEditorNodeI): void {
        this.modal.openStaticModal(SystemJsonSchemaEditorAddModal, true, this.injector).pipe(
            switchMap(componentRef => outputToObservable(componentRef.instance.response)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(fieldType => this.addField(node?.path ?? [], fieldType));
    }

    /**
     * adds a field of the given type and shows its attributes: inside a section or table at its end, below any other field, at the end of the schema for an empty path
     * @param path
     * @param fieldType
     */
    public addField(path: string[], fieldType: SystemJsonSchemaFieldTypeT = 'text'): void {
        const target = path.length ? this.getDefinition(this.schema(), path) : undefined;
        const isInside = !path.length || !!this.getChildren(target);
        const containerPath = isInside ? path : path.slice(0, -1);
        let name = '';

        this.updateSchema(schema => {
            const children = this.getChildren(this.getDefinition(schema, containerPath) ?? schema);
            name = this.buildUniqueName(children, fieldType == 'section' ? 'section' : 'field');

            const entries = Object.entries(children);
            const position = isInside ? entries.length : entries.findIndex(([key]) => key == path.at(-1)) + 1;
            entries.splice(position, 0, [name, this.createDefinition(fieldType)]);
            this.replaceChildren(children, entries);
        });

        this.select([...containerPath, name]);
    }

    /**
     * removes an entry with everything it contains, selecting its parent when the entry was selected
     * @param path
     */
    public removeField(path: string[]): void {
        this.updateSchema(schema => {
            delete this.getParentChildren(schema, path)[path.at(-1)];
            this.setRequiredName(this.getContainer(schema, path), path.at(-1), false);
        });

        const selectedKey = this.selectedPath().join('.');
        const removedKey = path.join('.');
        if (selectedKey == removedKey || selectedKey.startsWith(removedKey + '.')) this.selectedPath.set(path.slice(0, -1));
    }

    /**
     * moves a dragged entry in front of the entry it is dropped on, into that entry's section, or to the end of the schema when dropped below the last entry; a section is never moved into itself
     * @param event
     */
    public dropField(event: CdkDragDrop<SystemJsonSchemaEditorNodeI[]>): void {
        const dragged = this.nodes()[event.previousIndex];
        const others = this.nodes().filter(node => node !== dragged);
        const anchor = others[event.currentIndex];
        const draggedKey = dragged.path.join('.');

        if (event.previousIndex == event.currentIndex) return;
        if (anchor && (anchor.path.join('.') + '.').startsWith(draggedKey + '.')) return;

        const targetPath = anchor ? anchor.path.slice(0, -1) : [];
        let name = dragged.name;

        this.updateSchema(schema => {
            const sourceChildren = this.getParentChildren(schema, dragged.path);
            const definition = sourceChildren[dragged.name];
            const sourceContainer = this.getContainer(schema, dragged.path);
            const isRequired = !!sourceContainer?.required?.includes(dragged.name);
            delete sourceChildren[dragged.name];
            this.setRequiredName(sourceContainer, dragged.name, false);

            const targetChildren = this.getChildren(this.getDefinition(schema, targetPath) ?? schema);
            if (targetChildren !== sourceChildren && targetChildren[name]) name = this.buildUniqueName(targetChildren, name);

            const entries = Object.entries(targetChildren);
            const position = anchor ? entries.findIndex(([key]) => key == anchor.name) : entries.length;
            entries.splice(position, 0, [name, definition]);
            this.replaceChildren(targetChildren, entries);
            this.setRequiredName(this.getContainer(schema, [...targetPath, name]), name, isRequired);
        });

        this.selectedPath.set([...targetPath, name]);
    }

    /**
     * renames the selected entry, keeping its position; a name that is empty or taken in the section is ignored
     * @param newName
     */
    public renameSelected(newName: string): void {
        const path = this.selectedPath();
        const name = (newName ?? '').toLowerCase().replace(/[^a-z0-9_]/g, '_');
        if (!path.length || !name || name == path.at(-1)) return;

        let isRenamed = false;

        this.updateSchema(schema => {
            const children = this.getParentChildren(schema, path);
            if (children[name]) return;

            this.replaceChildren(children, Object.keys(children).map(key => [key == path.at(-1) ? name : key, children[key]]));

            const container = this.getContainer(schema, path);
            if (container?.required?.includes(path.at(-1))) container.required = container.required.map(required => required == path.at(-1) ? name : required);
            isRenamed = true;
        });

        if (isRenamed) this.selectedPath.set([...path.slice(0, -1), name]);
    }

    /**
     * marks the selected field as one that must be filled in, or not
     * @param isRequired
     */
    public setRequired(isRequired: boolean): void {
        const path = this.selectedPath();
        if (!path.length) return;

        this.updateSchema(schema => this.setRequiredName(this.getContainer(schema, path), path.at(-1), isRequired));
    }

    /**
     * sets the least or the most number of rows of the selected table, dropping the limit when it is empty
     * @param keyword
     * @param limit
     */
    public setItemLimit(keyword: 'minItems' | 'maxItems', limit: number | string | null): void {
        const count = limit === null || limit === '' ? NaN : Number(limit);

        this.updateSelected(definition => {
            if (Number.isInteger(count) && count >= 0) {
                definition[keyword] = count;
            } else {
                delete definition[keyword];
            }
        });
    }

    /**
     * sets the label key of the selected entry
     * @param title
     */
    public setTitle(title: string): void {
        this.updateSelected(definition => {
            if (title) {
                definition.title = title;
            } else {
                delete definition.title;
            }
        });
    }

    /**
     * changes the field type of the selected entry, keeping its label and the fields of a section or table
     * @param fieldType
     */
    public setFieldType(fieldType: SystemJsonSchemaFieldTypeT): void {
        this.updateSelected(definition => {
            const children = this.getChildren(definition);
            const changed = this.createDefinition(fieldType);
            const changedChildren = this.getChildren(changed);

            if (children && changedChildren) Object.assign(changedChildren, children);
            if (definition.title) changed.title = definition.title;

            Object.keys(definition).forEach(keyword => delete definition[keyword]);
            Object.assign(definition, changed);
        });
    }

    /**
     * sets the default value of the selected field, removing it when it is empty
     * @param defaultValue
     */
    public setDefault(defaultValue: unknown): void {
        this.updateSelected(definition => {
            if (defaultValue === null || defaultValue === undefined || defaultValue === '') {
                delete definition.default;
            } else {
                definition.default = defaultValue;
            }
        });
    }

    /**
     * sets the default date of the selected field, stored as YYYY-MM-DD whether the date input hands over a moment or a formatted date
     * @param date
     */
    public setDefaultDate(date: {format?: (format: string) => string} | string | null): void {
        this.setDefault(date && typeof date === 'object' && date.format ? date.format('YYYY-MM-DD') : date);
    }

    /**
     * sets the description of the schema, removing it when it is empty
     * @param description
     */
    public setDescription(description: string): void {
        this.updateSchema(schema => {
            if (description) {
                schema.description = description;
            } else {
                delete schema.description;
            }
        });
    }

    /**
     * switches the selected dropdown or multiselect field between values entered by hand and the values of a domain validation, dropping the values and the default of the other source
     * @param source
     */
    public setOptionSource(source: SystemJsonSchemaOptionSourceT): void {
        if (source == this.selectedOptionSource()) return;

        this.updateSelected(definition => {
            delete definition.default;
            const holder = this.getOptionsHolder(definition);
            if (source == 'domain') {
                delete holder.oneOf;
                delete holder.enum;
                holder['x-domainvalidation'] = '';
            } else {
                delete holder['x-domainvalidation'];
                holder.oneOf = [];
            }
        });
    }

    /**
     * sets the domain validation the selected dropdown or multiselect field takes its values from, dropping a default that is no value of it
     * @param domainValidation
     */
    public setDomainValidation(domainValidation: string): void {
        this.updateSelected(definition => {
            this.getOptionsHolder(definition)['x-domainvalidation'] = domainValidation ?? '';
            delete definition.default;
        });
    }

    /**
     * sets the table, the value field or the display field the selected foreign key field takes its values from, dropping its default
     * @param part
     * @param value
     */
    public setForeignKey(part: keyof SystemJsonForeignKeyI, value: string): void {
        this.updateSelected(definition => {
            definition['x-foreignkey'] = {table: '', value: 'id', display: 'name', ...definition['x-foreignkey'], [part]: value ?? ''};
            delete definition.default;
        });
    }

    /**
     * adds an empty module row to the selected relate field
     */
    public addRelateModule(): void {
        this.updateSelected(definition => {
            definition['x-modules'] = [...(definition['x-modules'] ?? []), ''];
        });
    }

    /**
     * sets the module of a row of the selected relate field, keeping the default on the row
     * @param index
     * @param module
     */
    public setRelateModule(index: number, module: string): void {
        this.updateSelected(definition => {
            const previous = definition['x-modules'][index];
            definition['x-modules'][index] = module ?? '';
            if (definition['x-default-module'] == previous) definition['x-default-module'] = module ?? '';
        });
    }

    /**
     * removes a module row of the selected relate field, the last row stays, a removed default falls back to the first module
     * @param index
     */
    public removeRelateModule(index: number): void {
        this.updateSelected(definition => {
            if (definition['x-modules'].length < 2) return;

            const [removed] = definition['x-modules'].splice(index, 1);
            if (definition['x-default-module'] == removed) definition['x-default-module'] = definition['x-modules'][0];
        });
    }

    /**
     * makes the module of a row the one the selected relate field offers first
     * @param module
     */
    public setDefaultRelateModule(module: string): void {
        this.updateSelected(definition => {
            definition['x-default-module'] = module;
        });
    }

    /**
     * moves a module row of the selected relate field to the position it was dropped at
     * @param event
     */
    public dropRelateModule(event: CdkDragDrop<string[]>): void {
        this.updateSelected(definition => {
            moveItemInArray(definition['x-modules'], event.previousIndex, event.currentIndex);
        });
    }

    /**
     * adds an empty value to the selected dropdown or multiselect field
     */
    public addOption(): void {
        this.updateSelected(definition => {
            const holder = this.getOptionsHolder(definition);
            holder.oneOf = [...(holder.oneOf ?? []), {const: '', title: ''}];
        });
    }

    /**
     * sets the stored value or the label key of a value of the selected dropdown or multiselect field
     * @param index
     * @param keyword
     * @param optionValue
     */
    public setOption(index: number, keyword: 'const' | 'title', optionValue: string): void {
        this.updateSelected(definition => {
            const holder = this.getOptionsHolder(definition);
            holder.oneOf[index] = {...holder.oneOf[index], [keyword]: optionValue ?? ''};
        });
    }

    /**
     * removes a value from the selected dropdown or multiselect field
     * @param index
     */
    public removeOption(index: number): void {
        this.updateSelected(definition => {
            const holder = this.getOptionsHolder(definition);
            holder.oneOf = holder.oneOf.filter((option, optionIndex) => optionIndex != index);
        });
    }

    /**
     * the entries of the structure tree below the given schema, depth first in property order
     * @param definition
     * @param path
     * @param depth
     */
    private buildNodes(definition: SystemJsonSchemaDefinitionI, path: string[], depth: number): SystemJsonSchemaEditorNodeI[] {
        return Object.entries(this.getChildren(definition) ?? {}).flatMap(([name, child]) => {
            const fieldType = this.readFieldType(child);
            const node: SystemJsonSchemaEditorNodeI = {
                path: [...path, name],
                name,
                title: child.title,
                fieldType,
                icon: JSON_SCHEMA_FIELD_TYPES.find(type => type.value == fieldType).icon,
                depth,
                isContainer: fieldType == 'section' || fieldType == 'table'
            };

            return [node, ...this.buildNodes(child, node.path, depth + 1)];
        });
    }

    /**
     * the field type a schema stands for
     * @param definition
     */
    private readFieldType(definition: SystemJsonSchemaDefinitionI): SystemJsonSchemaFieldTypeT {
        if (definition.format == 'relate') return 'relate';
        if (definition.format == 'foreignkey') return 'foreignkey';
        if (definition.format == 'address') return 'address';
        if (definition.format == 'time') return 'time';
        if (definition.format == 'date-time') return 'datetime';
        if (definition.type == 'array' && definition.items?.type != 'object') return 'multiselect';

        switch (definition.type) {
            case 'object':
                return 'section';
            case 'array':
                return 'table';
            case 'boolean':
                return 'checkbox';
            case 'integer':
                return 'integer';
            case 'number':
                return 'decimal';
        }

        if (Array.isArray(definition.oneOf) || Array.isArray(definition.enum) || definition['x-domainvalidation'] !== undefined) return 'dropdown';

        return ['date', 'textarea', 'html'].includes(definition.format) ? definition.format as SystemJsonSchemaFieldTypeT : 'text';
    }

    /**
     * a new empty schema of the given field type
     * @param fieldType
     */
    private createDefinition(fieldType: SystemJsonSchemaFieldTypeT): SystemJsonSchemaDefinitionI {
        switch (fieldType) {
            case 'date':
                return {type: 'string', format: 'date'};
            case 'time':
                return {type: 'string', format: 'time'};
            case 'datetime':
                return {type: 'string', format: 'date-time'};
            case 'textarea':
                return {type: 'string', format: 'textarea'};
            case 'html':
                return {type: 'string', format: 'html'};
            case 'relate':
                return {type: 'object', format: 'relate', 'x-modules': [''], properties: structuredClone(RELATE_PROPERTIES), additionalProperties: false};
            case 'foreignkey':
                return {type: 'string', format: 'foreignkey', 'x-foreignkey': {table: '', value: 'id', display: 'name'}};
            case 'dropdown':
                return {type: 'string', oneOf: []};
            case 'address':
                return {type: 'object', format: 'address', properties: structuredClone(ADDRESS_PROPERTIES), additionalProperties: false};
            case 'multiselect':
                return {type: 'array', uniqueItems: true, items: {type: 'string', oneOf: []}};
            case 'decimal':
                return {type: 'number'};
            case 'integer':
                return {type: 'integer'};
            case 'checkbox':
                return {type: 'boolean'};
            case 'section':
                return {type: 'object', properties: {}};
            case 'table':
                return {type: 'array', items: {type: 'object', properties: {}}};
            default:
                return {type: 'string'};
        }
    }

    /**
     * the fields of a section, or of the rows of a table, undefined for any other field
     * @param definition
     */
    private getChildren(definition: SystemJsonSchemaDefinitionI): {[property: string]: SystemJsonSchemaDefinitionI} | undefined {
        if (definition?.type == 'object' && definition.format != 'relate' && definition.format != 'address') return definition.properties ??= {};
        if (definition?.type == 'array' && definition.items?.type == 'object') return definition.items.properties ??= {};

        return undefined;
    }

    /**
     * the schema of the entry at the given path
     * @param schema
     * @param path
     */
    private getDefinition(schema: SystemJsonSchemaDefinitionI, path: string[]): SystemJsonSchemaDefinitionI | undefined {
        return path.reduce<SystemJsonSchemaDefinitionI | undefined>((definition, name) => definition ? this.getChildren(definition)?.[name] : undefined, schema);
    }

    /**
     * the fields of the section that holds the entry at the given path
     * @param schema
     * @param path
     */
    private getParentChildren(schema: SystemJsonSchemaDefinitionI, path: string[]): {[property: string]: SystemJsonSchemaDefinitionI} {
        return this.getChildren(this.getDefinition(schema, path.slice(0, -1)));
    }

    /**
     * the schema holding the values of a field: the items of a multiselect, the field itself for a dropdown; creates the items of a multiselect when missing
     * @param definition
     */
    private getOptionsHolder(definition: SystemJsonSchemaDefinitionI): SystemJsonSchemaDefinitionI {
        return definition.type == 'array' ? definition.items ??= {type: 'string'} : definition;
    }

    /**
     * the schema holding the values of a field without changing it, undefined for no field
     * @param definition
     */
    private readOptionsHolder(definition: SystemJsonSchemaDefinitionI | undefined): SystemJsonSchemaDefinitionI | undefined {
        return definition?.type == 'array' ? definition.items : definition;
    }

    /**
     * the object schema holding the entry at the given path and its required keyword: the schema itself, a section, or the rows of a table
     * @param schema
     * @param path
     */
    private getContainer(schema: SystemJsonSchemaDefinitionI, path: string[]): SystemJsonSchemaDefinitionI | undefined {
        const parent = path.length > 1 ? this.getDefinition(schema, path.slice(0, -1)) : schema;

        return parent?.type == 'array' ? parent.items : parent;
    }

    /**
     * adds the name to or removes it from the required keyword of the object schema, dropping the keyword when it gets empty
     * @param container
     * @param name
     * @param isRequired
     */
    private setRequiredName(container: SystemJsonSchemaDefinitionI | undefined, name: string, isRequired: boolean): void {
        if (!container) return;

        const required = (container.required ?? []).filter(requiredName => requiredName != name);
        if (isRequired) required.push(name);

        if (required.length) {
            container.required = required;
        } else {
            delete container.required;
        }
    }

    /**
     * replaces the entries of a fields object in place by the given ones, in their order
     * @param children
     * @param entries
     */
    private replaceChildren(children: {[property: string]: SystemJsonSchemaDefinitionI}, entries: [string, SystemJsonSchemaDefinitionI][]): void {
        Object.keys(children).forEach(name => delete children[name]);
        entries.forEach(([name, definition]) => children[name] = definition);
    }

    /**
     * a property name starting with the prefix that is not taken in the fields object
     * @param children
     * @param prefix
     */
    private buildUniqueName(children: {[property: string]: SystemJsonSchemaDefinitionI}, prefix: string): string {
        let index = Object.keys(children).length + 1;
        while (children[`${prefix}_${index}`]) index++;

        return `${prefix}_${index}`;
    }

    /**
     * changes the schema of the selected entry
     * @param change
     */
    private updateSelected(change: (definition: SystemJsonSchemaDefinitionI) => void): void {
        const path = this.selectedPath();
        if (!path.length) return;

        this.updateSchema(schema => change(this.getDefinition(schema, path)));
    }

    /**
     * writes the parts into every address and relate field of the schema that does not describe them yet, sections and table rows included
     * @param definition
     */
    private describeComposedFields(definition: SystemJsonSchemaDefinitionI): void {
        const parts = definition.format == 'address' ? ADDRESS_PROPERTIES : definition.format == 'relate' ? RELATE_PROPERTIES : undefined;
        if (parts) {
            if (!definition.properties || !Object.keys(definition.properties).length) definition.properties = structuredClone(parts);
            definition.additionalProperties = false;
            return;
        }

        Object.values(this.getChildren(definition) ?? {}).forEach(child => this.describeComposedFields(child));
    }

    /**
     * changes a copy of the schema, then shows it and hands it on as json string
     * @param change
     */
    private updateSchema(change: (schema: SystemJsonSchemaDefinitionI) => void): void {
        const schema = structuredClone(this.schema());
        change(schema);
        this.describeComposedFields(schema);

        this.schema.set(schema);
        this.value.set(JSON.stringify(schema, null, 2));
        this.onChange(this.value());
    }
}
