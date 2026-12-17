/**
 * @module ObjectComponents
 */
import {ChangeDetectionStrategy, Component, computed, inject, input, output, viewChild} from '@angular/core';
import {toSignal} from '@angular/core/rxjs-interop';
import {view} from '../../services/view.service';
import {language} from '../../services/language.service';
import {ModuleCharacteristicI} from "../interfaces/objectcomponents.interfaces";

/**
 * renders a single editable module characteristic row, rendering the value cell with a component chosen from the selected schema's json schema type
 */
@Component({
    selector: '[object-module-characteristics-panel-item]',
    templateUrl: '../templates/objectmodulecharacteristicspanelitem.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class ObjectModuleCharacteristicsPanelItem {

    /**
     * the characteristic record for this row
     */
    public characteristic = input<ModuleCharacteristicI>();

    /**
     * the available json schemas used to resolve the value editor for this row
     */
    public schemas = input<any[]>([]);

    /**
     * emits whenever a field on this row changes, so the parent can persist the change
     */
    public change$ = output<void>();

    /**
     * emits when this row should be removed
     */
    public remove$ = output<any>();

    /**
     * reference to the view service to check the current edit mode
     */
    public view = inject(view);

    /**
     * reference to the language service used to resolve the column labels shown when the table stacks on mobile
     */
    public language = inject(language);

    /**
     * signal bridging view.mode$ so the template reacts to mode changes
     */
    public viewMode = toSignal(this.view.mode$, {initialValue: this.view.getMode()});

    /**
     * the parsed json schema definition of the currently selected type
     */
    public schemaDefinition = computed<any>(() => {
        const schema = this.schemas().find(schema => schema.id == this.characteristic().sysjsonschema_id);
        if (!schema?.schema_definition) return undefined;
        try {
            return JSON.parse(schema.schema_definition);
        } catch {
            return undefined;
        }
    });

    /**
     * the kind of value editor to render for the currently selected type
     */
    public schemaKind = computed<'string' | 'number' | 'boolean' | 'array'>(() => {
        const definition = this.schemaDefinition();
        if (!definition) return 'string';
        if (definition.type === 'array') return 'array';
        if (definition.type === 'number' || definition.type === 'boolean') return definition.type;
        return 'string';
    });

    /**
     * reference to the value editor's focus target, present for primitive schema kinds only
     */
    private valueFocusTarget = viewChild<{focus: () => void}>('input');

    /**
     * focuses the value editor, used by the parent panel after a new row is added
     */
    public focus(): void {
        this.valueFocusTarget()?.focus();
    }

    /**
     * update the name of the characteristic and notify the parent
     * @param name
     */
    public setName(name: string): void {
        this.characteristic().name = name;
        this.change$.emit();
    }

    /**
     * update the value of the characteristic and notify the parent
     * @param value
     */
    public setValue(value: any): void {
        this.characteristic().value = value;
        this.change$.emit();
    }
}