/**
 * @module ModuleSpicePageBuilder
 */
import {Component, inject, signal, WritableSignal} from '@angular/core';
import {AttributeObjectI, DynamicFormSubmitElementI, DynamicFormSubmitStylesI} from '../interfaces/spicepagebuilder.interfaces';
import {SpicePageBuilderHtmlService} from '../services/spicepagebuilderhtml.service';
import {SpicePageBuilderElement} from './spicepagebuilderelement';

/**
 * landing page dynamic form submit button element - submits the nearest dynamic form above it and is styled like the button element
 */
@Component({
    selector: 'spice-page-builder-element-dynamic-form-submit',
    templateUrl: '../templates/spicepagebuilderelementdynamicformsubmit.html',
    standalone: false
})
export class SpicePageBuilderElementDynamicFormSubmit extends SpicePageBuilderElement {

    /**
     * the submit button element
     */
    public declare element: DynamicFormSubmitElementI;

    /**
     * the button text style attributes, named like the ones of the button element
     */
    public readonly mainAttributesList: AttributeObjectI[][] = [
        [
            {name: 'color', type: 'color'},
            {name: 'background-color', type: 'color'}
        ], [
            {name: 'font-size', type: 'textSuffix', class: 'slds-size_1-of-4'},
            {name: 'line-height', type: 'textSuffix', class: 'slds-size_1-of-4'},
            {name: 'font-style', type: 'fontstyle', class: 'slds-size_1-of-4'},
            {name: 'font-weight', type: 'fontweight', class: 'slds-size_1-of-4'}
        ], [
            {name: 'letter-spacing', type: 'textSuffix'}
        ], [
            {name: 'text-decoration', type: 'textdecoration'},
            {name: 'text-transform', type: 'texttransform'}
        ]
    ];

    /**
     * the button layout attributes, named like the ones of the button element
     */
    public readonly attributesList: AttributeObjectI[][] = [
        [
            {name: 'width', type: 'width', class: 'slds-size_1-of-3'},
            {name: 'align', type: 'halign', class: 'slds-size_1-of-3'},
            {name: 'border-radius', type: 'textSuffix', class: 'slds-size_1-of-3'}
        ], [
            {name: 'padding', type: 'padding', class: 'slds-size_1-of-1'},
            {name: 'inner-padding', type: 'padding', class: 'slds-size_1-of-1'}
        ], [
            {name: 'border', type: 'borders', class: 'slds-size_1-of-1'}
        ]
    ];

    /**
     * the inline styles of the button preview and its container, as the compiled page applies them
     */
    public submitStyles: WritableSignal<DynamicFormSubmitStylesI> = signal<DynamicFormSubmitStylesI>({container: {}, button: {}});

    /**
     * maps the button attributes to the styles of the compiled page
     */
    private htmlService = inject(SpicePageBuilderHtmlService);

    /**
     * generate the element style and the button styles from the attributes
     * @param pickList
     */
    public generateStyle(pickList?: string[]): void {
        super.generateStyle(pickList);
        this.submitStyles.set(this.htmlService.buildSubmitButtonStyles(this.element.attributes ?? {}));
    }

    /**
     * take over the button text from the edit modal
     * @param res
     */
    public handleEditResponse(res: DynamicFormSubmitElementI): void {
        this.element.content = res.content;
        super.handleEditResponse(res);
    }
}
