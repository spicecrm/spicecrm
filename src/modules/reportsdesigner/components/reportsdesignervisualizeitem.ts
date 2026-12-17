/**
 * @module ModuleReportsDesigner
 */
import {AfterViewInit, Component, Input, ViewChild, ViewContainerRef, ChangeDetectionStrategy, OnChanges, SimpleChanges, input} from '@angular/core';
import {language} from "../../../services/language.service";
import {metadata} from "../../../services/metadata.service";

@Component({
    selector: 'reports-designer-visualize-item',
    templateUrl: '../templates/reportsdesignervisualizeitem.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ReportsDesignerVisualizeItem implements AfterViewInit, OnChanges {

    /**
     * the layout item the plugin is configured for, the plugin is rendered anew when another one becomes active
     */
    public layoutItem = input<string>();

    /**
     * @input component: string
     */
    @Input() public component: string = '';
    @ViewChild('itemContainer', {static: true, read: ViewContainerRef}) public itemContainer: ViewContainerRef;
    public componentRef: any;

    constructor(public language: language, public metadata: metadata) {
    }

    /**
     * call render view
     */
    public ngAfterViewInit() {
        this.render();
    }

    /**
     * renders the plugin anew for another layout item, so it shows that item's settings
     * @param changes
     */
    public ngOnChanges(changes: SimpleChanges): void {
        if (!changes.layoutItem || changes.layoutItem.firstChange) return;

        this.componentRef?.destroy();
        this.render();
    }

    /**
     * destroy component reference
     */
    public ngOnDestroy() {
        if (this.componentRef) this.componentRef.destroy();
    }

    /**
     * render the component in the container
     */
    public render() {
        this.metadata.addComponent(this.component, this.itemContainer)
            .subscribe(componentRef => this.componentRef = componentRef);
    }
}
