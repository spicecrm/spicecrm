/**
 * @module SpiceCharts
 */
import {SpiceChartLegendLayoutI, SpiceChartLegendPosition, SpiceChartScaleI} from './interfaces/spicecharts.interfaces';

/**
 * the geometry the spice charts share, free of any framework so the server renders the same charts: the scale of the value axis, the paths of smoothed lines and rings, and the layout of the legend
 */
export class SpiceChartGeometry {

    /**
     * the scale of a value axis from the lowest to the highest value, widened to steps of one, two or five times a power of ten and by one more step where a value would end right on the edge of the axis
     * @param lowest
     * @param highest
     * @param tickCount
     */
    public niceScale(lowest: number, highest: number, tickCount: number): SpiceChartScaleI {
        const span = highest - lowest || Math.abs(highest) || 1;
        const magnitude = Math.pow(10, Math.floor(Math.log10(span / tickCount)));
        const normalized = span / tickCount / magnitude;
        const step = (normalized <= 1 ? 1 : normalized <= 2 ? 2 : normalized <= 5 ? 5 : 10) * magnitude;
        const touches = (edge: number, value: number) => Math.abs(edge - value) < step * 1e-9;

        let min = Math.floor(lowest / step) * step;
        let max = Math.ceil(highest / step) * step;

        // the highest and the lowest value keep a step of headroom instead of ending on the edge, a scale starting at zero stays at zero
        if (highest > 0 && touches(max, highest)) max += step;
        if (lowest != 0 && touches(min, lowest)) min = lowest > 0 ? Math.max(0, min - step) : min - step;

        return {min, max, step};
    }

    /**
     * a cubic bezier path through all given points, the control points of every segment are derived from the neighbors of its ends
     * @param points
     * @param tension
     */
    public splinePath(points: {x: number, y: number}[], tension: number): string {
        const segments = points.slice(1).map((point, index) => {
            const previous = points[index];
            const before = points[Math.max(index - 1, 0)];
            const after = points[Math.min(index + 2, points.length - 1)];
            const first = {x: previous.x + (point.x - before.x) / 6 * tension, y: previous.y + (point.y - before.y) / 6 * tension};
            const second = {x: point.x - (after.x - previous.x) / 6 * tension, y: point.y - (after.y - previous.y) / 6 * tension};

            return `C ${first.x.toFixed(2)} ${first.y.toFixed(2)} ${second.x.toFixed(2)} ${second.y.toFixed(2)} ${point.x.toFixed(2)} ${point.y.toFixed(2)}`;
        });

        return `M ${points[0].x.toFixed(2)} ${points[0].y.toFixed(2)} ${segments.join(' ')}`;
    }

    /**
     * a path through all given points, a spline when smooth is set and there are enough points to bend
     * @param points
     * @param smooth
     * @param tension
     */
    public linePath(points: {x: number, y: number}[], smooth: boolean, tension: number): string {
        if (smooth && points.length > 2) return this.splinePath(points, tension);

        return points.map((point, index) => `${index == 0 ? 'M' : 'L'} ${point.x.toFixed(2)} ${point.y.toFixed(2)}`).join(' ');
    }

    /**
     * the center and the radius of a pie or doughnut in a box of the given size, a half circle open at the bottom sits in the middle of the box with its flat side down
     * @param size
     * @param margin
     * @param isHalf
     */
    public circleFrame(size: {width: number, height: number}, margin: number, isHalf: boolean): {x: number, y: number, radius: number} {
        if (!isHalf) return {x: size.width / 2, y: size.height / 2, radius: Math.max(Math.min(size.width, size.height) / 2 - margin, 0)};

        const radius = Math.max(Math.min(size.width / 2 - margin, size.height - 2 * margin), 0);

        return {x: size.width / 2, y: (size.height + radius) / 2, radius};
    }

