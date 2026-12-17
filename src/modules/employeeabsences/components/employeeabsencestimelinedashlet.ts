/**
 * @module ModuleEmployeeAbsences
 */
import {ChangeDetectionStrategy, Component, DestroyRef, inject, OnInit, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {merge, of, Subject} from 'rxjs';
import {catchError, debounceTime, filter, map, switchMap, tap} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {userpreferences} from '../../../services/userpreferences.service';
import {
    AbsenceMomentI,
    EmployeeAbsenceBarI,
    EmployeeAbsenceDayI,
    EmployeeAbsenceI,
    EmployeeAbsenceRowI,
    EmployeeAbsencesTimelineConfigI
} from '../interfaces/employeeabsences.interfaces';

/**
 * @ignore
 */
declare var moment: any;

/**
 * the module the absences are read from
 */
export const ABSENCES_MODULE = 'EmployeeAbsences';

/**
 * the route the absences of the week are read from
 */
const TIMELINE_ROUTE = 'module/EmployeeAbsences/timeline';

/**
 * the days a calendar week holds, what the timeline pages on by
 */
const DAYS_PER_WEEK = 7;

/**
 * how many days the timeline states while the preferences of the user name none
 */
const DEFAULT_WEEK_DAYS = 7;

/**
 * the preferences the timeline is drawn from, a change of one of them redraws it
 */
const TIMELINE_PREFERENCES = ['week_day_start', 'week_days_count', 'datef'];

/**
 * the date format the timeline route speaks
 */
const DATE_FORMAT = 'YYYY-MM-DD';

/**
 * how long a page through the weeks is held back before its absences are read, in milliseconds, so paging on
 * by another week does not read a week the user is already past
 */
const PAGING_DELAY = 500;

/**
 * how tall one bar is, in rem
 */
export const BAR_HEIGHT = 1.25;

/**
 * how far apart two bars of the same employee sit, in rem
 */
const BAR_GAP = 0.125;

/**
 * how round the corners of a bar are, in rem
 */
const BAR_RADIUS = 0.25;

/**
 * the colour a bar is drawn in while its absence type carries none
 */
const DEFAULT_BAR_COLOR = '#747474';

/**
 * the text colour on a dark bar
 */
const LIGHT_TEXT_COLOR = '#ffffff';

/**
 * the text colour on a light bar
 */
const DARK_TEXT_COLOR = '#181818';

/**
 * how bright a bar has to be before its text turns dark, as a share of full brightness
 */
const DARK_TEXT_THRESHOLD = 0.6;

/**
 * the absences of every employee over one week, drawn as bars on a timeline the user pages through
 */
@Component({
    selector: 'employee-absences-timeline-dashlet',
    templateUrl: '../templates/employeeabsencestimelinedashlet.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class EmployeeAbsencesTimelineDashlet implements OnInit {

    /**
     * the configuration of the dashlet, set by the dashboard
     */
    public componentconfig: EmployeeAbsencesTimelineConfigI = {};

    /**
     * the employees of the week and the bars of their absences, by last name
     */
    public rows: WritableSignal<EmployeeAbsenceRowI[]> = signal([]);

    /**
     * the days of the week, the columns the bars are drawn on
     */
    public days: WritableSignal<EmployeeAbsenceDayI[]> = signal([]);

    /**
     * the calendar week the timeline states, e.g. Week 38
     */
    public weekLabel: WritableSignal<string> = signal('');

    /**
     * the first and the last day of the week in the date format of the user
     */
    public weekRange: WritableSignal<string> = signal('');

    /**
     * where today sits in the week, in percent, the marker line is drawn at
     */
    public todayLeft: WritableSignal<number> = signal(0);

    /**
     * true while the week the timeline states holds today
     */
    public showToday: WritableSignal<boolean> = signal(true);

    /**
     * true while the absences are read, what the paging buttons are disabled on
     */
    public loading: WritableSignal<boolean> = signal(true);

    /**
     * how wide one day of the week is, in percent
     */
    public dayWidth: WritableSignal<number> = signal(100 / DEFAULT_WEEK_DAYS);

    /**
     * the module the timeline states, what the icon in its header is drawn for
     */
    public module: string = ABSENCES_MODULE;

    /**
     * the name of the module, what the header of the timeline is titled with
     */
    public moduleLabel: string = '';

    /**
     * the rows the stencil stands in for while the absences load
     */
    public stencilRows: number[] = [1, 2, 3, 4];

    public language = inject(language);
    private backend = inject(backend);
    private userpreferences = inject(userpreferences);
    private destroyRef = inject(DestroyRef);

    /**
     * how many weeks the timeline is paged away from the current one, negative into the past
     */
    private weekOffset: number = 0;

    /**
     * how many days of the week the timeline states, taken from the preferences of the user
     */
    private weekDays: number = DEFAULT_WEEK_DAYS;

    /**
     * the weekday a week starts on, monday as 1 and sunday as 0, taken from the preferences of the user
     */
    private weekStartDay: number = 1;

    /**
     * first day of the week the timeline states
     */
    private windowStart: AbsenceMomentI;

    /**
     * last day of the week the timeline states
     */
    private windowEnd: AbsenceMomentI;

    /**
     * emits when the absences of the week are to be read at once
     */
    private reload$ = new Subject<void>();

    /**
     * emits when the timeline is paged to another week, read after the user stops paging
     */
    private paging$ = new Subject<void>();

    /**
     * builds the current week and reads the absences that touch it
     */
    public ngOnInit(): void {
        this.moduleLabel = this.language.getModuleName(ABSENCES_MODULE);
        this.watchAbsences();
        this.applyPreferences();

        this.userpreferences.preferences$.pipe(
            filter((preferences: Record<string, unknown>) => TIMELINE_PREFERENCES.some(name => preferences?.hasOwnProperty(name))),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(() => this.applyPreferences());
    }

    /**
     * takes the weekday a week starts on, how many days of it are drawn and the date format from the preferences
     * of the user and redraws the week on them
     */
    private applyPreferences(): void {
        const weekStart = this.userpreferences.toUse.week_day_start;

        this.weekStartDay = String(weekStart) === 'Monday' || Number(weekStart) === 1 ? 1 : 0;
        this.weekDays = +this.userpreferences.toUse.week_days_count || DEFAULT_WEEK_DAYS;
        this.dayWidth.set(100 / this.weekDays);

        this.buildWeek();
        this.reload$.next();
    }

    /**
     * pages the timeline to the week before or after the one it states, its absences read half a second after
     * the user pages the last time
     * @param weeks how many weeks to page on, negative into the past
     */
    public shiftWeek(weeks: number): void {
        this.weekOffset += weeks;
        this.buildWeek();
        this.paging$.next();
    }

    /**
     * works out the week the timeline states and everything drawn underneath the bars
     */
    private buildWeek(): void {
        this.windowStart = this.startOfWeek();
        this.windowEnd = moment(this.windowStart).add(this.weekDays - 1, 'days');

        this.days.set(this.buildDays());
        this.weekLabel.set(`${this.language.getLabel('LBL_WEEK')} ${this.weekNumber()}`);
        this.weekRange.set(`${this.userpreferences.formatDate(this.windowStart)} – ${this.userpreferences.formatDate(this.windowEnd)}`);

        const todayOffset = moment().startOf('day').diff(this.windowStart, 'days');
        this.showToday.set(todayOffset >= 0 && todayOffset < this.weekDays);
        this.todayLeft.set((todayOffset + 0.5) * this.dayWidth());
    }

    /**
     * the calendar week the window sits in, counted off the monday inside it so a week starting on a sunday
     * reads with the number of the week it runs into
     */
    private weekNumber(): string {
        return moment(this.windowStart).add(this.weekStartDay === 1 ? 0 : 1, 'days').format('W');
    }

    /**
     * the first day of the week the timeline states, counted off the weekday the preferences of the user start on
     */
    private startOfWeek(): AbsenceMomentI {
        // the week of moment follows its locale, which is only set while the user data loads, so the
        // preference is counted off here and a change of it reaches the timeline without a reload
        const start = moment().startOf('day').add(this.weekOffset * DAYS_PER_WEEK, 'days');

        return start.subtract((start.day() - this.weekStartDay + DAYS_PER_WEEK) % DAYS_PER_WEEK, 'days');
    }

    /**
     * the days of the week, the columns the weekends and the today marker are drawn with
     */
    private buildDays(): EmployeeAbsenceDayI[] {
        const today = moment().format(DATE_FORMAT);
        const days: EmployeeAbsenceDayI[] = [];

        for (let day = 0; day < this.weekDays; day++) {
            const date: AbsenceMomentI = moment(this.windowStart).add(day, 'days');
            days.push({
                key: date.format(DATE_FORMAT),
                label: date.format('dd'),
                dateLabel: date.format('D'),
                isWeekend: date.isoWeekday() > 5,
                isToday: date.format(DATE_FORMAT) === today
            });
        }

        return days;
    }

    /**
     * reads the absences of the week into the rows of the timeline whenever it is built, the read of a paged week
     * held back until the user stops paging and the read of a week left behind dropped
     */
    private watchAbsences(): void {
        merge(this.reload$, this.paging$.pipe(debounceTime(PAGING_DELAY))).pipe(
            tap(() => this.loading.set(true)),
            switchMap(() => this.backend.getRequest(TIMELINE_ROUTE, {
                date_start: this.windowStart.format(DATE_FORMAT),
                date_end: this.windowEnd.format(DATE_FORMAT),
                modulefilter: this.componentconfig.moduleFilter
            }).pipe(
                map((absences: EmployeeAbsenceI[]) => this.buildRows(absences ?? [])),
                catchError(() => of(null))
            )),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe((rows: EmployeeAbsenceRowI[] | null) => {
            if (rows) this.rows.set(rows);
            this.loading.set(false);
        });
    }

    /**
     * the absences grouped onto one row per employee, the rows by last name
     * @param absences the absences that touch the week, earliest start first
     */
    private buildRows(absences: EmployeeAbsenceI[]): EmployeeAbsenceRowI[] {
        const rows = new Map<string, EmployeeAbsenceRowI>();

        for (const absence of absences) {
            if (!rows.has(absence.employee_id)) {
                rows.set(absence.employee_id, {
                    key: absence.employee_id,
                    name: absence.employee_fullname,
                    lastName: absence.employee_lastname,
                    bars: [],
                    height: BAR_HEIGHT
                });
            }
            this.addBar(rows.get(absence.employee_id), absence);
        }

        return Array.from(rows.values())
            .sort((one, other) => one.lastName.localeCompare(other.lastName) || one.name.localeCompare(other.name));
    }

    /**
     * draws one absence onto the row of its employee, below the bars it overlaps so none of them is hidden
     * @param row the row of the employee
     * @param absence the absence the bar stands for
     */
    private addBar(row: EmployeeAbsenceRowI, absence: EmployeeAbsenceI): void {
        const start: AbsenceMomentI = moment.max(moment(absence.date_start, DATE_FORMAT), this.windowStart);
        const end: AbsenceMomentI = moment.min(moment(absence.date_end, DATE_FORMAT), this.windowEnd);
        const left = start.diff(this.windowStart, 'days') * this.dayWidth();
        const width = (end.diff(start, 'days') + 1) * this.dayWidth();
        const lane = this.nextFreeLane(row.bars, left);
        const color = this.typeColor(absence.type);

        row.bars.push({
            id: absence.id,
            record: absence,
            left,
            width,
            top: lane * (BAR_HEIGHT + BAR_GAP),
            color,
            textColor: this.textColor(color),
            radius: this.barRadius(absence),
            label: this.language.getFieldDisplayOptionValue(ABSENCES_MODULE, 'type', absence.type)
        });

        row.height = Math.max(row.height, (lane + 1) * (BAR_HEIGHT + BAR_GAP));
    }

    /**
     * the topmost lane of the row the bar fits into without covering one that is already drawn
     * @param bars the bars already on the row
     * @param left where the new bar starts, in percent
     */
    private nextFreeLane(bars: EmployeeAbsenceBarI[], left: number): number {
        const laneEnds: number[] = [];

        for (const bar of bars) {
            const lane = Math.round(bar.top / (BAR_HEIGHT + BAR_GAP));
            laneEnds[lane] = Math.max(laneEnds[lane] ?? 0, bar.left + bar.width);
        }

        for (let lane = 0; lane < laneEnds.length; lane++) {
            if (laneEnds[lane] <= left) return lane;
        }

        return laneEnds.length;
    }

    /**
     * the colour the absence type is configured with in its domain validation, a neutral grey without one
     * @param type the absence type
     */
    private typeColor(type: string): string {
        try {
            return this.language.getValidationValueObject(ABSENCES_MODULE, 'type', type)?.color || DEFAULT_BAR_COLOR;
        } catch (e) {
            return DEFAULT_BAR_COLOR;
        }
    }

    /**
     * black or white, whichever reads on the given bar colour
     * @param color the colour of the bar as a hex value
     */
    private textColor(color: string): string {
        const channels = /^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i.exec(color);
        if (!channels) return LIGHT_TEXT_COLOR;

        // the brightness the eye reads, red and green weighing heavier than blue
        const brightness = (0.299 * parseInt(channels[1], 16) + 0.587 * parseInt(channels[2], 16) + 0.114 * parseInt(channels[3], 16)) / 255;

        return brightness > DARK_TEXT_THRESHOLD ? DARK_TEXT_COLOR : LIGHT_TEXT_COLOR;
    }

    /**
     * the corners of the bar, squared off on a side the absence runs past the week on
     * @param absence the absence the bar stands for
     */
    private barRadius(absence: EmployeeAbsenceI): string {
        const startsBefore = moment(absence.date_start, DATE_FORMAT).isBefore(this.windowStart);
        const endsAfter = moment(absence.date_end, DATE_FORMAT).isAfter(this.windowEnd);

        return `${startsBefore ? 0 : BAR_RADIUS}rem ${endsAfter ? 0 : BAR_RADIUS}rem ${endsAfter ? 0 : BAR_RADIUS}rem ${startsBefore ? 0 : BAR_RADIUS}rem`;
    }
}
