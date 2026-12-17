/**
 * @module SystemComponents
 */
import {Component, ElementRef, forwardRef, Input, ChangeDetectionStrategy, Signal, computed, inject, output, signal, viewChild, WritableSignal} from '@angular/core';
import {language} from '../../services/language.service';
import {ControlValueAccessor, NG_VALUE_ACCESSOR} from "@angular/forms";
import {SystemTimezoneOptionI} from '../interfaces/systemcomponents.interfaces';

declare var moment: any;

/**
 * ngModel two way binding component - selects a timezone of the world in two steps, first the region (Europe, America, …), then the city of that region; the value is the full timezone, e.g. Europe/Vienna
 */
@Component({
    selector: "system-input-timezone",
    templateUrl: "../templates/systeminputtimezone.html",
    providers: [
        {
            provide: NG_VALUE_ACCESSOR,
            useExisting: forwardRef(() => SystemInputTimezone),
            multi: true
        }
    ],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemInputTimezone implements ControlValueAccessor {

    /**
     * input to disable the input
     */
    @Input() public disabled = false;
    public systemselect = false;

    @Input('system-select') set setSystemSelect(value) {
        this.systemselect = value !== false;
    }

    @Input() public id = '';

    // for the value accessor
    public propagateChange = (_) => { 1; };
    public propagateTouch = (_) => { 1; };

    /**
     * Holds the timezone
     */
    public _timezone: WritableSignal<string> = signal<string>(undefined);

    @Input() public denyEmpty = false;

    /**
     * emits the timezone when the user picks a city, not when a region change selects one
     */
    public citySelected = output<string>();

    /**
     * the city select, focused after a region change
     */
    private citySelect = viewChild<ElementRef<HTMLSelectElement>>('input');

    /**
     * the labels of the selects for screen readers
     */
    private language = inject(language);

    /**
     * the accessible name of the region select
     */
    public regionLabel: string = this.language.getLabel('LBL_REGION');

    /**
     * the accessible name of the city select
     */
    public cityLabel: string = this.language.getLabel('LBL_CITY');

    /**
     * the timezones of the world (from moment.js) by their region, e.g. Europe, each with the city and its offset
     */
    private timezonesByRegion: Record<string, SystemTimezoneOptionI[]> = SystemInputTimezone.groupTimezones();

    /**
     * the regions of the timezones in alphabetical order
     */
    public regions: string[] = Object.keys(this.timezonesByRegion).sort();

    /**
     * the region selected in the first select
     */
    public region: WritableSignal<string> = signal<string>('');

    /**
     * the timezones of the selected region
     */
    public cities: Signal<SystemTimezoneOptionI[]> = computed(() => this.timezonesByRegion[this.region()] ?? []);

    /**
     * true when the timezone is one of the cities of the selected region
     */
    public isTimezoneInRegion: Signal<boolean> = computed(() => this.cities().some(city => city.value == this._timezone()));

    /**
     * the timezones of the world grouped by region; the city drops the region and shows the offset, e.g. Argentina / Buenos Aires (GMT-03:00)
     */
    private static groupTimezones(): Record<string, SystemTimezoneOptionI[]> {
        const grouped: Record<string, SystemTimezoneOptionI[]> = {};
        moment.tz.names()
            .filter((timezone: string) => /^((Africa|America|Antarctica|Arctic|Asia|Atlantic|Australia|Europe|Indian|Pacific)\/.+|UTC)$/.test(timezone))
            .forEach((timezone: string) => {
                const [region, ...cityParts] = timezone.split('/');
                const city = cityParts.length > 0 ? cityParts.join(' / ').replace(/_/g, ' ') : timezone;
                (grouped[region] ??= []).push({value: timezone, display: `${city} (GMT${moment.tz(timezone).format('Z')})`});
            });
        Object.values(grouped).forEach(options => options.sort((a, b) => a.display.localeCompare(b.display)));
        return grouped;
    }

    /**
     * a getter for the timezone itself
     */
    get timezone(): string {
        return this._timezone();
    }

    /**
     * a setter for the timezone - also triggers the propagateChange
     *
     * @param companycode the timezone
     */
    set timezone( value: string ) {
        this._timezone.set(value);
        this.propagateChange( value );
    }

    /**
     * selects a region and its first city as timezone, unless the timezone already lies in the region, so the value stays a valid timezone; then focuses the city select
     * @param region
     */
    public selectRegion(region: string): void {
        this.region.set(region);
        if (!this.isTimezoneInRegion() && this.cities().length > 0) this.timezone = this.cities()[0].value;
        setTimeout(() => this.citySelect()?.nativeElement.focus());
    }

    /**
     * sets the timezone the user picked in the city select and tells the parent
     * @param timezone
     */
    public selectCity(timezone: string): void {
        this.timezone = timezone;
        this.citySelected.emit(timezone);
    }

    /**
     * Set the function to be called
     * when the control receives a change event.
     *
     * @param fn a function
     */
    public registerOnChange( fn: any ): void {
        this.propagateChange = fn;
    }

    /**
     * Set the function to be called
     * when the control receives a touch event.
     *
     * @param fn a function
     */
    public registerOnTouched( fn: any ): void {
        this.propagateTouch = fn;
    }

    /**
     * Write a new value to the element and select its region.
     *
     * @param value value to be executed when there is a change in contenteditable
     */
    public writeValue( value: string ): void {
        this._timezone.set(value);
        this.region.set(value ? value.split('/')[0] : '');
    }

}
