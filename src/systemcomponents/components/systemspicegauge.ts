/**
 * @module SystemComponents
 */
import {ChangeDetectionStrategy, Component, computed, effect, inject, input, signal, untracked} from '@angular/core';
import {SpiceGaugeRangeI} from "../interfaces/systemcomponents.interfaces";
import {SystemAnimationService} from "../services/systemanimation.service";

/**
 * renders a value on a scale as an svg gauge with up to three colorized ranges
 */
@Component({
    selector: 'system-spice-gauge',
    templateUrl: '../templates/systemspicegauge.html',
    providers: [SystemAnimationService],
    changeDetection: ChangeDetectionStrategy.OnPush,
    host: {
        style: 'display:block;height:100%'
    },
    standalone: false
})
export class SystemSpiceGauge {

    /**
     * the lower end of the scale
     */
    public min = input<number>(0);
    /**
     * the upper end of the scale
     */
    public max = input<number>(100);
    /**
     * the value the needle points at, without it neither needle nor value are rendered
     */
    public value = input<number>();
    /**
     * the range of the scale rendered in the error color
     */
    public red = input<SpiceGaugeRangeI>();
    /**
     * the range of the scale rendered in the warning color
     */
    public yellow = input<SpiceGaugeRangeI>();
    /**
     * the range of the scale rendered in the success color
     */
    public green = input<SpiceGaugeRangeI>();
    /**
     * any number of further ranges, each in its own color, for a scale divided into more than the three traffic light ranges
     */
    public additionalRanges = input<SpiceGaugeRangeI[]>([]);
    /**
     * the unit rendered behind the value below the needle
     */
    public unit = input<string>('');
    /**
     * the number of decimals the value below the needle is rounded to
     */
    public precision = input<number>(0);
    /**
     * set to true to render the gauge without the value below the needle
     */
    public hideValue = input<boolean>(false);
    /**
     * a text rendered below the needle in place of the value, e.g. a placeholder when the value has no meaning
     */
    public valueText = input<string>();
    /**
     * an optional padding around the gauge
     */
    public padding = input<'none' | 'xx-small' | 'x-small' | 'small' | 'medium'>('small');
    /**
     * the milliseconds the needle takes to turn from the lower end of the scale to the value, zero renders it without animation
     */
    public animationDuration = input<number>(1000);
    /**
     * true while the value is loaded: all ranges are drawn in grey like a stencil, the needle stands at the lower end of the scale and --- replaces the value; once it turns false the needle turns up to the value and the value counts up, a later value change moves needle and value on from where they stand
     */
    public loading = input<boolean>(false);

    /**
     * the horizontal center of the dial in the coordinate system of the svg
     */
    public readonly CENTER_X = 50;
    /**
     * the vertical center of the dial in the coordinate system of the svg
     */
    public readonly CENTER_Y = 50;
    /**
     * the radius the dial is drawn on
     */
    public readonly RADIUS = 36;
    /**
     * the thickness of the dial
     */
    public readonly STROKE_WIDTH = 10;
    /**
     * the angle of the lower end of the scale, measured clockwise from twelve o'clock
     */
    public readonly START_ANGLE = -105;
    /**
     * the angle of the upper end of the scale, measured clockwise from twelve o'clock
     */
    public readonly END_ANGLE = 105;
    /**
     * the vertical position the needle points at when it stands at twelve o'clock
     */
    public readonly NEEDLE_TIP_Y = 22;
    /**
     * the thickness of the needle
     */
    public readonly NEEDLE_WIDTH = 3;
    /**
     * the radius of the hub the needle turns around
     */
    public readonly HUB_RADIUS = 4;
    /**
     * the baseline of the value rendered below the needle
     */
    public readonly VALUE_BASELINE_Y = 71;
    /**
     * the font size of the value rendered below the needle
     */
    public readonly VALUE_FONT_SIZE = 13;
    /**
     * the radius of the outer edge of the dial, the dial sweeps past three and nine o'clock so this is its widest point too
     */
    public readonly OUTER_RADIUS = this.RADIUS + this.STROKE_WIDTH / 2;
    /**
     * the lowest point of the dial
     */
    public readonly DIAL_BOTTOM_Y = this.CENTER_Y - this.OUTER_RADIUS * Math.cos(this.END_ANGLE * Math.PI / 180);
    /**
     * the angular gap that separates two neighboring ranges from each other
     */
    public readonly RANGE_GAP_ANGLE = 2.5;
    /**
     * the color of a range that is not colorized by the caller
     */
    public readonly RANGE_COLORS = {
        red: 'var(--slds-g-color-error-base-40, #ea001e)',
        yellow: 'var(--slds-g-color-warning-base-60, #fe9339)',
        green: 'var(--slds-g-color-success-base-50, #2e844a)'
    };

