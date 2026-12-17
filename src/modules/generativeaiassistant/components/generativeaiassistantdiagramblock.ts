/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, effect, ElementRef, inject, input, signal, viewChild} from '@angular/core';
import {DomSanitizer, SafeHtml} from '@angular/platform-browser';
import {firstValueFrom} from 'rxjs';
import {filter} from 'rxjs/operators';
import {SldsService} from '../../../services/slds.service';
import {libloader} from '../../../services/libloader.service';
import {GenerativeAIAssistantDiagramColorsI, GenerativeAIAssistantMermaidI} from '../interfaces/generativeaiassistant.interfaces';

/**
 * the mermaid library, a global the libloader loads from the vendor folder
 */
declare var mermaid: GenerativeAIAssistantMermaidI;

/**
 * a mermaid diagram of an answer of the agents, drawn in the colors of the application and its color scheme; shows the source as code when it can not be drawn
 */
@Component({
    selector: 'generative-ai-assistant-diagram-block',
    templateUrl: '../templates/generativeaiassistantdiagramblock.html',
    host: {
        'class': 'slds-show'
    },
    standalone: false
})
export class GenerativeAIAssistantDiagramBlock {

    /**
     * the mermaid source of the diagram
     */
    public source = input.required<string>();

    /**
     * the drawn diagram, null until it is drawn
     */
    public svg = signal<SafeHtml | null>(null);

    /**
     * true when the source is no valid diagram, the source is shown as code then
     */
    public hasError = signal<boolean>(false);

    /**
     * a hidden element that resolves the color variables of the application into the color values mermaid needs
     */
    private colorProbe = viewChild<ElementRef<HTMLElement>>('colorProbe');

    /**
     * the SLDS service, tells whether the application is dark
     */
    private slds = inject(SldsService);

    /**
     * loads the mermaid library on the first diagram
     */
    private libloader = inject(libloader);

    /**
     * marks the drawn diagram as safe to show
     */
    private sanitizer = inject(DomSanitizer);

    /**
     * the number of diagrams drawn so far, gives each drawing its own element id
     */
    private static drawCount = 0;

    /**
     * draws the diagram again when its source or the color scheme changes; a drawing that is outdated before it finishes is dropped
     */
    private drawEffect = effect(onCleanup => {
        const source = this.source();
        const isDark = this.slds.isDark();
        const probe = this.colorProbe()?.nativeElement;
        if (!probe) return;

        let isOutdated = false;
        onCleanup(() => isOutdated = true);

        this.draw(source, isDark, this.readColors(probe)).then(
            svg => {
                if (isOutdated) return;
                // mermaid sanitizes the diagram itself (securityLevel strict), the Angular sanitizer would remove the svg elements
                this.svg.set(this.sanitizer.bypassSecurityTrustHtml(svg));
                this.hasError.set(false);
            },
            () => {
                if (!isOutdated) this.hasError.set(true);
            }
        );
    });

    /**
     * the svg of the diagram, the mermaid library is loaded on the first diagram only
     * @param source the mermaid source
     * @param isDark lets mermaid derive the shades it computes itself for a dark background
     * @param colors the colors of the application
     */
    private async draw(source: string, isDark: boolean, colors: GenerativeAIAssistantDiagramColorsI): Promise<string> {
        // while the library loads, the libloader answers with the events of all libraries
        const library = await firstValueFrom(this.libloader.loadLib('mermaid').pipe(filter(result => result?.script === 'mermaid')));
        if (!library?.loaded) throw new Error('the mermaid library could not be loaded');

        mermaid.initialize({
            startOnLoad: false,
            securityLevel: 'strict',
            theme: 'base',
            themeVariables: {
                darkMode: isDark,
                fontFamily: colors.fontFamily,
                background: colors.background,
                textColor: colors.text,
                lineColor: colors.line,
                primaryColor: colors.primary,
                primaryBorderColor: colors.primaryBorder,
                primaryTextColor: colors.text,
                secondaryColor: colors.secondary,
                secondaryBorderColor: colors.secondaryBorder,
                secondaryTextColor: colors.text,
                tertiaryColor: colors.background,
                tertiaryBorderColor: colors.border,
                tertiaryTextColor: colors.text,
                clusterBkg: colors.background,
                clusterBorder: colors.border,
                edgeLabelBackground: colors.background,
                noteBkgColor: colors.note,
                noteBorderColor: colors.noteBorder,
                noteTextColor: colors.text,
                actorBkg: colors.primary,
                actorBorder: colors.primaryBorder,
                actorTextColor: colors.text,
                actorLineColor: colors.line,
                activationBkgColor: colors.secondary,
                activationBorderColor: colors.secondaryBorder,
                signalColor: colors.line,
                signalTextColor: colors.text
            }
        });

        return (await mermaid.render(`spice-ai-assistant-diagram-${++GenerativeAIAssistantDiagramBlock.drawCount}`, source)).svg;
    }

    /**
     * the current values of the color variables of the application as rgb, in the color scheme the probe is shown in
     * @param probe the hidden element the variables are resolved on
     */
    private readColors(probe: HTMLElement): GenerativeAIAssistantDiagramColorsI {
        const context = document.createElement('canvas').getContext('2d', {willReadFrequently: true});
        const resolve = (variable: string): string => {
            probe.style.color = `var(${variable})`;
            return this.toRgb(getComputedStyle(probe).color, context);
        };
        // the palette mirrors itself in the dark scheme, where its lightest step is nearly black: fills take a darker step there
        const resolveFill = (palette: string): string => {
            probe.style.color = `light-dark(var(${palette}-95), var(${palette}-80))`;
            return this.toRgb(getComputedStyle(probe).color, context);
        };

        return {
            background: resolve('--color-grey-1'),
            border: resolve('--slds-g-color-border-1'),
            primary: resolveFill('--slds-g-color-brand-base'),
            primaryBorder: resolve('--slds-g-color-brand-base-50'),
            secondary: resolveFill('--slds-g-color-palette-blue'),
            secondaryBorder: resolve('--slds-g-color-palette-blue-50'),
            note: resolveFill('--slds-g-color-palette-teal'),
            noteBorder: resolve('--slds-g-color-palette-teal-50'),
            line: resolve('--color-grey-9'),
            text: resolve('--color-grey-13'),
            fontFamily: getComputedStyle(probe).fontFamily
        };
    }

    /**
     * a computed color as rgb: the theme mixes some colors in oklab, which mermaid can not read, so they are painted on a canvas and read back
     * @param color a computed css color, e.g. rgb(...) or oklab(...)
     * @param context a 2d canvas context to paint on
     */
    private toRgb(color: string, context: CanvasRenderingContext2D | null): string {
        if (!context || color.startsWith('rgb')) return color;

        context.clearRect(0, 0, 1, 1);
        context.fillStyle = color;
        context.fillRect(0, 0, 1, 1);
        const [red, green, blue] = context.getImageData(0, 0, 1, 1).data;

        return `rgb(${red}, ${green}, ${blue})`;
    }
}
