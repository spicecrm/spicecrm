import {afterNextRender, EventEmitter, inject, Injectable, Injector, NgZone, OnDestroy, OnInit, signal, WritableSignal} from "@angular/core";
import {OrgChartBreadcrumbI, OrgChartChildI, OrgChartConnectorI, OrgChartListRowI, OrgChartContentI, OrgChartLayoutT, OrgChartLinkRecordI, OrgChartOriginI, OrgChartUnitRecordI, OrgUnitFiguresI} from "../interfaces/orgunits.interfaces";
import {model} from "../../../services/model.service";
import {backend} from "../../../services/backend.service";
import {toast} from "../../../services/toast.service";
import {language} from "../../../services/language.service";
import {EMPTY, forkJoin, Observable, of, Subject, Subscription} from "rxjs";
import {catchError, map, shareReplay, switchMap} from "rxjs/operators";

@Injectable()
export class orgunitsViewService {

    /**
     * the unscaled chart content the connectors are drawn into
     */
    public contentElement: HTMLElement;

    /**
     * the layout the chart is drawn in
     */
    public layout: WritableSignal<OrgChartLayoutT> = signal<OrgChartLayoutT>('compact');

    /**
     * the units whose sub units and linked org charts are hidden
     */
    public collapsed: WritableSignal<Set<string>> = signal<Set<string>>(new Set<string>());

    /**
     * the unit the chart is focused on, only its branch is shown; null shows the whole chart
     */
    public focusedUnitId: WritableSignal<string | null> = signal<string | null>(null);

    /**
     * the injector, schedules the connector rebuild after rearranged units are rendered
     */
    private injector: Injector = inject(Injector);

    /**
     * shows a message when a linked org chart cannot be hung below a unit
     */
    private toast: toast = inject(toast);

    /**
     * the translations for the messages
     */
    private language: language = inject(language);

    /**
     * counts up whenever units or linked org charts are loaded, merged, changed or removed, so signal based views can follow the plain arrays
     */
    public dataVersion: WritableSignal<number> = signal<number>(0);

    /**
     * the linked org charts shown inline below their node
     */
    public expandedCharts: WritableSignal<Set<string>> = signal<Set<string>>(new Set<string>());

    /**
     * the units and linked org charts of every linked org chart loaded so far, by chart id
     */
    private linkedChartContent: Map<string, Observable<OrgChartContentI>> = new Map<string, Observable<OrgChartContentI>>();

    /**
     * the linked org charts whose units are merged into the units of the chart
     */
    private mergedCharts: Set<string> = new Set<string>();

    /**
     * the linked org charts to expand as soon as they are shown, restored from the user's last visit
     */
    private pendingExpand: Set<string> = new Set<string>();

    /**
     * the unscaled width of the chart content in px
     */
    public contentWidth: WritableSignal<number> = signal<number>(0);

    /**
     * the unscaled height of the chart content in px
     */
    public contentHeight: WritableSignal<number> = signal<number>(0);

    /**
     * the model of the org chart
     */
    public orgChart: model;

    /**
     * an event emitter that fires when the service updated connections
     */
    public updated$: EventEmitter<any> = new EventEmitter<any>();

    /**
     * the units of the chart and of the linked org charts shown inline
     */
    public orgunits: OrgChartUnitRecordI[] = [];

    /**
     * the org charts linked below units of the chart and of the linked org charts shown inline
     */
    public orgcharts: OrgChartLinkRecordI[] = [];

    /**
     * holds the rendered elements
     */
    public orgchartElements: any[] = [];

    /**
     * the list of connectors
     */
    public connectors: OrgChartConnectorI[] = [];

    /**
     * a canvas context, only used to normalize any css color into a hex or rgba value
     */
    private colorContext: CanvasRenderingContext2D;

    /**
     * indicates if the chart is loading
     */
    public loading: boolean = true;

    public constructor(
        private model: model,
        private backend: backend
    ) {

    }


    public loadOrgUnits(): Observable<any>{
        let retSubject = new Subject();

        // reset all data
        this.linkedChartContent.clear();
        this.mergedCharts.clear();
        this.orgchartElements = [];
        this.orgunits = [];
        this.orgcharts = [];
        this.connectors = [];

        this.loading = true;
        this.backend.getRequest(`module/OrgCharts/${this.orgChart.id}/allOrgunits`).subscribe({
            next: (beans) => {
                this.orgunits = beans.orgunits;
                this.orgcharts = beans.orgcharts;

                // ugly but effective way to ensure the update ont eh page happens before the update on the connectors happen
                // window.setTimeout(() => this.buildConnectors(), 0);

                this.loading = false;
                this.dataVersion.update(version => version + 1);

                retSubject.next(true);
                retSubject.complete();
            },
            error: (e) => {
                this.loading = false;
                retSubject.error('could not load orgunits');
            }
        })

        return retSubject.asObservable();
    }

