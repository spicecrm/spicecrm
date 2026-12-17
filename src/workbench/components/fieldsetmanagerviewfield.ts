import {ChangeDetectionStrategy, ChangeDetectorRef, Component, effect, inject, input, InputSignal, viewChild} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {merge} from 'rxjs';
import {FieldsetDisplayItemI} from "../interfaces/systemui.interfaces";
import {FieldsetManagerService} from "../services/fieldsetmanager.service";
import {fieldContainer} from "../../objectfields/components/fieldcontainer";
import {view} from "../../services/view.service";
import {model} from "../../services/model.service";

/**
 * renders a single field row in the fieldset manager tree, selectable and draggable
 */
@Component({
    selector: 'fieldset-manager-view-field',
    templateUrl: '../templates/fieldsetmanagerviewfield.html',
    standalone: false,
    changeDetection: ChangeDetectionStrategy.OnPush,
    host: {
        class: 'slds-drag--preview spice-display-block slds-align-bottom'
    }
})
export class FieldsetManagerViewField {
    /**
     * input of the display item
     */
    public item: InputSignal<FieldsetDisplayItemI> = input();
    /**
     * input of the module
     */
    public module: InputSignal<string> = input();
    /**
     * input of the display class
     */
    public displayClass = input('slds-has-divider_bottom slds-p-vertical_x-small spice-fieldminheight');
    /**
     * input of the padding
     */
    public padding = input('x-small');
    /**
     * reference to fieldContainer
     * @private
     */
    private fieldContainer = viewChild(fieldContainer);

    public fieldsetManager = inject(FieldsetManagerService);
    private view = inject(view);
    private model = inject(model);
    private cdr = inject(ChangeDetectorRef);

    constructor() {
        effect(() => {
            this.module();
            this.fieldContainer()?.buildContainer();
        });

        // the view/edit toggle and the record lookup (fieldsetmanager.ts's openLookupModal()) both live outside this
        // subtree and only mutate the shared view/model services (plain properties/BehaviorSubjects, not @Inputs),
        // so this OnPush component is never otherwise marked dirty when either changes - the nested field-container's
        // dynamic field component reads view.isEditMode()/model.data with default change detection, which is
        // unreachable if this OnPush ancestor is never marked dirty in the first place
        merge(this.view.mode$, this.model.data$).pipe(takeUntilDestroyed()).subscribe(() => this.cdr.markForCheck());
    }

    /**
     * select the item
     */
    public toggleSelectItem(e: MouseEvent) {
        e.stopPropagation();
        if (this.fieldsetManager.selectedDisplayItem() == this.item()) {
            this.fieldsetManager.setSelectedFieldsetItem(undefined);
        } else {
            this.fieldsetManager.setSelectedFieldsetItem(this.item());
        }
    }

    /**
     * delete the item
     * @param e
     */
    public deleteItem(e: MouseEvent) {
        e.stopPropagation();
        this.fieldsetManager.setSelectedFieldsetItem(undefined);
        this.fieldsetManager.deleteFieldsetItem(this.item());
    }
}