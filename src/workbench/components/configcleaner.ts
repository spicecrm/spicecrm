/**
 * @module WorkbenchModule
 */
import {
  Component,
  ChangeDetectionStrategy
} from '@angular/core';
import {modelutilities} from '../../services/modelutilities.service';
import {backend} from '../../services/backend.service';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';

@Component({
    selector: 'config-cleaner',
    templateUrl: '../templates/configcleaner.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ConfigCleaner
{
    results: {
        checks: any[],
        total_checks: number,
        total_records: number
    } = {
        checks: [],
        total_checks: 0,
        total_records: 0
    };
    is_loading = false;

    constructor(
        public backend: backend,
        public metadata: metadata,
        public language: language,
        public utils: modelutilities,
    ){

    }

    diagnose(type:string)
    {
        this.results = {
            checks: [],
            total_checks: 0,
            total_records: 0
        };
        this.is_loading = true;
        this.backend.getRequest(`admin/cleanup/configs/check/${type}`).subscribe(
            res => {
                this.results = res;
                this.is_loading = false;
            }
        );
    }

}
