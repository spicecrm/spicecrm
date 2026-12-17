import {Component, Input, OnChanges, ChangeDetectionStrategy} from '@angular/core';
import {administrationapiinspectorService} from "../services/administrationapiinspector.service";

/**
 * renders a table for the responses
 */
@Component({
    selector: 'administration-api-inspector-method-responses',
    templateUrl: '../templates/administrationapiinspectormethodresponses.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class AdministrationapiinspectorMethodResponses implements OnChanges {

    /**
     * the responses
     *
     * @private
     */
    public response: any[];

    /**
     * the api method as input
     *
     * @private
     */
    @Input() public apimethod: any;


    constructor(
        public apiinspector: administrationapiinspectorService
    ) {
    }

    public ngOnChanges() {
       this.response = this.apiinspector.getMethodResponses(this.apimethod.route,this.apimethod.method);
    }

}