    /**
     * loads the headcount, FTE and head of a unit, null when they cannot be loaded
     * @param unitId
     */
    public loadFigures(unitId: string): Observable<OrgUnitFiguresI | null> {
        return (this.backend.getRequest(`module/OrgUnits/${unitId}/figures`) as Observable<OrgUnitFiguresI>).pipe(
            catchError(() => of(null))
        );
    }

    /**
     * the root unit of the chart, or of a linked org chart when its id is given
     * @param chartId
     */
    public rootUnitId(chartId?: string): string | undefined {
        return this.orgunits.find(o => !o.parent_id && (chartId ? o.sourcechartid == chartId : !o.sourcechartid))?.id;
    }

    /**
     * the unit the chart is drawn from: the focused unit while it exists, otherwise the root
     */
    public displayRootId(): string | undefined {
        let focused = this.focusedUnitId();
        return focused && this.orgunits.some(o => o.id == focused) ? focused : this.rootUnitId();
    }

    /**
     * the units from the root of the chart down to the given unit, crossing into the chart a linked org chart hangs under
     * @param unitId
     */
    public unitPath(unitId: string): OrgChartUnitRecordI[] {
        let path: OrgChartUnitRecordI[] = [];
        let visited = new Set<string>();
        let unit = this.orgunits.find(o => o.id == unitId);
        while (unit && !visited.has(unit.id)) {
            visited.add(unit.id);
            path.unshift(unit);
            let parentId = unit.parent_id || (unit.sourcechartid ? this.orgcharts.find(c => c.id == unit.sourcechartid)?.orgunit_id : undefined);
            unit = parentId ? this.orgunits.find(o => o.id == parentId) : undefined;
        }
        return path;
    }

    /**
     * the line children of a unit, its sub units and the linked org charts below it, arranged units first in their sequence, the rest by name
     * @param unitId
     */
    public lineChildren(unitId: string): OrgChartChildI[] {
        let units = this.orgunits.filter(o => o.parent_id == unitId && !this.isStaffUnit(o));
        let charts = this.orgcharts.filter(c => c.orgunit_id == unitId);
        return this.sortSiblings([
            ...units.map(u => ({module: 'OrgUnits' as const, id: u.id, name: u.name, sequence: u.sequence, canArrange: this.canArrange(u)})),
            ...charts.map(c => ({module: 'OrgCharts' as const, id: c.id, name: c.name, sequence: null, rootId: this.isChartExpanded(c.id) ? this.rootUnitId(c.id) : undefined, canArrange: false}))
        ]);
    }

    /**
     * the staff units of a unit, arranged units first in their sequence, the rest by name
     * @param unitId
     */
    public staffChildren(unitId: string): OrgChartChildI[] {
        return this.sortSiblings(this.orgunits.filter(o => o.parent_id == unitId && this.isStaffUnit(o))
            .map(u => ({module: 'OrgUnits' as const, id: u.id, name: u.name, sequence: u.sequence, canArrange: this.canArrange(u)})));
    }

    /**
     * sorts siblings by their sequence, those without one after them by name; a unit can only be moved when at least one other movable unit shares its level
     * @param siblings
     */
    private sortSiblings(siblings: (OrgChartChildI & { sequence?: string | number | null })[]): OrgChartChildI[] {
        let toNumber = (sequence: string | number | null | undefined): number => sequence === null || sequence === undefined || sequence === '' ? Number.MAX_SAFE_INTEGER : Number(sequence);
        let hasArrangeableSiblings = siblings.filter(child => child.canArrange).length > 1;
        return siblings
            .sort((a, b) => toNumber(a.sequence) - toNumber(b.sequence) || a.name.localeCompare(b.name))
            .map(({sequence, ...child}) => ({...child, canArrange: child.canArrange && hasArrangeableSiblings}));
    }

    /**
     * whether the user may move the unit within its siblings: it belongs to this chart and the user may edit it
     * @param unit
     */
    private canArrange(unit: OrgChartUnitRecordI): boolean {
        return !unit.sourcechartid && unit.acl?.edit !== false;
    }

