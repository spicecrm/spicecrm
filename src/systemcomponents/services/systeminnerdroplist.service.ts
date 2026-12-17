import {inject, Injectable, Renderer2, signal, WritableSignal} from '@angular/core';
import {DOCUMENT} from '@angular/common';
import {CdkDrag, CdkDragDrop, CdkDragStart, CdkDropList} from "@angular/cdk/drag-drop";
import {SystemInnerDropListAnchor, SystemInnerDropListDropHandler} from "../interfaces/systemcomponents.interfaces";
import {SystemInnerDropListGroupDirective} from "../directives/systeminnerdroplistgroup";

/**
 * powers the crm's own recursive drag-and-drop system for arbitrarily nested lists - system-inner-drop-list +
 * system-inner-drop-list-item, optionally connected via system-inner-drop-list-group. See those three directives'
 * own class docs for how to actually wire up a new list; this doc covers why the system exists and how it works
 * internally.
 *
 * WHY NOT PLAIN CDK DRAG-DROP: CDK's own native cross-container support (cdkDropListConnectedTo /
 * cdkDropListGroup) reassigns a drag's active container the instant the cursor crosses into a connected sibling
 * (DragRef._updateActiveDropContainer()), and that reassignment directly repositions the placeholder itself
 * (DropListRef.enter()/exit()). That's fine for a flat row of sibling lists, but this app's lists nest arbitrarily
 * deep (a fieldset containing fields and other fieldsets, each its own drop list) and CDK's own placement logic
 * has no notion of "which of N possibly-nested lists is actually under the cursor right now". Layering custom
 * positioning on top of CDK's own repositioning meant two independent systems fighting over the same DOM node.
 * This service replaces CDK's cross-container mechanism entirely - cdkDropListConnectedTo is never used, so
 * DragRef's own enter()/exit() never run - while every list stays an otherwise completely ordinary, standalone
 * CdkDropList: its own preview, placeholder, boundary, handles, and touch support are all still 100% native CDK.
 *
 * HOW IT WORKS: while a drag is active, a single document-level mousemove listener (throttled to one hit-test per
 * animation frame - see onMouseMove()/processPendingMove()) resolves whatever's under the cursor via
 * document.elementFromPoint(), walking up the DOM against two registries - every registered item, every
 * registered list's own content container (see registerItem()/registerList()) - until one matches
 * (findRegisteredAncestor()); an item always wins over its own enclosing list, since it's the more specific match.
 * Whichever item or list matches becomes the current anchor (anchorToItem()/anchorToList()/setDropAnchor()), and
 * the placeholder - the exact DOM node CDK itself created for this drag, not a clone (see setPlaceholder()) - is
 * moved there for real, in the flex flow (appendPlaceholder()). This service never mutates any data array itself
 * - it only ever exposes *where* a drop should land, via activeDropList()/dropAnchor(); the consumer's own
 * (cdkDragDropped) handler, bound on system-inner-drop-list, is the only place that actually moves anything.
 *
 * PROVIDE THIS ONCE per independent drag-and-drop "world" - e.g. in the top-level component whose template
 * contains every list that should ever be able to exchange items (see FieldsetManagerComponent) - and never
 * re-provide it in a descendant. Every system-inner-drop-list/-item in that subtree must inject this exact same
 * instance; that shared registry is what lets an item dragged out of one deeply nested list be recognized by a
 * completely different list elsewhere in the same tree.
 */
@Injectable()
export class SystemInnerDropListService {
    /**
     * the item currently being dragged
     */
    public dragging = signal<CdkDrag>(undefined);
    /**
     * the drop list the dragged item would currently land in
     */
    public activeDropList: WritableSignal<CdkDropList> = signal(undefined);
    /**
     * the current placeholder element
     */
    public placeholder: WritableSignal<HTMLElement> = signal(undefined);
    /**
     * where, within activeDropList(), the dragged item should currently be inserted - undefined means the list is
     * empty, or that the item belongs at its very start
     */
    public dropAnchor: WritableSignal<SystemInnerDropListAnchor> = signal(undefined);

