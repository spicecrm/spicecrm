/**
 * @module ObjectFields
 */
import {Component, Input, OnChanges, output, SimpleChanges, ChangeDetectionStrategy} from '@angular/core';
import {configurationService} from "../../services/configuration.service";

@Component({
    selector: 'field-email-emailaddress',
    templateUrl: '../templates/fieldemailemailaddress.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldEmailEmailAddress implements OnChanges
{
    /*
    * emit after typing
    */
    public onBlur = output();
    /*
    * @input email address data
    */
    @Input() public emailAddress: any = {};
    /*
    * @input has focus flag
    */
    @Input() public hasFocus: boolean = false;
    /**
     * true if the email regex match
     */
    public validInput: boolean = true;
    /**
     * backup the email address input field value
     */
    public backup: string;


    constructor(private configurationService: configurationService) {
    }

    /**
     * @return the email address string
     */
    get emailAddressText() {
        return this.emailAddress.email_address;
    }

    /**
     * set the email address string
     * @param value
     */
    set emailAddressText(value) {

        this.emailAddress.email_address = value;
        this.emailAddress.email_address_caps = value.toUpperCase();
        this.emailAddress.invalid_email = false;
    }

    public ngOnChanges(changes: SimpleChanges) {
        if (changes.emailAddress) {
            this.backup = this.emailAddress.email_address;
        }
    }

    public emitChanges() {

        if (this.backup == this.emailAddress.email_address) return;
        this.validateEmailAddress();
        this.onBlur.emit();
    }


    /**
     * validate the email address by regex
     * RFC 5322 regex to validate email address syntax
     * @private
     */
    public validateEmailAddress() {

        let validation = new RegExp('^(?:[a-z0-9!#$%&\'*+/=?^_`{|}~-]+(?:\\.[a-z0-9!#$%&\'*+/=?^_`{|}~-]+)*|"(?:[\x01-\x08\x0b\x0c\x0e-\x1f\x21\x23-\x5b\x5d-\x7f]|\\\\[\x01-\x09\x0b\x0c\x0e-\x7f])*")@(?:(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\\.)+[a-z0-9](?:[a-z0-9-]*[a-z0-9])?|\\[(?:(?:25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\\.){3}(?:25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?|[a-z0-9-]*[a-z0-9]:(?:[\x01-\x08\x0b\x0c\x0e-\x1f\x21-\x5a\x53-\x7f]|\\\\[\x01-\x09\x0b\x0c\x0e-\x7f])+)\\])$');

        if (this.configurationService.data.systemparameters.international_email_addresses) {
            validation = new RegExp('(?:[\u00A0-\uD7FF\uE000-\uFFFF-a-z0-9!#$%&\'*+/=?^_`{|}~-]+(?:\\.[\u00A0-\uD7FF\uE000-\uFFFF-a-z0-9!#$%&\'*+/=?^_`{|}~-]+)*|"(?:[\x01-\x08\x0b\x0c\x0e-\x1f\x21\x23-\x5b\x5d-\x7f]|\\\\[\x01-\x09\x0b\x0c\x0e-\x7f])*")@(?:(?:[\u00A0-\uD7FF\uE000-\uFFFF-a-z0-9](?:[\u00A0-\uD7FF\uE000-\uFFFF-a-z0-9-]*[\u00A0-\uD7FF\uE000-\uFFFF-a-z0-9])?\\.)+[\u00A0-\uD7FF\uE000-\uFFFF-a-z0-9](?:[\u00A0-\uD7FF\uE000-\uFFFF-a-z0-9-]*[\u00A0-\uD7FF\uE000-\uFFFF-a-z0-9])?|\\[(?:(?:(2(5[0-5]|[0-4][0-9])|1[0-9][0-9]|[1-9]?[0-9]))\\.){3}(?:(2(5[0-5]|[0-4][0-9])|1[0-9][0-9]|[1-9]?[0-9])|[a-z0-9-]*[a-z0-9]:(?:[\x01-\x08\x0b\x0c\x0e-\x1f\x21-\x5a\x53-\x7f]|\\\\[\x01-\x09\x0b\x0c\x0e-\x7f])+)\\])');
        }

        this.validInput = validation.test(this.emailAddress.email_address);
    }
}