    /**
     * stores the order of sibling units after one was moved: every unit gets its position as sequence, linked org charts keep their place after the units
     * @param siblings the siblings in their current order
     * @param previousIndex
     * @param currentIndex
     */
    public arrangeSiblings(siblings: OrgChartChildI[], previousIndex: number, currentIndex: number): void {
        if (previousIndex == currentIndex) return;
        let ordered = [...siblings];
        ordered.splice(currentIndex, 0, ...ordered.splice(previousIndex, 1));

        let saves: Observable<unknown>[] = [];
        ordered.filter(child => child.module == 'OrgUnits').forEach((child, index) => {
            let unit = this.orgunits.find(o => o.id == child.id);
            if (!unit || Number(unit.sequence) === index + 1) return;
            unit.sequence = index + 1;
            saves.push(this.backend.postRequest(`module/OrgUnits/${unit.id}`, {}, {sequence: index + 1}));
        });
        this.dataVersion.update(version => version + 1);
        this.updated$.emit(true);

        // the drop list puts the dragged node back only on a later render, so the connectors follow after the next render and once more when the order is saved
        afterNextRender({read: () => this.buildConnectors()}, {injector: this.injector});
        if (saves.length > 0) forkJoin(saves).subscribe({complete: () => this.buildConnectors()});
    }

    /**
     * the chart as indented rows from the displayed root: every unit followed by its staff units, then its sub units and linked org charts in their order, the units of a linked org chart shown inline below it
     */
    public listRows(): OrgChartListRowI[] {
        let rows: OrgChartListRowI[] = [];
        let rootId = this.displayRootId();
        if (rootId) this.addUnitRows(rootId, 0, rows, new Set<string>());
        return rows;
    }

    /**
     * adds the row of a unit and the rows below it
     * @param unitId
     * @param depth
     * @param rows
     * @param visited guards against a unit showing up twice
     */
    private addUnitRows(unitId: string, depth: number, rows: OrgChartListRowI[], visited: Set<string>): void {
        let unit = this.orgunits.find(o => o.id == unitId);
        if (!unit || visited.has(unitId)) return;
        visited.add(unitId);

        let isCollapsed = this.isCollapsed(unitId);
        rows.push({id: unit.id, module: 'OrgUnits', name: unit.name, depth, isStaff: this.isStaffUnit(unit), childCount: this.childCount(unitId), isCollapsed});

        for (let staffUnit of this.staffChildren(unitId)) {
            this.addUnitRows(staffUnit.id, depth + 1, rows, visited);
        }
        if (isCollapsed) return;

        for (let child of this.lineChildren(unitId)) {
            if (child.module == 'OrgUnits') {
                this.addUnitRows(child.id, depth + 1, rows, visited);
                continue;
            }
            rows.push({id: child.id, module: 'OrgCharts', name: child.name, depth: depth + 1, isStaff: false, childCount: 0, isCollapsed: !this.isChartExpanded(child.id)});
            if (this.isChartExpanded(child.id)) this.addUnitRows(this.rootUnitId(child.id), depth + 2, rows, visited);
        }
    }

    /**
     * loads a linked org chart into the chart and shows only it, without showing it inline in the whole chart
     * @param chartId
     */
    public focusLinkedChart(chartId: string): void {
        if (!this.canExpandChart(chartId)) return;
        this.loadLinkedChart(chartId).subscribe(content => {
            this.mergeChart(chartId, content, true);
            this.focusUnit(this.rootUnitId(chartId));
        });
    }

    /**
     * the breadcrumbs from the root of the chart down to the given unit: the units, and the name of each linked org chart where the path enters it, which focuses its root
     * @param unitId
     */
    public focusPath(unitId: string): { id: string, name: string }[] {
        let path: { id: string, name: string }[] = [];
        for (let unit of this.unitPath(unitId)) {
            let chart = unit.sourcechartid && !unit.parent_id ? this.orgcharts.find(c => c.id == unit.sourcechartid) : undefined;
            if (chart) path.push({id: unit.id, name: chart.name});
            path.push({id: unit.id, name: unit.name});
        }
        return path;
    }

    /**
     * shows only the branch of the given unit, or the whole chart again when null is given
     * @param unitId
     */
    public focusUnit(unitId: string | null): void {
        this.focusedUnitId.set(unitId && unitId != this.rootUnitId() ? unitId : null);
    }

