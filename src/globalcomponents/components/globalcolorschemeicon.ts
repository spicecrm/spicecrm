/**
 * @module GlobalComponents
 */
import {Component, input} from '@angular/core';
import {SldsColorScheme} from '../../services/slds.service';

/**
 * the icon of a colour scheme: a sun for light, a moon for dark and a desktop with a phone for the system scheme
 */
@Component({
    selector: 'global-color-scheme-icon',
    templateUrl: '../templates/globalcolorschemeicon.html',
    host: {'class': 'slds-grid'},
    standalone: false
})
export class GlobalColorSchemeIcon {
    /**
     * the colour scheme the icon stands for
     */
    public colorScheme = input.required<SldsColorScheme>();

    /**
     * the colour schemes, for the template
     */
    public colorSchemes = SldsColorScheme;
}
