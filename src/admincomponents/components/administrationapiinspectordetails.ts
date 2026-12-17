/**
 * @module AdminComponentsModule
 */
import {Component, OnInit, OnDestroy, ChangeDetectionStrategy} from '@angular/core';
import {administrationapiinspectorService} from "../services/administrationapiinspector.service";

@Component({
    selector: 'administration-api-inspector-details',
    templateUrl: '../templates/administrationapiinspectordetails.html',
    providers: [administrationapiinspectorService],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class AdministrationAPIInspectorDetails {

    /**
     * reference to the modal self
     * @private
     */
    public self: any;

    /**
     * the reference to the endpoint we are displaying
     */
    public endpoint: any = {};

    public close() {
        this.self.destroy();
    }


}
