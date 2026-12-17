/**
 * @module ModuleSpicePath
 */
import {Component, Input, AfterViewInit, OnInit, ChangeDetectionStrategy} from "@angular/core";
import {model} from "../../../services/model.service";
import {configurationService} from "../../../services/configuration.service";
import {broadcast} from "../../../services/broadcast.service";

/**
 * renders a path in the context of a model
 *
 * the component embedding this component needs to provide a model
 */
@Component({
    selector: "spice-path-model",
    templateUrl: "../templates/spicepathmodel.html",
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SpicePathModel {

}
