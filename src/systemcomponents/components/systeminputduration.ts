/**
 * @module SystemComponents
 */
import {Component, input, signal} from '@angular/core';
import {ngModelProvider, SystemInputGeneric} from './systeminputgeneric';

/**
 * ngModel two way binding component - a duration entered as hours and minutes in two fields, the value is the duration in seconds, null while both fields are empty
 */
@Component({
    selector: 'system-input-duration',
    templateUrl: '../templates/systeminputduration.html',
    providers: [ngModelProvider(SystemInputDuration)],
    standalone: false
})
export class SystemInputDuration extends SystemInputGeneric<number | null> {

    /**
     * a duration in seconds shown as hours and minutes in the empty fields, e.g. the value an entry replaces
     */
    public placeholderSeconds = input<number | null>(null);

    /**
     * the hours as entered
     */
    public hours = signal<number | null>(null);

    /**
     * the minutes as entered
     */
    public minutes = signal<number | null>(null);

    /**
     * splits an incoming duration in seconds into hours and minutes
     * @param seconds
     */
    public writeValue(seconds: number | null): void {
        super.writeValue(seconds);

        const isEntered = seconds !== null && seconds !== undefined && String(seconds) !== '';
        this.hours.set(isEntered ? Math.floor(Number(seconds) / 3600) : null);
        this.minutes.set(isEntered ? Math.round((Number(seconds) % 3600) / 60) : null);
    }

    /**
     * the whole hours of the placeholder duration
     */
    public get placeholderHours(): string {
        const seconds = this.placeholderSeconds();

        return seconds === null || seconds === undefined ? '' : String(Math.floor(seconds / 3600));
    }

    /**
     * the remaining minutes of the placeholder duration
     */
    public get placeholderMinutes(): string {
        const seconds = this.placeholderSeconds();

        return seconds === null || seconds === undefined ? '' : String(Math.round((seconds % 3600) / 60));
    }

    /**
     * takes over the hours entered and updates the duration
     * @param hours
     */
    public setHours(hours: number | string | null): void {
        this.hours.set(this.toNumber(hours));
        this.emitDuration();
    }

    /**
     * takes over the minutes entered and updates the duration
     * @param minutes
     */
    public setMinutes(minutes: number | string | null): void {
        this.minutes.set(this.toNumber(minutes));
        this.emitDuration();
    }

    /**
     * an entry as a whole number of at least zero, null for an empty entry
     * @param entry
     */
    private toNumber(entry: number | string | null): number | null {
        if (entry === null || entry === undefined || String(entry).trim() === '') return null;

        const value = Math.floor(Number(entry));

        return isNaN(value) ? null : Math.max(0, value);
    }

    /**
     * passes the duration of the entered hours and minutes on in seconds, null when both are empty
     */
    private emitDuration(): void {
        const hours = this.hours();
        const minutes = this.minutes();

        this.setValue(hours === null && minutes === null ? null : (hours ?? 0) * 3600 + (minutes ?? 0) * 60);
    }
}
