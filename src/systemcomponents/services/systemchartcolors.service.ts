import {Injectable, inject, signal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {configurationService} from '../../services/configuration.service';
import {SPICE_CHART_DEFAULT_COLORS} from '../../include/spicecharts/spicechartcolors';

/**
 * serves the colors the spice charts render their values in, as configured in the chart colors of the system assets
 */
@Injectable({providedIn: 'root'})
export class SystemChartColorsService {

    /**
     * the colors used as long as none are configured in the system assets
     */
    public readonly DEFAULT_COLORS = SPICE_CHART_DEFAULT_COLORS;

    /**
     * the shades of grey the charts draw their placeholder values in while loading
     */
    public readonly LOADING_COLORS = ['var(--slds-g-color-neutral-base-90, #e5e5e5)', 'var(--slds-g-color-neutral-base-80, #c9c9c9)', 'var(--slds-g-color-neutral-base-70, #aeaeae)'];

    /**
     * the colors the charts render their values in
     */
    public colors = signal<string[]>(this.DEFAULT_COLORS);

    /**
     * the configuration service holding the system assets the colors are configured in
     */
    private configuration = inject(configurationService);

    constructor() {
        // the assets carry the configured colors, they are read again whenever they are loaded or an administrator saves them
        this.configuration.loaded$.pipe(takeUntilDestroyed()).subscribe(() => this.colors.set(this.readColors()));
    }

    /**
     * the color at the given position, starting over at the first one when more colors are asked for than are set
     * @param index
     */
    public colorAt(index: number): string {
        return this.colors()[index % this.colors().length];
    }

    /**
     * the colors set as chart colors in the system assets, in the order of the number their name carries, the default colors when none are set
     */
    private readColors(): string[] {
        const asset = this.configuration.getAsset('chartcolors');

        if (!asset) return this.DEFAULT_COLORS;

        const colors: {[name: string]: string} = JSON.parse(asset);
        const configured = Object.keys(colors)
            .sort((one, other) => this.colorNumber(one) - this.colorNumber(other))
            .map(name => colors[name])
            .filter(color => !!color);

        return configured.length > 0 ? configured : this.DEFAULT_COLORS;
    }

    /**
     * the number a chart color carries in its name, keeping the configured colors in the order they are set in
     * @param name
     */
    private colorNumber(name: string): number {
        return Number(name.replace(/\D/g, ''));
    }
}
