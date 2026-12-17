/**
 * @module SystemComponents
 */
import {Component, computed, ElementRef, input, signal, viewChild} from '@angular/core';
import {ngModelProvider, SystemInputGeneric} from './systeminputgeneric';
import {SystemDropdownTriggerDirective} from '../../directives/directives/systemdropdowntrigger';
import {SystemColorHsbI, SystemColorRgbI} from '../interfaces/systemcomponents.interfaces';

/**
 * ngModel two way binding component - SLDS color picker with a palette of predefined colors and a custom range, the value is a css color, a picked one as #rrggbb
 */
@Component({
    selector: 'system-input-color',
    templateUrl: '../templates/systeminputcolor.html',
    providers: [ngModelProvider(SystemInputColor)],
    standalone: false
})
export class SystemInputColor extends SystemInputGeneric<string> {

    /**
     * marks the input as edited
     */
    public isedited = input<boolean>(false);

    /**
     * the predefined colors, rows of seven from light to dark
     */
    public readonly colorPalette: string[] = [
        '#e3abec', '#c2dbf7', '#9fd6ff', '#9de7da', '#9df0c0', '#fff099', '#fed49a',
        '#d073e0', '#86baf3', '#5ebbff', '#44d8be', '#3be282', '#ffe654', '#ffb758',
        '#bd35bd', '#5779c1', '#5ebbff', '#00aea9', '#3cba4c', '#f5bc25', '#f99221',
        '#580d8c', '#001970', '#0a2399', '#0b7477', '#0b6b50', '#b67e11', '#b85d0d',
    ];

    /**
     * the tab shown in the selector, the palette or the custom range
     */
    public activeTab = signal<'default' | 'custom'>('default');

    /**
     * the color picked in the open selector, taken over as value with done only
     */
    public workingColor = signal<string>('');

    /**
     * the working color as hue, saturation and brightness, the state of the custom range
     */
    public hsb = signal<SystemColorHsbI>({hue: 0, saturation: 0, brightness: 100});

    /**
     * the working color as red, green and blue channels
     */
    public rgb = computed<SystemColorRgbI>(() => this.hsbToRgb(this.hsb()));

    /**
     * the pure color of the current hue, the background of the custom range
     */
    public hueColor = computed<string>(() => `hsl(${this.hsb().hue}, 100%, 50%)`);

    /**
     * the trigger the selector is opened and closed with
     */
    private trigger = viewChild(SystemDropdownTriggerDirective);

    /**
     * the saturation and brightness range the pointer picks on
     */
    private range = viewChild<ElementRef<HTMLElement>>('range');

    /**
     * starts a selection from the current value, called when the selector opens
     */
    public startSelection(): void {
        const color = this.normalizeHex(this.value()) ?? '';
        this.workingColor.set(color);
        this.hsb.set(color ? this.rgbToHsb(this.hexToRgb(color)) : {hue: 0, saturation: 0, brightness: 100});
        this.activeTab.set('default');
    }

    /**
     * takes a color of the palette as value and closes the selector
     * @param color
     */
    public selectSwatch(color: string): void {
        this.setWorkingColor(color);
        this.done();
    }

    /**
     * changes the hue of the working color
     * @param hue
     */
    public setHue(hue: number): void {
        this.applyHsb({...this.hsb(), hue: +hue});
    }

    /**
     * starts picking saturation and brightness on the range and follows the pointer while it is pressed
     * @param event
     */
    public startRangePick(event: PointerEvent): void {
        this.range()?.nativeElement.setPointerCapture?.(event.pointerId);
        this.pickOnRange(event);
    }

    /**
     * follows the pointer on the range while it is pressed
     * @param event
     */
    public moveRangePick(event: PointerEvent): void {
        if (event.buttons !== 1) return;
        this.pickOnRange(event);
    }

    /**
     * moves the range indicator with the arrow keys, one percent per key press
     * @param event
     */
    public moveRangeByKey(event: KeyboardEvent): void {
        const steps: Record<string, [number, number]> = {ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, 1], ArrowDown: [0, -1]};
        const step = steps[event.key];
        if (!step) return;

