/**
 * @module ModuleOrgunits
 */
import {Component, computed, DestroyRef, inject, input, OnInit, Signal, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {model} from '../../../services/model.service';
import {orgunitsViewService} from '../services/orgunitsview.service';
import {OrgChartListRowI, OrgUnitFiguresI} from '../interfaces/orgunits.interfaces';

/**
 * one row of the org chart list: a unit with its heads, headcount and collapse toggle, or a linked org chart that can be shown inline or opened
 */
@Component({
    selector: '[orgunits-chart-list-row]',
    templateUrl: '../templates/orgunitschartlistrow.html',
    providers: [model],
    standalone: false
})
export class OrgunitsChartListRow implements OnInit {

    /**
     * the row to render
     */
    public row = input.required<OrgChartListRowI>();

    /**
     * the service holding the org units and their collapsed state
     */
    private oview: orgunitsViewService = inject(orgunitsViewService);

    /**
     * the model of the unit or linked org chart, for the popover and opening the record
     */
    private model: model = inject(model, {self: true});

    /**
     * the destroy reference, ends the subscriptions
     */
    private destroyRef: DestroyRef = inject(DestroyRef);

    /**
     * the headcount, FTE and heads of the unit, null until they are loaded and for a linked org chart
     */
    public figures: WritableSignal<OrgUnitFiguresI | null> = signal<OrgUnitFiguresI | null>(null);

    /**
     * true while the headcount, FTE and heads of the unit are loading, a stencil stands in for the headcount
     */
    public isLoadingFigures: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the units of the linked org chart, null until they are loaded and for a unit
     */
    public chartUnitCount: WritableSignal<number | null> = signal<number | null>(null);

    /**
     * whether the user may view the linked org chart
     */
    public hasChartAccess: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * whether the row is a linked org chart
     */
    public isLinkedChart: Signal<boolean> = computed(() => this.row().module == 'OrgCharts');

    /**
     * whether the linked org chart can be shown inline: the user may view it, it has units and is not the chart itself
     */
    public canToggleChart: Signal<boolean> = computed(() => this.hasChartAccess() && this.oview.canExpandChart(this.row().id) && this.chartUnitCount() > 0);

    /**
     * the left padding that indents the row by its depth
     */
    public indent: Signal<string> = computed(() => `${0.75 + this.row().depth * 1.25}rem`);

    /**
     * sets the model of the row and loads its figures or the units of the linked org chart
     */
    public ngOnInit(): void {
        let row = this.row();
        let data = row.module == 'OrgCharts' ? this.oview.orgcharts.find(c => c.id == row.id) : this.oview.orgunits.find(o => o.id == row.id);
        this.model.module = row.module;
        this.model.id = row.id;
        this.model.setData({...data}, true, true);

        if (row.module == 'OrgUnits') {
            this.isLoadingFigures.set(true);
            this.oview.loadFigures(row.id).pipe(takeUntilDestroyed(this.destroyRef)).subscribe(figures => {
                this.figures.set(figures);
                this.isLoadingFigures.set(false);
            });
            return;
        }
        this.hasChartAccess.set(this.oview.orgcharts.find(c => c.id == row.id)?.acl?.view !== false);
        if (!this.hasChartAccess() || !this.oview.canExpandChart(row.id)) return;
        this.oview.loadLinkedChart(row.id).pipe(takeUntilDestroyed(this.destroyRef)).subscribe(content => this.chartUnitCount.set(content.orgunits.length));
    }

    /**
     * collapses or expands the sub units of the unit, or shows or hides the linked org chart inline
     */
    public toggle(): void {
        if (this.isLinkedChart()) {
            this.oview.toggleChartExpanded(this.row().id);
        } else {
            this.oview.toggleCollapsed(this.row().id);
        }
    }

    /**
     * opens the linked org chart as its own chart
     */
    public open(): void {
        this.model.goDetail();
    }
}
