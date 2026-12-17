/**
 * @module ObjectComponents
 */
import {ChangeDetectionStrategy, Component, OnInit} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {model} from '../../services/model.service';

declare var _: any;

/**
 * a two column layout of a main and a sidebar componentset; embedded in a tab or another container it leaves the outer padding to the container
 */
@Component({
    selector: 'object-recordview-detail-2and1',
    templateUrl: '../templates/objectrecordviewdetail2and1.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectRecordViewDetail2and1 implements OnInit {
    public initialized: boolean = false;
    public componentconfig: any = {};

    /**
     * true when the config sets embedded, so the layout does not pad itself and only keeps the gap between the columns
     */
    public isEmbedded: boolean = false;

    constructor(public metadata: metadata, public model: model) {

    }

    public ngOnInit() {
            this.getComponentconfig();
            this.isEmbedded = this.componentconfig?.embedded === true;
    }

    public getComponentconfig() {
        if(_.isEmpty(this.componentconfig)) {
            this.componentconfig = this.metadata.getComponentConfig('ObjectRecordViewDetail2and1', this.model.module);
        }
    }
}