        event.preventDefault();
        const hsb = this.hsb();
        this.applyHsb({...hsb, saturation: this.clamp(hsb.saturation + step[0], 100), brightness: this.clamp(hsb.brightness + step[1], 100)});
    }

    /**
     * takes a typed hex value as working color when it is a valid one
     * @param hex
     */
    public setHex(hex: string): void {
        const color = this.normalizeHex(hex);
        if (color) this.setWorkingColor(color);
    }

    /**
     * changes one channel of the working color
     * @param channel
     * @param value
     */
    public setChannel(channel: keyof SystemColorRgbI, value: string): void {
        const channelValue = parseInt(value, 10);
        if (isNaN(channelValue)) return;

        const rgb = {...this.rgb(), [channel]: this.clamp(channelValue, 255)};
        this.setWorkingColor(this.rgbToHex(rgb));
    }

    /**
     * takes the working color as value and closes the selector
     */
    public done(): void {
        if (this.workingColor()) this.setValue(this.workingColor());
        this.trigger()?.close();
    }

    /**
     * closes the selector without changing the value
     */
    public cancel(): void {
        this.trigger()?.close();
    }

    /**
     * takes the saturation and brightness at the pointer position on the range
     * @param event
     */
    private pickOnRange(event: PointerEvent): void {
        const rect = this.range()?.nativeElement.getBoundingClientRect();
        if (!rect?.width || !rect?.height) return;

        const saturation = this.clamp(Math.round((event.clientX - rect.left) / rect.width * 100), 100);
        const brightness = this.clamp(Math.round(100 - (event.clientY - rect.top) / rect.height * 100), 100);
        this.applyHsb({...this.hsb(), saturation, brightness});
    }

    /**
     * makes a hex color the working color and moves the custom range to it
     * @param color
     */
    private setWorkingColor(color: string): void {
        this.workingColor.set(color);
        this.hsb.set(this.rgbToHsb(this.hexToRgb(color)));
    }

    /**
     * takes hue, saturation and brightness as working color, they are kept as they are so the hue survives a gray
     * @param hsb
     */
    private applyHsb(hsb: SystemColorHsbI): void {
        this.hsb.set(hsb);
        this.workingColor.set(this.rgbToHex(this.hsbToRgb(hsb)));
    }

    /**
     * returns a color as lowercase #rrggbb, undefined if it is not a hex color
     * @param color
     */
    private normalizeHex(color: string): string | undefined {
        const match = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/i.exec((color ?? '').trim());
        if (!match) return undefined;

        const hex = match[1].length == 3 ? match[1].split('').map(digit => digit + digit).join('') : match[1];
        return '#' + hex.toLowerCase();
    }

    /**
     * splits #rrggbb into its channels
     * @param hex
     */
    private hexToRgb(hex: string): SystemColorRgbI {
        return {red: parseInt(hex.substring(1, 3), 16), green: parseInt(hex.substring(3, 5), 16), blue: parseInt(hex.substring(5, 7), 16)};
    }

    /**
     * joins the channels to #rrggbb
     * @param rgb
     */
    private rgbToHex(rgb: SystemColorRgbI): string {
        return '#' + [rgb.red, rgb.green, rgb.blue].map(channel => channel.toString(16).padStart(2, '0')).join('');
    }

    /**
     * converts hue, saturation and brightness to channels
     * @param hsb
     */
    private hsbToRgb(hsb: SystemColorHsbI): SystemColorRgbI {
        const saturation = hsb.saturation / 100;
        const brightness = hsb.brightness / 100;
        const channel = (offset: number) => {
            const position = (offset + hsb.hue / 60) % 6;
            return Math.round((brightness - brightness * saturation * Math.max(0, Math.min(position, 4 - position, 1))) * 255);
        };

        return {red: channel(5), green: channel(3), blue: channel(1)};
    }

    /**
     * converts channels to hue, saturation and brightness
     * @param rgb
     */
    private rgbToHsb(rgb: SystemColorRgbI): SystemColorHsbI {
        const red = rgb.red / 255, green = rgb.green / 255, blue = rgb.blue / 255;
        const max = Math.max(red, green, blue);
        const delta = max - Math.min(red, green, blue);

        let hue = 0;
        if (delta) {
            if (max == red) hue = ((green - blue) / delta) % 6;
            else if (max == green) hue = (blue - red) / delta + 2;
            else hue = (red - green) / delta + 4;
        }

        return {
            hue: Math.round((hue * 60 + 360) % 360),
            saturation: Math.round(max ? delta / max * 100 : 0),
            brightness: Math.round(max * 100)
        };
    }

    /**
     * limits a number to the range from 0 to the given maximum
     * @param value
     * @param max
     */
    private clamp(value: number, max: number): number {
        return Math.min(max, Math.max(0, value));
    }
}