    /**
     * the color of every range while the gauge is loading
     */
    public readonly LOADING_COLOR = 'var(--slds-g-color-neutral-base-80, #c9c9c9)';

    /**
     * true when a value to point at has been passed in, or the gauge is loading and points at the lower end of the scale
     */
    public hasValue = computed<boolean>(() => this.loading() || (this.value() != null && !isNaN(this.value())));

    /**
     * the padding class for the container
     */
    public paddingClass = computed<string>(() => `slds-p-around_${this.padding()}`);

    /**
     * the value with its unit as rendered below the needle
     */
    public valueLabel = computed<string>(() => {
        if (this.loading()) return '---';
        return this.valueText() ?? (this.hasValue() ? `${this.displayedValue().toFixed(this.precision())}${this.unit()}` : '');
    });

    /**
     * the value as it counts from the value the animation started at to the new one, the lower end of the scale while it is loading
     */
    private displayedValue = computed<number>(() => {
        if (this.loading() || this.toValue() == null) return this.min();
        const from = this.fromValue() ?? this.min();

        return from + (this.toValue() - from) * this.animation.progress();
    });

    /**
     * the viewbox of the svg, tight around the dial so it stays centered in whatever box it is rendered in
     */
    public viewBox = computed<string>(() => {
        const bottom = this.hideValue() || !this.hasValue() ? this.DIAL_BOTTOM_Y : this.VALUE_BASELINE_Y + this.VALUE_FONT_SIZE / 4;
        const top = this.CENTER_Y - this.OUTER_RADIUS;

        return `${this.CENTER_X - this.OUTER_RADIUS} ${top} ${this.OUTER_RADIUS * 2} ${(bottom - top).toFixed(2)}`;
    });

    /**
     * the ranges clamped to the scale, dropping the ones that do not cover a part of it
     */
    private scaleRanges = computed<{from: number, to: number, color: string}[]>(() => {
        return [
            {range: this.red(), color: this.RANGE_COLORS.red},
            {range: this.yellow(), color: this.RANGE_COLORS.yellow},
            {range: this.green(), color: this.RANGE_COLORS.green},
            // a further range without a color of its own is drawn in the color of the green one
            ...(this.additionalRanges() ?? []).map(range => ({range, color: this.RANGE_COLORS.green}))
        ]
            .filter(definition => !!definition.range)
            .map(definition => ({
                from: Math.max(definition.range.from ?? this.min(), this.min()),
                to: Math.min(definition.range.to ?? this.max(), this.max()),
                color: definition.range.color ?? definition.color
            }))
            .filter(range => range.to > range.from);
    });

    /**
     * the paths and colors of all ranges, shortened at every boundary they share with another range so a gap stays open between them
     */
    public ranges = computed<{path: string, color: string}[]>(() => {
        return this.scaleRanges()
            .map(range => ({
                fromAngle: this.valueToAngle(range.from) + (range.from > this.min() ? this.RANGE_GAP_ANGLE / 2 : 0),
                toAngle: this.valueToAngle(range.to) - (range.to < this.max() ? this.RANGE_GAP_ANGLE / 2 : 0),
                color: range.color
            }))
            .filter(range => range.toAngle > range.fromAngle)
            .map(range => ({path: this.arcPath(range.fromAngle, range.toAngle), color: this.loading() ? this.LOADING_COLOR : range.color}));
    });

