/**
 * @module SystemComponents
 */
import {ChangeDetectionStrategy, Component, inject} from '@angular/core';
import {loader} from '../../services/loader.service';


/**
 * displays the loader progress
 */
@Component({
    selector: 'system-loader-progress',
    templateUrl: '../templates/systemloaderprogress.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SystemLoaderProgress {
    /**
     * the loader service providing the progress and active loader signals
     */
    public loader: loader = inject(loader);
}
