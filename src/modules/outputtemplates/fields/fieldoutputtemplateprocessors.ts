/**
 * @module ObjectFields
 */
import {Component, inject, ChangeDetectionStrategy} from '@angular/core';

import {backend} from "../../../services/backend.service";

import {fieldEnum} from "../../../objectfields/components/fieldenum";

@Component({
    selector: 'field-output-template-processors',
    templateUrl: '../../../objectfields/templates/fieldenum.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldOutputTemplateProcessors extends fieldEnum  {

    /**
     * reference to backend service
     * @private
     */
    private backend = inject(backend);

    public getOptions() {
        this.backend.getRequest('module/OutputTemplates/postprocessors/all').subscribe({
            next: (pp) => {
                pp.forEach(p => {
                    this.options.push({
                        value: p,
                        display: p,
                        status: "a"
                    })
                })
            }
        })
    }
}
