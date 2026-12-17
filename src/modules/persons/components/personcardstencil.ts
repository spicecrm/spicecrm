import {ChangeDetectorRef, Component, Input, OnDestroy, OnInit, ChangeDetectionStrategy} from "@angular/core";
import {modellist} from "../../../services/modellist.service";
import {metadata} from "../../../services/metadata.service";
import {model} from "../../../services/model.service";
import {navigation} from "../../../services/navigation.service";
import {broadcast} from "../../../services/broadcast.service";
import {configurationService} from "../../../services/configuration.service";
import {backend} from "../../../services/backend.service";
import {Subscription} from "rxjs";
import {view} from "../../../services/view.service";

declare var _: any;

@Component({
    selector: 'person-card-stencil',
    templateUrl: '../templates/personcardstencil.html',
    standalone: false,
    changeDetection: ChangeDetectionStrategy.Eager,
    providers: [view]
})

export class PersonCardStencil{
    /**
     * data
     */
    @Input() public data: any = {};

    /**
     * the componentconfig
     */
    public componentconfig: any = {};

    /**
     * the fields to be displayed in the tile
     */
    public componentFields: any = {};

    constructor(
        public modellist: modellist,
        public metadata: metadata
    ) {
        this.componentconfig = this.metadata.getComponentConfig('PersonCard', this.modellist.module);
        this.componentFields = this.metadata.getFieldSetFields(this.componentconfig.fieldset);
    }
}
