/**
 * @module ObjectComponents
 */
import {Component, OnInit, ViewChild, ViewContainerRef, ChangeDetectionStrategy, ComponentRef} from '@angular/core';
import {ActivatedRoute} from '@angular/router';
import {relatedmodels} from '../../services/relatedmodels.service';
import {model} from '../../services/model.service';
import {navigationtab} from '../../services/navigationtab.service';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';

/**
 * @ignore
 */
declare var _;

/**
 * displays all related models .. navigated to via a separate route
 */
@Component({
    selector: 'object-relatedlist-all',
    templateUrl: '../templates/objectrelatedlistall.html',
    providers: [model, relatedmodels],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectRelatedlistAll implements OnInit {

    /**
     * the content container required to load more when scrolled
     */
    @ViewChild('tablecontent', {read: ViewContainerRef, static: true}) public tablecontent: ViewContainerRef;

    /**
     * the module
     */
    public module = '';

    /**
     * the id of the record
     */
    public id = '';

    /**
     * a linkname if a specific link is to be used
     */
    public link = '';

    /**
     * the related module
     */
    public related = '';

    /**
     * the fieldset to be used
     */
    public fieldset: string = undefined;

    /**
     * the component configuration
     */
    public componentconfig: any = {};

    /**
     * the fields to be used
     */
    public listfields: any[] = [];

    /**
     * the flow component of the panel view all was opened from, rendered in full height instead of the table
     */
    public viewComponent: string;

    /**
     * the config the panel component is rendered with in full height
     */
    public viewComponentConfig: Record<string, unknown>;

    /**
     * the related models of the panel component, the totals and the search of the header work on them
     */
    private viewRelatedModels: relatedmodels;

    /**
     * true when the related module is in the full text index, the search runs through it
     */
    public isSearchable: boolean = false;

    constructor(public navigationtab: navigationtab, public language: language, public metadata: metadata, public model: model, public relatedmodels: relatedmodels) {

    }

    /**
     * load teh info from teh rtelated route and load the related models initially
     */
    public ngOnInit() {
        this.module = this.navigationtab.activeRoute.params.module;
        this.link = this.navigationtab.activeRoute.params.link;
        this.related = this.navigationtab.activeRoute.params.related;
        this.resolveViewReference(this.navigationtab.activeRoute.params.fieldset);
        this.isSearchable = this.metadata.isModuleFtsIndexed(this.related);


        // get the bean details
        this.model.module = this.module;
        this.model.id = this.navigationtab.activeRoute.params.id;

        this.model.getData(true, 'detailview').subscribe(data => {
            this.navigationtab.setTabInfo({displaymodule: this.module, displayname: data.summary_text + ' • ' + this.language.getModuleName(this.related)});
        });

        // the panel component loads its related models itself
        if (this.viewComponent) return;

        // load the config and fieldset
        this.componentconfig = this.metadata.getComponentConfig('ObjectRelatedlistAll', this.related);
        // if nothing is defined, try to take the default list config...
        if (!this.componentconfig.fieldset) {
            this.componentconfig = this.metadata.getModuleDefaultComponentConfigByUsage(this.related, 'list');
        }

        if (_.isEmpty(this.componentconfig)) {
            console.warn(`no componentconfig found for ObjectRelatedlistAll nor ObjectList with module ${this.related}`);
        }

        this.listfields = this.metadata.getFieldSetFields(this.fieldset ? this.fieldset : this.componentconfig.fieldset);
        if (_.isEmpty(this.listfields)) {
            console.warn('no fieldset to use!');
        }

        // load the related data
        this.relatedmodels.module = this.model.module;
        this.relatedmodels.id = this.model.id;
        this.relatedmodels.model = this.model;
        this.relatedmodels.relatedModule = this.related ;
        this.relatedmodels.linkName = this.link;
        this.relatedmodels.loaditems = 50;
        if (this.componentconfig.sequencefield) {
            this.relatedmodels.sequencefield = this.componentconfig.sequencefield;
        } else if (this.model.fields[this.relatedmodels._linkName]?.sequence_field) {
            this.relatedmodels.sequencefield = this.model.fields[this.relatedmodels._linkName].sequence_field;
        }
        this.relatedmodels.getData();
    }

    /**
     * reads the last route segment, the id of the panel's componentset item: a flow panel is shown itself in full height, any other related list gives its fieldset to the table; a value that is no item is a fieldset
     * @param reference
     */
    private resolveViewReference(reference: string): void {
        const item = reference ? this.metadata.getComponentSetItem(reference) : undefined;
        if (!item) {
            this.fieldset = reference;
            return;
        }
        if (item.component == 'ObjectRelatedlistFlow') {
            this.viewComponent = item.component;
            this.viewComponentConfig = {...item.componentconfig, height: 'full', fullview: true};
            return;
        }
        this.fieldset = item.componentconfig?.fieldset as string;
    }

    /**
     * navigates to the listview of the parent module
     *
     * used in the breadcrumbs
     */
    public goModule() {
        this.model.goModule();
    }

    /**
     * navigates to the model
     */
    public goModel() {
        this.model.goDetail();
    }

    /**
     * retirves the title to be displayed
     */
    get listingTitle() {
        if (this.metadata.fieldDefs[this.model.module][this.link].vname) return this.language.getLabel(this.metadata.fieldDefs[this.model.module][this.link].vname);
        return this.language.getModuleName(this.related);
    }

    /**
     * triggered on scroll to handle infinite scrolling when the user scrolls and more items can be loaded
     * @param e
     */
    /**
     * the related models the header shows the totals of and searches in, those of the panel component when one is rendered
     */
    get listmodels(): relatedmodels {
        return this.viewRelatedModels ?? this.relatedmodels;
    }

    /**
     * takes the related models of the rendered panel component for the header
     * @param componentRef
     */
    public onViewComponent(componentRef: ComponentRef<{relatedmodels: relatedmodels}>): void {
        this.viewRelatedModels = componentRef.instance.relatedmodels;
    }

    public onScroll(e) {
        if(this.relatedmodels.canloadmore) {
            let element = this.tablecontent.element.nativeElement;
            if (element.scrollTop + element.clientHeight + 50 > element.scrollHeight) {
                this.relatedmodels.getMoreData(25);
            }
        }
    }
    set searchTerm(value: string) {

        if (value == this.listmodels.searchTerm) return;

        this.listmodels.searchTerm = value;
        this.reloadList();
    }

    get searchTerm(): string {
        return this.listmodels.searchTerm;
    }

    /**
     * clears the searchterm
     * @private
     */
    public clearSearchTerm() {
        this.searchTerm = '';
    }

    /**
     * reload the model list on 1 second timeout
     * @private
     */
    public reloadList() {
        this.listmodels.offset = 0;
        this.listmodels.getData();
    }

}