    /**
     * loads the units and linked org charts of a linked org chart once and shares them with every caller
     * @param chartId
     */
    public loadLinkedChart(chartId: string): Observable<OrgChartContentI> {
        if (!this.linkedChartContent.has(chartId)) {
            this.linkedChartContent.set(chartId, (this.backend.getRequest(`module/OrgCharts/${chartId}/allOrgunits`) as Observable<OrgChartContentI>).pipe(
                map(content => ({orgunits: content?.orgunits ?? [], orgcharts: content?.orgcharts ?? []})),
                catchError(() => of({orgunits: [], orgcharts: []})),
                shareReplay(1)
            ));
        }
        return this.linkedChartContent.get(chartId);
    }

    /**
     * whether a linked org chart can be shown inline, not when it is the chart itself, which would repeat it endlessly
     * @param chartId
     */
    public canExpandChart(chartId: string): boolean {
        return chartId != this.orgChart?.id;
    }

    /**
     * whether the linked org chart is shown inline with its units loaded
     * @param chartId
     */
    public isChartExpanded(chartId: string): boolean {
        return this.expandedCharts().has(chartId) && this.mergedCharts.has(chartId);
    }

    /**
     * shows a linked org chart inline below its node or hides it again
     * @param chartId
     */
    public toggleChartExpanded(chartId: string): void {
        if (this.expandedCharts().has(chartId)) {
            let expanded = new Set<string>(this.expandedCharts());
            expanded.delete(chartId);
            this.expandedCharts.set(expanded);
            return;
        }
        this.expandChart(chartId, true);
    }

    /**
     * expands the linked org charts the user had open, the nested ones as soon as their parent chart is loaded
     * @param chartIds
     * @param applyDefaults collapses the deeper units of every expanded chart
     */
    public restoreExpandedCharts(chartIds: string[], applyDefaults: boolean): void {
        this.pendingExpand = new Set<string>(chartIds);
        for (let chart of this.orgcharts.filter(c => this.pendingExpand.has(c.id))) {
            this.expandChart(chart.id, applyDefaults);
        }
    }

    /**
     * loads a linked org chart, merges its units into the chart and shows it inline
     * @param chartId
     * @param applyDefaults collapses the deeper units of the chart like on a first visit
     */
    private expandChart(chartId: string, applyDefaults: boolean): void {
        if (!this.canExpandChart(chartId)) return;
        this.pendingExpand.delete(chartId);
        this.loadLinkedChart(chartId).subscribe(content => {
            this.mergeChart(chartId, content, applyDefaults);
            this.expandedCharts.set(new Set<string>([...this.expandedCharts(), chartId]));
            for (let chart of content.orgcharts.filter(c => this.pendingExpand.has(c.id))) {
                this.expandChart(chart.id, applyDefaults);
            }
        });
    }

    /**
     * adds the units and linked org charts of a linked org chart to the chart, marked with the chart they come from
     * @param chartId
     * @param content
     * @param applyDefaults
     */
    private mergeChart(chartId: string, content: OrgChartContentI, applyDefaults: boolean): void {
        if (this.mergedCharts.has(chartId)) return;
        this.mergedCharts.add(chartId);
        this.orgunits.push(...content.orgunits.filter(unit => !this.orgunits.some(o => o.id == unit.id)).map(unit => ({...unit, sourcechartid: chartId})));
        this.orgcharts.push(...content.orgcharts.filter(chart => !this.orgcharts.some(c => c.id == chart.id)).map(chart => ({...chart, sourcechartid: chartId})));
        if (applyDefaults) this.collapsed.set(new Set<string>([...this.collapsed(), ...this.defaultCollapsed(this.rootUnitId(chartId))]));
        this.dataVersion.update(version => version + 1);
    }

    /**
     * hangs an existing org chart below a unit of this chart and shows it there, refused with a message when the org chart is this chart or one above it
     * @param chartId the org chart to hang below the unit
     * @param unitId the unit of this chart
     */
    public linkOrgChart(chartId: string, unitId: string): Observable<OrgChartLinkRecordI> {
        return this.loadBreadcrumbs(this.orgChart.getField('orgunit_id'), this.orgChart.id).pipe(
            switchMap(above => {
                if (chartId == this.orgChart.id || above.some(crumb => crumb.chartId == chartId)) {
                    this.toast.sendToast(this.language.getLabel('MSG_ORGCHART_CYCLE'), 'error');
                    return EMPTY;
                }
                return this.backend.postRequest(`module/OrgCharts/${chartId}`, {}, {orgunit_id: unitId, orgchart_id: this.orgChart.id}) as Observable<OrgChartLinkRecordI>;
            }),
            map(chart => {
                this.addLinkedChart(chart);
                return chart;
            })
        );
    }

