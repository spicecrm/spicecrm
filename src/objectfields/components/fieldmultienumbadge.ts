/**
 * @module ObjectFields
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';
import {DomainValidationValue} from '../../workbench/interfaces/domainmanager.interfaces';
import {fieldMultienum} from './fieldmultienum';

/**
 * the brightness above which a background is treated as light, so the badge switches to dark text
 */
const LIGHT_BACKGROUND_BRIGHTNESS = 150;

/**
 * renders the values of a multienum as badges, each in the colour the domain validation sets for it
 */
@Component({
    selector: 'field-multienum-badge',
    templateUrl: '../templates/fieldmultienumbadge.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldMultiEnumBadge extends fieldMultienum {

    /**
     * the colour each value is rendered in, by value, holding only the values the domain sets a colour for
     */
    private colors: {[value: string]: string} = {};

    /**
     * the selected values as badges, each with the colour of its value and the text colour that stays legible on it
     */
    public get badges(): {display: string, background: string, color: string}[] {
        return this.getValueArray().map(value => {
            const background = this.colors[value];

            return {
                display: this.language.getFieldDisplayOptionValue(this.model.module, this.fieldname, value) || value,
                background,
                color: background ? this.textColor(background) : undefined
            };
        });
    }

    /**
     * builds the options of the field and reads the colour its domain validation sets for each value
     */
    public buildOptions() {
        super.buildOptions();

        this.colors = {};

        const validationID = this.metadata.getFieldValidationId(this.model.module, this.fieldname);
        if (validationID === false) return;

        const values: {[key: string]: DomainValidationValue} = this.metadata.getDomainValidationById(validationID)?.validationvalues ?? {};

        for (const value in values) {
            if (values[value].color) this.colors[value] = values[value].color;
        }
    }

    /**
     * black or white, whichever stays readable on the given background
     * @param background a colour as the domain validation stores it, as #rgb or #rrggbb
     */
    private textColor(background: string): string {
        const hex = background.replace('#', '');
        const full = hex.length == 3 ? hex.split('').map(part => part + part).join('') : hex;

        const red = parseInt(full.substring(0, 2), 16);
        const green = parseInt(full.substring(2, 4), 16);
        const blue = parseInt(full.substring(4, 6), 16);

        // a colour that cannot be read is treated as dark, which is what an unset badge looks like
        if (isNaN(red) || isNaN(green) || isNaN(blue)) return '#ffffff';

        // perceived brightness rather than the plain average: the eye weighs green most and blue least
        const brightness = (red * 299 + green * 587 + blue * 114) / 1000;

        return brightness > LIGHT_BACKGROUND_BRIGHTNESS ? '#000000' : '#ffffff';
    }
}
