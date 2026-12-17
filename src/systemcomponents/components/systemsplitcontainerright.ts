import {Component, Input, ChangeDetectionStrategy} from '@angular/core';

@Component({
    selector: 'system-split-container-right',
    template: '<ng-content></ng-content>',
    host: {
        '[class.slds-hide]': 'hidden',
        '[style]': 'expanded ? "width: 100%" : null'
    },
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class SystemSplitContainerRight {
    public hidden = false;
    public expanded = false;
    @Input() public containerClass: string;
}