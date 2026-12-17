/**
 * @module ModuleOrgunits
 */
import {
    AfterViewInit,
    afterNextRender,
    ChangeDetectionStrategy,
    ChangeDetectorRef,
    Component,
    computed,
    DestroyRef,
    effect,
    ElementRef,
    inject,
    Injector,
    Renderer2,
    Signal,
    signal,
    viewChild,
    WritableSignal
} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {Router} from '@angular/router';
import {of} from 'rxjs';
import {distinctUntilChanged, map, switchMap, tap} from 'rxjs/operators';
import {model} from '../../../services/model.service';
import {backend} from '../../../services/backend.service';
import {helper} from '../../../services/helper.service';
import {modal} from '../../../services/modal.service';
import {userpreferences} from '../../../services/userpreferences.service';
import {orgunitsViewService} from "../services/orgunitsview.service";
import {OrgChartBreadcrumbI, OrgChartExportResultI, OrgChartLayoutT} from "../interfaces/orgunits.interfaces";

/**
 * renders a zoomable and pannable view with an org chart based on the org units
 */
@Component({
    selector: '[orgunits-chart-view]',
    templateUrl: '../templates/orgunitschartview.html',
    providers: [orgunitsViewService, model],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class OrgunitsChartView implements AfterViewInit {

    /**
     * the smallest zoom in percent
     */
    public readonly minZoom: number = 10;

    /**
     * the largest zoom in percent
     */
    public readonly maxZoom: number = 150;

    /**
     * the zoom change in percent of one button click or mouse wheel step
     */
    public readonly zoomStep: number = 10;

    /**
     * the user preference holding the layout the user chose, it applies to every org chart
     */
    private readonly layoutPreference: string = 'orgChartLayout';

    /**
     * the smallest zoom fitting the chart sets, a wider chart keeps scrolling horizontally
     */
    private readonly minFitZoom: number = 50;

    /**
     * the org chart this view renders
     */
    public model: model = inject(model, {skipSelf: true});

    /**
     * the model used to add the first org unit
     */
    public newOrgUnit: model = inject(model, {self: true});

    /**
     * the service holding the org units and the connectors
     */
    public oview: orgunitsViewService = inject(orgunitsViewService);

    /**
     * the change detector, run when the connectors were rebuilt
     */
    private cdRef: ChangeDetectorRef = inject(ChangeDetectorRef);

    /**
     * the user preferences, remember the layout and the collapsed units the user chose
     */
    private userpreferences: userpreferences = inject(userpreferences);

    /**
     * the renderer, used to listen to the document while the chart is panned
     */
    private renderer: Renderer2 = inject(Renderer2);

    /**
     * the injector, needed to scroll after the zoomed chart is rendered
     */
    private injector: Injector = inject(Injector);

    /**
     * the destroy reference, ends the subscriptions and listeners
     */
    private destroyRef: DestroyRef = inject(DestroyRef);

    /**
     * the router, opens parent org charts from the breadcrumbs
     */
    private router: Router = inject(Router);

    /**
     * sends the chart to the backend to be rendered for the export
     */
    private backend: backend = inject(backend);

    /**
     * downloads the exported file
     */
    private helper: helper = inject(helper);

    /**
     * shows a waiting dialog while the export is rendered
     */
    private modal: modal = inject(modal);

    /**
     * the scrollable viewport of the chart
     */
    private orgViewPort = viewChild<ElementRef<HTMLElement>>('orgviewport');

    /**
     * the unscaled chart content
     */
    private orgContent = viewChild<ElementRef<HTMLElement>>('orgcontent');

    /**
     * the zoom in percent
     */
    public zoom: WritableSignal<number> = signal<number>(100);

    /**
     * true while the chart is dragged with the mouse
     */
    public isPanning: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the css transform that scales the chart content
     */
    public scaleTransform: Signal<string> = computed(() => `scale(${this.zoom() / 100})`);

    /**
     * the scaled size of the chart, reserved in the viewport so the scrollbars match the zoom
     */
    public sizerStyle: Signal<{ width: string, height: string }> = computed(() => ({
        width: `${this.oview.contentWidth() * this.zoom() / 100}px`,
        height: `${this.oview.contentHeight() * this.zoom() / 100}px`
    }));

    /**
     * whether the chart was fitted into the viewport after it was first rendered
     */
    private isFitted: boolean = false;

    /**
     * the collapsed units as last restored or saved, so restoring them does not write the preference again
     */
    private savedCollapsed: string;

    /**
     * the linked org charts shown inline as last restored or saved, so restoring them does not write the preference again
     */
    private savedExpandedCharts: string;

    /**
     * the host element, its width decides between diagram and list
     */
    private elementRef: ElementRef<HTMLElement> = inject(ElementRef);

    /**
     * the width in px below which the chart is shown as a list instead of a diagram
     */
    private readonly listModeMaxWidth: number = 640;

    /**
     * whether the chart is shown as an indented list because its container is narrow
     */
    public isListMode: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the org charts and units above this chart, empty when the chart does not hang below a unit
     */
    public breadcrumbs: WritableSignal<OrgChartBreadcrumbI[]> = signal<OrgChartBreadcrumbI[]>([]);

    /**
     * the name of this org chart, the last breadcrumb
     */
    public chartName: WritableSignal<string> = signal<string>('');

    /**
     * the mouse position and scroll position when panning started
     */
    private panStart: { x: number, y: number, scrollLeft: number, scrollTop: number };

    /**
     * removes the document listeners of the current pan
     */
    private stopPanListeners: (() => void)[] = [];

    constructor() {
        // every change of the collapsed units is remembered for the user and this org chart
        effect(() => {
            let collapsed = JSON.stringify([...this.oview.collapsed()].sort());
            if (this.savedCollapsed === undefined || collapsed == this.savedCollapsed) return;
            this.savedCollapsed = collapsed;
            this.userpreferences.setPreference(this.collapsePreference, JSON.parse(collapsed));
        });

        // a newly focused branch, or the whole chart again, is fitted into the view once it is drawn
        effect(() => {
            this.oview.focusedUnitId();
            this.isFitted = false;
        });

        // the linked org charts shown inline are remembered for the user and this org chart as well
        effect(() => {
            let expanded = JSON.stringify([...this.oview.expandedCharts()].sort());
            if (this.savedExpandedCharts === undefined || expanded == this.savedExpandedCharts) return;
            this.savedExpandedCharts = expanded;
            this.userpreferences.setPreference(this.expandedChartsPreference, JSON.parse(expanded));
        });

        this.oview.updated$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => {
            this.cdRef.detectChanges();
            if (!this.isFitted && this.oview.contentWidth() > 0) {
                this.isFitted = true;
                this.fitToView(false);
            }
        });
        this.destroyRef.onDestroy(() => this.removePanListeners());
    }

    /**
     * loads the org units and rebuilds the connectors whenever the rendered chart changes its size
     */
    public ngAfterViewInit(): void {
        this.oview.orgChart = this.model;
        this.oview.contentElement = this.orgContent()?.nativeElement;
        this.oview.layout.set(this.userpreferences.getPreference(this.layoutPreference) || this.model.getField('layout') || 'compact');

        // the scale transform does not change the layout size, so zooming does not trigger a rebuild
        let resizeObserver = new ResizeObserver(() => this.oview.buildConnectors());
        resizeObserver.observe(this.oview.contentElement);
        this.destroyRef.onDestroy(() => resizeObserver.disconnect());

        // a narrow container shows the chart as a list, the diagram is fitted again when it comes back
        let widthObserver = new ResizeObserver(entries => {
            let isListMode = entries[0].contentRect.width > 0 && entries[0].contentRect.width < this.listModeMaxWidth;
            if (isListMode == this.isListMode()) return;
            this.isFitted = false;
            this.isListMode.set(isListMode);
            this.cdRef.detectChanges();
        });
        widthObserver.observe(this.elementRef.nativeElement);
        this.destroyRef.onDestroy(() => widthObserver.disconnect());

        this.oview.loadOrgUnits().subscribe(() => {
            let hasSavedCollapsed = this.restoreCollapsed();
            this.restoreExpandedCharts(!hasSavedCollapsed);
        });
        this.loadBreadcrumbs();
    }

    /**
     * the id of the unit the chart is drawn from, the focused unit or the root
     */
    get rootID(): string {
        return this.oview.displayRootId();
    }

    /**
     * the units and linked org charts from the root down to the focused unit, empty while the whole chart is shown
     */
    public focusPath: Signal<{ id: string, name: string }[]> = computed(() => {
        let focused = this.oview.focusedUnitId();
        return focused ? this.oview.focusPath(focused) : [];
    });

    /**
     * shows only the branch of the given unit, or the whole chart when null is given
     * @param unitId
     */
    public focusUnit(unitId: string | null): void {
        this.oview.focusUnit(unitId);
    }

    /**
     * lets the backend render the whole chart and downloads it as png image
     */
    public exportPng(): void {
        let awaitModal = this.modal.await('LBL_LOADING');
        this.backend.getRequest(`module/OrgCharts/${this.model.id}/export`).subscribe({
            next: (result: OrgChartExportResultI) => {
                awaitModal.emit(true);
                this.helper.downloadFileInBrowser(result.content, result.mimetype, `${this.chartName() || 'orgchart'}.png`);
            },
            error: () => awaitModal.emit(true)
        });
    }

    /**
     * reloads the units and shows the linked org charts that were shown inline again
     */
    public reload(): void {
        let expanded = [...this.oview.expandedCharts()];
        this.oview.loadOrgUnits().subscribe(() => this.oview.restoreExpandedCharts(expanded, false));
    }

    /**
     * opens a parent org chart from the breadcrumbs
     * @param chartId
     */
    public openChart(chartId: string): void {
        this.router.navigate([`/module/OrgCharts/${chartId}`]);
    }

    /**
     * loads the org charts and units this chart hangs below, for the breadcrumbs
     */
    private loadBreadcrumbs(): void {
        // the record of the chart may still be loading, so follow its data and reload when the unit it hangs under changes
        this.model.data$.pipe(
            map(data => ({name: data?.name ?? '', unitId: data?.orgunit_id ?? ''})),
            distinctUntilChanged((previous, current) => previous.name == current.name && previous.unitId == current.unitId),
            tap(data => this.chartName.set(data.name)),
            distinctUntilChanged((previous, current) => previous.unitId == current.unitId),
            switchMap(data => data.unitId ? this.oview.loadBreadcrumbs(data.unitId, this.model.id) : of([])),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(breadcrumbs => this.breadcrumbs.set(breadcrumbs));
    }

    /**
     * the user preference holding the linked org charts the user showed inline in this org chart
     */
    private get expandedChartsPreference(): string {
        return `orgChartExpandedCharts_${this.model.id}`;
    }

    /**
     * shows the linked org charts inline that the user showed last time
     * @param applyDefaults collapses the deeper units of the linked org charts like on a first visit
     */
    private restoreExpandedCharts(applyDefaults: boolean): void {
        let saved = this.userpreferences.getPreference(this.expandedChartsPreference);
        let expanded: string[] = Array.isArray(saved) ? saved : [];
        this.savedExpandedCharts = JSON.stringify([...expanded].sort());
        this.oview.restoreExpandedCharts(expanded, applyDefaults);
    }


    /**
     * the user preference holding the units the user collapsed in this org chart
     */
    private get collapsePreference(): string {
        return `orgChartCollapsed_${this.model.id}`;
    }

    /**
     * collapses the units the user collapsed last time, or the default ones when the user never chose, and tells whether a choice was saved
     */
    private restoreCollapsed(): boolean {
        let saved = this.userpreferences.getPreference(this.collapsePreference);
        let collapsed: string[] = Array.isArray(saved) ? saved : this.oview.defaultCollapsed();
        this.savedCollapsed = JSON.stringify([...collapsed].sort());
        this.oview.collapsed.set(new Set<string>(collapsed));
        return Array.isArray(saved);
    }

    /**
     * shows every unit of the chart
     */
    public expandAll(): void {
        this.oview.collapsed.set(new Set<string>());
    }

    /**
     * collapses every unit below the root, the first level stays visible
     */
    public collapseAll(): void {
        this.oview.collapsed.set(new Set<string>(this.oview.collapsibleUnits()));
    }

    /**
     * switches the layout and remembers it as the user's layout for every org chart
     * @param layout
     */
    public setLayout(layout: OrgChartLayoutT): void {
        if (layout == this.oview.layout()) return;
        this.oview.layout.set(layout);
        this.userpreferences.setPreference(this.layoutPreference, layout);
    }

    /**
     * zooms out one step around the center of the viewport
     */
    public zoomout(): void {
        this.setZoom(this.zoom() - this.zoomStep);
    }

    /**
     * zooms in one step around the center of the viewport
     */
    public zoomin(): void {
        this.setZoom(this.zoom() + this.zoomStep);
    }

    /**
     * zooms so the chart fits the width of the viewport, between 50 and 100 percent, and scrolls to its top left corner
     * @param animate
     */
    public fitToView(animate: boolean = true): void {
        let viewport = this.orgViewPort()?.nativeElement;
        if (!viewport || !this.oview.contentWidth()) return;

        let styles = getComputedStyle(viewport);
        let availableWidth = viewport.clientWidth - parseFloat(styles.paddingLeft) - parseFloat(styles.paddingRight);
        let fit = Math.floor(availableWidth / this.oview.contentWidth() * 100);

        this.zoom.set(this.limitZoom(Math.max(this.minFitZoom, Math.min(fit, 100))));
        afterNextRender(() => viewport.scrollTo({left: 0, top: 0, behavior: animate ? 'smooth' : 'auto'}), {injector: this.injector});
    }

    /**
     * sets the zoom in percent and keeps the chart point under the anchor in place, the anchor defaults to the center of the viewport
     * @param value
     * @param anchorX
     * @param anchorY
     */
    public setZoom(value: number, anchorX?: number, anchorY?: number): void {
        let zoom = this.limitZoom(value);
        let viewport = this.orgViewPort()?.nativeElement;
        if (!viewport || zoom == this.zoom()) {
            this.zoom.set(zoom);
            return;
        }

        let x = anchorX ?? viewport.clientWidth / 2;
        let y = anchorY ?? viewport.clientHeight / 2;
        let ratio = zoom / this.zoom();
        let left = (viewport.scrollLeft + x) * ratio - x;
        let top = (viewport.scrollTop + y) * ratio - y;

        this.zoom.set(zoom);
        afterNextRender(() => viewport.scrollTo({left, top}), {injector: this.injector});
    }

    /**
     * zooms with the mouse wheel around the pointer while ctrl or cmd is held, otherwise leaves the wheel to scroll
     * @param event
     */
    public zoomWithWheel(event: WheelEvent): void {
        if (!event.ctrlKey && !event.metaKey) return;
        event.preventDefault();

        let rect = this.orgViewPort().nativeElement.getBoundingClientRect();
        let step = event.deltaY < 0 ? this.zoomStep : -this.zoomStep;
        this.setZoom(this.zoom() + step, event.clientX - rect.left, event.clientY - rect.top);
    }

    /**
     * starts dragging the chart with the left mouse button, except on buttons and inputs
     * @param event
     */
    public startPan(event: MouseEvent): void {
        if (event.button !== 0 || (event.target as HTMLElement).closest('button, a, input, textarea, select, [data-sortable]')) return;

        let viewport = this.orgViewPort().nativeElement;
        event.preventDefault();
        this.panStart = {x: event.clientX, y: event.clientY, scrollLeft: viewport.scrollLeft, scrollTop: viewport.scrollTop};
        this.isPanning.set(true);

        this.stopPanListeners = [
            this.renderer.listen('document', 'mousemove', (moveEvent: MouseEvent) => this.pan(moveEvent)),
            this.renderer.listen('document', 'mouseup', () => this.endPan())
        ];
    }

    /**
     * scrolls the viewport along with the dragged mouse
     * @param event
     */
    private pan(event: MouseEvent): void {
        let viewport = this.orgViewPort().nativeElement;
        viewport.scrollLeft = this.panStart.scrollLeft - (event.clientX - this.panStart.x);
        viewport.scrollTop = this.panStart.scrollTop - (event.clientY - this.panStart.y);
    }

    /**
     * ends dragging the chart
     */
    private endPan(): void {
        this.isPanning.set(false);
        this.removePanListeners();
    }

    /**
     * removes the document listeners of the current pan
     */
    private removePanListeners(): void {
        this.stopPanListeners.forEach(stop => stop());
        this.stopPanListeners = [];
    }

    /**
     * rounds the zoom and keeps it between the smallest and the largest zoom
     * @param value
     */
    private limitZoom(value: number): number {
        return Math.min(this.maxZoom, Math.max(this.minZoom, Math.round(Number(value))));
    }

    /**
     * adds the first org unit of the org chart
     */
    public add(): void {
        this.newOrgUnit.module = 'OrgUnits';
        this.newOrgUnit.initialize();
        this.newOrgUnit.addModel(null, this.model, {
            orgchart_id: this.model.id,
            orgchart_name: this.model.getField('name')
        }).subscribe({
            next: (data) => {
                this.oview.orgunits.push(data);
            }
        });
    }
}