    private renderer = inject(Renderer2);
    private document = inject(DOCUMENT);
    /**
     * every registered item, keyed by its own host element
     * @private
     */
    private itemRegistry = new Map<HTMLElement, CdkDrag>();
    /**
     * every registered list, keyed by its own content container - see getListElement()
     * @private
     */
    private listRegistry = new Map<HTMLElement, CdkDropList>();
    /**
     * every list registered with dropInDisabled set - never anchored to
     * @private
     */
    private disabledLists = new Set<CdkDropList>();
    /**
     * every list registered with hasAnchor set - see showAnchorClone()
     * @private
     */
    private anchorLists = new Set<CdkDropList>();
    /**
     * the system-inner-drop-list-group each registered list belongs to, if any - see isConnected()
     * @private
     */
    private listGroups = new Map<CdkDropList, SystemInnerDropListGroupDirective>();
    /**
     * each registered list's own directive instance, so handleDropEvent() can notify whichever list an item
     * actually ended up anchored in - not necessarily the one CDK's dropped event fired on - see
     * SystemInnerDropListDropHandler
     * @private
     */
    private listHandlers = new Map<CdkDropList, SystemInnerDropListDropHandler>();
    /**
     * the clone left behind in the started list for the duration of a drag - see showAnchorClone()
     * @private
     */
    private anchorClone: HTMLElement | undefined;
    /**
     * the started list's own previous sibling, captured at drag start - see dragStart() - used to position
     * showAnchorClone()'s clone at the same spot the dragged item itself started at
     * @private
     */
    private dragStartPreviousSibling: CdkDrag | undefined;
    /**
     * unlisten function for the drag-duration mousemove listener - see startTracking()/stopTracking()
     * @private
     */
    private unlistenMouseMove: (() => void) | undefined;
    /**
     * unlisten function for the drag-duration keydown listener (Escape cancels the drag) - see
     * startTracking()/stopTracking()
     * @private
     */
    private unlistenKeydown: (() => void) | undefined;
    /**
     * the latest pointer position not yet processed, throttled to once per animation frame - see processPendingMove()
     * @private
     */
    private pendingMove: {x: number, y: number} | undefined;
    /**
     * @private
     */
    private rafHandle: number | undefined;
    /**
     * the anchor most recently applied, so the cursor moving within the same anchor's bounds doesn't repeatedly
     * churn the placeholder's DOM position
     * @private
     */
    private lastAnchorDrag: CdkDrag | undefined;
    /**
     * @private
     */
    private lastAnchorPosition: 'start' | 'end' | undefined;
    /**
     * @private
     */
    private lastAnchorList: CdkDropList | undefined;

    /**
     * @param id
     * @returns true if given id is for the entered list
     */
    public isListEntered(id: string): boolean {
        return this.activeDropList()?.id == id;
    }

    /**
     * @returns true once the current (or most recently ended) drag has found a valid drop target - see
     * SystemInnerDropListDirective.cdkDragDropped, which only forwards a drop while this is true
     */
    public hasValidTarget(): boolean {
        return !!this.activeDropList();
    }

    /**
     * register an item as a valid drop anchor - see SystemInnerDropListItemDirective
     * @param drag
     */
    public registerItem(drag: CdkDrag): void {
        this.itemRegistry.set(drag.element.nativeElement, drag);
    }

    /**
     * @param drag
     */
    public unregisterItem(drag: CdkDrag): void {
        this.itemRegistry.delete(drag.element.nativeElement);
    }

