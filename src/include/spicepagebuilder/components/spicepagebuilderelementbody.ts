/**
 * @module ModuleSpicePageBuilder
 */
import {AfterViewInit, ChangeDetectionStrategy, ChangeDetectorRef, Component, DestroyRef, HostBinding, Injector, Input, OnInit, ViewChild, inject} from '@angular/core';
import {SpicePageBuilderService} from "../services/spicepagebuilder.service";
import {CdkDrag, CdkDragDrop, CdkDropList, moveItemInArray} from "@angular/cdk/drag-drop";
import {AttributeObjectI, BodyI, SectionI} from "../interfaces/spicepagebuilder.interfaces";
import {SpicePageBuilderMediaArticleService} from "../services/spicepagebuildermediaarticle.service";
import {takeUntilDestroyed} from "@angular/core/rxjs-interop";
import {filter} from "rxjs/operators";

/**
 * Parse and renders renderer body
 */
@Component({
    selector: 'spice-page-builder-element-body',
    templateUrl: '../templates/spicepagebuilderelementbody.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    providers: [SpicePageBuilderMediaArticleService],
    standalone: false
})
export class SpicePageBuilderElementBody implements OnInit, AfterViewInit {
    /**
     * body to be rendered
     */
    @Input() public readonly body: BodyI;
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
    @HostBinding('style') public style: {width: string; 'background-color': string};
    /**
     * hold the edit mode boolean
     */
    @Input() public isEditMode: boolean = false;
    /**
     * list of the editable attributes
     */
    public readonly attributesList: AttributeObjectI[] = [
        {name: 'width', type: 'text'},
        {name: 'background-color', type: 'color'},
        {name: 'trackinglinkall', type: 'bool'}
    ];
    constructor(public spicePageBuilderService: SpicePageBuilderService,
                private injector: Injector,
                private cdRef: ChangeDetectorRef) {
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

        if (!this.isEditMode) {

            this.spicePageBuilderService.registerBlock(this.body, this.blockInjector);
            this.blockDestroyRef.onDestroy(() => this.spicePageBuilderService.unregisterBlock(this.body));

            this.spicePageBuilderService.elementChange$.pipe(
                filter(element => element === this.body),
                takeUntilDestroyed(this.blockDestroyRef)
            ).subscribe(() => this.applyExternalChange());
        }

        this.generateStyle();
    }

    /**
     * add drop list to group
     */
    public ngAfterViewInit() {
        this.spicePageBuilderService.addDropListToGroup(this.dropList);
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
    public sectionPredicate(item: CdkDrag<any>) {
        return item.data.tagName == 'section';
    }

    /**
     * generate body style object
     */
    public generateStyle() {
        this.style = {
            'background-color': this.body.attributes['background-color'],
            'width': this.body.attributes.width
        };
    }

    /**
     * handle deleting section from body
     * @param section
     */
    public onSectionDelete(section) {
        this.body.children = this.body.children.filter(item => item != section);
        this.spicePageBuilderService.emitData();
    }

    /**
     * insert a copy of the given section right below it in the body
     * @param section
     */
    public onSectionDuplicate(section: SectionI): void {

        const index = this.body.children.indexOf(section);

        if (index < 0) return;

        const copy: SectionI = JSON.parse(JSON.stringify(section));

        this.spicePageBuilderService.setElementIdAttribute(copy);

        this.body.children.splice(index + 1, 0, copy);
        this.spicePageBuilderService.emitData();
        this.cdRef.detectChanges();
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
            const section = JSON.parse(JSON.stringify(event.item.data));
            this.body.children.splice(
                event.currentIndex, 0, section
            );
            this.dragEntered = false;
        } else {
            moveItemInArray(this.body.children, event.previousIndex, event.currentIndex);
        }

        this.spicePageBuilderService.emitData();
    }

    /**
     * open edit modal
     */
    public edit() {

        this.spicePageBuilderService.openEditModal(this.body, true, this.injector).subscribe({
            next: res => {
                if (!!res) this.handleEditResponse(res);
            }
        });
    }

    /**
     * handle edit changes
     */
    public handleEditResponse(res) {
        this.body.attributes = res.attributes;
        this.applyExternalChange();
        this.spicePageBuilderService.emitData();
    }

    /**
     * re-render the body after the inspector changed it, keeping the link tracking attribute in sync
     */
    public applyExternalChange(): void {

        this.generateStyle();
        this.applyLinkTracking();
        this.cdRef.markForCheck();
    }

    /**
     * write or remove the attribute that has every link in the page tracked
     */
    private applyLinkTracking(): void {

        if (!this.body.attributes.trackinglinkall) {
            this.spicePageBuilderService.removeElementCustomAttribute(this.body, 'trackinglinkall');
            return;
        }

        this.spicePageBuilderService.appendElementCustomAttribute(this.body, 'trackinglinkall', this.body.attributes.trackinglinkall);
        this.body.attributes['css-class'] = this.body.attributes['css-class'] === `element-id-${this.body.id}` ? this.body.attributes['css-class'] : `element-id-${this.body.id}`;
    }
}
