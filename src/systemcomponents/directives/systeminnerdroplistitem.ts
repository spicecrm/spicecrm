import {DestroyRef, Directive, inject, OnDestroy, OnInit} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {SystemInnerDropListService} from "../services/systeminnerdroplist.service";
import {CdkDrag, CdkDragStart, CdkDropList} from "@angular/cdk/drag-drop";

/**
 * put this on each draggable item inside a system-inner-drop-list to make it part of the crm's own recursive
 * drag-and-drop system - see SystemInnerDropListService's own class doc for the full picture.
 *
 * USAGE: [cdkDragData] / [cdkDragDisabled] / [cdkDragBoundary] / [cdkDragLockAxis] pass straight through to the
 * underlying CdkDrag, same as always; a required ancestor system-inner-drop-list supplies everything else this
 * item needs (dropInDisabled, hasAnchor, grouping - none of that is configured here). Do not bind
 * (cdkDragDropped) on this directive - it exposes no output of its own; listen on the enclosing
 * system-inner-drop-list instead (see its own class doc for why).
 */
@Directive({
    selector: '[system-inner-drop-list-item]',
    standalone: false,
    hostDirectives: [{
        directive: CdkDrag,
        inputs: ['cdkDragData', 'cdkDragDisabled', 'cdkDragBoundary', 'cdkDragLockAxis'],
        outputs: ['cdkDragStarted']
    }],
    host: {
        '(mousedown)': 'captureDragAnchor()',
        '(cdkDragStarted)': 'dragStarted($event)',
    }
})
export class SystemInnerDropListItemDirective implements OnInit, OnDestroy {
    /**
     * cdk drag reference
     * @private
     */
    private cdkDrag = inject(CdkDrag, {host: true});
    /**
     * reference to the drop list
     * @private
     */
    private dropList = inject(CdkDropList);
    /**
     * reference to the inner drop list service
     * @private
     */
    private innerDropListService = inject(SystemInnerDropListService);
    /**
     * @private
     */
    private destroyRef = inject(DestroyRef);
    /**
     * this item's previous sibling by real DOM order, captured on mousedown - see captureDragAnchor()
     * @private
     */
    private previousSibling: CdkDrag | undefined;

    /**
     * register this item
     */
    public ngOnInit(): void {
        this.innerDropListService.registerItem(this.cdkDrag);
    }

    /**
     * unregister this item - cancelling the drag first if this exact item is the one currently being dragged,
     * since its own destruction (e.g. removed from the underlying data mid-drag) means CDK will never fire a
     * real drop for it
     */
    public ngOnDestroy(): void {
        if (this.innerDropListService.dragging() === this.cdkDrag) {
            this.innerDropListService.cancelDrag();
        }

        this.innerDropListService.unregisterItem(this.cdkDrag);
    }

    /**
     * capture this item's current previous sibling before any drag-related DOM mutation begins - once
     * cdkDragStarted fires, CDK has already swapped this item's real element for its own placeholder, so
     * dropList.getSortedItems() can no longer be trusted to reflect the pre-drag layout by then. Captured
     * regardless of whether this list is dropInDisabled - dragStart() always needs it, both to seed the initial
     * anchor and to position showAnchorClone()'s clone at the item's own original spot
     */
    public captureDragAnchor() {

        if (this.innerDropListService.dragging()) return;

        const siblings = this.dropList.getSortedItems();
        const myIndex = siblings.indexOf(this.cdkDrag);
        this.previousSibling = myIndex > 0 ? siblings[myIndex - 1] : undefined;
    }

    /**
     * listen to list item drag started event
     * @param event
     */
    public dragStarted(event: CdkDragStart) {
        if (!this.cdkDrag.dropContainer) {
            throw new Error('SystemInnerDropListItem: Drop list is required to use this directive');
        }

        this.innerDropListService.dragStart(event, this.dropList, this.previousSibling);
    }
}
