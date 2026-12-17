/**
 * @module ObjectComponents
 */
import {Component, Input, OnChanges, OnInit, SimpleChanges, SkipSelf, ChangeDetectionStrategy, input} from "@angular/core";
import {Router} from "@angular/router";
import {metadata} from "../../services/metadata.service";
import {footer} from "../../services/footer.service";
import {language} from "../../services/language.service";
import {model} from "../../services/model.service";
import {relatedmodels} from "../../services/relatedmodels.service";
import {layout} from "../../services/layout.service";
import {view} from "../../services/view.service";
import {modal} from '../../services/modal.service';
import {ObjectRelatedLinkDisplayI} from '../interfaces/objectcomponents.interfaces';

@Component({
    selector: "[object-related-list-item]",
    templateUrl: "../templates/objectrelatedlistitem.html",
    providers: [model, view],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectRelatedListItem implements OnInit, OnChanges {
    @Input() public listfields: any[] = [];
    @Input() public listitem: any = {};
    @Input() public module: string = "";
    @Input() public editable: boolean = false;
    @Input() public editcomponentset: string = "";

    /**
     * an oiptional list item actionset that can be passed through
     */
    @Input() public listitemactionset: string;

    /**
     * set to true to hide the actionset menu item being display
     */
    @Input() public hideActions: boolean = false;

    /**
     * how the links are shown, by link name; renders a first cell with pills for the item's relatedlinks when set
     */
    public linkDisplays = input<Record<string, ObjectRelatedLinkDisplayI>>(null);

    /**
     * the pills of the links the item is related through
     */
    public relatedLinkPills: ObjectRelatedLinkDisplayI[] = [];

    public customEditActions: any[] = [];
    public customActions: any[] = [];
    public expanded: boolean = false;
    public componentconfig: any = {};

    constructor(
        public metadata: metadata,
        public footer: footer,
        public model: model,
        @SkipSelf() public parentModel: model,
        public relatedmodels: relatedmodels,
        public view: view,
        public router: Router,
        public language: language,
        public layout: layout,
        public modalservice: modal
    ) {
    }

    /**
     * initialize
     */
    public ngOnInit() {
        // do not display labels in this view and disable editing
        this.view.displayLabels = false;
        this.view.isEditable = this.editable;

        // initialize the model
        this.model.module = this.module;
        this.model.id = this.listitem.id;
        this.model.parentmodel = this.parentModel;
        this.model.setData(this.listitem);

        // load the componentconfig from ObjectRelatedListItem ... if input itemactionset is not defined
        this.componentconfig = this.metadata.getComponentConfig('ObjectRelatedListItem', this.model.module);

        this.setRelatedLinkPills();
    }

    /**
     * sets relatedLinkPills from the item's relatedlinks and the link displays
     */
    private setRelatedLinkPills(): void {
        const linkDisplays = this.linkDisplays();
        if (!linkDisplays) return;

        this.relatedLinkPills = (this.listitem.relatedlinks ?? []).map((linkName: string) => linkDisplays[linkName] ?? {label: linkName, title: linkName});
    }

    /**
     * takes over the data of a reloaded list item, unless the row is being edited
     * @param changes
     */
    public ngOnChanges(changes: SimpleChanges): void {
        if ((changes.listitem || changes.linkDisplays) && !changes.listitem?.firstChange) this.setRelatedLinkPills();

        if (!changes.listitem || changes.listitem.firstChange || this.model.isEditing) return;

        this.model.setData(this.listitem);
    }

    /**
     * returns the actionset that iss either passed in via input from the container or retrieved from the config
     */
    get actionset() {
        return this.listitemactionset ? this.listitemactionset : this.componentconfig.actionset;
    }

    /**
     * go to the detail voie for the model
     */
    public navigateDetail() {
        this.router.navigate(["/module/" + this.model.module + "/" + this.model.id]);
    }

    public toggleexpanded(e: MouseEvent) {
        e.stopPropagation();
        this.expanded = !this.expanded;
    }

    get isexpanded() {
        return this.layout.screenwidth != 'small' || this.expanded;
    }

    get expandicon() {
        return this.expanded ? 'chevronup' : 'chevrondown';
    }
}
