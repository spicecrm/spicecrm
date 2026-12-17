import {Component, signal, SkipSelf, ChangeDetectionStrategy} from '@angular/core';
import {fieldGeneric} from "../../../objectfields/components/fieldgeneric";
import {Router} from "@angular/router";
import {model} from "../../../services/model.service";
import {view} from "../../../services/view.service";
import {language} from "../../../services/language.service";
import {metadata} from "../../../services/metadata.service";

@Component({
    selector: 'prospect-lists-person-email-address-field',
    templateUrl: '../templates/prospectlistspersonemailaddressfield.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class ProspectListsPersonEmailAddressField extends fieldGeneric {

    public emailAddresses;
    public useMultiEmail = signal<boolean>(false);
    ngOnInit() {
        super.ngOnInit();
        if (this.model.parentmodel && this.model.module == 'ProspectLists') {
            this.emailAddresses = this.model.parentmodel.data.email_addresses.beans;
            this.useMultiEmail.set(this.model.data.allow_multiple_emails_per_target);
        } else {
            this.emailAddresses = this.model.data.email_addresses.beans;
            this.useMultiEmail.set(this.model.parentmodel.data.allow_multiple_emails_per_target);
        }
    }

    /**
     * set the id from the emailAddress and ignore invalid
     * @param emailAddress
     */
    set value(emailAddress) {
        if (emailAddress?.invalid_email == '1') return;
        this.model.setField(this.fieldname, emailAddress?.relid ?? '');
    }

    get value() {
        return this.model.getField(this.fieldname);
    }

    /**
     * angular ngFor track by function
     * @param index
     */
    public trackByFn(index: number): number {
        return index;
    }
}