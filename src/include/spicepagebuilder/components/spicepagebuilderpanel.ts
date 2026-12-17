/**
 * @module ModuleSpicePageBuilder
 */
import {
    ChangeDetectionStrategy,
    Component,
    computed,
    DestroyRef,
    inject,
    input,
    OnInit,
    signal,
    WritableSignal
} from '@angular/core';
import {takeUntilDestroyed} from "@angular/core/rxjs-interop";
import {CdkDrag, CdkDragDrop, CdkDragEnter, CdkDragExit, moveItemInArray, transferArrayItem} from "@angular/cdk/drag-drop";
import {SpicePageBuilderService} from "../services/spicepagebuilder.service";
import {
    ColumnI,
    ContentElementI,
    CustomElement,
    PanelElementI,
    PanelGroupI,
    SectionI,
    TagElementI,
    TreeNodeI
} from "../interfaces/spicepagebuilder.interfaces";

/** @ignore */
declare var _;

/**
 * render a set of tools and configurations to be used for building pages
 */
@Component({
    selector: 'spice-page-builder-panel',
    templateUrl: '../templates/spicepagebuilderpanel.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SpicePageBuilderPanel implements OnInit {
    /**
     * the panel tab currently open
     */
    public activeTab: WritableSignal<'content' | 'layout' | 'tree'> = signal('content');
    /**
     * true while the page carries no sections yet, when importing an email is still an option
     */
    public isPageEmpty: WritableSignal<boolean> = signal(true);
    /**
     * the page structure as outline nodes, the root node being the body
     */
    public treeNodes: WritableSignal<TreeNodeI[]> = signal([]);
    /**
     * the ready made column layouts offered on the layout tab
     */
    public columnPresets: SectionI[] = [];
    /**
     * the section built from the custom column count
     */
    public inputColumnsSection: SectionI[] = [];
    /**
     * drop list ids for the panel lists, kept in the shape the canvas recognizes as a panel source
     */
    public readonly listIds: {[key: string]: string} = {
        basics: _.uniqueId('panel-drop-list-'),
        media: _.uniqueId('panel-drop-list-'),
        forms: _.uniqueId('panel-drop-list-'),
        items: _.uniqueId('panel-drop-list-'),
        presets: _.uniqueId('panel-drop-list-'),
        columns: _.uniqueId('panel-drop-list-'),
        sections: _.uniqueId('panel-drop-list-')
    };
    /**
     * the column counts the custom column section can be built with
     */
    public readonly columnCounts: number[] = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12];
    /**
     * reference to the page builder service holding the page and the element catalogue
     */
    public spicePageBuilderService = inject(SpicePageBuilderService);
    /**
     * the element groups offered on the content tab, with the forms group only where dynamic forms are allowed
     */
    public contentGroups = computed<PanelGroupI[]>(() => [
        {label: 'LBL_CONTENT_ELEMENTS', listId: this.listIds.basics, items: this.elementsOfGroup('basics')},
        {label: 'LBL_MEDIA', listId: this.listIds.media, items: this.elementsOfGroup('media')},
        {label: 'LBL_DYNAMIC_FORM', listId: this.listIds.forms, items: this.spicePageBuilderService.allowDynamicForms() ? this.elementsOfGroup('forms') : []}
    ].filter(group => group.items.length > 0));
    /**
     * the number of columns the custom column section is built with
     */
    private _columnsCounter: number = 1;
    /**
     * reference used to clean up the page change subscriptions
     */
    private destroyRef = inject(DestroyRef);

    /**
     * load the saved elements and build the layouts, and keep the outline in sync with the page
     */
    public ngOnInit(): void {

        this.spicePageBuilderService.loadCustomElements();

        this.columnPresets = [[100], [50, 50], [33.33, 33.33, 33.34], [25, 25, 25, 25], [33.33, 66.67], [66.67, 33.33]]
            .map(widths => this.buildSection(widths));

        this.generateInputColumns();

        this.refreshPageState();

        this.spicePageBuilderService.response.pipe(
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(() => this.refreshPageState());

        this.spicePageBuilderService.pageReload$.pipe(
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(() => this.refreshPageState());
    }

    /**
     * open a panel tab, building the outline when it is the one opened
     * @param tab
     */
    public setTab(tab: 'content' | 'layout' | 'tree'): void {

        this.activeTab.set(tab);

        if (tab == 'tree') this.buildTree();
    }

    /**
     * prefix of the outline drop list ids, unique to this panel
     */
    public readonly treeListId: string = _.uniqueId('tree-drop-list-');
    /**
     * ids of every column list, so a column can be dragged into any other section
     */
    public columnListIds = computed<string[]>(() =>
        this.treeNodes()[0]?.nodes.map((section, index) => `${this.treeListId}-columns-${index}`) ?? []
    );
    /**
     * ids of every element list, so an element can be dragged into any other column
     */
    public elementListIds = computed<string[]>(() => {

        const ids: string[] = [];

        this.treeNodes()[0]?.nodes.forEach((sectionNode, sectionIndex) =>
            sectionNode.nodes.forEach((columnNode, columnIndex) => ids.push(`${this.treeListId}-elements-${sectionIndex}-${columnIndex}`))
        );

        return ids;
    });

    /**
     * only sections drop into the body
     */
    public sectionPredicate = (drag: CdkDrag): boolean => drag.data?.tagName == 'section';
    /**
     * only columns drop into a section
     */
    public columnPredicate = (drag: CdkDrag): boolean => drag.data?.tagName == 'column';
    /**
     * anything but sections and columns drops into a column
     */
    public elementPredicate = (drag: CdkDrag): boolean => !!drag.data && drag.data.tagName != 'section' && drag.data.tagName != 'column';

    /**
     * move a block within its parent or over to another one, and rebuild the canvas from the result
     * @param event
     */
    public onTreeDrop(event: CdkDragDrop<Array<any>>): void {

        if (event.previousContainer === event.container) {
            moveItemInArray(event.container.data, event.previousIndex, event.currentIndex);
        } else {
            transferArrayItem(event.previousContainer.data, event.container.data, event.previousIndex, event.currentIndex);
        }

        this.spicePageBuilderService.emitData();
        this.spicePageBuilderService.pageReload$.next();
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

    /**
     * Predicate function that doesn't allow items to be dropped into a list.
     */
    public noReturnPredicate() {
        return false;
    }

    /**
     * emit drag exited to parent
     * @param event
     */
    public onDragExit(event: CdkDragExit) {
        const placeholderNode: any = event.item.getPlaceholderElement().cloneNode(true);
        this.spicePageBuilderService.dragPlaceholderNode = placeholderNode;
        event.container.element.nativeElement.insertBefore(placeholderNode, event.item.getPlaceholderElement());
    }

    /**
     * remove placeholder element if exists
     * @param event
     */
    public onDragEnter(event: CdkDragEnter) {
        if (this.spicePageBuilderService.dragPlaceholderNode && event.container.element.nativeElement.contains(this.spicePageBuilderService.dragPlaceholderNode)) {
            event.container.element.nativeElement.removeChild(this.spicePageBuilderService.dragPlaceholderNode);
            this.spicePageBuilderService.dragPlaceholderNode = undefined;
        }
    }

    /**
     * rebuild the section offered for the custom column count
     */
    public addColumns(): void {
        this.inputColumnsSection = [this.buildSection(new Array(Number(this.columnsCounter)).fill(100 / Number(this.columnsCounter)))];
    }

    get columnsCounter() {
        return this._columnsCounter;
    }

    set columnsCounter(value) {
        this._columnsCounter = value;
    }

    /**
     * build the section offered for the custom column count
     * @param columnsToAdd number of columns to be added
     */
    private generateInputColumns(columnsToAdd: number = 1): void {
        this.inputColumnsSection = [this.buildSection(new Array(columnsToAdd).fill(100 / columnsToAdd))];
    }

    /**
     * build a section holding one column per given width percentage
     * @param widths
     */
    private buildSection(widths: number[]): SectionI {

        const section: SectionI = JSON.parse(JSON.stringify(this.spicePageBuilderService.panelDefaultSection));

        section.children = widths.map(width => {
            const column: ColumnI = JSON.parse(JSON.stringify(this.spicePageBuilderService.panelDefaultColumn));
            column.attributes.width = `${(Math.round(width * 100) / 100).toFixed(2)}%`;
            return column;
        });

        return section;
    }

    /**
     * the elements belonging to one group of the content tab
     * @param group
     */
    private elementsOfGroup(group: PanelElementI['group']): PanelElementI[] {
        return this.spicePageBuilderService.panelElements.filter(element => element.group == group);
    }

    /**
     * follow the page: whether it is still empty, and the outline while that tab is on show
     */
    private refreshPageState(): void {

        this.isPageEmpty.set(!this.getBody()?.children?.length);

        if (this.activeTab() != 'tree') return;

        this.buildTree();
    }

    /**
     * the body element the page renders, holding the sections
     */
    private getBody(): SectionI {
        return this.spicePageBuilderService.page?.children?.find(child => child.tagName == 'body') as SectionI;
    }

    /**
     * build the outline nodes from the page, down to the elements of every column
     */
    private buildTree(): void {

        const body = this.getBody();

        this.treeNodes.set(!body ? [] : [this.buildNode(body, 0)]);
    }

    /**
     * build one outline node, recursing while the level below still holds blocks of its own
     * @param element
     * @param depth
     */
    private buildNode(element: any, depth: number): TreeNodeI {

        const meta = this.spicePageBuilderService.elementMeta[element.tagName] ?? {icon: 'text', label: 'LBL_ELEMENT'};
        const children = element.children ?? [];

        return {
            element: element,
            children: children,
            nodes: depth > 2 ? [] : children.map(child => this.buildNode(child, depth + 1)),
            tagName: element.tagName,
            label: meta.label,
            icon: meta.icon,
            description: this.describe(element)
        };
    }

    /**
     * a short plain text preview of a block's content, where it carries any
     * @param element
     */
    private describe(element: TagElementI | ContentElementI | SectionI | ColumnI): string {

        const content = (element as {content?: string}).content;

        if (!content || typeof content != 'string') return undefined;

        const text = content.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();

        return text.length > 40 ? `${text.substring(0, 40)}...` : text;
    }
}
