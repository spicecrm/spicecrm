/**
 * @module ObjectComponents
 */

import {
  Component, OnInit,
  ChangeDetectionStrategy
} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {model} from '../../services/model.service';
import {ObjectRecordViewSplitVariantI} from '../interfaces/objectcomponents.interfaces';

declare var _: any;

/**
 * a layout of a left and a right componentset side by side, each half of the width
 */
@Component({
    selector: 'object-recordview-detail-split',
    templateUrl: '../templates/objectrecordviewdetailsplit.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectRecordViewDetailsplit implements OnInit {

    public componentconfig: any = {};

    /**
     * the componentset of the right column: the one of the first rightvariants entry whose model state the model is in, without rightvariants the right set; empty when no variant matches, then the left set takes the full width
     */
    public get rightComponentset(): string {
        const variants: ObjectRecordViewSplitVariantI[] = this.componentconfig?.rightvariants;
        if (!variants) return this.componentconfig?.right;
        return variants.find(variant => this.model.checkModelState(variant.requiredmodelstate))?.componentset ?? '';
    }

    /**
     * true when the right column takes a third of large screens instead of half
     */
    public get isRightThird(): boolean {
        const variants: ObjectRecordViewSplitVariantI[] = this.componentconfig?.rightvariants ?? [];
        return variants.find(variant => this.model.checkModelState(variant.requiredmodelstate))?.size == '1-of-3';
    }

    public constructor(public metadata: metadata, public model: model) {

    }


    public ngOnInit() {
        this.getComponentconfig();
    }

    public getComponentconfig() {
        if(_.isEmpty(this.componentconfig) || (!this.componentconfig.left && !this.componentconfig.right && !this.componentconfig.rightvariants)) {
            this.componentconfig = this.metadata.getComponentConfig('ObjectRecordViewDetailsplit', this.model.module);
        }
    }
}
