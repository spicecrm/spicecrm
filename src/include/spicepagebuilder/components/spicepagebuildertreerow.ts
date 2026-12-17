/**
 * @module ModuleSpicePageBuilder
 */
import {ChangeDetectionStrategy, Component, computed, inject, input} from '@angular/core';
import {SpicePageBuilderService} from "../services/spicepagebuilder.service";
import {TreeNodeI} from "../interfaces/spicepagebuilder.interfaces";

/**
 * one row of the outline tree, selecting its block and carrying the handle it is dragged by
 */
@Component({
    selector: 'spice-page-builder-tree-row',
    templateUrl: '../templates/spicepagebuildertreerow.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SpicePageBuilderTreeRow {
    /**
     * the outline node this row renders
     */
    public node = input.required<TreeNodeI>();
    /**
     * how deep the node sits in the tree, driving the indent
     */
    public depth = input<number>(0);
    /**
     * renders the drag handle, which the body row has no use for
     */
    public draggable = input<boolean>(true);

    /**
     * reference to the page builder service holding the current selection
     */
    public spicePageBuilderService = inject(SpicePageBuilderService);
    /**
     * true while this row's block is the selected one
     */
    public isSelected = computed(() => this.spicePageBuilderService.selection()?.element === this.node().element);
    /**
     * the indent in rem this row is rendered with
     */
    public indent = computed(() => 0.25 + this.depth() * 0.75);

    /**
     * select this row's block, opening it in the inspector
     */
    public select(): void {
        this.spicePageBuilderService.selectElement(this.node().element, this.node().tagName, this.node().label, this.node().icon);
    }
}
