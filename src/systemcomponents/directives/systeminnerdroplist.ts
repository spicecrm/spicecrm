import {Directive, inject, input, OnDestroy, OnInit, output} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {CdkDragDrop, CdkDropList} from "@angular/cdk/drag-drop";
import {SystemInnerDropListService} from "../services/systeminnerdroplist.service";
import {SystemInnerDropListGroupDirective} from "./systeminnerdroplistgroup";
import {SystemInnerDropListDropHandler} from "../interfaces/systemcomponents.interfaces";

/**
 * put this on the container element of a list of draggable items (each item itself gets
 * system-inner-drop-list-item) to make it part of the crm's own recursive drag-and-drop system - see
 * SystemInnerDropListService's own class doc for why this exists instead of plain CDK drag-drop and how the
 * whole system fits together.
 *
 * USAGE:
 * - [id] / [cdkDropListData] / [cdkDropListOrientation] / [cdkDropListElementContainer] pass straight through to
 *   the underlying CdkDropList, same as always.
 * - [dropInDisabled] marks a list that only ever gives items out, never receives one - e.g. a source-only picker
 *   panel. Its own items can always come back home to it, but no other list's item may ever land here.
 * - [cdkDropListHasAnchor] leaves a clone of an item behind, at its own original spot, for as long as it's
 *   dragged out into a different, connected list - purely cosmetic, off by default.
 * - wrap a common ancestor in system-inner-drop-list-group if this list needs to exchange items with sibling
 *   lists elsewhere in the tree - without one, this list's own items can only ever reorder within it.
 * - bind (cdkDragDropped) here, not on system-inner-drop-list-item, which exposes no output of its own. This
 *   fires on whichever list an item actually ends up anchored in - possibly a completely different
 *   system-inner-drop-list than the one the drag started from - see
 *   SystemInnerDropListService.handleDropEvent()/notifyDropped().
 */
@Directive({
    selector: '[system-inner-drop-list]',
    standalone: false,
    hostDirectives: [{
        directive: CdkDropList,
        inputs: ['id', 'cdkDropListData', 'cdkDropListOrientation', 'cdkDropListElementContainer'],
    }]
})
export class SystemInnerDropListDirective implements OnInit, OnDestroy, SystemInnerDropListDropHandler {
    /**
     * if true, this list is never a valid drop target (e.g. a source-only picker panel). Checked once, here at
     * registration time rather than reactively, since every current usage sets it as a fixed literal rather than
     * toggling it at runtime
     */
    public dropInDisabled = input<boolean>();
    /**
     * if true, dragging one of this list's own items into a different, connected (see
     * system-inner-drop-list-group) list leaves a clone of it behind here for the rest of the drag - see
     * SystemInnerDropListService.showAnchorClone(). Checked once, here at registration time, same as
     * dropInDisabled
     */
    public cdkDropListHasAnchor = input(false);

    /**
     * fires once an item - dragged from this list or any other connected one - ends up dropped with this list as
     * its final anchor (see SystemInnerDropListService.notifyDropped()), but only if the drag ever found a valid
     * drop target at all (see hasValidTarget()) - an instant click-and-release before any mousemove ran the
     * hit-testing never fires this on any list
     */
    public cdkDragDropped = output<CdkDragDrop<any>>();

    /**
     * reference to the drop list
     * @private
     */
    private dropList = inject(CdkDropList, {host: true});
    /**
     * reference to the inner drop list service
     * @private
     */
    private innerDropListsService = inject(SystemInnerDropListService);
    /**
     * the nearest system-inner-drop-list-group ancestor, if any - see SystemInnerDropListService.isConnected()
     * @private
     */
    private group = inject(SystemInnerDropListGroupDirective, {optional: true});

    constructor() {
        this.dropList.sortingDisabled = true;

        // always delegate to the service, regardless of hasValidTarget() - it's the one that knows which list
        // (if any) should actually be notified, via notifyDropped() below - see handleDropEvent()
        this.dropList.dropped.pipe(takeUntilDestroyed()).subscribe(event => this.innerDropListsService.handleDropEvent(event));
    }

    /**
     * register this list - see SystemInnerDropListService.registerList() for why this happens even when
     * dropInDisabled is set
     */
    public ngOnInit(): void {
        this.innerDropListsService.registerList(this.dropList, this.dropInDisabled(), this.group ?? undefined, this.cdkDropListHasAnchor(), this);
    }

    /**
     * unregister this list
     */
    public ngOnDestroy(): void {
        this.innerDropListsService.unregisterList(this.dropList);
    }

    /**
     * @param event
     */
    public notifyDropped(event: CdkDragDrop<any>): void {
        this.cdkDragDropped.emit(event);
    }
}
