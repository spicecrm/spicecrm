/**
 * @module ModuleSpicePageBuilder
 */
import {Component} from '@angular/core';
import {AttributeObjectI} from '../interfaces/spicepagebuilder.interfaces';
import {SpicePageBuilderElement} from './spicepagebuilderelement';

/**
 * landing page mobile upload element - the landing page renders the buttons to take a photo or select a file there and uploads it for the attachment dialog waiting on the desktop
 */
@Component({
    selector: 'spice-page-builder-element-mobile-upload',
    templateUrl: '../templates/spicepagebuilderelementmobileupload.html',
    standalone: false
})
export class SpicePageBuilderElementMobileUpload extends SpicePageBuilderElement {

    /**
     * the layout attributes of the element
     */
    public readonly attributesList: AttributeObjectI[][] = [
        [
            {name: 'padding', type: 'padding', class: 'slds-size_1-of-1'}
        ]
    ];
}