    /**
     * shows a linked org chart below its unit, replacing it when it was shown below another unit before
     * @param chart
     */
    public addLinkedChart(chart: OrgChartLinkRecordI): void {
        let index = this.orgcharts.findIndex(c => c.id == chart.id);
        if (index >= 0) this.orgcharts.splice(index, 1);
        this.orgcharts.push(chart);
        this.dataVersion.update(version => version + 1);
        this.updated$.emit(true);
    }

    /**
     * the org charts and units above the given chart, from the top, following the unit each chart hangs under
     * @param unitId the unit the chart hangs under
     * @param chartId the chart itself, to stop at a cycle
     */
    public loadBreadcrumbs(unitId: string, chartId: string): Observable<OrgChartBreadcrumbI[]> {
        let visited = new Set<string>([chartId]);
        let stepUp = (id: string): Observable<OrgChartBreadcrumbI[]> => {
            if (!id) return of([]);
            return (this.backend.getRequest(`module/OrgUnits/${id}`) as Observable<OrgChartUnitRecordI>).pipe(
                switchMap(unit => {
                    let parentChartId = unit?.orgchart_id;
                    if (!parentChartId || visited.has(parentChartId)) return of([]);
                    visited.add(parentChartId);
                    return (this.backend.getRequest(`module/OrgCharts/${parentChartId}`) as Observable<OrgChartLinkRecordI>).pipe(
                        switchMap(chart => stepUp(chart.orgunit_id).pipe(
                            map(above => [...above, {chartId: chart.id, chartName: chart.name, unitName: unit.name}])
                        ))
                    );
                }),
                catchError(() => of([]))
            );
        };
        return stepUp(unitId);
    }

    /**
     * deletes an orgunit with the given ID
     *
     * @param id
     */
    public deleteOrgUnit(id){
        this.orgunits.splice(this.orgunits.findIndex(o => o.id == id), 1);
        this.dataVersion.update(version => version + 1);
        this.orgchartElements.splice(this.orgchartElements.findIndex(o => o.id == id), 1);

        // ugly but effective way to ensure the update ont eh page happens before the update on the connectors happen
        window.setTimeout(() => this.buildConnectors(), 0);
    }

    public setNativeElement(id, element){
        let e = this.orgchartElements.find(o => o.id == id);
        if(e){
            e.nativeElement = element;
        } else {
            this.orgchartElements.push({
                id: id,
                nativeElement: element
            });
        }
        this.buildConnectors();
    }

    /**
     * forgets the rendered element of a node that is no longer shown, e.g. because its parent was collapsed
     * @param id
     */
    public removeNativeElement(id: string): void {
        let index = this.orgchartElements.findIndex(o => o.id == id);
        if (index < 0) return;
        this.orgchartElements.splice(index, 1);
        this.buildConnectors();
    }

    /**
     * rebuilds the connector paths in unscaled content coordinates and updates the content size, once all boxes are rendered
     */
    public buildConnectors(): void {
        // mke sure we have all native elements
        if(!this.contentElement || this.visibleNodeIds().length != this.orgchartElements.length) return;

        this.contentWidth.set(this.contentElement.offsetWidth);
        this.contentHeight.set(this.contentElement.offsetHeight);

        let rootId = this.displayRootId();
        if (!rootId) return;

        this.connectors = [];
        this.buildConnectorsForNode(rootId, this.getContentOrigin());
        this.updated$.emit(true);
    }

    /**
     * the screen position and the current scale of the chart content, to convert screen coordinates into content coordinates
     */
    private getContentOrigin(): OrgChartOriginI {
        let rect = this.contentElement.getBoundingClientRect();
        return {
            left: rect.left,
            top: rect.top,
            scale: this.contentElement.offsetWidth > 0 ? rect.width / this.contentElement.offsetWidth : 1
        };
    }

    /**
     * converters from screen coordinates into unscaled content coordinates, the connectors are drawn inside the scaled content
     * @param origin
     */
    private contentConverter(origin: OrgChartOriginI): { toX: (x: number) => number, toY: (y: number) => number } {
        return {
            toX: (x: number): number => (x - origin.left) / origin.scale,
            toY: (y: number): number => (y - origin.top) / origin.scale
        };
    }

