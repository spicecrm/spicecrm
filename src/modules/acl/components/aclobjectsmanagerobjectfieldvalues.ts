/**
 * @module ModuleACL
 */
import {Component, ChangeDetectionStrategy, inject, input, OnInit, signal} from '@angular/core';
import {model} from '../../../services/model.service';
import {language} from '../../../services/language.service';
import {view} from '../../../services/view.service';
import {metadata} from '../../../services/metadata.service';
import {backend} from '../../../services/backend.service';
import {
    ACLFieldValueInputT,
    ACLFieldValueKindT,
    ACLFieldValueOperatorI,
    ACLFieldValueRowI,
    ACLModuleReference,
    ACLObjectFieldValueI,
    ACLSelectOptionI
} from '../interfaces/aclinterfaces';

/**
 * the operators a field value can use, in the order they are offered
 */
const ACL_FIELD_VALUE_OPERATORS: Record<string, ACLFieldValueOperatorI> = {
    EQ: {value: 'EQ', symbol: '='},
    NE: {value: 'NE', symbol: '≠'},
    GT: {value: 'GT', symbol: '>'},
    GTE: {value: 'GTE', symbol: '≥'},
    LT: {value: 'LT', symbol: '<'},
    LTE: {value: 'LTE', symbol: '≤'},
    LK: {value: 'LK', label: 'LBL_CONTAINS'},
    SW: {value: 'SW', label: 'LBL_STARTS_WITH'},
    SN: {value: 'SN', label: 'LBL_NOT_STARTS_WITH'},
    IN: {value: 'IN', label: 'LBL_IN'},
    NI: {value: 'NI', label: 'LBL_NOT_IN'},
    ISEMPTY: {value: 'ISEMPTY', label: 'LBL_EMPTY'},
    ISNEMPTY: {value: 'ISNEMPTY', label: 'LBL_NOT_EMPTY'},
    CU: {value: 'CU', label: 'LBL_CURRENT_USER_FIELD'},
    SYSHANDLER: {value: 'SYSHANDLER', label: 'LBL_SYSTEM_HANDLER'},
};

/**
 * the operators offered per kind of field
 */
const ACL_OPERATORS_BY_KIND: Record<ACLFieldValueKindT, string[]> = {
    enum: ['EQ', 'NE', 'IN', 'NI', 'ISEMPTY', 'ISNEMPTY', 'CU', 'SYSHANDLER'],
    bool: ['EQ', 'NE', 'ISEMPTY', 'ISNEMPTY', 'CU', 'SYSHANDLER'],
    number: ['EQ', 'NE', 'GT', 'GTE', 'LT', 'LTE', 'ISEMPTY', 'ISNEMPTY', 'CU', 'SYSHANDLER'],
    id: ['EQ', 'NE', 'IN', 'NI', 'ISEMPTY', 'ISNEMPTY', 'CU', 'SYSHANDLER'],
    // a plain text field keeps every operator, in the order the editor always offered them
    text: ['EQ', 'NE', 'GT', 'GTE', 'LT', 'LTE', 'LK', 'IN', 'NI', 'ISEMPTY', 'ISNEMPTY', 'SW', 'SN', 'CU', 'SYSHANDLER'],
};

/**
 * editor for the field values of an acl object, offering operators and value inputs that fit the type of each field
 */
