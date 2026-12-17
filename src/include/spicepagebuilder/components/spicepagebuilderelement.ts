/**
 * @module ModuleSpicePageBuilder
 */
import {
    ChangeDetectionStrategy,
    ChangeDetectorRef,
    Component,
    DestroyRef,
    EventEmitter,
    inject,
    Injector,
    Input,
    OnInit,
    Output
} from '@angular/core';
import {takeUntilDestroyed} from "@angular/core/rxjs-interop";
import {filter} from "rxjs/operators";
import {DomSanitizer} from "@angular/platform-browser";
import {SpicePageBuilderService} from "../services/spicepagebuilder.service";
import {modal} from "../../../services/modal.service";
import {AttributeObjectI, ContentElementI, PAGE_BUILDER_EDITING_COPY} from "../interfaces/spicepagebuilder.interfaces";
import {SpicePageBuilderMediaArticleService} from "../services/spicepagebuildermediaarticle.service";
import {SpicePageBuilderElementColumn} from "./spicepagebuilderelementcolumn";

/** @ignore */
declare var _;

/**
 * Parse and renders renderer container
 */
@Component({
    selector: 'spice-page-builder-element',
    templateUrl: '../templates/spicepagebuilderelement.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SpicePageBuilderElement implements OnInit {
    /**
     * containers to be rendered
     */
    @Input() public element: ContentElementI;
    /**
     * emit when delete button clicked
     */
    @Output() public delete$: EventEmitter<void> = new EventEmitter();
    /**
     * hold the edit mode boolean
     */
    @Input() public isEditMode: boolean = false;
    /**
     * to set the editor modal to grow or nnot
     */
    public growEditorModal: boolean = true;
    /**
     * list of the editable attributes
     */
    public readonly attributesList: AttributeObjectI[][] = [
        [{name: 'width', type: 'text'},
        {name: 'background-color', type: 'color'}]
    ];
    /**
     * hold the style object for the element
     */
    public style: any = {};
    /**
     * reference to the article service provided on the parent section or column
     */
    public articleService = inject(SpicePageBuilderMediaArticleService);
    /**
     * reference to the parent column component
     */
    public columnComponent = inject(SpicePageBuilderElementColumn);
    /**
     * reference used to clean up the subscription on the inspector changes
     */
    private destroyRef = inject(DestroyRef);
    /**
     * set while this editor works on a copy, as the edit modal does
     */
    private editingCopy = inject(PAGE_BUILDER_EDITING_COPY, {optional: true});

    constructor(public domSanitizer: DomSanitizer,
                public modal: modal,
                public injector: Injector,
                public cdRef: ChangeDetectorRef,
                public spicePageBuilderService: SpicePageBuilderService) {
    }

    /**
     * call to generate body style from attributes
     */
    public ngOnInit() {

        this.generateStyle();

        this.spicePageBuilderService.elementChange$.pipe(
            filter(element => element === this.element && !this.isEditMode),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(() => this.applyExternalChange());
    }

    /**
     * re-render this element after the inspector changed it
     */
    public applyExternalChange(): void {
        this.spicePageBuilderService.handleMediaArticleAttribute(this.element, 'media-article-part');
        this.generateStyle();
        this.cdRef.detectChanges();
    }

    /**
     * apply a content change to the canvas, unless this editor works on a copy
     */
    public onContentChange(): void {

        if (this.editingCopy) return;

        this.spicePageBuilderService.notifyElementChange(this.element);
    }

    /**
     * insert a copy of this element right below it in its column
     */
    public duplicate(): void {
        this.columnComponent.duplicateElement(this.element);
    }

    /**
     * handle edit changes
     */
    public handleEditResponse(res) {
        this.element.attributes = res.attributes;
        this.generateStyle();
        this.spicePageBuilderService.handleMediaArticleAttribute(this.element, 'media-article-part');
        this.spicePageBuilderService.emitData();
        this.cdRef.detectChanges();
    }

    /**
     * generate body style object
     * @param pickList
     */
    public generateStyle(pickList?: string[]) {
        this.prepareAttributeList();
        this.style = JSON.parse(JSON.stringify(!pickList ? this.element.attributes : _.pick(this.element.attributes, pickList)));
    }

    /**
     * removes the attribute from the style object if null values found
     */
    public prepareAttributeList() {
        for (const [key, value] of Object.entries(this.element.attributes)) {
            if (String(value).includes('null')) {
                delete this.element.attributes[key];
            }
        }
    }

    /**
     * returns a style Object
     * @param pickList
     */
    public returnStyle(pickList?: string[]) {
        return JSON.parse(JSON.stringify(!pickList ? this.element.attributes : _.pick(this.element.attributes, pickList)));
    }

    /**
     * set the hovered element level
     * @param value
     */
    public setIsMouseIn(value) {
        this.spicePageBuilderService.isMouseIn = value ? 'content' : 'section';
    }

    /**
     * open edit modal
     */
    public edit() {

        this.spicePageBuilderService.openEditModal(this.element, this.growEditorModal, this.injector).subscribe({
            next: res => {
                if (!!res) {
                    this.handleEditResponse(res);
                }
            }
        });
    }
}
