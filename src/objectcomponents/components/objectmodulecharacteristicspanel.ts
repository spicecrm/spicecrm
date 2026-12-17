/**
 * @module ObjectComponents
 */
import {afterNextRender, ChangeDetectionStrategy, Component, DestroyRef, inject, Injector, input, OnInit, signal, viewChildren} from '@angular/core';
import {takeUntilDestroyed, toSignal} from '@angular/core/rxjs-interop';
import {CdkDragDrop, moveItemInArray} from '@angular/cdk/drag-drop';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {configurationService} from '../../services/configuration.service';
import {modal} from '../../services/modal.service';
import {ObjectModuleCharacteristicsPanelAddModal} from "./objectmodulecharacteristicspaneladdmodal";
import {ObjectModuleCharacteristicsPanelItem} from "./objectmodulecharacteristicspanelitem";
import {ModuleCharacteristicI} from "../interfaces/objectcomponents.interfaces";

/**
 * renders an editable table of module characteristics for the current record, with each row's value cell rendered based on the selected schema's json schema type
 */
@Component({
    selector: 'object-module-characteristics-panel',
    templateUrl: '../templates/objectmodulecharacteristicspanel.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class ObjectModuleCharacteristicsPanel implements OnInit {

    /**
     * the link name used to read/write the characteristics via the model service
     */
    public relationLinkName = input<string>('modulecharacteristics');

    /**
     * reference to the model service holding the current record
     */
    public model = inject(model);

    /**
     * reference to the view service to check the current edit mode
     */
    public view = inject(view);

    /**
     * reference to the configuration service used to load the json schemas
     */
    private configurationService = inject(configurationService);

    /**
     * reference to the modal service used to open the add characteristic modal
     */
    private modal = inject(modal);

    /**
     * reference to the destroy ref used to unsubscribe from model field changes
     */
    private destroyRef = inject(DestroyRef);

    /**
     * reference to the injector, used to run afterNextRender outside of construction context when focusing a newly added row
     */
    private injector = inject(Injector);

    /**
     * queries the rendered characteristic row components, in document order, used to focus the newly added row's value input
     */
    private rowItems = viewChildren(ObjectModuleCharacteristicsPanelItem);

    /**
     * signal bridging view.mode$ into the signal graph so computed() and OnPush react to mode changes
     */
    public viewMode = toSignal(this.view.mode$, {initialValue: this.view.getMode()});

    /**
     * holds the characteristics rows loaded from the model
     */
    public characteristics = signal<ModuleCharacteristicI[]>([]);

    /**
     * holds the available json schemas used by the add modal's type dropdown and by each row to resolve its value editor
     */
    public schemas = signal<any[]>(this.loadSchemas());

    /**
     * holds whether the card body is expanded
     */
    public isOpen = signal<boolean>(true);

    /**
     * toggle the card body open or closed
     */
    public toggleOpen(): void {
        this.isOpen.update(open => !open);
    }

    /**
     * load the characteristics from the model and subscribe to further changes on the link
     */
    public ngOnInit(): void {
        this.loadCharacteristics();

        this.model.observeFieldChanges(this.relationLinkName())
            .pipe(takeUntilDestroyed(this.destroyRef))
            .subscribe(() => this.loadCharacteristics());
    }

    /**
     * open the add characteristic modal and, once confirmed, add the new row and persist the change
     */
    public addCharacteristic(): void {
        this.modal.openStaticModal(ObjectModuleCharacteristicsPanelAddModal).subscribe(addModal => {
            if (!addModal) return;

            addModal.instance.schemas.set(this.schemas());
            addModal.instance.save$.subscribe(({name, sysjsonschema_id}) => {
                this.characteristics.update(rows => [
                    ...rows,
                    {
                        id: this.model.generateGuid(),
                        name,
                        sysjsonschema_id,
                        value: this.getDefaultValue(sysjsonschema_id),
                        sequence: this.getNextSequence(),
                        parent_id: this.model.id,
                        parent_type: this.model.module
                    }
                ]);
                this.persist();
                this.focusNewValueInput();
            });
        });
    }

    /**
     * calculate the next sequence value, one greater than the highest existing sequence in characteristics
     * @private
     */
    private getNextSequence(): number {
        return this.characteristics().reduce((max, row) => Math.max(max, row.sequence ?? 0), 0) + 1;
    }

    /**
     * focuses the value input of the last characteristic row once it has rendered
     * @private
     */
    private focusNewValueInput(): void {
        afterNextRender(() => {
            const rows = this.rowItems();
            rows[rows.length - 1]?.focus();
        }, {injector: this.injector});
    }

    /**
     * reorder the characteristics after a drag-and-drop drop, renumber the sequence to match the new order, and persist the change
     * @param event
     */
    public onDrop(event: CdkDragDrop<ModuleCharacteristicI[]>): void {
        const rows = [...this.characteristics()];
        moveItemInArray(rows, event.previousIndex, event.currentIndex);
        rows.forEach((row, index) => row.sequence = index + 1);
        this.characteristics.set(rows);
        this.persist();
    }

    /**
     * remove a characteristic row and persist the change
     * @param characteristic
     */
    public removeCharacteristic(characteristic: any): void {
        this.characteristics.update(rows => rows.filter(row => row.id != characteristic.id));

        if (characteristic.isNew) {
            this.persist();
        } else {
            this.model.removeRelatedRecords(this.relationLinkName(), [characteristic.id]);
        }
    }

    /**
     * persist the current characteristics to the model, called whenever a row reports a field change
     */
    public persist(): void {
        this.model.setRelatedRecords(this.relationLinkName(), this.characteristics());
    }

    /**
     * determine the initial value for a new characteristic based on the json schema type of the given schema id
     * @param sysjsonschemaId
     * @private
     */
    private getDefaultValue(sysjsonschemaId: string): any {
        const schema = this.schemas().find(schema => schema.id == sysjsonschemaId);
        if (!schema?.schema_definition) return '';

        let definition: any;
        try {
            definition = JSON.parse(schema.schema_definition);
        } catch {
            return '';
        }

        if (definition?.type === 'array') return [];
        if (definition?.type === 'boolean') return false;
        if (definition?.type === 'number') return null;
        return '';
    }

    /**
     * load the json schemas from the configuration service and normalize to an array
     * @private
     */
    private loadSchemas(): any[] {
        const data = this.configurationService.getData('sysjsonschemas');
        if (!data) return [];
        return Array.isArray(data) ? data : Object.values(data);
    }

    /**
     * load the characteristics from the model
     * @private
     */
    private loadCharacteristics(): void {
        this.characteristics.set(
            this.model.getRelatedRecords(this.relationLinkName())
                .sort((a, b) => (a.sequence ?? 0) - (b.sequence ?? 0))
        );
    }

    /**
     * start the edit mode
     */
    public startEditing() {
        this.model.startEdit();
        this.view.setEditMode();
    }
}