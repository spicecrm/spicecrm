/**
 * @module ObjectFields
 */
import {Component, DestroyRef, inject, OnInit, signal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {fieldGeneric} from './fieldgeneric';
import {IsoDurationUnitI} from '../interfaces/objectfields.interfaces';

/**
 * duration field (fieldtype isoduration) that edits an ISO 8601 duration such as P1Y or P5M as a number and a unit
 */
@Component({
    selector: 'field-iso-duration',
    templateUrl: '../templates/fieldisoduration.html',
    standalone: false
})
export class fieldIsoDuration extends fieldGeneric implements OnInit {
    /**
     * the units the field offers
     */
    public units: IsoDurationUnitI[] = [
        {designator: 'D', singularLabel: 'LBL_DAY', pluralLabel: 'LBL_DAYS'},
        {designator: 'W', singularLabel: 'LBL_WEEK', pluralLabel: 'LBL_WEEKS'},
        {designator: 'M', singularLabel: 'LBL_MONTH', pluralLabel: 'LBL_MONTHS'},
        {designator: 'Y', singularLabel: 'LBL_YEAR', pluralLabel: 'LBL_YEARS'},
    ];

    /**
     * the number of units, null while none is entered
     */
    public amount = signal<number | null>(null);

    /**
     * the ISO 8601 designator of the selected unit, kept when the number is cleared
     */
    public unit = signal<string>('M');

    /**
     * the duration as shown in view mode, the stored value when it is no single number and unit
     */
    public displayValue = signal<string>('');

    /**
     * whether the field shows its inputs, follows the view and the model mode
     */
    public isEditing = signal<boolean>(false);

    /**
     * the angular destroy ref to end the subscriptions
     */
    private destroyRef = inject(DestroyRef);

    /**
     * reads the number and unit from the stored duration whenever the model changes and follows the edit mode
     */
    public ngOnInit(): void {
        super.ngOnInit();

        this.model.data$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => this.readDuration());
        this.view.mode$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => this.isEditing.set(this.isEditMode()));
        this.model.mode$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => this.isEditing.set(this.isEditMode()));
    }

    /**
     * sets the number of units and stores the duration, an entry that is no positive whole number clears it
     * @param amount
     */
    public setAmount(amount: number | null): void {
        this.amount.set(amount);
        this.storeDuration();
    }

    /**
     * sets the unit and stores the duration, without a number the stored value stays untouched
     * @param unit
     */
    public setUnit(unit: string): void {
        this.unit.set(unit);
        if (this.amount() !== null) this.storeDuration();
    }

    /**
     * writes the number and unit to the model as ISO 8601 duration
     */
    private storeDuration(): void {
        const amount = this.amount();
        this.value = Number.isInteger(amount) && amount > 0 ? `P${amount}${this.unit()}` : '';
    }

    /**
     * parses the stored duration into number and unit and builds the displayed value
     */
    private readDuration(): void {
        const duration: string = this.value ?? '';
        const match = duration.match(/^P(\d+)([DWMY])$/);
        const unit = this.units.find(durationUnit => durationUnit.designator == match?.[2]);

        if (unit) {
            this.amount.set(Number(match[1]));
            this.unit.set(unit.designator);
            this.displayValue.set(`${match[1]} ${this.language.getLabel(Number(match[1]) == 1 ? unit.singularLabel : unit.pluralLabel)}`);
        } else {
            this.amount.set(null);
            this.displayValue.set(duration);
        }
    }
}
