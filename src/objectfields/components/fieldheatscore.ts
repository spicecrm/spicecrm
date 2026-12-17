/**
 * @module ObjectFields
 */
import {ChangeDetectionStrategy, ChangeDetectorRef, Component, inject} from '@angular/core';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';
import {fieldGeneric} from './fieldgeneric';
import {Router} from '@angular/router';

/**
 * renders an integer value, or the position of an enum value in its domain, as a thermometer style horizontal bar, one segment per value of the field's domain validation in the color the validation defines
 */
@Component({
    selector: 'field-heat-score',
    templateUrl: '../templates/fieldheatscore.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class fieldHeatScore extends fieldGeneric {

    /**
     * since the component runs OnPush, changes originating outside its own template (model field
     * updates, view mode changes, the delayed reveal) need to be marked explicitly
     */
    private changedetectorref = inject(ChangeDetectorRef);

    /**
     * the color of every segment of the thermometer bar, from the values of the field's domain validation in their order, ten neutral segments for a field without one
     */
    public segmentColors: string[] = [];

    /**
     * the values of the field's domain validation in their order, empty for a field without one
     */
    public segmentValues: string[] = [];

    /**
     * the labels of the values of the field's domain validation in their order
     */
    public segmentLabels: string[] = [];

    /**
     * true when the field holds the enum values of its domain validation instead of their positions
     */
    public isEnumField: boolean = false;

    /**
     * flips to true shortly after the field is displayed, triggering the css transition that
     * makes the thermometer rise from empty up to its current value
     */
    public revealed: boolean = false;

    /**
     * the delay in ms between each segment lighting up while the thermometer rises
     */
    public revealstep: number = 60;

    constructor(public model: model, public view: view, public language: language, public metadata: metadata, public router: Router) {
        super(model, view, language, metadata, router);
    }

    /**
     * starts the reveal animation once the field is mounted
     *
     * the segments are rendered unfilled first, then the revealed flag is flipped on a
     * separate tick so the css transition on the segments actually animates
     *
     * since the component runs OnPush, it also has to mark itself for check whenever the
     * underlying field value or the view mode changes from outside its own template
     */
    public ngOnInit() {
        super.ngOnInit();

        this.loadSegments();

        this.subscriptions.add(
            this.model.observeFieldChanges(this.fieldname).subscribe(() => this.changedetectorref.markForCheck())
        );
        this.subscriptions.add(
            this.view.mode$.subscribe(() => this.changedetectorref.markForCheck())
        );

        setTimeout(() => {
            this.revealed = true;
            this.changedetectorref.markForCheck();
        });
    }

    /**
     * returns the transition-delay for a given segment index so the segments light up in
     * sequence from cold to hot, mimicking a rising thermometer
     *
     * @param index the segment index
     */
    public segmentDelay(index: number): string {
        return (index * this.revealstep) + 'ms';
    }

    /**
     * override the getter to default the value to 0 and clamp it to the valid segment range, for an enum field the position of its value in the domain
     */
    get value(): number {
        let fieldvalue = this.model.getField(this.fieldname);
        if (this.isEnumField) return this.segmentValues.indexOf(fieldvalue) + 1;

        let intvalue = fieldvalue ? (typeof (fieldvalue) == 'number' ? fieldvalue : parseInt(fieldvalue, 10)) : 0;
        if (isNaN(intvalue)) intvalue = 0;
        return Math.min(Math.max(intvalue, 0), this.segmentColors.length);
    }

    /**
     * a setter that returns the value to the model and triggers the validation
     *
     * @param val the new value
     */
    set value(val) {
        this.model.setField(this.fieldname, val);
    }

    /**
     * reads the segments from the values of the field's domain validation ordered by their sequence, a value without a color gets the primary brand color; ten neutral segments for a field without a domain validation
     */
    private loadSegments(): void {
        const validation = this.metadata.getFieldOptions(this.model.module, this.fieldname);
        const values = validation ? Object.values(this.metadata.getDomainValidationValues(validation) ?? {}) : [];
        if (values.length == 0) {
            this.segmentColors = new Array(10).fill('var(--slds-g-color-neutral-base-80, #c9c9c9)');
            return;
        }

        values.sort((one, other) => (one.sequence ?? 0) - (other.sequence ?? 0));
        this.segmentColors = values.map(value => value.color || 'var(--brand-primary)');
        this.segmentValues = values.map(value => value.enumvalue);
        this.segmentLabels = values.map(value => value.label);
        this.isEnumField = this.segmentValues.some(value => !/^\d+$/.test(value));
    }

    /**
     * sets the value when a segment is clicked in edit mode
     *
     * clicking the segment that already represents the current value clears the value, as no value of the domain validation stands for none; an enum field gets the domain value of the segment
     *
     * @param index the clicked segment index
     */
    public setSegmentValue(index: number) {
        let newvalue = index + 1;
        if (this.isEnumField) {
            this.model.setField(this.fieldname, this.value == newvalue ? null : this.segmentValues[index]);
            return;
        }
        this.value = this.value == newvalue ? null : newvalue;
    }

}
