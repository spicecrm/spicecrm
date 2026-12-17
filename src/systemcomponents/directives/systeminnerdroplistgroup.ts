import {Directive} from '@angular/core';

/**
 * put this on the nearest common ancestor of every system-inner-drop-list that should be able to exchange items
 * with each other - e.g. wrapping a whole tree of nested fieldsets together with a source-only picker panel next
 * to it. See SystemInnerDropListService's own class doc for the full picture.
 *
 * USAGE: purely a marker - no inputs, nothing to configure. A list only becomes a valid cross-list drop target
 * for an item dragged from a different list when both share the same system-inner-drop-list-group ancestor (see
 * SystemInnerDropListService.isConnected()); a list with no ancestor group at all can only ever reorder within
 * itself. Same-list reordering never needs one either way. Mirrors cdkDropListGroup, but scopes our own service's
 * hit-testing instead of CDK's native connectedTo mechanism, which manipulates the placeholder directly on every
 * cross-container transfer.
 */
@Directive({
    selector: '[system-inner-drop-list-group]',
    standalone: false,
})
export class SystemInnerDropListGroupDirective {
}
