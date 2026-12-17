import { Component, Input, OnInit, ChangeDetectionStrategy, inject } from "@angular/core";
import {modellist} from "../../../services/modellist.service";
import {metadata} from "../../../services/metadata.service";
import {model} from "../../../services/model.service";

import {view} from "../../../services/view.service";
import {relatedmodels} from "../../../services/relatedmodels.service";

declare var _: any;

@Component({
    selector: 'person-card',
    templateUrl: '../templates/personcard.html',
    standalone: false,
    changeDetection: ChangeDetectionStrategy.Eager,
    providers: [model, view]
})

export class PersonCard implements OnInit{
    /**
     * data
     */
    @Input() public data: any = {};

    /**
     * the componentconfig; loaded from metadata in ngOnInit() if none is passed in
     */
    @Input() public componentconfig: any = {};

    /**
     * the fields to be displayed in the tile
     */
    public componentFields: any = {};

    /**
     * the related records of the parent record when the card is rendered in a related list, null otherwise
     */
    private relatedmodels = inject(relatedmodels, {optional: true});

    constructor(
        public modellist: modellist,
        public model: model,
        public view: view,
        public metadata: metadata
    ) {
        this.view.displayLabels = false;
    }

    public ngOnInit() {
        if (_.isEmpty(this.componentconfig)) {
            this.componentconfig = this.metadata.getComponentConfig('PersonCard', this.modellist.module);
        }
        this.componentFields = this.metadata.getFieldSetFields(this.componentconfig.fieldset);

        this.model.module = this.modellist.module;
        this.model.id = this.data.id;
        this.model.initialize();
        this.model.setData(this.data);

        this.view.isEditable = this.editable;
    }

    get imagefield(){
        return this.componentconfig.imagefield ?? 'image';
    }

    get image() {
        return this.model.getField(this.imagefield);
    }

    /**
     * returns the headerfieldset if one is set
     */
    get headerFieldset() {
        return this.componentconfig.headerfieldset;
    }

    /**
     * returns the actionset if one is set, so the action menu is only rendered when configured
     */
    get actionset() {
        return this.componentconfig.actionset;
    }

    /**
     * true if the card shows link values the user may edit: edit or editrelated on the parent record and on this record
     */
    private get hasEditableRelationshipMappedFields(): boolean {
        if (!this.relatedmodels || !this.model.checkAccess('editrelated')) return false;

        return this.relatedmodels.canAddRelations() && this.relatedmodels.getRelationFieldNames().length > 0;
    }

    /**
     * returns whether the card's fields should render as editable: the componentconfig flag and edit on the record, or link values the user may edit through the parent record
     */
    get editable() {
        try {
            return !!this.componentconfig.editable && (this.model.checkAccess('edit') || this.hasEditableRelationshipMappedFields);
        } catch (e) {
            return false;
        }
    }

    public goDetail(){
        this.model.goDetail();
    }
}