    /**
     * the path of a ring sector between two angles, measured clockwise from twelve o'clock, a full pie slice for an inner radius of zero, empty for a sector without an angle
     * @param center
     * @param radii
     * @param fromAngle
     * @param toAngle
     */
    public sectorPath(center: {x: number, y: number}, radii: {outer: number, inner: number}, fromAngle: number, toAngle: number): string {
        if (toAngle - fromAngle <= 0) return '';

        const endAngle = toAngle - fromAngle >= 360 ? fromAngle + 359.99 : toAngle;
        const largeArc = endAngle - fromAngle > 180 ? 1 : 0;
        const outerStart = this.pointOnCircle(center, radii.outer, fromAngle);
        const outerEnd = this.pointOnCircle(center, radii.outer, endAngle);
        const innerStart = this.pointOnCircle(center, radii.inner, fromAngle);
        const innerEnd = this.pointOnCircle(center, radii.inner, endAngle);

        return `M ${outerStart.x} ${outerStart.y} A ${radii.outer} ${radii.outer} 0 ${largeArc} 1 ${outerEnd.x} ${outerEnd.y} L ${innerEnd.x} ${innerEnd.y} A ${radii.inner} ${radii.inner} 0 ${largeArc} 0 ${innerStart.x} ${innerStart.y} Z`;
    }

    /**
     * the classes and the width laying out a chart and its legend for the given position of the legend
     * @param position
     * @param sideWidth
     */
    public legendLayout(position: SpiceChartLegendPosition, sideWidth: number): SpiceChartLegendLayoutI {
        switch (position) {
            case 'right':
            case 'left':
                return {
                    containerClass: position == 'right' ? 'slds-grid' : 'slds-grid slds-grid_reverse',
                    legendClass: `slds-grid slds-grid_vertical slds-shrink-none slds-scrollable_y ${position == 'right' ? 'slds-p-left_x-small' : 'slds-p-right_x-small'}`,
                    justifyContent: 'safe center',
                    entryClass: 'slds-m-bottom_xx-small',
                    width: sideWidth
                };
            default:
                return {
                    containerClass: position == 'top' ? 'slds-grid slds-grid_vertical-reverse' : 'slds-grid slds-grid_vertical',
                    legendClass: `slds-grid slds-wrap slds-shrink-none ${position == 'top' ? 'slds-p-bottom_x-small' : 'slds-p-top_x-small'}`,
                    justifyContent: 'safe center',
                    entryClass: 'slds-m-right_small slds-m-bottom_xx-small',
                    width: 100
                };
        }
    }

    /**
     * the color of a value written onto a shape of the given color: dark on a light hex color, white on any other, and the text color when it lies beside the shape
     * @param fill the color of the shape the text lies on, undefined for a text beside it
     */
    public labelColor(fill?: string): string {
        if (fill === undefined) return 'var(--slds-g-color-neutral-base-30, #444444)';

        const hex = /^#([0-9a-f]{6})$/i.exec(fill)?.[1];
        if (!hex) return 'var(--slds-g-color-neutral-base-100, #ffffff)';

        const [red, green, blue] = [0, 2, 4].map(start => parseInt(hex.substring(start, start + 2), 16));
        const brightness = (red * 299 + green * 587 + blue * 114) / 1000;

        return brightness > 160 ? 'var(--slds-g-color-neutral-base-10, #181818)' : 'var(--slds-g-color-neutral-base-100, #ffffff)';
    }

    /**
     * the steps of a waterfall, every value running from the end of the one before: growing from zero up to the total, or falling from the total down to zero
     * @param values
     * @param isFalling
     */
    public waterfallSteps(values: number[], isFalling: boolean): {from: number, to: number}[] {
        let total = isFalling ? values.reduce((sum, value) => sum + value, 0) : 0;

        return values.map(value => {
            const from = total;
            total += isFalling ? -value : value;

            return {from, to: total};
        });
    }

    /**
     * a label shortened with an ellipsis to the given width, unchanged when it fits
     * @param label
     * @param width the space the label has
     * @param charWidth the average width of a character
     */
    public fitLabel(label: string, width: number, charWidth: number): string {
        const fitting = Math.max(Math.floor(width / charWidth), 1);

        return label.length <= fitting ? label : `${label.slice(0, Math.max(fitting - 1, 1)).trimEnd()}…`;
    }

    /**
     * the point on a circle at the given angle, measured clockwise from twelve o'clock
     * @param center
     * @param radius
     * @param angle
     */
    public pointAt(center: {x: number, y: number}, radius: number, angle: number): {x: number, y: number} {
        const radians = angle * Math.PI / 180;

        return {x: center.x + radius * Math.sin(radians), y: center.y - radius * Math.cos(radians)};
    }

    /**
     * the point on a circle at the given angle with its coordinates rounded for a path
     * @param center
     * @param radius
     * @param angle
     */
    private pointOnCircle(center: {x: number, y: number}, radius: number, angle: number): {x: string, y: string} {
        const point = this.pointAt(center, radius, angle);

        return {x: point.x.toFixed(2), y: point.y.toFixed(2)};
    }
}
