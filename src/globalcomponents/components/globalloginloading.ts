/**
 * @module GlobalComponents
 */
import {
  Component,
  ChangeDetectionStrategy,
  computed,
  inject,
  Signal
} from '@angular/core';
import {SldsService} from '../../services/slds.service';


/**
 * the login component that is rendered on the login screen and prompts for usrname and password resp offers alternative login methods
 */
@Component({
    selector: 'global-login-loading',
    templateUrl: '../templates/globalloginloading.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class GlobalLoginLoading {

    /**
     * tells which colour scheme the application renders in
     */
    private slds = inject(SldsService);

    /**
     * the loader image of the active colour scheme, loaderimagedark falls back to the light file
     */
    public imageUrl: Signal<string> = computed(() => this.slds.isDark() ? './config/loaderimagedark' : './config/loaderimage');
}
