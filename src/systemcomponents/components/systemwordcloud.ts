/**
 * @module SystemComponents
 */
import {Component, computed, inject, input, output} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {SystemHeatmap} from './systemheatmap';
import {SystemWordCloudItemI, SystemWordCloudWordI} from '../interfaces/systemcomponents.interfaces';

/**
 * a word cloud that sizes and colors every word by its share of the largest weight, the heaviest words in the middle, and emits the word clicked
 */
@Component({
    selector: 'system-word-cloud',
    templateUrl: '../templates/systemwordcloud.html',
    standalone: false
})
export class SystemWordCloud {

    /**
     * the words with their weight
     */
    public items = input.required<SystemWordCloudItemI[]>();

    /**
     * the font size in px of the lightest word
     */
    public minFontSize = input<number>(12);

    /**
     * the font size in px of the heaviest word
     */
    public maxFontSize = input<number>(32);

    /**
     * emits the word clicked
     */
    public select$ = output<SystemWordCloudItemI>();

    /**
     * the metadata, for the color steps of the heatmap
     */
    private metadata = inject(metadata);

    /**
     * the colors the words are drawn in from the lightest to the heaviest: the darker half of the heatmap steps, the lighter ones are not readable as text
     */
    private colors: string[] = this.loadColors();

    /**
     * the words as they are drawn, ordered so the heaviest stand in the middle
     */
    public words = computed<SystemWordCloudWordI[]>(() => {
        const items = this.items() ?? [];
        const maxWeight = Math.max(0, ...items.map(item => item.weight));
        const hasActive = items.some(item => item.isActive);

        const words = items.map(item => this.buildWord(item, maxWeight > 0 ? item.weight / maxWeight : 0, hasActive));

        return this.orderFromMiddle(words.sort((one, other) => other.item.weight - one.item.weight));
    });

    /**
     * builds how one word is drawn from its share of the largest weight
     * @param item
     * @param share the weight divided by the largest weight, 0 to 1
     * @param hasActive true when any word is selected
     */
    private buildWord(item: SystemWordCloudItemI, share: number, hasActive: boolean): SystemWordCloudWordI {
        return {
            item,
            fontSize: Math.round(this.minFontSize() + (this.maxFontSize() - this.minFontSize()) * Math.sqrt(share)),
            color: this.colors[SystemHeatmap.getStepIndex(Math.max(share, Number.EPSILON), this.colors.length)],
            opacity: hasActive && !item.isActive ? 0.5 : 1,
            title: `${item.label} (${item.weight})`
        };
    }

    /**
     * orders words sorted from the heaviest so the heaviest stands in the middle and the others alternate to its right and left
     * @param sortedWords
     */
    private orderFromMiddle(sortedWords: SystemWordCloudWordI[]): SystemWordCloudWordI[] {
        const ordered: SystemWordCloudWordI[] = [];
        sortedWords.forEach((word, index) => index % 2 == 0 ? ordered.push(word) : ordered.unshift(word));
        return ordered;
    }

    /**
     * reads the heatmap color steps and keeps the darker half
     */
    private loadColors(): string[] {
        const steps = SystemHeatmap.loadStepColors(this.metadata);
        return steps.slice(Math.floor(steps.length / 2));
    }
}
