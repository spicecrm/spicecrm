/**
 * @module ModuleSpicePageBuilder
 */
import {Component, effect, inject, OnChanges, OnInit, signal, SimpleChanges, untracked, viewChild, WritableSignal} from '@angular/core';
import {model} from '../../../services/model.service';
import {view} from '../../../services/view.service';
import {metadata} from '../../../services/metadata.service';
import {AttributeObjectI, DynamicFormElementI} from '../interfaces/spicepagebuilder.interfaces';
import {SpicePageBuilderElement} from './spicepagebuilderelement';
import {SystemSelect} from '../../../systemcomponents/components/systemselect';
import {CDK_DROP_LIST_GROUP, CdkDragDrop, moveItemInArray} from '@angular/cdk/drag-drop';

/**
 * landing page dynamic form element - previews the fieldsets of a module on the canvas and edits the module and the fieldsets
 */
@Component({
    selector: 'spice-page-builder-element-dynamic-form',
    templateUrl: '../templates/spicepagebuilderelementdynamicform.html',
    // the fieldset list is sorted on its own and must not join the page builder drop list group, whose lists would take its rows as page content
    providers: [model, view, {provide: CDK_DROP_LIST_GROUP, useValue: undefined}],
    standalone: false
})
export class SpicePageBuilderElementDynamicForm extends SpicePageBuilderElement implements OnInit, OnChanges {

    /**
     * the dynamic form element
     */
    public declare element: DynamicFormElementI;

    /**
     * the dynamic form has no styling attributes of its own
     */
    public readonly attributesList: AttributeObjectI[][] = [];

    /**
     * the fieldsets of the form module that are not in the form yet and hold only fields a landing page can render
     */
    public availableFieldsets: WritableSignal<{id: string, name: string}[]> = signal<{id: string, name: string}[]>([]);

    /**
     * the number of fieldsets of the form module left out of the selection because they hold fields a landing page cannot render
     */
    public hiddenFieldsetCount: WritableSignal<number> = signal<number>(0);

    /**
     * the fields with their types that keep the hidden fieldsets out of the selection, comma separated
     */
    public hiddenFieldsetFields: WritableSignal<string> = signal<string>('');

    /**
     * the names of the fieldsets in the form keyed by id
     */
    public fieldsetNames: WritableSignal<Record<string, string>> = signal<Record<string, string>>({});

    /**
     * the select to add a fieldset, cleared after each pick
     */
    private fieldsetSelect = viewChild(SystemSelect);

    /**
     * the new record the preview renders the fieldsets with
     */
    private model = inject(model);

    /**
     * holds the preview fields in edit mode
     */
    private view = inject(view);

    /**
     * provides the fieldsets and field types
     */
    private metadata = inject(metadata);

    /**
     * recomputes the fieldset options once the denied field types arrived from the backend
     */
    private refreshOnDeniedFieldTypes = effect(() => {
        this.spicePageBuilderService.deniedFieldTypes();
        untracked(() => this.refreshFieldsetOptions());
    });

    /**
     * initializes the preview model, the fieldset options and requests the denied field types
     */
    public ngOnInit(): void {
        super.ngOnInit();
        this.spicePageBuilderService.loadDeniedFieldTypes();
        this.initializePreview();
        this.refreshFieldsetOptions();
    }

    /**
     * rebuild the preview and the fieldset options when the column hands this component another element
     * @param changes
     */
    public ngOnChanges(changes: SimpleChanges): void {
        if (!changes['element'] || changes['element'].firstChange) return;
        this.initializePreview();
        this.refreshFieldsetOptions();
    }

    /**
     * re-render the preview after the inspector changed the element
     */
    public applyExternalChange(): void {
        if (this.model.module !== this.element.module) this.initializePreview();
        this.refreshFieldsetOptions();
        super.applyExternalChange();
    }

