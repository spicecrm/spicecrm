/**
 * @module SystemComponents
 */
import {Injectable} from '@angular/core';
import {SpiceChartGeometry} from '../../include/spicecharts/spicechartgeometry';

/**
 * the geometry of the spice charts as injectable service, the shared implementation lives in the spice charts library
 */
@Injectable({providedIn: 'root'})
export class SystemSpiceChartGeometryService extends SpiceChartGeometry {

    /**
     * random placeholder values a chart is drawn with while loading, so that every chart shows a stencil of its own
     * @param minCount the least number of values
     * @param maxCount the most number of values
     * @param isDescending true to sort them from the largest to the smallest, e.g. for the stages of a funnel
     */
    public randomPlaceholderValues(minCount: number, maxCount: number, isDescending: boolean = false): number[] {
        const count = minCount + Math.floor(Math.random() * (maxCount - minCount + 1));
        const values = Array.from({length: count}, () => 1 + Math.round(Math.random() * 40) / 10);

        return isDescending ? values.sort((first, second) => second - first) : values;
    }
}
