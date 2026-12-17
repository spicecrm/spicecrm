/**
 * @module WorkbenchModule
 */
import {ChangeDetectionStrategy, ChangeDetectorRef, Component, effect, inject, input, signal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {merge} from 'rxjs';
import {FieldsetManagerService} from '../services/fieldsetmanager.service';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {modellist} from '../../services/modellist.service';
import {language} from '../../services/language.service';
import {layout} from '../../services/layout.service';

/**
 * renders one real record as a TR in FieldsetManagerViewList's simulated table body - provides its own model
 * instance (like ObjectListItem does for a real list row) so each row carries its own record, while still reading
 * the shared ancestor view service so the fieldset manager's global view/edit mode toggle applies to every row's
 * field-container alike. on a small screen its per-field cells collapse behind a single summary cell, expandable
 * by tapping it - mirrors ObjectListItem's own small-screen behavior exactly
 */
@Component({
    selector: '[fieldset-manager-view-list-item]',
    templateUrl: '../templates/fieldsetmanagerviewlistitem.html',
    providers: [model],
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class FieldsetManagerViewListItem {
    /**
     * the record this row displays
     */
    public record = input<any>();

    public fieldsetManager = inject(FieldsetManagerService);
    public model = inject(model);
    public language = inject(language);
    public modellist = inject(modellist);
    public layout = inject(layout);
    private view = inject(view);
    private cdr = inject(ChangeDetectorRef);

    constructor() {
        effect(() => {
            const record = this.record();
            if (!record) return;

            this.model.module = this.modellist.module;
            this.model.id = record.id;
            this.model.setData(record);
        });

        // the view/edit toggle lives outside this row and only mutates the shared view service, so this OnPush
        // row is never otherwise marked dirty when it changes - mirrors FieldsetManagerViewField's own reasoning
        merge(this.view.mode$, this.model.data$).pipe(takeUntilDestroyed()).subscribe(() => this.cdr.markForCheck());
    }

    /**
     * each field's own share of the row's width - matches FieldsetManagerViewList.columnWidth() so header and
     * body columns stay aligned
     */
    public columnWidth(): string {
        return (100 / this.fieldsetManager.currentDisplayItems().length) + '%';
    }
}