    /**
     * take over the module and fieldsets from the edit modal
     * @param res
     */
    public handleEditResponse(res: DynamicFormElementI): void {
        this.element.module = res.module;
        this.element.fieldsets = res.fieldsets;
        if (this.model.module !== this.element.module) this.initializePreview();
        this.refreshFieldsetOptions();
        super.handleEditResponse(res);
    }

    /**
     * switch the form to another module, removing the fieldsets of the previous one
     * @param module
     */
    public setModule(module: string): void {
        if (module === this.element.module) return;
        this.element.module = module;
        this.element.fieldsets = [];
        this.refreshFieldsetOptions();
        this.onContentChange();
    }

    /**
     * add the given fieldset to the end of the form and clear the fieldset select
     * @param fieldsetId
     */
    public addFieldset(fieldsetId: string): void {
        if (!fieldsetId) return;
        this.element.fieldsets = [...this.element.fieldsets, fieldsetId];
        this.fieldsetSelect()?.writeValue(undefined);
        this.refreshFieldsetOptions();
        this.onContentChange();
    }

    /**
     * move a fieldset of the form to the position it was dropped at
     * @param event
     */
    public moveFieldset(event: CdkDragDrop<string[]>): void {
        if (event.previousIndex == event.currentIndex) return;
        const fieldsets = [...this.element.fieldsets];
        moveItemInArray(fieldsets, event.previousIndex, event.currentIndex);
        this.element.fieldsets = fieldsets;
        this.onContentChange();
    }

    /**
     * remove the fieldset at the given position from the form
     * @param index
     */
    public removeFieldset(index: number): void {
        this.element.fieldsets = this.element.fieldsets.filter((fieldsetId, fieldsetIndex) => fieldsetIndex !== index);
        this.refreshFieldsetOptions();
        this.onContentChange();
    }

    /**
     * set up the preview model as a new record of the form module with its fields in edit mode
     */
    private initializePreview(): void {
        if (!this.element.module) return;
        this.model.module = this.element.module;
        this.model.initialize();
        this.view.isEditable = true;
        this.view.setEditMode();
    }

    /**
     * recompute the fieldset options, the hidden fieldsets with their blocking fields and the fieldset names
     */
    private refreshFieldsetOptions(): void {
        const moduleFieldsets: {id: string, name: string}[] = this.element.module ? this.metadata.getFieldSets(this.element.module) : [];
        // nothing is offered before the backend told which field types are denied
        const unselectedFieldsets = this.spicePageBuilderService.deniedFieldTypes() ? moduleFieldsets.filter(fieldset => !this.element.fieldsets.includes(fieldset.id)) : [];
        this.fieldsetNames.set(Object.fromEntries(moduleFieldsets.map(fieldset => [fieldset.id, fieldset.name])));
        const unsupportedFieldsByFieldset = new Map(unselectedFieldsets.map(fieldset => [fieldset.id, this.findUnsupportedFields([fieldset.id])]));
        this.availableFieldsets.set(unselectedFieldsets.filter(fieldset => unsupportedFieldsByFieldset.get(fieldset.id).length == 0));
        this.hiddenFieldsetCount.set(unselectedFieldsets.length - this.availableFieldsets().length);
        this.hiddenFieldsetFields.set([...new Set([...unsupportedFieldsByFieldset.values()].flat())].join(', '));
    }

    /**
     * returns the fields in the given fieldsets whose type a landing page cannot render, as "field (type)"
     * @param fieldsetIds
     */
    private findUnsupportedFields(fieldsetIds: string[]): string[] {
        return fieldsetIds
            .flatMap(fieldsetId => this.metadata.getFieldSetFields(fieldsetId))
            .filter(item => item.field !== 'blank')
            .map(item => ({field: item.field, type: item.fieldconfig?.fieldtype ?? this.metadata.getFieldType(this.element.module, item.field)}))
            .filter(field => this.spicePageBuilderService.deniedFieldTypes().includes(field.type))
            .map(field => `${field.field} (${field.type})`);
    }
}