    /**
     * builds the connectors from the given node to its children and staff units, then recurses into the children
     * @param nodeid
     * @param origin
     */
    public buildConnectorsForNode(nodeid: string, origin: OrgChartOriginI): void {
        let ne = this.orgchartElements.find(oe => oe.id == nodeid)?.nativeElement;
        if(!ne) return;
        let {toX, toY} = this.contentConverter(origin);

        // get all linked OrgUnits & OrgCharts
        let isCollapsed = this.isCollapsed(nodeid);
        let isStacked = !isCollapsed && this.isStacked(nodeid);
        let linkedCharts = isCollapsed ? [] : this.orgcharts.filter(s => s.orgunit_id == nodeid).map(c => c.id);
        let children = isCollapsed ? [] : this.orgunits.filter(s => s.parent_id == nodeid && !this.isStaffUnit(s)).map(c => c.id).concat(linkedCharts);
        let staffChildren = this.orgunits.filter(s => s.parent_id == nodeid && this.isStaffUnit(s)).map(c => c.id);
        if (staffChildren.length > 0 || children.length > 0) {
            let mBox = ne.getBoundingClientRect();
            let mBoxX = toX(mBox.left + (mBox.width / 2));
            let mBoxY = toY(mBox.bottom);

            let childCoordinates = [];
            let maxCX = null;
            let minCY = null;
            let minCX = null;
            for (let child of children) {
                let ce = this.orgchartElements.find(oe => oe.id == child)?.nativeElement;
                if(!ce) continue;
                let cBox = ce.getBoundingClientRect();
                let cBoxX = toX(cBox.left + (cBox.width / 2));
                let cBoxY = toY(cBox.top);

                if (!maxCX || cBoxX > maxCX) maxCX = cBoxX;
                if (!minCX || cBoxX < minCX) minCX = cBoxX;
                if (!minCY || cBoxY < minCY) minCY = cBoxY;

                childCoordinates.push({cBoxX, cBoxY, isChart: linkedCharts.includes(child)})
            }

            if (isStacked) {
                this.buildStackConnectors(children, mBox, origin);
            }

            let staffCoordinates = [];
            let sBoxY = mBoxY;
            let maxSY = null;
            for (let staffChild of staffChildren) {
                let ce = this.orgchartElements.find(oe => oe.id == staffChild)?.nativeElement;
                if(!ce) continue;
                let cBox = ce.getBoundingClientRect();
                let cBoxX = toX(cBox.left + (cBox.width / 2));
                let cBoxY = toY(cBox.top + (cBox.height / 2));

                // get he max y if we do not have any cheildren
                if (!maxSY || cBoxY > maxSY) maxSY = cBoxY;

                // see if we neeed to push the bottom
                let cBoxBottom = toY(cBox.bottom);
                if (cBoxBottom > sBoxY) sBoxY = cBoxBottom;

                staffCoordinates.push({cBoxX, cBoxY})
            }

            if (isStacked) {
                // the stack has its own spine at the left edge, the trunk in the middle only leads to the staff units
                if (staffCoordinates.length > 0) this.connectors.push({path: `M ${mBoxX},${mBoxY} L ${mBoxX},${maxSY}`, type: 'line'});
            } else if(children.length > 0) {
                let midY = sBoxY + (minCY - sBoxY) / 2;
                this.connectors.push({path: `M ${mBoxX},${mBoxY} L ${mBoxX},${midY}`, type: 'line'});
                this.connectors.push({path: `M ${minCX},${midY} L ${maxCX},${midY}`, type: 'line'});
                for (let cc of childCoordinates) {
                    this.connectors.push({path: `M ${cc.cBoxX},${midY} L ${cc.cBoxX},${cc.cBoxY}`, type: cc.isChart ? 'chart' : 'line'});
                }
            } else {
                this.connectors.push({path: `M ${mBoxX},${mBoxY} L ${mBoxX},${maxSY}`, type: 'line'});
            }

            for (let sc of staffCoordinates) {
                this.connectors.push({path: `M ${mBoxX},${sc.cBoxY} L ${sc.cBoxX},${sc.cBoxY}`, type: 'staff'});
            }

            if (isStacked) return;

            for (let child of children) {
                if (linkedCharts.includes(child)) {
                    this.buildConnectorsForChart(child, origin);
                } else {
                    this.buildConnectorsForNode(child, origin);
                }
            }
        }
    }


