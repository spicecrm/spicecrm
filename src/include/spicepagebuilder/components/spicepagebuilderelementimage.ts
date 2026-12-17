/**
 * @module ModuleSpicePageBuilder
 */
import {ChangeDetectionStrategy, ChangeDetectorRef, Component, inject, Injector, Input} from '@angular/core';
import {DomSanitizer} from "@angular/platform-browser";
import {SpicePageBuilderService} from "../services/spicepagebuilder.service";
import {modal} from "../../../services/modal.service";
import {AttributeObjectI, ImageI} from "../interfaces/spicepagebuilder.interfaces";
import {SpicePageBuilderElement} from "./spicepagebuilderelement";
import {configurationService} from "../../../services/configuration.service";

/**
 * Parse and renders renderer container
 */
@Component({
    selector: 'spice-page-builder-element-image',
    templateUrl: '../templates/spicepagebuilderelementimage.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SpicePageBuilderElementImage extends SpicePageBuilderElement {
    /**
     * containers to be rendered
     */
    @Input() public declare element: ImageI;
    /**
     * list of the editable attributes
     */
    public readonly attributesList: AttributeObjectI[][] = [ [
            {name: 'title', type: 'text'},
            {name: 'alt', type: 'text'},
        ],
        [
            {name: 'href', type: 'text'},
            {name: 'fluid-on-mobile', type: 'text'},
        ],
        [
            {name: 'srcset', type: 'text'},
            {name: 'target', type: 'text'}
        ], [
            {name: 'border', type: 'borders', class: 'slds-size_1-of-1'}
        ], [
            {name: 'width', type: 'textSuffix'},
            {name: 'height', type: 'textSuffix'},
            {name: 'align', type: 'halign'},
            {name: 'container-background-color', type: 'color'},
        ], [
            {name: 'padding', type: 'padding', class: 'slds-size_1-of-1'}
        ], [
            {name: 'css-class', type: 'text', class: 'slds-size_1-of-1'}
        ]
    ];
    /**
     * the styles of the container around the image, holding its spacing and alignment
     */
    public containerStyle: {[property: string]: string} = {};
    /**
     * reference to the configuration service
     * @private
     */
    private configurationService = inject(configurationService);

    constructor(public domSanitizer: DomSanitizer,
                public modal: modal,
                public injector: Injector,
                public cdRef: ChangeDetectorRef,
                public spicePageBuilderService: SpicePageBuilderService) {
        super(domSanitizer, modal, injector, cdRef, spicePageBuilderService);
    }

    /**
     * open media file picker
     */
    public openMediaFilePicker() {
        this.spicePageBuilderService.openMediaFilePicker().subscribe(src => {
            if (!!src) {
                this.element.attributes.src = src;
            }
        });
    }

    /**
     * generate body style object
     */
    public generateStyle() {
        // the image carries its own size and border, while spacing and alignment belong to the
        // container around it - keeping the width off the container is what leaves room to align in
        super.generateStyle([
            'border', 'inner-border', 'border-radius', 'height', 'width'
        ]);

        this.containerStyle = {
            'padding': this.element.attributes.padding,
            'text-align': this.element.attributes.align
        };
    }

    /**
     * handle media attribute change
     */
    public handleMediaAttributeChange(imageSize: string) {

        if (!imageSize) {
            this.element.attributes.src = null;
            this.cdRef.detectChanges();
            return;
        }

        this.articleService.getElementMediaArticle(this.columnComponent).subscribe(article => {

            if (!article) return;

            const mediaFileConfig: {public_url: string} = this.configurationService.getCapabilityConfig('mediafiles');
            imageSize = imageSize.split('.')[1];
            const mediaFile = article.mediafiles.find(f => f.media_article_image_size == imageSize);

            this.element.attributes.src = !mediaFile ? null : mediaFileConfig.public_url + mediaFile.id;

            this.cdRef.detectChanges();
        });

    }
}
