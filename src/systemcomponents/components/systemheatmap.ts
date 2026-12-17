/**
 * @module SystemComponents
 */
import {Component, computed, effect, inject, input, signal, untracked} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {SystemAnimationService} from '../services/systemanimation.service';
import {SystemHeatmapCellRowI, SystemHeatmapRowI} from '../interfaces/systemcomponents.interfaces';

/**
 * a heatmap that colors every cell of a grid of rows and columns in one of the steps of the sys_heatmap_colors validation by its share of the largest value; while loading it shows grey stencil cells and once loaded the cells run up through the color steps to their own
 */
@Component({
    selector: 'system-heatmap',
    templateUrl: '../templates/systemheatmap.html',
    providers: [SystemAnimationService],
    standalone: false
})
export class SystemHeatmap {

    /**
     * the labels of the columns, shown below the grid
     */
    public columns = input.required<string[]>();

    /**
     * the rows with their label and one value per column
     */
    public rows = input.required<SystemHeatmapRowI[]>();

    /**
     * true while the values are loaded: the cells of the given rows, or of stencil rows when none are known yet, are drawn grey; once it turns false the cells run up through the color steps to their own
     */
    public loading = input<boolean>(false);

    /**
     * the number of stencil rows drawn while loading when no rows are known yet
     */
    public stencilRows = input<number>(3);

    /**
     * the milliseconds the cells take to run up through the color steps once loaded
     */
    public animationDuration = input<number>(1000);

    /**
     * the colors of the steps when the sys_heatmap_colors validation holds none, from the lowest to the highest value
     */
    private static readonly DEFAULT_COLORS = ['#dbe9f6', '#bad6eb', '#95c4e0', '#6aaed6', '#4a98c9', '#2e7ebc', '#1964aa', '#0b4d94', '#08397a', '#06265c'];

    /**
     * the metadata, for the colors of the sys_heatmap_colors validation
     */
    private metadata = inject(metadata);

    /**
     * the colors of the steps from the lowest to the highest value: the colored values of the sys_heatmap_colors validation in their order, one step per value
     */
    private stepColors: string[] = SystemHeatmap.loadStepColors(this.metadata);

    /**
     * the color of a cell while loading
     */
    private readonly STENCIL_COLOR = 'var(--slds-g-color-neutral-base-90, #e5e5e5)';

    /**
     * the color of a cell without a value
     */
    private readonly EMPTY_COLOR = 'var(--slds-g-color-surface-container-2, #f3f3f3)';

    /**
     * the animation running the cells up through the color steps
     */
    private animation = inject(SystemAnimationService);

    /**
     * true once the cells animate in after loading, the cells show their own color at once otherwise
     */
    private isAnimated = signal<boolean>(false);

    /**
     * runs the cells up through the color steps whenever loading ends
     */
    constructor() {
        let wasLoading = false;
        effect(() => {
            const isLoading = this.loading();
            untracked(() => {
                if (wasLoading && !isLoading) {
                    this.isAnimated.set(true);
                    this.animation.start(this.animationDuration());
                }
                wasLoading = isLoading;
            });
        });
    }

    /**
     * the rows with the background and the tooltip of every cell, a cell without a value left neutral
     */
    public cellRows = computed<SystemHeatmapCellRowI[]>(() => {
        if (this.loading()) return this.buildStencilRows();

        const max = Math.max(0, ...this.rows().flatMap(row => row.values));
        const progress = this.isAnimated() ? this.animation.progress() : 1;

        return this.rows().map((row, rowIndex) => ({
            key: `${rowIndex}`,
            label: row.label,
            isStencil: false,
            cells: this.columns().map((column, index) => {
                const value = row.values[index] ?? 0;
                return {
                    key: column,
                    background: value > 0 && max > 0 ? this.stepColors[Math.round(this.getStepIndex(value / max) * progress)] : this.EMPTY_COLOR,
                    title: `${row.label} ${column}: ${value}`
                };
            })
        }));
    });

    /**
     * the grid columns: the row labels as wide as they need, the cells sharing the rest
     */
    public gridColumns = computed<string>(() => `max-content repeat(${this.columns().length}, minmax(0, 1fr))`);

    /**
     * the grey rows drawn while loading: the given rows with their labels, or stencil rows without labels when none are known yet
     */
    private buildStencilRows(): SystemHeatmapCellRowI[] {
        const rows = this.rows().length > 0
            ? this.rows().map((row, index) => ({key: `${index}`, label: row.label, isStencil: false}))
            : Array.from({length: this.stencilRows()}, (_, index) => ({key: `stencil${index}`, label: '', isStencil: true}));

        return rows.map(row => ({...row, cells: this.columns().map(column => ({key: column, background: this.STENCIL_COLOR, title: ''}))}));
    }

    /**
     * the index of the color step a share of the largest value falls into, the lowest step for the smallest values and the highest for the largest
     * @param share the value divided by the largest value, above 0 and at most 1
     */
    private getStepIndex(share: number): number {
        return SystemHeatmap.getStepIndex(share, this.stepColors.length);
    }

    /**
     * the index of the color step a share of the largest value falls into out of the given number of steps, the lowest step for the smallest values and the highest for the largest
     * @param share the value divided by the largest value, above 0 and at most 1
     * @param steps the number of color steps
     */
    public static getStepIndex(share: number, steps: number): number {
        return Math.min(steps - 1, Math.max(0, Math.ceil(share * steps) - 1));
    }

    /**
     * reads the colors of the steps from the values of the sys_heatmap_colors validation ordered by their sequence, the default colors when it has no colored values
     * @param metadataService the metadata holding the validation values
     */
    public static loadStepColors(metadataService: metadata): string[] {
        const colors = Object.values(metadataService.getDomainValidationValues('sys_heatmap_colors') ?? {})
            .filter(value => value.status != 'i' && !!value.color)
            .sort((one, other) => (one.sequence ?? 0) - (other.sequence ?? 0))
            .map(value => value.color);

        return colors.length > 0 ? colors : SystemHeatmap.DEFAULT_COLORS;
    }
}