    /**
     * register a list, keyed by its own content container - still registered when dropInDisabled, so hovering it
     * resolves to something known rather than falling through to an ancestor list, but tracked separately so it's
     * never actually anchored to
     * @param list
     * @param dropInDisabled
     * @param group the nearest system-inner-drop-list-group ancestor, if any - see isConnected()
     * @param hasAnchor
     * @param dropHandler this list's own directive instance - see listHandlers
     */
    public registerList(list: CdkDropList, dropInDisabled: boolean, group: SystemInnerDropListGroupDirective | undefined, hasAnchor: boolean, dropHandler: SystemInnerDropListDropHandler): void {
        this.listRegistry.set(this.getListElement(list), list);

        if (dropInDisabled) this.disabledLists.add(list);
        if (group) this.listGroups.set(list, group);
        if (hasAnchor) this.anchorLists.add(list);
        this.listHandlers.set(list, dropHandler);
    }

    /**
     * @param list
     */
    public unregisterList(list: CdkDropList): void {
        this.listRegistry.delete(this.getListElement(list));
        this.disabledLists.delete(list);
        this.anchorLists.delete(list);
        this.listGroups.delete(list);
        this.listHandlers.delete(list);
    }

    /**
     * @param list
     * @returns true if the given list was registered with dropInDisabled set
     */
    public isListDisabled(list: CdkDropList): boolean {
        return this.disabledLists.has(list);
    }

    /**
     * @param listA
     * @param listB
     * @returns true if an item may move between the two given lists - always true for a list and itself (same-list
     * reordering never needs a group), otherwise only if both share the same system-inner-drop-list-group ancestor
     * @private
     */
    private isConnected(listA: CdkDropList, listB: CdkDropList): boolean {

        if (listA === listB) return true;

        const group = this.listGroups.get(listA);
        return !!group && group === this.listGroups.get(listB);
    }

    /**
     * @param list
     * @returns true if the given list shares a system-inner-drop-list-group with at least one *other* registered
     * list - used by updateDropTarget() to tell whether leaving list's own bounds could plausibly mean heading
     * towards a different valid target, as opposed to a list with nowhere else to go
     * @private
     */
    private hasConnectedSiblings(list: CdkDropList): boolean {

        const group = this.listGroups.get(list);
        if (!group) return false;

        for (const otherList of this.listRegistry.values()) {
            if (otherList !== list && this.listGroups.get(otherList) === group) return true;
        }

        return false;
    }

    /**
     * @param list
     * @return HTMLElement the container element of the given list
     * @private
     */
    private getListElement(list: CdkDropList): HTMLElement {

        if (!!list.elementContainerSelector) {
            return list.element.nativeElement.querySelector(list.elementContainerSelector);
        } else {
            return list.element.nativeElement;
        }
    }

    /**
     * set active droplist
     * @param list
     * @private
     */
    private setActiveDropList(list: CdkDropList) {
        this.activeDropList.set(list);
    }

    /**
     * seed the initial anchor right where the item already was, show this list's own anchor clone if it has one,
     * then start mousemove tracking - the first real mousemove takes over from there
     * @param e
     * @param dropList
     * @param previousSibling the item's previous sibling by real DOM order, captured before the drag started (see
     * SystemInnerDropListItemDirective.captureDragAnchor()); undefined if it was already first
     */
    public dragStart(e: CdkDragStart, dropList: CdkDropList, previousSibling: CdkDrag | undefined) {

        // set synchronously, and before anything below, since all of it - including showAnchorClone() and
        // appendPlaceholder()'s own visibility decision - needs dragging() to already reflect this drag
        this.dragging.set(e.source);
        this.dragStartPreviousSibling = previousSibling;

        // the drag itself is driven by mousemove, not native HTML5 drag-and-drop, so nothing stops the browser
        // from also starting a text selection under the cursor as it moves over other elements during the drag -
        // suppressed document-wide (not just on the dragged element) for exactly that reason, and removed again
        // in reset()
        this.renderer.setStyle(this.document.body, 'user-select', 'none');

        this.setPlaceholder(e.source.getPlaceholderElement());

        if (this.anchorLists.has(dropList)) this.showAnchorClone(e.source, dropList);

        this.setDropAnchor(previousSibling, previousSibling ? 'end' : 'start', dropList);
        this.updatePlaceholderVisibility();

        this.startTracking();
    }

