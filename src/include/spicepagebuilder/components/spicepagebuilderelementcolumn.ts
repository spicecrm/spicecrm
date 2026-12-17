/**
 * @module ModuleSpicePageBuilder
 */
import {AfterViewInit, ChangeDetectorRef, Component, DestroyRef, Injector, Input, InputSignal, OnInit, ViewChild, inject, input, ChangeDetectionStrategy} from '@angular/core';
import {SpicePageBuilderService} from "../services/spicepagebuilder.service";
import {CdkDrag, CdkDragDrop, CdkDragEnter, CdkDragExit, CdkDropList, moveItemInArray} from "@angular/cdk/drag-drop";
import {modal} from "../../../services/modal.service";
import {AttributeObjectI, ColumnI, ContentElementI, PanelElementI} from "../interfaces/spicepagebuilder.interfaces";
import {SpicePageBuilderMediaArticleService} from "../services/spicepagebuildermediaarticle.service";
import {SpicePageBuilderElementSection} from "./spicepagebuilderelementsection";
import {configurationService} from "../../../services/configuration.service";

/**
 * Parse and renders renderer container
 */
@Component({
    selector: 'spice-page-builder-element-column',
    templateUrl: '../templates/spicepagebuilderelementcolumn.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SpicePageBuilderElementColumn implements OnInit, AfterViewInit {
    /**
     * hold the edit mode boolean
     */
    public isEditMode: InputSignal<boolean> = input(false);
    /**
     * containers to be rendered
     */
    @Input() public column: ColumnI;
    /**
     * holds the drag entered value
     */
    public dragEntered: boolean = false;
    /**
     * read drop list dom element to be added to the group
     */
    @ViewChild('dropList', {read: CdkDropList, static: false}) public dropList: CdkDropList;
    /**
     * hold the style object for the element
     */
    public style = {};
    /**
     * list of the editable attributes
     */
    public readonly columnAttributesList: AttributeObjectI[][] = [
        [
            {name: 'width', type: 'width', class: 'slds-size_1-of-2'},
            {name: 'background-color', type: 'color', class: 'slds-size_1-of-4'},
            {name: 'inner-background-color', type: 'color', class: 'slds-size_1-of-4'}
        ], [
            {name: 'padding', type: 'padding', class: 'slds-size_1-of-1'}
        ], [
            {name: 'border', type: 'borders', class: 'slds-size_1-of-1'}
        ],[
            {name: 'inner-border', type: 'borders', class: 'slds-size_1-of-1'}
        ], [
            {name: 'border-radius', type: 'text', class: 'slds-size_1-of-2'},
            {name: 'inner-border-radius', type: 'text', class: 'slds-size_1-of-2'}
        ], [
            {name: 'vertical-align', type: 'valign', class: 'slds-size_1-of-2'},
            {name: 'css-class', type: 'text', class: 'slds-size_1-of-2'}
        ]
    ];
    /**
     * reference to the parent section component
     */
    public sectionComponent = inject(SpicePageBuilderElementSection);

    constructor(public spicePageBuilderService: SpicePageBuilderService,
                public modal: modal,
                private injector: Injector,
                public articleService: SpicePageBuilderMediaArticleService,
                private configurationService: configurationService,
                public cdRef: ChangeDetectorRef) {
    }

    /**
     * call to generate body style from attributes
     */
    /**
     * the injector this block sits in, handed to the inspector when it is selected from the outline
     */
    private blockInjector = inject(Injector);
    /**
     * reference used to unregister the block when it stops being rendered
     */
    private blockDestroyRef = inject(DestroyRef);

    public ngOnInit() {

        if (!this.isEditMode()) {
            this.spicePageBuilderService.registerBlock(this.column, this.blockInjector);
            this.blockDestroyRef.onDestroy(() => this.spicePageBuilderService.unregisterBlock(this.column));
        }

        this.handleMediaArticleAttribute();
        this.generateStyle();
    }

    public ngAfterViewInit(): void {
        if (!this.isEditMode()) {
            this.spicePageBuilderService.addDropListToGroup(this.dropList);
        }
    }

    /**
     * load the media article data if in edit mode, otherwise set the id
     *
     * @private
     */
    private handleMediaArticleAttribute() {

        if (!this.column.attributes['media-article']) return;

        if (this.isEditMode()) {
            this.articleService.loadMediaArticle(this.column.attributes['media-article']).subscribe(
                () => this.cdRef.detectChanges()
            );
        }
    }


    /**
     * A function that defines how to track changes for items in the iterable (ngForOf).
     * https://angular.io/api/common/NgForOf#properties
     * @param index
     * @param item
     * @return index
     */
    public trackByFn(index, item) {
        return index;
    }

    /** Predicate method that only allows sections to be dropped into a list. */
    public contentPredicate(item: CdkDrag) {
        return item.data.tagName != 'section';
    }

    get displayStyle(){
        this.generateStyle();
        return this.style;
    }

    /**
     * generate body style object
     */
    public generateStyle() {
        this.style = {};
        if(this.column.attributes['background-color']) this.style['background-color'] = this.column.attributes['background-color'];
        if(this.column.attributes['inner-background-color']) this.style['background-color'] = this.column.attributes['inner-background-color'];
        if(this.column.attributes['border']) this.style['border'] = this.column.attributes['border'];
        if(this.column.attributes['border-top']) this.style['border-top'] = this.column.attributes['border-top'];
        if(this.column.attributes['border-right']) this.style['border-right'] = this.column.attributes['border-right'];
        if(this.column.attributes['border-bottom']) this.style['border-bottom'] = this.column.attributes['border-bottom'];
        if(this.column.attributes['border-left']) this.style['border-left'] = this.column.attributes['border-left'];
        // border radius is not supported on the table element
        // if(this.column.attributes['border-radius']) this.style['border-radius'] = this.column.attributes['border-radius'];
        if(this.column.attributes['vertical-align']) this.style['vertical-align'] = this.column.attributes['vertical-align'];
        if(this.column.attributes['padding']) this.style['padding'] = this.column.attributes['padding'];
    }

    /**
     * push the dropped item to the container array
     * @param event
     */
    public onDrop(event: CdkDragDrop<any>) {

        if (event.previousContainer != event.container) {
            // remove placeholder element
            if (this.spicePageBuilderService.dragPlaceholderNode && event.previousContainer.element.nativeElement.contains(this.spicePageBuilderService.dragPlaceholderNode)) {
                event.previousContainer.element.nativeElement.removeChild(this.spicePageBuilderService.dragPlaceholderNode);
                this.spicePageBuilderService.dragPlaceholderNode = undefined;
            }

            // remove the item if it comes from a sibling list
            if (event.previousContainer.id.indexOf('panel-drop-list') == -1) {
                event.previousContainer.data.children = event.previousContainer.data.children.filter(item => item != event.item.data);
            }

            this.spicePageBuilderService.isMouseIn = undefined;

            switch (event.item.data.tagName) {
                case 'image':
                    this.handleImageDrop(event);
                    break;
                case 'social':

                    const social: PanelElementI = JSON.parse(JSON.stringify(event.item.data));

                    if (event.item.data.children.length > 1) {
                        this.column.children.splice(
                            event.currentIndex, 0, social
                        );
                        this.cdRef.detectChanges();
                        this.spicePageBuilderService.emitData();
                    } else {
                        this.spicePageBuilderService.openEditModal(social, true, this.injector).subscribe(socialRes => {
                            this.column.children.splice(
                                event.currentIndex, 0, socialRes
                            );
                            this.cdRef.detectChanges();
                            this.spicePageBuilderService.emitData();
                        });
                    }
                    break;
                default:
                    const element: PanelElementI = JSON.parse(JSON.stringify(event.item.data));
                    delete element.icon;

                    this.column.children.splice(
                        event.currentIndex, 0, element
                    );
                    this.spicePageBuilderService.emitData();
            }
        } else {
            moveItemInArray(this.column.children, event.previousIndex, event.currentIndex);
            this.spicePageBuilderService.emitData();
        }

        this.dragEntered = false;
    }

    /**
     * handle an article image drop
     * @private
     * @param event
     */
    private handleImageDrop(event: CdkDragDrop<any>) {

        this.spicePageBuilderService.openMediaFilePicker(event.item.data.attributes.isArticleImage).subscribe(srcOrSize => {

            if (!srcOrSize) return;

            const image: PanelElementI = JSON.parse(JSON.stringify(event.item.data));
            delete image.icon;

            const pushFn = () => {
                this.column.children.splice(
                    event.currentIndex, 0, image
                );
                this.cdRef.detectChanges();
                this.spicePageBuilderService.emitData();
            };

            if (event.item.data.attributes.isArticleImage) {

                image.attributes['media-article-part'] = `media_article_image_size.${srcOrSize}`;

                this.spicePageBuilderService.handleMediaArticleAttribute(image, 'media-article-part');

                this.articleService.getElementMediaArticle(this).subscribe({
                    next: article => {

                        const mediaFileConfig: { public_url: string } = this.configurationService.getCapabilityConfig('mediafiles');
                        const mediaFile = article.mediafiles.find(f => f.media_article_image_size == srcOrSize);
                        image.attributes['src'] = !mediaFile ? null : mediaFileConfig.public_url + mediaFile.id;
                        pushFn();
                    }
                });
            } else {
                pushFn();
            }
        });
    }

    /**
     * emit drag exited to parent
     * @param event
     */
    public onDragExit(event: CdkDragExit) {
        this.dragEntered = false;
    }

    /**
     * remove placeholder element if exists
     * @param event
     */
    public onDragEnter(event: CdkDragEnter) {
        this.dragEntered = true;
    }

    /**
     * delete the content element from the column
     * @param element
     */
    public onContentDelete(element) {
        this.column.children = this.column.children.filter(item => item != element);
        this.spicePageBuilderService.emitData();
    }

    /**
     * insert a copy of the given element right below it in this column
     * @param element
     */
    public duplicateElement(element: ContentElementI): void {

        const index = this.column.children.indexOf(element);

        if (index < 0) return;

        const copy: ContentElementI = JSON.parse(JSON.stringify(element));

        this.spicePageBuilderService.setElementIdAttribute(copy);

        this.column.children.splice(index + 1, 0, copy);
        this.spicePageBuilderService.emitData();
        this.cdRef.detectChanges();
    }

    /**
     * handle article change and load the media article data
     * @param id
     */
    public handleArticleChange(id: string) {
        this.articleService.loadMediaArticle(id).subscribe(
            () => this.cdRef.detectChanges()
        );
    }
}
