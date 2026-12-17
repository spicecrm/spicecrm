/**
 * @module ModuleOrgunits
 */
import {AfterViewInit, Component, computed, DestroyRef, ElementRef, inject, input, OnInit, Signal, signal, viewChild, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {CdkDrag} from '@angular/cdk/drag-drop';
import {skip} from 'rxjs/operators';
import {orgunitsViewService} from "../services/orgunitsview.service";
import {model} from "../../../services/model.service";
import {OrgUnitFiguresI, OrgUnitHeadRecordI} from "../interfaces/orgunits.interfaces";


/**
 * renders one org unit or linked org chart as a node of the org chart, staff units with a dashed border and a badge
 */
@Component({
    selector: '[orgunits-chart-view-box]',
    templateUrl: '../templates/orgunitschartviewbox.html',
    providers: [model],
    standalone: false
})
export class OrgunitsChartViewBox implements OnInit, AfterViewInit {

    /**
     * the guid of the org unit or org chart
     */
    public nodeid = input<string>();

    /**
     * the module of the node, OrgUnits or OrgCharts
     */
    public nodemodule = input<string>('OrgUnits');

    /**
     * renders the node as a compact row of a stack of teams
     */
    public compact = input<boolean>(false);

    /**
     * the service holding the org units and the connectors
     */
    public oview: orgunitsViewService = inject(orgunitsViewService);

    /**
     * the model of the node
     */
    public model: model = inject(model, {self: true});

    /**
     * the destroy reference, ends the subscriptions
     */
    private destroyRef: DestroyRef = inject(DestroyRef);

    /**
     * the drag of the node among its siblings, the node itself or the wrapper of its branch; null for the top unit
     */
    private drag: CdkDrag | null = inject(CdkDrag, {optional: true});

    /**
     * whether the node can be grabbed by its box and dragged to another place among its siblings
     */
    public isSortable: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the rendered box, handed to the service for the connectors
     */
    private boxElement = viewChild<ElementRef<HTMLElement>>('box');

    /**
     * true while the mouse is over the node, shows the edit and add buttons
     */
    public displayButtons: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the name of the node
     */
    public name: WritableSignal<string> = signal<string>('');

    /**
     * the remark of the node, entered by the user and not translated
     */
    public remark: WritableSignal<string> = signal<string>('');

    /**
     * the headcount, FTE and heads of the unit, null until they are loaded
     */
    public figures: WritableSignal<OrgUnitFiguresI | null> = signal<OrgUnitFiguresI | null>(null);

    /**
     * true while the headcount, FTE and heads of the unit are loading, a stencil stands in for them
     */
    public isLoadingFigures: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the head shown on the node, the first one when the unit has several
     */
    public firstHead: Signal<OrgUnitHeadRecordI | undefined> = computed(() => this.figures()?.heads?.[0]);

    /**
     * the further heads of the unit, counted on the node instead of shown
     */
    public moreHeads: Signal<number> = computed(() => Math.max(0, (this.figures()?.heads?.length ?? 0) - 1));

    /**
     * whether the node shows headcount or FTE in its lower left corner
     */
    public hasFigures: Signal<boolean> = computed(() => !this.isLinkedChart() && (!!this.figures()?.hc || !!this.figures()?.fte));

    /**
     * the sub units and linked org charts directly below the unit, shown on the collapse toggle
     */
    public childCount: WritableSignal<number> = signal<number>(0);

    /**
     * whether the sub units of the unit are hidden
     */
    public isCollapsed: Signal<boolean> = computed(() => this.oview.collapsed().has(this.nodeid()));

    /**
     * whether the node needs room at its bottom for the figures or the collapse toggle
     */
    public hasFooter: Signal<boolean> = computed(() => this.isLinkedChart() || this.hasFigures() || this.isLoadingFigures() || (!this.compact() && this.childCount() > 0));

    /**
     * whether the node is a staff unit
     */
    public isStaff: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * whether the node has staff units of its own, which reduces its bottom margin
     */
    public hasStaff: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the user colors of the node
     */
    public nodeStyle: WritableSignal<Record<string, string>> = signal<Record<string, string>>({});

    /**
     * the style of the remark badge
     */
    public remarkStyle: WritableSignal<Record<string, string>> = signal<Record<string, string>>({});

    /**
     * the style of the buttons on the node, they take its colors
     */
    public iconStyle: Signal<Record<string, string>> = computed(() => {
        let style: Record<string, string> = {};
        let node = this.nodeStyle();
        if (node['background-color']) style['background-color'] = node['background-color'];
        if (node.color) style.color = node.color;
        return style;
    });

    /**
     * whether the node is a linked org chart rather than an org unit
     */
    public isLinkedChart: Signal<boolean> = computed(() => this.nodemodule() == 'OrgCharts');

    /**
     * whether the node belongs to a linked org chart shown inline, it is then maintained there and read only here
     */
    public isReadonly: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * whether the user may view the linked org chart
     */
    public hasChartAccess: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * whether the linked org chart is the chart itself and therefore already shown
     */
    public isAlreadyShown: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the units of the linked org chart, null until they are loaded
     */
    public chartUnitCount: WritableSignal<number | null> = signal<number | null>(null);


    /**
     * the style of the cards stacked behind a linked org chart, they take its background and border color
     */
    public stackStyle: Signal<Record<string, string>> = computed(() => {
        let style: Record<string, string> = {};
        let node = this.nodeStyle();
        if (node['background-color']) style['background-color'] = node['background-color'];
        if (node['border-color']) style['border-color'] = node['border-color'];
        return style;
    });

    /**
     * initialize the model and set the data
     */
    public ngOnInit(): void {
        this.model.module = this.nodemodule();
        this.model.id = this.nodeid();
        this.model.initialize();
        let modeldata = this.nodemodule() == 'OrgCharts' ? this.oview.orgcharts.find(o => o.id == this.nodeid()) : this.oview.orgunits.find(o => o.id == this.nodeid());
        this.model.setData(modeldata, true, true);
        this.applyData(this.model.data);
        this.hasStaff.set(this.findStaff());

        // data$ replays the empty data of initialize(), only later changes such as an edit count
        this.model.data$.pipe(skip(1), takeUntilDestroyed(this.destroyRef)).subscribe(data => {
            this.applyData(data);
            if (this.nodemodule() == 'OrgUnits') this.oview.refreshOrgUnit(data);
        });
        if (this.nodemodule() == 'OrgCharts') {
            this.loadLinkedChart();
        } else {
            this.isReadonly.set(!!this.oview.orgunits.find(o => o.id == this.nodeid())?.sourcechartid);
            this.loadFigures();
        }
        this.childCount.set(this.findChildCount());
        this.isSortable.set(!!this.drag && !this.drag.disabled);
        this.oview.updated$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => {
            this.isSortable.set(!!this.drag && !this.drag.disabled);
            this.hasStaff.set(this.findStaff());
            this.childCount.set(this.findChildCount());
        });
        this.destroyRef.onDestroy(() => this.oview.removeNativeElement(this.nodeid()));
    }

    /**
     * after view init communicate the native element
     */
    public ngAfterViewInit(): void {
        this.oview.setNativeElement(this.nodeid(), this.boxElement().nativeElement);
    }

    /**
     * edit the model
     */
    public edit(): void {
        this.model.edit(false);
    }

    /**
     * deletes the node and removes it from the chart
     */
    public delete(): void {
        this.model.delete().subscribe({
            next: () => {
                this.oview.deleteOrgUnit(this.nodeid());
            }
        });
    }

    /**
     * takes name, remark, staff flag and colors from the node data
     * @param data
     */
    private applyData(data: { name?: string, remark?: string, is_staff_unit?: string | number | boolean, color_bg?: string, color_tx?: string, color_bd?: string, color_rm?: string }): void {
        let isStaff = this.nodemodule() == 'OrgUnits' && this.oview.isStaffUnit(data);
        this.name.set(data?.name ?? '');
        this.remark.set(data?.remark ?? '');
        this.isStaff.set(isStaff);
        this.nodeStyle.set(this.oview.nodeStyle(data, isStaff));
        this.remarkStyle.set(this.oview.remarkStyle(data));
    }

    /**
     * collapses or expands the sub units of the unit
     */
    public toggleCollapsed(): void {
        this.oview.toggleCollapsed(this.nodeid());
    }

    /**
     * the sub units and linked org charts below an org unit, none for a linked org chart
     */
    private findChildCount(): number {
        return this.nodemodule() == 'OrgUnits' ? this.oview.childCount(this.nodeid()) : 0;
    }

    /**
     * loads the headcount, FTE and heads of the org unit
     * @param unitId
     */
    private loadFigures(unitId: string = this.nodeid()): void {
        this.isLoadingFigures.set(true);
        this.oview.loadFigures(unitId).pipe(takeUntilDestroyed(this.destroyRef)).subscribe(figures => {
            this.figures.set(figures);
            this.isLoadingFigures.set(false);
        });
    }

    /**
     * loads the units of the linked org chart for its count and the heads of its root, unless the user may not view it or it is the chart itself
     */
    private loadLinkedChart(): void {
        this.hasChartAccess.set(this.oview.orgcharts.find(c => c.id == this.nodeid())?.acl?.view !== false);
        this.isAlreadyShown.set(!this.oview.canExpandChart(this.nodeid()));
        if (!this.hasChartAccess() || this.isAlreadyShown()) return;

        this.oview.loadLinkedChart(this.nodeid()).pipe(takeUntilDestroyed(this.destroyRef)).subscribe(content => {
            this.chartUnitCount.set(content.orgunits.length);
            let root = content.orgunits.find(unit => !unit.parent_id);
            if (root) this.loadFigures(root.id);
        });
    }

    /**
     * whether the node offers to show only its branch: an org unit with sub units that is not already drawn as the top of the chart, or a linked org chart the user may view that has units
     */
    public canFocus: Signal<boolean> = computed(() => this.isLinkedChart()
        ? this.hasChartAccess() && !this.isAlreadyShown() && this.chartUnitCount() > 0
        : this.childCount() > 0 && this.oview.focusedUnitId() != this.nodeid() && this.nodeid() != this.oview.rootUnitId());

    /**
     * shows only the branch of the unit, for a linked org chart its whole chart with the path to it in the breadcrumbs
     */
    public focus(): void {
        if (this.isLinkedChart()) {
            this.oview.focusLinkedChart(this.nodeid());
        } else {
            this.oview.focusUnit(this.nodeid());
        }
    }

    /**
     * opens the linked org chart as its own chart
     */
    public open(): void {
        this.model.goDetail();
    }

    /**
     * whether the node has staff units of its own
     */
    private findStaff(): boolean {
        return this.oview.orgunits.some(o => o.parent_id == this.nodeid() && this.oview.isStaffUnit(o));
    }
}