    /**
     * begin tracking the cursor - and the Escape key - for the duration of a drag - see
     * onMouseMove()/processPendingMove()/onKeyDown()
     * @private
     */
    private startTracking(): void {
        this.unlistenMouseMove = this.renderer.listen('document', 'mousemove', this.onMouseMove);
        this.unlistenKeydown = this.renderer.listen('document', 'keydown', this.onKeyDown);
    }

    /**
     * stop tracking the cursor and the Escape key, and cancel any pending, not-yet-processed animation frame
     * @private
     */
    private stopTracking(): void {
        this.unlistenMouseMove?.();
        this.unlistenMouseMove = undefined;

        this.unlistenKeydown?.();
        this.unlistenKeydown = undefined;

        if (this.rafHandle !== undefined) {
            cancelAnimationFrame(this.rafHandle);
            this.rafHandle = undefined;
        }

        this.pendingMove = undefined;
    }

    /**
     * Escape cancels the current drag - our own state is cleared immediately by cancelDrag(), then a synthetic
     * mouseup makes CDK end its own native drag operation (the same document-level listener it uses for a real
     * mouseup - see DragDropRegistry.startDragging() in @angular/cdk/drag-drop), restoring the dragged element and
     * its preview exactly as if the user had released the mouse right there. By the time that synthetic mouseup
     * reaches SystemInnerDropListDirective's own (cdkDragDropped), hasValidTarget() is already false, so nothing
     * gets moved
     * @param event
     * @private
     */
    private onKeyDown = (event: KeyboardEvent): void => {
        if (event.key !== 'Escape') return;

        this.cancelDrag();
        this.document.dispatchEvent(new MouseEvent('mouseup', {bubbles: true, cancelable: true}));
    };

    /**
     * records the latest pointer position and schedules processPendingMove(), coalesced to once per frame
     * @param event
     * @private
     */
    private onMouseMove = (event: MouseEvent): void => {
        this.pendingMove = {x: event.clientX, y: event.clientY};

        if (this.rafHandle === undefined) {
            this.rafHandle = requestAnimationFrame(this.processPendingMove);
        }
    };

    /**
     * @private
     */
    private processPendingMove = (): void => {
        this.rafHandle = undefined;

        if (this.pendingMove) this.updateDropTarget(this.pendingMove.x, this.pendingMove.y);
    };

    /**
     * resolve whatever's under the given point and anchor the drop there - or, once the cursor leaves every
     * registered item/list, clear the anchor entirely (see clearDropAnchor()) rather than leaving it at wherever
     * it last was, so a drop landing outside all of them doesn't fall back to that stale target. Only actually
     * clears though if the drag's own started list has some other connected list it could plausibly be heading
     * towards instead (see hasConnectedSiblings()) - a list with no siblings has nowhere else the drop could go
     * anyway, so overshooting its own bounds keeps the last valid anchor rather than reading as "lost". The
     * placeholder is hidden for the duration of the hit-test itself - it's a real flex-flow element, so leaving it
     * visible while re-measuring geometry would feed its own last move back into this frame's hit-test - then
     * updatePlaceholderVisibility() decides afterwards whether it should actually be shown again
     * @param x
     * @param y
     * @private
     */
    private updateDropTarget(x: number, y: number): void {

        const placeholder = this.placeholder();
        if (placeholder) this.renderer.setStyle(placeholder, 'display', 'none');

        const hitElement = this.document.elementFromPoint(x, y) as HTMLElement;
        const match = hitElement ? this.findRegisteredAncestor(hitElement) : undefined;

        if (!match) {
            if (this.hasConnectedSiblings(this.dragging().dropContainer)) this.clearDropAnchor();
        } else if (match.drag) {
            this.anchorToItem(match.drag, x, y);
        } else {
            this.anchorToList(match.list, x, y);
        }

        this.updatePlaceholderVisibility();
    }

