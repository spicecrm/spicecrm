/**
 * @module ObjectComponents
 */
import {
    AfterViewInit,
    ChangeDetectionStrategy,
    Component,
    ComponentRef,
    computed,
    output,
    signal,
    viewChild
} from '@angular/core';
import {SystemInputText} from "../../systemcomponents/components/systeminputtext";

/**
 * modal to add a new module characteristic, collecting the name and the type, with the type only selectable on add
 */
@Component({
    selector: 'object-module-characteristics-panel-add-modal',
    templateUrl: '../templates/objectmodulecharacteristicspaneladdmodal.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class ObjectModuleCharacteristicsPanelAddModal implements AfterViewInit {

    /**
     * emits the new characteristic's name and selected schema id once the user confirms the add
     */
    public save$ = output<{ name: string, sysjsonschema_id: string }>();

    /**
     * 
     * reference to the modal wrapper so the modal can close itself, set by the modal service when opened
     */
    public self: ComponentRef<this>;

    /**
     * the available json schemas used to populate the type dropdown, set by the parent when the modal is opened
     */
    public schemas = signal<any[]>([]);

    /**
     * holds the name entered for the new characteristic
     */
    public name = signal<string>('');

    /**
     * holds the schema id selected for the new characteristic
     */
    public sysjsonschemaId = signal<string>('');

    /**
     * schema options for the type dropdown, keyed by id with a display label
     */
    public schemaOptions = computed(() => this.schemas().map(schema => ({
        id: schema.id,
        display: schema.label
    })));

    /**
     * input name element reference
     * @private
     */
    private inputName = viewChild(SystemInputText);

    public ngAfterViewInit() {
        this.inputName().focus();
    }

    /**
     * checks whether the name and type have been provided so the characteristic can be saved
     */
    public canSave(): boolean {
        return this.name().length > 0 && !!this.sysjsonschemaId();
    }

    /**
     * emit the new characteristic and close the modal
     */
    public save(): void {
        this.save$.emit({name: this.name(), sysjsonschema_id: this.sysjsonschemaId()});
        this.close();
    }

    /**
     * close the modal
     */
    public close(): void {
        this.self.destroy();
    }
}