@Component({
    selector: 'aclobjects-manager-object-fieldvalues',
    templateUrl: '../templates/aclobjectsmanagerobjectfieldvalues.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ACLObjectsManagerObjectFieldvalues implements OnInit {

    /**
     * the acl reference whose referenced record the field values are evaluated on, unset for the record itself
     */
    public reference = input<ACLModuleReference>();

    /**
     * the backend service, loads the fields of the acl type and the system handlers
     */
    public backend = inject(backend);

    /**
     * the view, tells if the object is being edited
     */
    public view = inject(view);

    /**
     * the metadata, provides the field definitions of the acl type module and the users
     */
    public metadata = inject(metadata);

    /**
     * the acl object being edited
     */
    public model = inject(model);

    /**
     * the language service, resolves field names and enum values
     */
    public language = inject(language);

    /**
     * the fields of the acl type, or of the referenced acl type, prepared for the editor
     */
    public rows = signal<ACLFieldValueRowI[]>([]);

    /**
     * the fields of the user a current user field value can compare with
     */
    public userFields: ACLSelectOptionI[] = [];

    /**
     * the system handler classes a field value can use
     */
    public handlerClasses: ACLSelectOptionI[] = [];

    /**
     * the fieldset rendered below the field values
     */
    public fieldset: string = '';

    /**
     * the id of the acl type the fields are loaded for
     */
    public loadedtype: string = '';

    /**
     * the comparisons a field can have with the current user field
     */
    public userFieldComparisons: {value: '' | 'NE', symbol: string}[] = [{value: '', symbol: '='}, {value: 'NE', symbol: '≠'}];

    /**
     * the comma separated values parsed into lists, per field id, reused as long as the stored value does not change
     */
    private valueLists: Record<string, {source: string, values: string[]}> = {};

    /**
     * the display texts of the values, per field id, operator and value
     */
    private displayValues: Record<string, string> = {};

    constructor() {
        this.userFields = this.buildUserFields();
        this.loadHandlerClasses();

        // get the config
        let componentconfig = this.metadata.getComponentConfig('ACLObjectsManagerObjectFieldvalues', 'SpiceACLObjects');
        this.fieldset = componentconfig.fieldset;
    }

    /**
     * loads the fields once the reference input is known
     */
    public ngOnInit(): void {
        this.handleType();
    }

    /**
     * the module of the acl type the field values restrict
     */
    private get aclModule(): string {
        return this.model.getField('spiceacltype_module');
    }

    /**
     * loads the fields of the acl type, or of the referenced acl type, once the type is known and prepares them for the editor
     */
    public handleType(): void {
        const reference = this.reference();
        const aclTypeId = reference ? reference.sysmodule_reference_id : this.model.getFieldValue('sysmodule_id');
        if (aclTypeId && this.loadedtype != aclTypeId) {
            this.loadedtype = aclTypeId;
            const module = reference ? reference.module : this.aclModule;
            this.backend.getRequest('module/SpiceACLObjects/modules/' + aclTypeId).subscribe((typedata: {authtypefields: {id: string, name: string}[]}) => {
                this.rows.set((typedata.authtypefields ?? []).map(field => this.buildRow(field, module, reference?.id ?? '')));
            });
        }
    }

    /**
     * prepares a field of the acl type or of a referenced acl type: its kind, the operators fitting it and, for an enum, its values
     * @param field
     * @param module the module the field belongs to
     * @param referenceId the reference the field is evaluated on, empty for the record itself
     */
    private buildRow(field: {id: string, name: string}, module: string, referenceId: string): ACLFieldValueRowI {
        const kind = this.getFieldKind(module, field.name);
        const operators = ACL_OPERATORS_BY_KIND[kind].map(operator => ACL_FIELD_VALUE_OPERATORS[operator]);

        const row: ACLFieldValueRowI = {
            id: field.id,
            key: `${referenceId}|${field.id}`,
            referenceId,
            module,
            name: field.name,
            displayName: this.language.getFieldDisplayName(module, field.name),
            kind,
            operators,
            enumOptions: kind == 'enum' ? this.language.getFieldDisplayOptions(module, field.name, true) : []
        };

        // an operator stored before the field got its kind stays selectable
        const storedOperator = this.getOperator(row);
        if (storedOperator && !operators.some(operator => operator.value == storedOperator)) {
            operators.push(ACL_FIELD_VALUE_OPERATORS[storedOperator] ?? {value: storedOperator, symbol: storedOperator});
        }

        return row;
    }

    /**
     * determines the kind of a field of a module from its definition
     * @param module
     * @param fieldName
     */
    private getFieldKind(module: string, fieldName: string): ACLFieldValueKindT {
        const fieldDefs = this.metadata.getFieldDefs(module, fieldName) ?? {};
        if (fieldDefs.options || ['enum', 'multienum', 'radioenum'].includes(fieldDefs.type)) return 'enum';

        switch (fieldDefs.type) {
            case 'bool':
                return 'bool';
            case 'int':
            case 'uint':
            case 'long':
            case 'float':
            case 'double':
            case 'decimal':
            case 'currency':
            case 'date':
            case 'datetime':
            case 'datetimecombo':
            case 'time':
                return 'number';
            case 'id':
            case 'relate':
                return 'id';
        }

        return fieldName.endsWith('_id') ? 'id' : 'text';
    }

    /**
     * the fields of the users module that are no links, sorted by their display name
     */
    private buildUserFields(): ACLSelectOptionI[] {
        const userFields = this.metadata.getModuleFields('Users') ?? {};
        return Object.values(userFields)
            .filter((fieldDefs: {name: string, type: string}) => fieldDefs.type != 'link')
            .map((fieldDefs: {name: string}) => ({value: fieldDefs.name, display: `${this.language.getFieldDisplayName('Users', fieldDefs.name)} (${fieldDefs.name})`}))
            .sort((a, b) => a.display.localeCompare(b.display));
    }

    /**
     * loads the system handler classes, displayed with their class name without the namespace
     */
    private loadHandlerClasses(): void {
        this.backend.getRequest('module/SpiceACLObjects/fieldhandlers').subscribe((response: {handlers: string[]}) => {
            this.handlerClasses = response.handlers.map(handler => ({value: handler, display: handler.split('\\').pop()}));
            // display texts built before the handlers were known showed the raw class name
            this.displayValues = {};
        });
    }

    /**
     * the input the value of a field renders, depending on its operator and kind
     * @param row
     */
    public getValueInput(row: ACLFieldValueRowI): ACLFieldValueInputT {
        return this.determineValueInput(row.kind, this.getOperator(row));
    }

    /**
     * the input a value needs for an operator on a field of the given kind
     * @param kind
     * @param operator
     */
    private determineValueInput(kind: ACLFieldValueKindT, operator: string): ACLFieldValueInputT {
        switch (operator) {
            case '':
            case 'ISEMPTY':
            case 'ISNEMPTY':
                return 'none';
            case 'CU':
                return 'userfield';
            case 'SYSHANDLER':
                return 'handler';
            case 'IN':
            case 'NI':
                return kind == 'enum' ? 'multienum' : 'text';
            case 'EQ':
            case 'NE':
                if (kind == 'enum') return 'enum';
                if (kind == 'bool') return 'bool';
                return 'text';
        }
        return 'text';
    }

    /**
     * true if a stored field value belongs to the field and the record of a row
     * @param fieldValue
     * @param row
     */
    private isRowFieldValue(fieldValue: ACLObjectFieldValueI, row: ACLFieldValueRowI): boolean {
        return fieldValue.spiceaclmodulefield_id == row.id && (fieldValue.spiceaclmodulereference_id || '') == row.referenceId;
    }

    /**
     * the stored field value of a row, undefined if the field is not restricted
     * @param row
     */
    private getFieldValueRecord(row: ACLFieldValueRowI): ACLObjectFieldValueI | undefined {
        const fieldValues: ACLObjectFieldValueI[] = this.model.getFieldValue('fieldvalues') || [];
        return fieldValues.find(fieldValue => this.isRowFieldValue(fieldValue, row));
    }

    /**
     * returns the stored field value of a row, adding an empty one if the field is not restricted yet
     * @param row
     */
    private ensureFieldValueRecord(row: ACLFieldValueRowI): ACLObjectFieldValueI {
        let fieldValue = this.getFieldValueRecord(row);
        if (!fieldValue) {
            fieldValue = {spiceaclobject_id: this.model.id, spiceaclmodulefield_id: row.id, operator: '', value1: '', value2: '', spiceaclmodulereference_id: row.referenceId || undefined};
            let fieldValues: ACLObjectFieldValueI[] = this.model.getFieldValue('fieldvalues');
            if (!fieldValues) {
                fieldValues = [];
                this.model.setField('fieldvalues', fieldValues);
            }
            fieldValues.push(fieldValue);
        }
        return fieldValue;
    }

    /**
     * the operator of a row, empty if the field is not restricted
     * @param row
     */
    public getOperator(row: ACLFieldValueRowI): string {
        return this.getFieldValueRecord(row)?.operator ?? '';
    }

    /**
     * how a field is compared with the current user field, kept in value2: NE for not equal, empty (as in every condition stored before) for equal
     * @param row
     */
    public getUserFieldComparison(row: ACLFieldValueRowI): '' | 'NE' {
        return this.getFieldValueRecord(row)?.value2 == 'NE' ? 'NE' : '';
    }

    /**
     * sets how a field is compared with the current user field, NE for not equal and empty for equal
     * @param row
     * @param comparison
     */
    public setUserFieldComparison(row: ACLFieldValueRowI, comparison: '' | 'NE'): void {
        this.ensureFieldValueRecord(row).value2 = comparison;
    }

    /**
     * the value of a row
     * @param row
     */
    public getValue(row: ACLFieldValueRowI): string {
        return this.getFieldValueRecord(row)?.value1 ?? '';
    }

    /**
     * sets the operator of a field, the value is cleared when the new operator needs a different kind of value
     * @param row
     * @param operator
     */
    public setOperator(row: ACLFieldValueRowI, operator: string): void {
        const fieldValue = this.ensureFieldValueRecord(row);
        if (this.determineValueInput(row.kind, fieldValue.operator) != this.determineValueInput(row.kind, operator)) {
            fieldValue.value1 = '';
        }
        // value2 holds the comparison of the current user field, it only survives as long as the operator stays
        if (fieldValue.operator != operator) fieldValue.value2 = '';
        fieldValue.operator = operator;
    }

    /**
     * sets the value of a row
     * @param row
     * @param value
     */
    public setValue(row: ACLFieldValueRowI, value: string): void {
        this.ensureFieldValueRecord(row).value1 = value;
    }

    /**
     * the values of a row whose value is a comma separated list, the same array as long as the stored value does not change
     * @param row
     */
    public getValueList(row: ACLFieldValueRowI): string[] {
        const source = this.getValue(row);
        if (this.valueLists[row.key]?.source !== source) {
            this.valueLists[row.key] = {source, values: source ? source.split(',').map(value => value.trim()) : []};
        }
        return this.valueLists[row.key].values;
    }

    /**
     * sets the value of a row from a list, stored comma separated
     * @param row
     * @param values
     */
    public setValueList(row: ACLFieldValueRowI, values: string[]): void {
        this.setValue(row, (values ?? []).join(','));
    }

    /**
     * the text shown for the value of a field while the object is not edited
     * @param row
     */
    public getDisplayValue(row: ACLFieldValueRowI): string {
        const operator = this.getOperator(row);
        const value = this.getValue(row);
        const cacheKey = `${row.key}|${operator}|${value}`;
        this.displayValues[cacheKey] ??= this.buildDisplayValue(row, this.determineValueInput(row.kind, operator), value);
        return this.displayValues[cacheKey];
    }

    /**
     * builds the text shown for a value, using the display texts of enum values, user fields and handlers
     * @param row
     * @param valueInput
     * @param value
     */
    private buildDisplayValue(row: ACLFieldValueRowI, valueInput: ACLFieldValueInputT, value: string): string {
        const findDisplay = (options: ACLSelectOptionI[], optionValue: string): string => options.find(option => option.value == optionValue)?.display ?? optionValue;

        switch (valueInput) {
            case 'none':
                return '';
            case 'enum':
                return findDisplay(row.enumOptions, value);
            case 'multienum':
                return this.getValueList(row).map(listValue => findDisplay(row.enumOptions, listValue)).join(', ');
            case 'bool':
                return value === '' ? '' : this.language.getLabel(value == '1' ? 'LBL_YES' : 'LBL_NO');
            case 'userfield':
                return `${this.getUserFieldComparison(row) == 'NE' ? '≠' : '='} ${findDisplay(this.userFields, value)}`;
            case 'handler':
                return findDisplay(this.handlerClasses, value);
        }
        return value;
    }

    /**
     * removes the restriction of a row
     * @param row
     */
    public resetid(row: ACLFieldValueRowI): void {
        const fieldValues: ACLObjectFieldValueI[] = this.model.getFieldValue('fieldvalues') || [];
        const index = fieldValues.findIndex(fieldValue => this.isRowFieldValue(fieldValue, row));
        if (index >= 0) fieldValues.splice(index, 1);
    }
}