    /**
     * clear the current drop anchor - reached once the cursor leaves every registered item/list
     * @private
     */
    private clearDropAnchor(): void {

        if (!this.lastAnchorList && this.lastAnchorDrag === undefined && this.lastAnchorPosition === undefined) return;

        this.lastAnchorDrag = undefined;
        this.lastAnchorPosition = undefined;
        this.lastAnchorList = undefined;

        this.setActiveDropList(undefined);
        this.dropAnchor.set(undefined);
    }

    /**
     * the placeholder stays hidden - rather than shown back at its last position - whenever there's no valid
     * anchor at all (the cursor is outside every registered item/list), or the current anchor is this drag's own
     * started list and that list has its own anchor clone showing instead (see showAnchorClone()) - it never
     * belongs there since the clone already represents the item's own original spot. Hidden via visibility, not
     * display: CDK's own _animatePreviewToPlaceholder() reads the placeholder's getBoundingClientRect() to
     * animate the drop there, and a display:none element always reports an all-zero rect - it would fly to the
     * viewport's top-left corner instead of the correct (still real, still laid out, just invisible) position.
     * updateDropTarget() still uses display:none of its own, but only transiently, during its own hit-test
     * @private
     */
    private updatePlaceholderVisibility(): void {

        const placeholder = this.placeholder();
        if (!placeholder) return;

        const startedList = this.dragging()?.dropContainer;
        const activeList = this.activeDropList();
        const shouldShow = !!activeList && !(activeList === startedList && this.anchorLists.has(startedList));

        this.renderer.removeStyle(placeholder, 'display');
        this.renderer.setStyle(placeholder, 'visibility', shouldShow ? 'visible' : 'hidden');
        if (shouldShow) {
            this.renderer.removeStyle(placeholder, 'max-width');
            this.renderer.removeStyle(placeholder, 'max-height');
        } else {
            this.renderer.setStyle(placeholder, 'max-width', '0');
            this.renderer.setStyle(placeholder, 'max-height', '0');
        }
    }

    /**
     * walk up from the given element to find the nearest registered item or list - an item always wins over its
     * own enclosing list, since it's registered by a more specific (deeper) element
     * @param element
     * @private
     */
    private findRegisteredAncestor(element: HTMLElement): {drag: CdkDrag, list?: undefined} | {drag?: undefined, list: CdkDropList} | undefined {

        let current: HTMLElement | null = element;

        while (current) {

            const drag = this.itemRegistry.get(current);
            if (drag) return {drag};

            const list = this.listRegistry.get(current);
            if (list) return {list};

            current = current.parentElement;
        }

        return undefined;
    }

    /**
     * anchor the drop against a specific item, before or after it depending on which half of its own bounding
     * box - along its own parent list's orientation - the given point falls in
     * @param drag
     * @param x
     * @param y
     * @private
     */
    private anchorToItem(drag: CdkDrag, x: number, y: number): void {

        if (drag === this.dragging()) return;

        const parentList = drag.dropContainer;
        if (!parentList) return;

        const startedList = this.dragging().dropContainer;

        // dropInDisabled only means "no other item may land here" - the dragged item can always come back to its
        // own started list, disabled or not
        if (this.disabledLists.has(parentList) && parentList !== startedList) return;
        if (!this.isConnected(startedList, parentList)) return;

        const rect = drag.element.nativeElement.getBoundingClientRect();
        const position: 'start' | 'end' = parentList.orientation == 'horizontal'
            ? (x - rect.left < rect.width / 2 ? 'start' : 'end')
            : (y - rect.top < rect.height / 2 ? 'start' : 'end');

        this.setDropAnchor(drag, position, parentList);
    }

