/**
 * @module SystemComponents
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';

/**
 * a generic stencil component that shodul be rendered for fields while data to be dsplayed is being loaded.
 */
@Component({
    selector: 'system-searchresult-stencil',
    templateUrl: '../templates/systemsearchresultstencil.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemSearchresultStencil {
}
