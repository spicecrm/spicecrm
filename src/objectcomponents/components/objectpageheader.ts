/**
 * @module ObjectComponents
 */
import {Component, inject, OnInit, ChangeDetectionStrategy} from '@angular/core';
import {Router} from '@angular/router';
import {metadata} from '../../services/metadata.service';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {layout} from "../../services/layout.service";

/**
 * @ignore
 */
declare var _: any;

@Component({
    selector: 'object-page-header',
    templateUrl: '../templates/objectpageheader.html',
    providers: [view],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectPageHeader implements OnInit {

    /**
     * holds component configuration
     */
    public componentconfig: any = {};

    /**
     * actionset id
     */
    public actionSet: string = '';

    /**
     * fieldset id
     */
    public fieldset: string = '';

    /**
     * inject the layout
     */
    public layout: layout = inject(layout);


    constructor(
        public router: Router,
        public model: model,
        public metadata: metadata
    ) {
    }

    public ngOnInit() {
        // get the Componentconfig if not set yet
        this.componentconfig = this.componentconfig && !_.isEmpty(this.componentconfig) ? this.componentconfig : this.metadata.getComponentConfig('ObjectPageHeader', this.model.module);

        // set the actionset & fiedset
        this.actionSet = this.componentconfig.actionset;
        this.fieldset = this.componentconfig.fieldset;

    }
}
