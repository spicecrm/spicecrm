/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, computed, input, signal} from '@angular/core';
import {GenerativeAIAssistantIconConfigI} from '../interfaces/generativeaiassistant.interfaces';

/**
 * the SpiceCRM AI Assistant brand mark - "tile" is the full gradient app-icon tile (used in the
 * dashlet header), "mark" is the plain red glyph on a transparent background (used for the
 * assistant's chat avatar, where the SLDS avatar frame already provides the circular background).
 * Each rendered instance gets its own gradient/id suffix so multiple copies on the same page (one
 * avatar per assistant chat message) never collide.
 */
@Component({
    selector: 'generative-ai-assistant-icon',
    host: {
        'class': 'slds-grid'
    },
    templateUrl: '../templates/generativeaiassistanticon.html',
    standalone: false
})
export class GenerativeAIAssistantIcon {

    /**
     * full gradient tile, the plain red glyph, or the plain white glyph for a dark background
     */
    public variant = input<'tile' | 'mark' | 'inverse'>('tile');

    /**
     * width and height of the icon
     */
    public size = input<string>('24px');

    /**
     * the variant of the componentconfig, set when the icon is rendered dynamically
     */
    private configVariant = signal<GenerativeAIAssistantIconConfigI['variant'] | undefined>(undefined);

    /**
     * the variant of the componentconfig, else of the input
     */
    public displayVariant = computed<'tile' | 'mark' | 'inverse'>(() => this.configVariant() ?? this.variant());

    /**
     * the fill color of the plain glyph
     */
    public glyphColor = computed<string>(() => this.displayVariant() === 'inverse' ? '#FFFFFF' : '#F72121');

    /**
     * number of rendered icons, used for unique gradient ids
     */
    private static instanceCount: number = 0;

    /**
     * unique id suffix of the gradients of this instance
     */
    public readonly uid: string = 'scai' + (GenerativeAIAssistantIcon.instanceCount++);

    /**
     * sets the componentconfig, used when the icon is rendered dynamically
     * @param config
     */
    set componentconfig(config: GenerativeAIAssistantIconConfigI) {
        this.configVariant.set(config?.variant);
    }
}
