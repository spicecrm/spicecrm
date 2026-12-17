/**
 * @module ModuleSpicePageBuilder
 */
import {ChangeDetectionStrategy, ChangeDetectorRef, Component, OnDestroy, OnInit} from '@angular/core';
import {Subscription} from "rxjs";
import {SpicePageBuilderService} from "../services/spicepagebuilder.service";
import {BodyI} from "../interfaces/spicepagebuilder.interfaces";

/**
 * Parse and renders the html page design
 */
@Component({
    selector: 'spice-page-builder-renderer',
    templateUrl: '../templates/spicepagebuilderrenderer.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SpicePageBuilderRenderer implements OnInit, OnDestroy {
    /**
     * body element to be rendered in the view
     */
    public body: BodyI;
    /**
     * holds the subscriptions to be unsubscribed on destroy
     */
    private subscriptions = new Subscription();

    constructor(public spicePageBuilderService: SpicePageBuilderService,
                private cdRef: ChangeDetectorRef) {
    }

    /**
     * set the body element and listen to the page being replaced
     */
    public ngOnInit() {
        this.setBodyElement();

        this.subscriptions.add(
            this.spicePageBuilderService.pageReload$.subscribe(() => this.reloadBodyElement())
        );
    }

    public ngOnDestroy() {
        this.subscriptions.unsubscribe();
    }

    /**
     * A function that defines how to track changes for items in the iterable (ngForOf).
     * https://angular.io/api/common/NgForOf#properties
     * @param index
     * @param item
     * @return index
     */
    public trackByFn(index, item) {
        return index;
    }

    /**
     * select the body, so its settings open in the inspector rather than in a modal over the canvas
     * @param event
     */
    public selectBody(event: MouseEvent): void {

        event.stopPropagation();

        const meta = this.spicePageBuilderService.elementMeta[this.body.tagName];

        this.spicePageBuilderService.selectElement(this.body, this.body.tagName, meta.label, meta.icon);
    }

    /**
     * set body element
     */
    public setBodyElement() {
        if (!this.spicePageBuilderService.page || !this.spicePageBuilderService.page.children) return;
        this.body = this.spicePageBuilderService.page.children[0];
    }

    /**
     * drops the rendered body and builds it up again from the current page, so all element
     * components re-initialize with the new structure instead of keeping their previous state
     */
    private reloadBodyElement() {
        this.body = undefined;
        this.cdRef.detectChanges();
        this.setBodyElement();
        this.cdRef.detectChanges();
    }
}