    /**
     * anchor against whichever of the list's own items the point is closest to - reached when the cursor is over
     * a list's content area but not any specific item (an empty list, or a gap between two items). Anchoring
     * unconditionally at the end here would be wrong for the gap case - a point between item 1 and item 2 isn't
     * past the list's last item
     * @param list
     * @param x
     * @param y
     * @private
     */
    private anchorToList(list: CdkDropList, x: number, y: number): void {

        const startedList = this.dragging().dropContainer;

        // same exemption as anchorToItem() - a disabled list can still receive its own item back
        if (this.disabledLists.has(list) && list !== startedList) return;
        if (!this.isConnected(startedList, list)) return;

        const items = list.getSortedItems().filter(drag => drag !== this.dragging());

        if (items.length == 0) {
            this.setDropAnchor(undefined, 'start', list);
            return;
        }

        const coordinate = list.orientation == 'horizontal' ? x : y;

        for (const item of items) {
            const rect = item.element.nativeElement.getBoundingClientRect();
            const midpoint = list.orientation == 'horizontal' ? (rect.left + rect.right) / 2 : (rect.top + rect.bottom) / 2;

            if (coordinate < midpoint) {
                this.setDropAnchor(item, 'start', list);
                return;
            }
        }

        this.setDropAnchor(items[items.length - 1], 'end', list);
    }

    /**
     * set the current drop anchor and reposition the placeholder to match - skips reapplying an anchor that
     * hasn't actually changed
     * @param anchorDrag the item to anchor against; undefined means the target list is empty, or that the dropped
     * item belongs at its very start
     * @param anchorPosition insert before ('start') or after ('end') anchorDrag
     * @param dropList the list anchorDrag belongs to (or, when anchorDrag is undefined, the list being anchored
     * into directly)
     * @private
     */
    private setDropAnchor(anchorDrag: CdkDrag | undefined, anchorPosition: 'start' | 'end', dropList: CdkDropList) {

        if (anchorDrag === this.lastAnchorDrag && anchorPosition === this.lastAnchorPosition && dropList === this.lastAnchorList) return;

        this.lastAnchorDrag = anchorDrag;
        this.lastAnchorPosition = anchorPosition;
        this.lastAnchorList = dropList;

        this.setActiveDropList(dropList);
        this.dropAnchor.set(anchorDrag ? {item: anchorDrag.data, position: anchorPosition} : undefined);
        this.appendPlaceholder(anchorDrag?.element.nativeElement, anchorPosition, dropList);
    }

    /**
     * leave a clone of the dragged item behind, at its own original position in the started list, for the entire
     * rest of the drag - unlike cdkDropListHasAnchor's own native behavior, this shows unconditionally from
     * dragStart() onward rather than only once the item leaves for another connected list, since the started
     * list never shows the live placeholder either way (see updatePlaceholderVisibility()) - built on the dragged
     * item's own (still very much alive, just hidden by CDK for the duration of the drag) real element rather
     * than the placeholder, since here nothing else ever touches the started list's own DOM
     * @param dragging
     * @param startedList
     * @private
     */
    private showAnchorClone(dragging: CdkDrag, startedList: CdkDropList): void {

        if (this.anchorClone) return;

        this.anchorClone = dragging.element.nativeElement.cloneNode(true) as HTMLElement;
        this.renderer.addClass(this.anchorClone, 'cdk-drag-anchor');

        // undo CDK's own toggleVisibility(element, false, ...) - it hides the real dragged element via these
        // exact inline styles (see @angular/cdk/drag-drop's dragImportantProperties/toggleVisibility), which
        // cloneNode(true) copies onto the clone verbatim
        this.renderer.removeStyle(this.anchorClone, 'position');
        this.renderer.removeStyle(this.anchorClone, 'top');
        this.renderer.removeStyle(this.anchorClone, 'left');
        this.renderer.removeStyle(this.anchorClone, 'opacity');
        this.renderer.removeStyle(this.anchorClone, 'transform');

        const container = this.getListElement(startedList);

        // no previousSibling means the dragged item was first among its own list's registered items - falling
        // back to container.firstChild here would be wrong wherever the list's first real DOM child isn't a
        // drag item at all (e.g. a search input row - see fieldset-manager-add-field), so this falls back to
        // whatever the started list's own next registered item is instead
        const referenceElement = this.dragStartPreviousSibling
            ? this.dragStartPreviousSibling.element.nativeElement.nextSibling
            : startedList.getSortedItems().find(item => item !== dragging)?.element.nativeElement ?? null;

        this.renderer.insertBefore(container, this.anchorClone, referenceElement);
    }