    /**
     * the paths of the parts of the dial no range covers, the gaps between the ranges stay uncovered on purpose
     */
    public trackPaths = computed<string[]>(() => {
        const paths: string[] = [];
        let cursor = this.min();

        for (const range of [...this.scaleRanges()].sort((first, second) => first.from - second.from)) {
            if (range.from > cursor) paths.push(this.arcPath(this.valueToAngle(cursor), this.valueToAngle(range.from)));
            cursor = Math.max(cursor, range.to);
        }

        if (cursor < this.max()) paths.push(this.arcPath(this.valueToAngle(cursor), this.valueToAngle(this.max())));

        return paths;
    });

    /**
     * the rotation that turns the needle from twelve o'clock to the angle it currently stands at
     */
    public needleTransform = computed<string>(() => `rotate(${this.needleAngle().toFixed(2)} ${this.CENTER_X} ${this.CENTER_Y})`);

    /**
     * the angle the needle currently stands at, turning from the value the animation started at to the new one
     */
    private needleAngle = computed<number>(() => {
        if (this.loading() || this.toValue() == null) return this.START_ANGLE;
        const from = this.valueToAngle(this.fromValue() ?? this.min());

        return from + (this.valueToAngle(this.toValue()) - from) * this.animation.progress();
    });

    /**
     * the animation turning the needle to the value
     */
    private animation = inject(SystemAnimationService);

    /**
     * the value the running animation started at, unset to start at the lower end of the scale
     */
    private fromValue = signal<number>(undefined);

    /**
     * the value the running animation moves to
     */
    private toValue = signal<number>(undefined);

    constructor() {
        // move needle and value from where they stand to every new value, from the lower end of the scale after loading, a repeated emission of the same value does not restart the animation
        effect(() => {
            const value = this.value();
            const isLoading = this.loading();

            untracked(() => {
                if (isLoading) {
                    this.fromValue.set(undefined);
                    this.toValue.set(undefined);
                    return;
                }
                if (value == null || isNaN(value) || value == this.toValue()) return;

                this.fromValue.set(this.toValue() == null ? undefined : this.displayedValue());
                this.toValue.set(value);
                this.animation.start(this.animationDuration());
            });
        });
    }

    /**
     * the angle the given value stands at, values outside the scale are pinned to its ends
     * @param value
     */
    private valueToAngle(value: number): number {
        const scale = this.max() - this.min();
        const fraction = scale > 0 ? (value - this.min()) / scale : 0;

        return this.START_ANGLE + Math.min(Math.max(fraction, 0), 1) * (this.END_ANGLE - this.START_ANGLE);
    }

    /**
     * the point on the dial at the given angle
     * @param angle
     */
    private pointOnDial(angle: number): {x: number, y: number} {
        const radians = angle * Math.PI / 180;

        return {
            x: this.CENTER_X + this.RADIUS * Math.sin(radians),
            y: this.CENTER_Y - this.RADIUS * Math.cos(radians)
        };
    }

    /**
     * the svg path of the section of the dial between the two given angles
     * @param fromAngle
     * @param toAngle
     */
    private arcPath(fromAngle: number, toAngle: number): string {
        const start = this.pointOnDial(fromAngle);
        const end = this.pointOnDial(toAngle);
        const largeArc = toAngle - fromAngle > 180 ? 1 : 0;

        return `M ${start.x.toFixed(2)} ${start.y.toFixed(2)} A ${this.RADIUS} ${this.RADIUS} 0 ${largeArc} 1 ${end.x.toFixed(2)} ${end.y.toFixed(2)}`;
    }
}