    /**
     * connects a linked org chart shown inline with the root unit of its frame, then continues below that root
     * @param chartId
     * @param origin
     */
    private buildConnectorsForChart(chartId: string, origin: OrgChartOriginI): void {
        let rootId = this.isChartExpanded(chartId) ? this.rootUnitId(chartId) : undefined;
        let chartElement = this.orgchartElements.find(oe => oe.id == chartId)?.nativeElement;
        let rootElement = this.orgchartElements.find(oe => oe.id == rootId)?.nativeElement;
        if (!chartElement || !rootElement) return;

        let {toX, toY} = this.contentConverter(origin);
        let chartRect = chartElement.getBoundingClientRect();
        let rootRect = rootElement.getBoundingClientRect();
        this.connectors.push({path: `M ${toX(chartRect.left + chartRect.width / 2)},${toY(chartRect.bottom)} L ${toX(rootRect.left + rootRect.width / 2)},${toY(rootRect.top)}`, type: 'line'});
        this.buildConnectorsForNode(rootId, origin);
    }

    /**
     * the depth from which units start collapsed when the user has not chosen, the root has depth 1
     */
    private readonly defaultCollapseDepth: number = 3;

    /**
     * whether the sub units of the unit are hidden
     * @param unitId
     */
    public isCollapsed(unitId: string): boolean {
        return this.collapsed().has(unitId);
    }

    /**
     * collapses or expands one unit
     * @param unitId
     */
    public toggleCollapsed(unitId: string): void {
        let collapsed = new Set<string>(this.collapsed());
        if (collapsed.has(unitId)) {
            collapsed.delete(unitId);
        } else {
            collapsed.add(unitId);
        }
        this.collapsed.set(collapsed);
    }

    /**
     * the sub units (staff units aside) and linked org charts directly below the unit
     * @param unitId
     */
    public childCount(unitId: string): number {
        return this.orgunits.filter(o => o.parent_id == unitId && !this.isStaffUnit(o)).length + this.orgcharts.filter(c => c.orgunit_id == unitId).length;
    }

    /**
     * the units collapsed by default below the given root, the chart's root when none is given: those at the default collapse depth or deeper that have sub units
     * @param rootId
     */
    public defaultCollapsed(rootId: string = this.rootUnitId()): string[] {
        if (!rootId) return [];

        let collapsed: string[] = [];
        let level = [rootId];
        for (let depth = 1; level.length > 0; depth++) {
            if (depth >= this.defaultCollapseDepth) collapsed.push(...level.filter(id => this.childCount(id) > 0));
            level = this.orgunits.filter(o => level.includes(o.parent_id)).map(o => o.id);
        }
        return collapsed;
    }

    /**
     * every unit with sub units except the root, so collapsing all still shows the first level
     */
    public collapsibleUnits(): string[] {
        return this.orgunits.filter(o => o.parent_id && this.childCount(o.id) > 0).map(o => o.id);
    }

    /**
     * the ids of the nodes that are rendered: the root or the focused unit, staff units of rendered units, sub units and linked org charts of rendered units that are not collapsed, and the units of linked org charts shown inline
     */
    private visibleNodeIds(): string[] {
        let rootId = this.displayRootId();
        if (!rootId) return [];

        let visible: string[] = [];
        let pending = [rootId];
        while (pending.length > 0) {
            let id = pending.shift();
            visible.push(id);
            pending.push(...this.orgunits.filter(o => o.parent_id == id && (this.isStaffUnit(o) || !this.isCollapsed(id))).map(o => o.id));
            if (this.isCollapsed(id)) continue;
            for (let chart of this.orgcharts.filter(c => c.orgunit_id == id)) {
                visible.push(chart.id);
                if (this.isChartExpanded(chart.id) && this.rootUnitId(chart.id)) pending.push(this.rootUnitId(chart.id));
            }
        }
        return visible;
    }

    /**
     * the indent of the stack spine from the left edge of the parent unit in px
     */
    private readonly stackSpineIndent: number = 16;

    /**
     * whether the sub units of the given unit are drawn as a stack: compact layout, at least two of them, all leaves, and no linked org chart below the unit
     * @param unitId
     */
    public isStacked(unitId: string): boolean {
        if (this.layout() != 'compact' || this.orgcharts.some(c => c.orgunit_id == unitId)) return false;

        let children = this.orgunits.filter(o => o.parent_id == unitId && !this.isStaffUnit(o));
        return children.length >= 2 && children.every(child => this.isLeaf(child.id));
    }

    /**
     * whether the unit has neither sub units nor staff units nor linked org charts
     * @param unitId
     */
    private isLeaf(unitId: string): boolean {
        return !this.orgunits.some(o => o.parent_id == unitId) && !this.orgcharts.some(c => c.orgunit_id == unitId);
    }

