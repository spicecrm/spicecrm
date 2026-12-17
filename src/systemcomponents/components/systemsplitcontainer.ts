import {AfterContentInit, Component, ContentChild, ContentChildren, effect, EventEmitter, input, OnInit, Output, QueryList, ChangeDetectionStrategy} from '@angular/core';
import {SystemSplitContainerLeft} from "./systemsplitcontainerleft";
import {SystemSplitContainerRight} from "./systemsplitcontainerright";

@Component({
    selector: 'system-split-container',
    templateUrl: '../templates/systemsplitcontainer.html',
    host: {
        'class': 'slds-size_1-of-1 slds-height_full slds-grid',
        '[style.padding-right.px]': 'childLeft?.expanded ? 13 : 0'
    },
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class SystemSplitContainer implements AfterContentInit {
    /**
     * the side that takes the full width with the other one collapsed, both sides share the width when undefined; set again whenever it changes, the user can still expand either side
     */
    public expandedSide = input<'left' | 'right' | undefined>(undefined);

    @Output() private onExpand: EventEmitter<'left' | 'right'> = new EventEmitter<'left' | 'right'>();
    @ContentChild(SystemSplitContainerLeft) public childLeft: SystemSplitContainerLeft;
    @ContentChild(SystemSplitContainerRight) public childRight: SystemSplitContainerRight;

    constructor() {
        effect(() => this.showSide(this.expandedSide()));
    }

    /**
     * shows the initial side once the sides are projected
     */
    public ngAfterContentInit(): void {
        this.showSide(this.expandedSide());
    }

    /**
     * set expanded side
     * @param side
     */
    public expand(side: 'left' | 'right') {

        const isOtherSideExpanded = side == 'left' ? this.childRight.expanded : this.childLeft.expanded;
        this.showSide(isOtherSideExpanded ? undefined : side);

        this.onExpand.emit(side);
    }

    /**
     * expands a side to the full width and collapses the other one, undefined shows both sides
     * @param side
     */
    private showSide(side: 'left' | 'right' | undefined): void {
        if (!this.childLeft || !this.childRight) return;

        this.childLeft.hidden = side == 'right';
        this.childLeft.expanded = side == 'left';
        this.childRight.hidden = side == 'left';
        this.childRight.expanded = side == 'right';
    }
}