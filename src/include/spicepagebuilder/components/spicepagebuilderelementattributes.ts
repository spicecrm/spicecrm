/**
 * @module ModuleSpicePageBuilder
 */
import {ChangeDetectorRef, Component, inject, Injector, Input, ChangeDetectionStrategy} from '@angular/core';
import {DomSanitizer} from "@angular/platform-browser";
import {SpicePageBuilderService} from "../services/spicepagebuilder.service";
import {modal} from "../../../services/modal.service";
import {AttributeObjectI, PAGE_BUILDER_EDITING_COPY} from "../interfaces/spicepagebuilder.interfaces";

/**
 * Parse and renders renderer container
 */
@Component({
    selector: 'spice-page-builder-element-attributes',
    templateUrl: '../templates/spicepagebuilderelementattributes.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SpicePageBuilderElementAttributes  {
    /**
     * containers to be rendered
     */
    @Input() public declare element: any;
    /**
     * list of the editable attributes
     */
    @Input()public attributesList: Array<Array<AttributeObjectI>> = [];
    /**
     * set while this editor works on a copy, as the edit modal does
     */
    private editingCopy = inject(PAGE_BUILDER_EDITING_COPY, {optional: true});

    constructor(public domSanitizer: DomSanitizer,
                public modal: modal,
                public injector: Injector,
                public cdRef: ChangeDetectorRef,
                public spicePageBuilderService: SpicePageBuilderService) {

    }

    /**
     * apply an attribute change to the canvas, unless this editor works on a copy
     */
    public onChange(): void {

        if (this.editingCopy) return;

        this.spicePageBuilderService.notifyElementChange(this.element);
    }

}
