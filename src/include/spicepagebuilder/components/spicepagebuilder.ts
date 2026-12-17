/**
 * @module ModuleSpicePageBuilder
 */
import {
    AfterViewInit,
    ChangeDetectionStrategy,
    ChangeDetectorRef,
    Component, EventEmitter,
    effect,
    inject,
    input,
    Input,
    Output,
    ViewChild
} from '@angular/core';
import {SpicePageBuilderService} from "../services/spicepagebuilder.service";
import {CdkDropListGroup} from "@angular/cdk/drag-drop";
import {StylesheetObjI, TagElementI} from "../interfaces/spicepagebuilder.interfaces";
import {toast} from "../../../services/toast.service";

/**
 * render spice page builder panel and renderer
 */
@Component({
    selector: 'spice-page-builder',
    templateUrl: '../templates/spicepagebuilder.html',
    providers: [SpicePageBuilderService],
    host: {
        '(document:keydown)': 'onKeyDown($event)'
    },
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SpicePageBuilder implements AfterViewInit {
    /**
     * offers the dynamic form element, set where the page is a landing page
     */
    public allowDynamicForms = input<boolean>(false);


    @Output() public pageBuilderChange$: EventEmitter<{obj: TagElementI, html: string}>;
    /**
     * reference of this component to allow destroying
     * @public
     */
    public self: any;
    /**
     * drop list reference to manage adding new lists
     */
    @ViewChild(CdkDropListGroup, {read: CdkDropListGroup, static: false}) public dropListGroup;
    /**
     * true when the drop list group ist defined
     * @private
     */
    public dropListGroupDefined: boolean = false;

    /**
     * holds the page and the element catalogue
     */
    public spicePageBuilderService = inject(SpicePageBuilderService);

    /**
     * reports a page content that cannot be loaded
     */
    private toast = inject(toast);

    /**
     * change detector of the builder
     */
    public cdRef = inject(ChangeDetectorRef);

    constructor() {
        this.pageBuilderChange$ = this.spicePageBuilderService.response;
        effect(() => this.spicePageBuilderService.allowDynamicForms.set(this.allowDynamicForms()));
    }


    /**
     * set the stylesheet object
     */
    @Input()
    set stylesheet(val: StylesheetObjI) {
        this.spicePageBuilderService.stylesheet = val;
    }

    @Input()
    set pageContent(val) {

        if (window._.isEmpty(val)) return;

        const pageContent = JSON.parse(JSON.stringify(val));

        if (pageContent?.children?.length) {
            this.spicePageBuilderService._page = val;
        } else {
            this.toast.sendToast('ERR_LOADING_RECORD', 'error');
        }
    }

    /**
     * step through the page history with the usual shortcuts, leaving text inputs and editors to
     * their own undo
     * @param event
     */
    public onKeyDown(event: KeyboardEvent): void {

        if (!event.ctrlKey && !event.metaKey) return;

        const key = event.key.toLowerCase();

        if (key != 'z' && key != 'y') return;

        if ((event.target as HTMLElement)?.closest?.('input, textarea, select, [contenteditable="true"]')) return;

        event.preventDefault();

        if (key == 'y' || event.shiftKey) {
            this.spicePageBuilderService.redo();
        } else {
            this.spicePageBuilderService.undo();
        }
    }

    /**
     * call to set drop list group reference
     */
    public ngAfterViewInit() {
        this.setDropListReference();
    }

    /**
     * set drop list group reference
     */
    public setDropListReference() {
        this.spicePageBuilderService.dropListGroup = this.dropListGroup;
        this.dropListGroupDefined = true;
        this.cdRef.detectChanges();
    }
}
