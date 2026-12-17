/**
 * @module ObjectComponents
 */
import {Component, ChangeDetectionStrategy, inject} from '@angular/core';
import {model} from '../../services/model.service';
import {ModelPopoverHeaderConfigI} from '../interfaces/objectcomponents.interfaces';

/**
 * header of a model popover: the field named in the componentconfig, otherwise the summary text linking to the record
 */
@Component({
    selector: 'object-model-popover-header',
    templateUrl: '../templates/objectmodelpopoverheader.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectModelPopoverHeader {

    /**
     * the componentconfig, set when the header is rendered through a component set
     */
    public componentconfig: ModelPopoverHeaderConfigI = {};

    /**
     * the model of the record the popover shows
     */
    public model = inject(model);
}
