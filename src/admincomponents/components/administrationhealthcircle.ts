/**
 * @module AdminComponentsModule
 */
import {ChangeDetectionStrategy, Component, computed, input} from '@angular/core';
import {SystemStatsHealthI} from '../interfaces/admincomponents.interfaces';

/**
 * the SLDS theme a health circle is rendered in per reported status
 */
const HEALTH_THEMES: {[status in SystemStatsHealthI['status']]: string} = {
    green: 'slds-theme_success',
    yellow: 'slds-theme_warning',
    red: 'slds-theme_error'
};

/**
 * the SLDS theme a health circle is rendered in while no health has been reported
 */
const UNKNOWN_HEALTH_THEME: string = 'slds-theme_shade';

/**
 * renders the health a storage layer reported as a colored circle, with its errors and warnings as the tooltip
 */
@Component({
    selector: 'administration-health-circle',
    templateUrl: '../templates/administrationhealthcircle.html',
    host: {
        'class': 'slds-no-flex'
    },
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class AdministrationHealthCircle {

    /**
     * the health as the health check of the storage layer reported it
     */
    public health = input<SystemStatsHealthI>();

    /**
     * the SLDS theme class the circle is painted with
     */
    public theme = computed(() => HEALTH_THEMES[this.health()?.status] ?? UNKNOWN_HEALTH_THEME);

    /**
     * the errors and warnings behind the reported health, falling back to the status itself
     */
    public messages = computed(() => [...(this.health()?.errors ?? []), ...(this.health()?.warnings ?? [])].join('\n') || this.health()?.status || '');
}
