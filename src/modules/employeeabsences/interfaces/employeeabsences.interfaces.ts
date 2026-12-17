/**
 * @module ModuleEmployeeAbsences
 */

/**
 * the part of a moment object this module reads, moment is a global script and carries no types here
 */
export interface AbsenceMomentI {
    /** the moment in the given pattern */
    format(pattern?: string): string;
    /** the moment moved on by the given amount */
    add(amount: number, unit: string): AbsenceMomentI;
    /** how many of the given unit lie between the two moments */
    diff(other: AbsenceMomentI, unit: string): number;
    /** true while the moment lies before the given one */
    isBefore(other: AbsenceMomentI): boolean;
    /** true while the moment lies after the given one */
    isAfter(other: AbsenceMomentI): boolean;
    /** the weekday of the moment, monday as 1 and sunday as 7 */
    isoWeekday(): number;
}

/**
 * one absence as the timeline route delivers it: the record itself plus the row of the timeline it belongs on
 */
export interface EmployeeAbsenceI {
    /** id of the absence */
    id: string;
    /** id of the employee the absence belongs to, what the rows are grouped on, never empty */
    employee_id: string;
    /** full name of the employee the absence belongs to */
    employee_fullname: string;
    /** last name of the employee, what the rows are sorted by */
    employee_lastname: string;
    /** first day of the absence as Y-m-d */
    date_start: string;
    /** last day of the absence as Y-m-d */
    date_end: string;
    /** type of the absence, the value the domain validation holds the colour for */
    type: string;
    /** status of the absence */
    status: string;
    /** every other field of the absence record, handed to the model of the bar as it stands */
    [field: string]: unknown;
}

/**
 * one absence prepared for the timeline: the record it stands for and where and how its bar is drawn
 */
export interface EmployeeAbsenceBarI {
    /** id of the absence, what the bar is tracked by */
    id: string;
    /** the record the bar hands to its own model */
    record: EmployeeAbsenceI;
    /** where the bar starts, in percent of the window */
    left: number;
    /** how wide the bar is, in percent of the window */
    width: number;
    /** how far the bar sits from the top of the row, in rem, so overlapping absences stay readable */
    top: number;
    /** the colour of the absence type, taken from its domain validation */
    color: string;
    /** black or white, whichever reads on the colour of the bar */
    textColor: string;
    /** the corners of the bar, squared off on a side the absence runs past the window */
    radius: string;
    /** the translated absence type, what the bar reads */
    label: string;
}

/**
 * one row of the timeline: an employee and the bars of their absences
 */
export interface EmployeeAbsenceRowI {
    /** id of the employee the row groups on, what it is tracked by */
    key: string;
    /** full name of the employee, what the row is titled with */
    name: string;
    /** last name of the employee, what the rows are sorted by */
    lastName: string;
    /** the bars of the row */
    bars: EmployeeAbsenceBarI[];
    /** how tall the row is, in rem, grown by every absence that overlaps another one */
    height: number;
}

/**
 * one day of the week the timeline states, a column of the grid the bars are drawn on
 */
export interface EmployeeAbsenceDayI {
    /** the day as Y-m-d, what the column is tracked by */
    key: string;
    /** the weekday in short, e.g. Mon */
    label: string;
    /** the day of the month, e.g. 14 */
    dateLabel: string;
    /** true on a saturday or a sunday, the days the column is shaded on */
    isWeekend: boolean;
    /** true on today, the day the column is marked on */
    isToday: boolean;
}

/**
 * the configuration of the absences timeline dashlet
 */
export interface EmployeeAbsencesTimelineConfigI {
    /** id of the module filter deciding which absences the timeline states, none applied without it */
    moduleFilter?: string;
}
