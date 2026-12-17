/**
 * @module ModuleReports
 */
import {
    AfterViewInit,
    ChangeDetectionStrategy,
    ChangeDetectorRef,
    Component,
    ComponentRef,
    Input,
    OnDestroy,
    ViewChild,
    ViewContainerRef
} from '@angular/core';
import {metadata} from '../../../services/metadata.service';
import {model} from '../../../services/model.service';
import {backend} from '../../../services/backend.service';
import {reporterconfig} from '../services/reporterconfig';
import {defer, Observable, of, Subscription} from "rxjs";
import {catchError, switchMap, tap} from "rxjs/operators";
import {toast} from "../../../services/toast.service";
import {ReporterVisualizationComponentI, ReporterVisualizationInstanceI, ReporterVisualizationLayoutItemI} from "../interfaces/reports.interfaces";

/**
 * handle rendering the appropriate visualization component for the report
 */
@Component({
    selector: 'reporter-detail-visualization',
    templateUrl: '../templates/reporterdetailvisualization.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class ReporterDetailVisualization implements AfterViewInit, OnDestroy {
    /**
     * reference id will be sent with each backend request to enable canceling the pending requests
     */
    public httpRequestsRefID: string = window._.uniqueId('reporter_visualization_http_ref_');
    /**
     * the reference to the comtainer for the visualization item
     */
    @ViewChild('vizcontainer', {read: ViewContainerRef, static: true}) public vizcontainer: ViewContainerRef;

    /**
     * the parentmodule so if we are in the context that can be filtered properly
     */
    @Input() public parentModule: string = '';

    /**
     * the id of the parent reord also used to render in teh context
     */
    @Input() public parentId: string = '';

    /**
     * set to true to display embedded
     * if true a header and refresh button is displayed
     */
    @Input() public displayEmbedded: boolean = false;

    /**
     * set to true to not display the header for the dashlet
     */
    @Input() public headerHidden: boolean = false;

    /**
     * when the comonent is loading
     */
    public loading: boolean = true;

    /**
     * the vizualizationdata
     */
    public vizData: any = {};

    /**
     * the components rendered for the items of the layout, by the position of their item
     */
    public chartComponents: ReporterVisualizationComponentI[] = [];

    /**
     * the positions of the items rendered as spinner while loading, the ones without a placeholder of their own next to items that have one
     */
    public loadingSpinners: {[style: string]: string}[] = [];

    /**
     * counts the renderings, a chart component created for an outdated one is discarded
     */
    private renderCount: number = 0;

    /**
     * the components of the visualization items, by the plugin they render
     */
    private readonly PLUGIN_COMPONENTS: {[plugin: string]: string} = {
        highcharts: 'ReporterDetailVisualizationHighcharts',
        spicecharts: 'ReporterDetailVisualizationSpiceCharts',
        kpi: 'ReporterDetailVisualizationKPI',
        googlecharts: 'ReporterDetailVisualizationGooglecharts',
        googlemaps: 'ReporterDetailVisualizationGoogleMaps'
    };

    /**
     * holds the subscriptions for thsi component
     */
    public subscriptions = new Subscription();

    constructor(public reporterconfig: reporterconfig,
                public metadata: metadata,
                public model: model,
                public toast: toast,
                public backend: backend,
                public cdRef: ChangeDetectorRef) {
        this.subscriptions.add(
            this.reporterconfig.refresh$.subscribe({
                next: event => {
                    if (event) {
                        this.getVisualization();
                    } else {
                        this.handleCancel();
                    }
                }
            })
        );
    }

    /**
     * load the visualization
     */
    public ngAfterViewInit() {
        this.getVisualization();
    }

    /**
     * unsubscribe from the service and other subscriptions
     */
    public ngOnDestroy(): void {
        this.subscriptions.unsubscribe();
        this.backend.cancelPendingRequests([this.httpRequestsRefID]);
        this.destroyChartComponents();
    }

    /**
     * true while at least one item renders a placeholder or its last data in its loading state, the loading overlay is not needed then
     */
    get hasLoadingPlaceholders(): boolean {
        return this.loadingSpinners.length > 0 || this.chartComponents.some(component => component?.ref.instance.loading);
    }

    /**
     * loads the visualization again, the charts stay in place in their loading state until the data arrived
     */
    public reload() {
        this.getVisualization();
    }

    /**
     * removes the rendered charts and discards the ones still being created
     */
    public destroyChartComponents(): void {
        this.renderCount++;
        this.chartComponents.forEach(component => component?.ref.destroy());
        this.chartComponents = [];
    }

    /**
     * gets the visualization for the report, while it loads the charts show their loading state
     */
    public getVisualization() {

        this.loading = true;
        this.reporterconfig.isLoading.visualization = true;
        this.setChartsLoading(true);
        this.setReloadSpinners();
        this.cdRef.detectChanges();

        let params: any = {};
        if (this.parentModule && this.parentId) {
            params.parentbeanId = this.parentId;
            params.parentbeanModule = this.parentModule;
        }

        // build wherecondition
        let whereConditions: any[] = [];
        for (let userFilter of this.reporterconfig.userFilters) {
            whereConditions.push({
                fieldid: userFilter.fieldid,
                operator: userFilter.operator,
                value: userFilter.value,
                valuekey: userFilter.valuekey,
                valueto: userFilter.valueto,
                valuetokey: userFilter.valuetokey
            });
        }
        params.whereConditions = JSON.stringify(whereConditions);

        this.backend.cancelPendingRequests([this.httpRequestsRefID]);

        // the backend sends a request right when it is asked for, deferred it is only sent once the layout is in
        const data$ = defer(() => this.backend.getRequest('module/KReports/' + this.model.id + '/visualization', params, this.httpRequestsRefID));

        // a first load asks for the quick layout first, so the placeholders show while the report runs
        const request$ = this.chartComponents.length == 0 ? this.loadPlaceholders().pipe(switchMap(() => data$)) : data$;

        request$.subscribe({
            next: vizData => {
                this.vizData = vizData;
                this.loading = false;
                this.reporterconfig.isLoading.visualization = false;
                this.cdRef.detectChanges();
                this.renderVisualization();
            },
            error: () => {
                this.toast.sendToast('ERR_LOADING_RECORD', 'error');
                this.endLoading();
            }
        });
    }

    /**
     * loads the layout of the visualization and renders its items as placeholders until the data arrived, emits once done even when the layout could not be loaded
     */
    private loadPlaceholders(): Observable<ReporterVisualizationLayoutItemI[]> {
        return this.backend.getRequest(`module/KReports/${this.model.id}/visualization/layout`, {}, this.httpRequestsRefID).pipe(
            tap((items: ReporterVisualizationLayoutItemI[]) => {
                if (this.loading && this.chartComponents.length == 0) this.renderPlaceholders(items);
            }),
            catchError(() => of([]))
        );
    }

    /**
     * renders the spice charts and kpi tiles of the layout in their loading state
     * @param items
     */
    private renderPlaceholders(items: ReporterVisualizationLayoutItemI[]): void {
        const renderCount = ++this.renderCount;

        // the items without placeholder spin next to the ones that have one, a visualization without any keeps the loading overlay
        const withoutPlaceholder = items.filter((item, index) => !this.placeholderData(item, index));
        if (withoutPlaceholder.length < items.length) {
            this.loadingSpinners = withoutPlaceholder.map(item => item.layout);
            this.cdRef.detectChanges();
        }

        items.forEach((item, index) => {
            const vizdata = this.placeholderData(item, index);
            if (!vizdata) return;

            this.addItemComponent(this.PLUGIN_COMPONENTS[item.plugin], renderCount, componentRef => {
                // the data arrived meanwhile and is rendered in its place
                if (!this.loading) {
                    componentRef.destroy();
                    return;
                }
                componentRef.instance.loading = true;
                componentRef.instance.vizdata = vizdata;
                this.chartComponents[index] = {plugin: item.plugin, uid: item.uid, ref: componentRef, isPlaceholder: true};
                this.cdRef.detectChanges();
            });
        });
    }

    /**
     * the data a placeholder of the item is rendered with: the chart settings of a spice chart, the kpi params of a kpi tile; nothing for the plugins without placeholder
     * @param item
     * @param index the position of the item in the layout
     */
    private placeholderData(item: ReporterVisualizationLayoutItemI, index: number): {layout: {[style: string]: string}, data?: unknown, params?: unknown} {
        switch (item.plugin) {
            case 'spicecharts':
                return item.data ? {layout: item.layout, data: item.data} : undefined;
            case 'kpi':
                return {layout: item.layout, params: this.model.data.visualization_params?.[index + 1]?.kpi};
        }
    }

    /**
     * spins over the rendered items without loading state while a visualization with spice charts reloads, a visualization without any keeps the loading overlay
     */
    private setReloadSpinners(): void {
        const items: {plugin: string, layout: {[style: string]: string}}[] = this.vizData?.length > 0 && this.chartComponents.length > 0 ? this.vizData : [];
        if (!items.some(item => item.plugin == 'spicecharts')) return;

        this.loadingSpinners = items.filter(item => item.plugin != 'spicecharts').map(item => item.layout);
    }

    /**
     * switches the rendered charts that have a loading state into it, or back out of it showing their last data
     * @param isLoading
     */
    private setChartsLoading(isLoading: boolean): void {
        this.chartComponents.forEach(component => {
            if (component?.plugin != 'spicecharts') return;
            component.ref.instance.loading = isLoading;
            component.ref.changeDetectorRef.detectChanges();
        });
    }

    /**
     * ends loading without new data: placeholders that never showed data are removed, the other charts show their last data again
     */
    private endLoading(): void {
        this.chartComponents.forEach((component, index) => {
            if (!component?.isPlaceholder) return;
            component.ref.destroy();
            this.chartComponents[index] = undefined;
        });
        this.setChartsLoading(false);
        this.loadingSpinners = [];
        this.loading = false;
        this.reporterconfig.isLoading.visualization = false;
        this.cdRef.detectChanges();
    }

    get visualizationStyle(){
        return {
            height: this.displayEmbedded && !this.headerHidden ? "calc(100% - 36px)" : "100%"
        }
    }

    /**
     * renders the visualization, a spice chart already rendered for the same item takes the data in place and grows to it from its loading state
     */
    public renderVisualization() {
        const renderCount = ++this.renderCount;
        this.loadingSpinners = [];

        // items no longer in the layout are removed
        this.chartComponents.slice(this.vizData.length).forEach(component => component?.ref.destroy());
        this.chartComponents.length = Math.min(this.chartComponents.length, this.vizData.length);

        this.vizData.forEach((visualization, index) => {
            const existing = this.chartComponents[index];

            if (existing?.plugin == 'spicecharts' && visualization.plugin == 'spicecharts' && existing.uid == visualization.uid) {
                existing.ref.instance.vizdata = visualization;
                existing.ref.instance.loading = false;
                existing.isPlaceholder = false;
                this.detectItemChanges(existing.ref);
                return;
            }

            existing?.ref.destroy();
            this.chartComponents[index] = undefined;

            const componentName = this.PLUGIN_COMPONENTS[visualization.plugin];
            if (!componentName) return;

            this.addItemComponent(componentName, renderCount, componentRef => {
                componentRef.instance.vizdata = visualization;
                this.chartComponents[index] = {plugin: visualization.plugin, uid: visualization.uid, ref: componentRef, isPlaceholder: false};
                this.detectItemChanges(componentRef);
            });
        });
    }

    /**
     * renders a visualization item with the data handed to it, an item failing to render is logged and does not keep the other items from rendering
     * @param componentRef
     */
    private detectItemChanges(componentRef: ComponentRef<ReporterVisualizationInstanceI>): void {
        try {
            componentRef.changeDetectorRef.detectChanges();
        } catch (error) {
            console.error(error);
        }
    }

    /**
     * creates the component of a visualization item and hands it over once created, unless a later rendering owns the container by then
     * @param componentName
     * @param renderCount the rendering the component is created for
     * @param created
     */
    private addItemComponent(componentName: string, renderCount: number, created: (componentRef: ComponentRef<ReporterVisualizationInstanceI>) => void): void {
        if (!componentName) return;

        this.metadata.addComponent(componentName, this.vizcontainer).subscribe((componentRef: ComponentRef<ReporterVisualizationInstanceI>) => {
            // a rendering started meanwhile owns the container, the chart of this one is outdated
            if (renderCount != this.renderCount) {
                componentRef.destroy();
                return;
            }
            componentRef.instance.displayEmbedded = this.displayEmbedded;
            created(componentRef);
        });
    }

    /**
     * opens the report
     */
    public openReport() {
        this.model.goDetail();
    }

    /**
     * handle cancelling the get request
     */
    public handleCancel() {
        this.backend.cancelPendingRequests([this.httpRequestsRefID]);
        this.endLoading();
    }
}
