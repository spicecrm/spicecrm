/**
 * @module ModuleGroupware
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';

/**
 * renders a component if no beans are found allowing the user to create beans
 */
@Component({
    selector: 'groupware-pane-no-beans-found',
    templateUrl: '../templates/groupwarepanenobeansfound.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class GroupwarePaneNoBeansFound  {


}
