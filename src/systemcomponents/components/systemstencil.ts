/**
 * @module SystemComponents
 */
import {Component} from '@angular/core';

/**
 * a generic stencil component that shodul be rendered for fields while data to be dsplayed is being loaded.
 */
@Component({
    selector: 'system-stencil',
    // the shade of .slds-theme_shade carries both colour schemes, a fixed background would stay light in dark mode
    template: '<div class="slds-theme_shade" style="min-width:100px; border-radius: 3px;">&nbsp;</div>',
    standalone: false
})
export class SystemStencil {
}
