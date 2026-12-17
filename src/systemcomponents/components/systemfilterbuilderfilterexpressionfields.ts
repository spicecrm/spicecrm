/**
 * @module WorkbenchModule
 */
import {Component, forwardRef, inject, Input, OnChanges, ChangeDetectionStrategy, input} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {modal} from '../../services/modal.service';
import {ControlValueAccessor, NG_VALUE_ACCESSOR} from "@angular/forms";
import {switchMap} from 'rxjs/operators';
import {outputToObservable} from '@angular/core/rxjs-interop';
import {SystemFilterBuilderFieldPathI} from '../interfaces/systemcomponents.interfaces';
import {SystemFilterBuilderFieldPathModal} from './systemfilterbuilderfieldpathmodal';

@Component({
    selector: 'system-filter-builder-expression-fields',
    templateUrl: '../templates/systemfilterbuilderfilterexpressionfields.html',
    providers: [
        {
            provide: NG_VALUE_ACCESSOR,
            useExisting: forwardRef(() => SystemFilterBuilderFilterExpressionFields),
            multi: true
        }
    ],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemFilterBuilderFilterExpressionFields implements OnChanges, ControlValueAccessor {

    /**
     * true to offer the extended fields: non-db fields, links and linked fields, grouped
     */
    public showExtendedFields = input<boolean>(false);


    /**
     * for the value accessor
     */
    public onChange: (value: string) => void;
    public onTouched: () => void;

    /**
     * the module we are attaching this filter to
     */
    @Input() public module: string;

    public fields: any[] = [];

    /**
     * the headings of the field groups of the dropdown, in the order the groups are shown: database fields, non-db, links, linked
     */
    private groupLabels: string[] = ['LBL_FIELDS', 'LBL_NON_DB', 'LBL_LINKS', 'LBL_LINKED'];

    public _field: string;

    /**
     * the field behind the links as it is shown, e.g. Emails › Subject, empty for a plain field
     */
    public fieldPathLabel: string = '';

    /**
     * the modal service, opens the dialog that picks a field behind a link
     */
    private modal = inject(modal);


    constructor(
        public language: language,
        public metadata: metadata,
    ) {

    }

    get field() {
        return this._field;
    }

    set field(field) {
        if (field == this._field) return;

        // a link or linked field is not a condition of its own, it leads to the fields of the module behind it
        if (this.showExtendedFields() && this.isLinkField(field)) {
            this.openFieldPathModal(this._field, field);
            this._field = field;
            return;
        }

        this.setFieldValue(field);
    }

    /**
     * resolves a condition field stored as a link path to the module and field it ends at, null for a plain field or a path that does not resolve
     * @param metadataService
     * @param path
     */
    public static resolveFieldPath(metadataService: metadata, path: string): SystemFilterBuilderFieldPathI | null {
        if (!path || !path.includes('::')) return null;

        const segments = path.split('::').map(segment => segment.split(':'));
        const fieldSegment = segments.find(segment => segment[0] == 'field');
        const links = segments.filter(segment => segment[0] == 'link').map(segment => ({module: segment[1], link: segment[2]}));
        if (!fieldSegment || links.length == 0) return null;

        const lastLink = links[links.length - 1];
        const module = metadataService.getFieldDefs(lastLink.module, lastLink.link)?.module;
        return module ? {module, field: fieldSegment[1], links} : null;
    }

    /**
     * true for a field of the module that is a link or linked field
     * @param field
     */
    private isLinkField(field: string): boolean {
        return ['link', 'linked', 'linkeduser'].includes(this.metadata.getFieldDefs(this.module, field)?.type);
    }

    /**
     * takes over a field or field path as the value of the condition
     * @param field
     */
    private setFieldValue(field: string): void {
        this._field = field;
        this.fieldPathLabel = this.buildFieldPathLabel(field);
        this.onChange(field);
    }

    /**
     * the label of a field path, the links and the field joined by ›, empty for a plain field
     * @param path
     */
    private buildFieldPathLabel(path: string): string {
        const fieldPath = SystemFilterBuilderFilterExpressionFields.resolveFieldPath(this.metadata, path);
        if (!fieldPath) return '';

        return [
            ...fieldPath.links.map(link => this.language.getFieldDisplayName(link.module, link.link)),
            this.language.getFieldDisplayName(fieldPath.module, fieldPath.field)
        ].join(' › ');
    }

    /**
     * opens the dialog that picks a field behind a link, fixed to the module of a linked field when one is given, and goes back to the given field when it is closed without a selection
     * @param previousField
     * @param linkField the link or linked field the dialog was opened for
     */
    public openFieldPathModal(previousField: string = this._field, linkField?: string): void {
        const linkedFieldDefs = linkField ? this.metadata.getFieldDefs(this.module, linkField) : null;

        this.modal.openStaticModal(SystemFilterBuilderFieldPathModal).pipe(
            switchMap(modalRef => {
                modalRef.instance.module.set(this.module);

                // a link starts the tree at the module it leads to, a linked field leads to exactly one record and offers only the fields of its module
                if (linkedFieldDefs?.type == 'link') {
                    modalRef.instance.startFromLink({module: this.module, link: linkField, targetModule: linkedFieldDefs.module}, true);
                } else if (['linked', 'linkeduser'].includes(linkedFieldDefs?.type) && linkedFieldDefs.link) {
                    modalRef.instance.startFromLink({module: this.module, link: linkedFieldDefs.link, targetModule: linkedFieldDefs.module}, false);
                }

                return outputToObservable(modalRef.instance.response);
            })
        ).subscribe(path => {
            if (path) {
                this.setFieldValue(path);
            } else {
                this._field = previousField;
            }
        });
    }

    /**
     * removes the field behind a link from the condition
     */
    public clearField(): void {
        this.setFieldValue('');
    }

    /**
     * Set the function to be called
     * when the control receives a change event.
     *
     * @param fn a function
     */
    public registerOnChange(fn: any): void {
        this.onChange = fn;
    }

    /**
     * Set the function to be called
     * when the control receives a touch event.
     *
     * @param fn a function
     */
    public registerOnTouched(fn: any): void {
        this.onTouched = fn;
    }

    /**
     * Write a new value to the element.
     *
     * @param value value to be executed when there is a change in contenteditable
     */
    public writeValue(value: any): void {
        this._field = value;
        this.fieldPathLabel = this.buildFieldPathLabel(value);
    }

    public ngOnChanges() {
        this.buildFieldOptions();
    }

    /**
     * load the fields and sort them
     */
    private buildFieldOptions() {

        this.fields = [];

        if (!this.module) return;

        const isExtended = this.showExtendedFields();
        let fields = this.metadata.getModuleFields(this.module);
        for (let field in fields) {

            if (!isExtended && !this.isPlainField(fields, fields[field])) continue;

            const groupIndex = isExtended ? this.getGroupIndex(fields[field]) : 0;
            this.fields.push({
                ...fields[field],
                displayName: this.language.getFieldDisplayName(this.module, fields[field].name),
                typeIcon: isExtended ? this.getTypeIcon(fields[field]) : '',
                groupIndex,
                group: isExtended ? this.language.getLabel(this.groupLabels[groupIndex]) : undefined
            });
        }

        // sort the fields by group, then by name
        this.fields.sort((a, b) => a.groupIndex - b.groupIndex || a.displayName.toLowerCase().localeCompare(b.displayName.toLowerCase()));
    }

    /**
     * true for a field offered without the extended fields: no links, ids or non-db fields, and relate fields only with a module and a database id field
     * @param fields all fields of the module
     * @param field
     */
    private isPlainField(fields: Record<string, {type?: string, source?: string, module?: string, id_name?: string}>, field: {type?: string, source?: string, module?: string, id_name?: string}): boolean {
        if (field.type == 'link' || field.type == 'id') return false;

        if (field.type == 'relate') {
            if (!field.module) return false;
            if (field.id_name && fields[field.id_name]?.source == 'non-db') return false;
        }

        return field.source != 'non-db' || ['relate', 'linked', 'linkeduser'].includes(field.type);
    }

    /**
     * the position of the group a field is shown in: 0 database fields, 1 other non-db fields, 2 links, 3 linked fields
     * @param field
     */
    private getGroupIndex(field: {type?: string, source?: string}): number {
        if (field.type == 'link') return 2;
        if (field.type == 'linked' || field.type == 'linkeduser') return 3;
        return field.source == 'non-db' ? 1 : 0;
    }

    /**
     * the utility icon of a field that is not a plain database field: link, linked, relate or another non-db field, empty for a database field
     * @param field
     */
    private getTypeIcon(field: {type?: string, source?: string}): string {
        if (field.type == 'link') return 'link';
        if (field.type == 'linked' || field.type == 'linkeduser') return 'linked';
        if (field.type == 'relate') return 'relate';
        if (field.source == 'non-db') return 'formula';
        return '';
    }

}
