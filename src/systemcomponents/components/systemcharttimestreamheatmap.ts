/**
 * @module SystemComponents
 */
import {Component, computed, inject, input, model} from '@angular/core';
import {userpreferences} from '../../services/userpreferences.service';
import {SystemChartTimeStreamHeatmapModeI, SystemChartTimeStreamHeatmapValueI, SystemHeatmapRowI} from '../interfaces/systemcomponents.interfaces';

declare var moment: any;

/**
 * a heatmap of counts over time that groups them by day and hour, by week and weekday, by month and day of the month or by weekday and hour over all weeks, switchable by the user
 */
@Component({
    selector: 'system-chart-time-stream-heatmap',
    templateUrl: '../templates/systemcharttimestreamheatmap.html',
    standalone: false
})
export class SystemChartTimeStreamHeatmap {

    /**
     * the counts with the local date and time they belong to, as YYYY-MM-DD HH:mm
     */
    public values = input.required<SystemChartTimeStreamHeatmapValueI[]>();

    /**
     * false to hide the buttons that switch the grouping
     */
    public showModes = input<boolean>(true);

    /**
     * the grouping of the counts: day and hour, week and weekday, month and day of the month, or weekday and hour over all weeks
     */
    public mode = model<SystemChartTimeStreamHeatmapModeI>('dayHour');

    /**
     * the groupings the user can switch between, with their labels, for a selector outside the heatmap as well
     */
    public static readonly MODES: {key: SystemChartTimeStreamHeatmapModeI, label: string}[] = [
        {key: 'dayHour', label: 'LBL_DAY_HOUR'},
        {key: 'weekDay', label: 'LBL_WEEK_DAY'},
        {key: 'monthDay', label: 'LBL_MONTH_DAY'},
        {key: 'weekdayHour', label: 'LBL_WEEKDAY_HOUR'}
    ];

    /**
     * the groupings the user can switch between, with their labels
     */
    public modes = SystemChartTimeStreamHeatmap.MODES;

    /**
     * the preferences of the user, for the date format
     */
    private userpreferences = inject(userpreferences);


    /**
     * the column labels of the grouping: the hours, the weekdays from monday, the days of the month, or for the weekdays the hours as 00 to 23
     */
    public columns = computed<string[]>(() => {
        switch (this.mode()) {
            case 'weekDay':
                return moment.weekdaysShort(true);
            case 'monthDay':
                return Array.from({length: 31}, (_, day) => String(day + 1));
            case 'weekdayHour':
                return Array.from({length: 24}, (_, hour) => String(hour).padStart(2, '0'));
            default:
                return Array.from({length: 24}, (_, hour) => String(hour));
        }
    });

    /**
     * the counts summed per row and column of the grouping, the rows in time order; by weekday all seven from monday, with counts or not
     */
    public rows = computed<SystemHeatmapRowI[]>(() => {
        const width = this.columns().length;
        const rows = new Map<string, SystemHeatmapRowI>();
        if (this.mode() == 'weekdayHour') {
            for (let day = 1; day <= 7; day++) {
                rows.set(String(day), {label: moment.weekdaysShort(day % 7), values: new Array(width).fill(0)});
            }
        }

        for (const value of this.values()) {
            const date = moment(value.date, 'YYYY-MM-DD HH:mm');
            const [key, label, column] = this.locate(date);
            if (!rows.has(key)) rows.set(key, {label, values: new Array(width).fill(0)});
            rows.get(key).values[column] += value.count;
        }

        return [...rows.entries()].sort(([a], [b]) => a.localeCompare(b)).map(([, row]) => row);
    });

    /**
     * switches the grouping
     * @param mode
     */
    public setMode(mode: SystemChartTimeStreamHeatmapModeI): void {
        this.mode.set(mode);
    }

    /**
     * the sort key, the label and the column of the row a date falls into in the current grouping
     * @param date
     */
    private locate(date: any): [string, string, number] {
        switch (this.mode()) {
            case 'weekDay':
                return [date.format('GGGG-WW'), `${date.format('GGGG')} / ${date.format('WW')}`, date.isoWeekday() - 1];
            case 'monthDay':
                return [date.format('YYYY-MM'), date.format('MMM YYYY'), date.date() - 1];
            case 'weekdayHour':
                return [String(date.isoWeekday()), moment.weekdaysShort(date.isoWeekday() % 7), date.hour()];
            default:
                return [date.format('YYYY-MM-DD'), this.userpreferences.formatDate(date), date.hour()];
        }
    }
}