    /**
     * adds the spine along the left edge of the parent unit and a short branch to the left middle of every stacked row
     * @param rowIds
     * @param parentRect
     * @param origin
     */
    private buildStackConnectors(rowIds: string[], parentRect: DOMRect, origin: OrgChartOriginI): void {
        let {toX, toY} = this.contentConverter(origin);
        let spineX = toX(parentRect.left) + this.stackSpineIndent;
        let parentBottom = toY(parentRect.bottom);
        let rows = rowIds.map(id => this.orgchartElements.find(oe => oe.id == id)?.nativeElement?.getBoundingClientRect()).filter(rect => !!rect);
        if (rows.length == 0) return;

        let rowCenters = rows.map(rect => ({left: toX(rect.left), middle: toY(rect.top + rect.height / 2)}));
        this.connectors.push({path: `M ${spineX},${parentBottom} L ${spineX},${Math.max(...rowCenters.map(row => row.middle))}`, type: 'stack'});
        for (let row of rowCenters) {
            this.connectors.push({path: `M ${spineX},${row.middle} L ${row.left},${row.middle}`, type: 'stack'});
        }
    }

    /**
     * whether the given org unit is a staff unit, the flag arrives as "0"/"1", number or boolean
     * @param orgunit
     */
    public isStaffUnit(orgunit: { is_staff_unit?: string | number | boolean }): boolean {
        return !!Number(orgunit?.is_staff_unit);
    }

    /**
     * replaces the data of a unit after it was edited, so the chart reflects it
     * @param data
     */
    public refreshOrgUnit(data: { id: string }): void {
        let index = this.orgunits.findIndex(o => o.id == data.id);
        if (index < 0) return;
        this.orgunits[index] = {...this.orgunits[index], ...data};
        this.dataVersion.update(version => version + 1);
        this.updated$.emit(true);
    }

    /**
     * black or white, whichever has the higher contrast on the given background color, undefined when the color cannot be read
     * @param background
     */
    public contrastText(background: string): '#000' | '#fff' | undefined {
        let rgb = this.toRgb(background);
        if (!rgb) return undefined;

        let luminance = rgb.map(channel => {
            let value = channel / 255;
            return value <= 0.03928 ? value / 12.92 : Math.pow((value + 0.055) / 1.055, 2.4);
        });
        let relative = 0.2126 * luminance[0] + 0.7152 * luminance[1] + 0.0722 * luminance[2];

        return (relative + 0.05) / 0.05 >= 1.05 / (relative + 0.05) ? '#000' : '#fff';
    }

    /**
     * the user colors of a unit as node styles, the text color falls back to black or white by contrast when only a background is set
     * @param orgunit
     * @param isStaff
     */
    public nodeStyle(orgunit: { color_bg?: string, color_tx?: string, color_bd?: string }, isStaff: boolean): Record<string, string> {
        let style: Record<string, string> = {};
        if (orgunit?.color_bg) style['background-color'] = orgunit.color_bg;

        let text = orgunit?.color_tx || (orgunit?.color_bg ? this.contrastText(orgunit.color_bg) : undefined);
        if (text) style.color = text;

        if (orgunit?.color_bd) style['border-color'] = orgunit.color_bd;
        if (isStaff) style['border-style'] = 'dashed';

        return style;
    }

    /**
     * the style of the remark badge of a unit: text and frame in the remark color, without one a frame in the text color, background as the node
     * @param orgunit
     */
    public remarkStyle(orgunit: { color_bg?: string, color_rm?: string }): Record<string, string> {
        let style: Record<string, string> = {'background-color': orgunit?.color_bg || 'transparent', 'border': '1px solid currentColor'};
        if (orgunit?.color_rm) {
            style.color = orgunit.color_rm;
            style['border'] = `1px solid ${orgunit.color_rm}`;
        }
        return style;
    }

    /**
     * the red, green and blue channel of any css color, undefined when it is not a color
     * @param color
     */
    private toRgb(color: string): number[] | undefined {
        this.colorContext ??= document.createElement('canvas').getContext('2d');
        this.colorContext.fillStyle = '#010203';
        this.colorContext.fillStyle = color;
        let normalized = String(this.colorContext.fillStyle);

        // an invalid color leaves the fill style unchanged
        if (normalized == '#010203' && color.toLowerCase() != '#010203') return undefined;
        let hex = normalized.match(/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i);
        if (hex) return hex.slice(1).map(channel => parseInt(channel, 16));
        let rgba = normalized.match(/\d+(\.\d+)?/g);
        return rgba ? rgba.slice(0, 3).map(Number) : undefined;
    }
}
