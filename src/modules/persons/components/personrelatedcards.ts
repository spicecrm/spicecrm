/**
 * @module ModulePersons
 */
import {Component, Input, OnInit, ViewChild, ViewContainerRef, ChangeDetectionStrategy} from "@angular/core";
import {Subscription} from "rxjs";
import {relatedmodels} from "../../../services/relatedmodels.service";
import {model} from "../../../services/model.service";
import {modellist} from "../../../services/modellist.service";
import {metadata} from "../../../services/metadata.service";

declare var _: any;

/**
 * renders a related card underneath a person model, similar to object-relatedlist-list, but rendering
 * a grid of person-card elements per related record instead of a list table
 *
 * does not extend ObjectRelatedList; the handful of methods it needs are reimplemented below instead
 */
@Component({
    selector: 'person-related-cards',
    templateUrl: '../templates/personrelatedcards.html',
    providers: [relatedmodels, modellist],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class PersonRelatedCards implements OnInit {

    /**
     * the componentconfig
     */
    @Input() public componentconfig: any = {};

    /**
     * container reference for the grid holding the person cards, used to compute a responsive tile width
     */
    @ViewChild('mainContainer', {read: ViewContainerRef, static: true}) public mainContainer: ViewContainerRef;

    /**
     * a load subscription that awaits the model to be loaded before triggering the load of the related records
     */
    public loadsubscription: Subscription = new Subscription();

    public loaded: boolean = false;

    constructor(
        public metadata: metadata,
        public relatedmodels: relatedmodels,
        public model: model,
        public modellist: modellist
    ) {
    }

    public ngOnInit() {
        this.initializeRelatedModelService();

        // person-card resolves its own componentconfig/fieldset from modellist.module, so it needs to
        // be pointed at the related module rather than whatever module the ancestor list is showing
        this.modellist.module = this.relatedmodels.relatedModule;

        this.loadsubscription = this.model.data$.subscribe(modeldata => {
            this.loadRelated();
        });
    }

    /**
     * initializes the related model service from the componentconfig
     *
     * copied from ObjectRelatedList.initializeRelatedModelService(), since this component intentionally
     * does not extend it
     */
    public initializeRelatedModelService() {
        this.relatedmodels.module = this.model.module;
        this.relatedmodels.id = this.model.id;

        // pass in the model
        this.relatedmodels.model = this.model;

        // set the related model from the config
        this.relatedmodels.relatedModule = this.componentconfig.object;

        // check if we have a separate link or even an EndPoint
        if (this.componentconfig.linkEndPoint) {
            this.relatedmodels.linkEndPoint = this.componentconfig.linkEndPoint;
        } else if (this.componentconfig.link) {
            this.relatedmodels.linkName = this.componentconfig.link;
        }

        // set an optional sortfield
        if (this.componentconfig.sortfield) {
            this.relatedmodels.sort.sortfield = this.componentconfig.sortfield;
            this.relatedmodels.sort.sortdirection = this.componentconfig.sortdirection ? this.componentconfig.sortdirection : "ASC";
        }

        // set the number of items to be loaded
        if (this.componentconfig.items) this.relatedmodels.loaditems = this.componentconfig.items;

        // set the modulefilter if one is set
        if (this.componentconfig.modulefilter) this.relatedmodels.modulefilter = this.componentconfig.modulefilter;

        // set the edit componentset to the related model service
        if (this.componentconfig.editcomponentset) this.relatedmodels.editcomponentset = this.componentconfig.editcomponentset;
    }

    /**
     * checks the model state if a requiredmodelstate is set in the componentconfig
     *
     * copied from ObjectRelatedList.checkModelState()
     */
    public checkModelState() {
        if (this.componentconfig.requiredmodelstate && (_.isEmpty(this.model.data) || !this.model.checkModelState(this.componentconfig.requiredmodelstate))) {
            return false;
        }

        // by default return true
        return true;
    }

    /**
     * loads the related records
     *
     * copied from ObjectRelatedList.loadRelated()
     */
    public loadRelated() {
        if (this.loaded || !this.aclAccess || (this.componentconfig.requiredmodelstate && !this.checkModelState())) return;

        this.loaded = true;

        // unsubscribe if we loaded once
        this.loadsubscription.unsubscribe();

        this.relatedmodels.getData();
    }

    /**
     * check if we can list and also if the user has access to the link field
     * the link field can be disabled using the field control in the acl object
     * if the link field is turned off .. the acl access is not granted
     *
     * copied from ObjectRelatedList.aclAccess
     */
    get aclAccess() {
        let linkField = this.relatedmodels.linkName != "" ? this.relatedmodels.linkName : this.relatedmodels.relatedModule?.toLowerCase();
        return (this.metadata.checkModuleAcl(this.relatedmodels.relatedModule, "listrelated") || this.metadata.checkModuleAcl(this.relatedmodels.relatedModule, "list")) && this.model.checkAccess('detail') && this.model.checkFieldAccess(linkField);
    }

    /**
     * hides the card if configured to hide when empty and there are no related records
     */
    get hide() {
        return this.componentconfig.hideempty && this.relatedmodels.count == 0;
    }

    /**
     * builds the componentconfig injected into the person-card elements from this component's own
     * cardfieldset/cardimage/cardactionset config; left empty if none are configured, so person-card
     * falls back to its own metadata-driven componentconfig
     */
    get personCardConfig() {
        let config: any = {};
        if (this.componentconfig.fieldset) config.fieldset = this.componentconfig.fieldset;
        if (this.componentconfig.headerfieldset) config.headerfieldset = this.componentconfig.headerfieldset;
        if (this.componentconfig.cardimage) config.imagefield = this.componentconfig.imagefield;
        if (this.componentconfig.cardactionset) config.actionset = this.componentconfig.cardactionset;
        if (this.componentconfig.editable) config.editable = this.componentconfig.editable;
        return config;
    }

    /**
     * a responsive width class for the grid holding the person cards
     */
    get tileWidthClass() {
        let width = this.mainContainer?.element.nativeElement.clientWidth;
        if (!width || width <= 500) return 'slds-size_1-of-1';
        if (width <= 1000) return 'slds-size_1-of-2';
        return 'slds-size_1-of-3';
    }
}