    /**
     * @private
     */
    private removeAnchorClone(): void {
        this.anchorClone?.remove();
        this.anchorClone = undefined;
    }

    /**
     * move the placeholder to sit for real, in the flex flow, right at the given anchor
     * @param dragTargetElement
     * @param anchorPosition
     * @param dropList
     * @private
     */
    private appendPlaceholder(dragTargetElement: HTMLElement | undefined, anchorPosition: 'start' | 'end', dropList: CdkDropList) {
        const placeholder = this.placeholder();
        if (!placeholder) return;

        const container = this.getListElement(dropList);

        if (dragTargetElement) {
            this.renderer.insertBefore(container, placeholder, anchorPosition == 'start' ? dragTargetElement : dragTargetElement.nextSibling);
        } else {
            this.renderer.appendChild(container, placeholder);
        }
    }

    /**
     * adopt the cdk library's own placeholder element as our custom placeholder - the same element, not a clone,
     * since CDK reads its position via getBoundingClientRect() to animate the drop back into place, and a
     * detached clone would read as an all-zero rect there
     * @private
     */
    private setPlaceholder(placeholder: HTMLElement) {

        if (!placeholder) return;

        this.renderer.removeClass(placeholder, 'cdk-drag-placeholder');

        this.placeholder.set(placeholder);
    }

    /**
     * called from whichever list's own CdkDropList.dropped actually fired - always the drag's own started list,
     * since these lists are never natively connected (see the class doc) and CDK itself only ever reassigns that
     * on connected lists. Notifies the list the item actually ended up anchored in instead - via its own
     * registered SystemInnerDropListDropHandler, so its own (cdkDragDropped) is what fires, not the started
     * list's - before resetting our own state
     * @param event
     */
    public handleDropEvent(event: CdkDragDrop<any>): void {

        const targetList = this.activeDropList();
        if (targetList) this.listHandlers.get(targetList)?.notifyDropped(event);

        this.reset();
    }

    /**
     * cancel the current drag - reached when the dragged item's own component is destroyed mid-drag (see
     * SystemInnerDropListItemDirective.ngOnDestroy()) or the user presses Escape (see onKeyDown()). Resets our
     * own state exactly like a real drop does, so nothing gets moved once CDK itself finishes ending the drag -
     * whether that's its own dispose() teardown (component destroyed) or a natural drop (Escape)
     */
    public cancelDrag(): void {
        this.reset();
    }

    /**
     * @private
     */
    private reset(): void {

        this.renderer.removeStyle(this.document.body, 'user-select');

        this.stopTracking();
        this.removeAnchorClone();
        this.dragStartPreviousSibling = undefined;

        // CDK's own _destroyPlaceholder()/dispose() already removes the placeholder, wherever it currently is
        this.placeholder.set(undefined);
        this.dragging.set(undefined);
        this.lastAnchorDrag = undefined;
        this.lastAnchorPosition = undefined;
        this.lastAnchorList = undefined;

        this.setActiveDropList(undefined);
        this.dropAnchor.set(undefined);
    }
}
