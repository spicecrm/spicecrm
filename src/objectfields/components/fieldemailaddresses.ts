/**
 * @module ObjectFields
 */
import {Component, OnInit, ChangeDetectionStrategy} from '@angular/core';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';
import {fieldGeneric} from './fieldgeneric';
import {Router} from '@angular/router';
import {broadcast} from "../../services/broadcast.service";
import {backend} from "../../services/backend.service";
import {modal} from "../../services/modal.service";
import {forkJoin} from "rxjs";
import {map} from "rxjs/operators";

declare var _;

/**
 * Handle displaying and managing multiple email addresses
 */
@Component({
    selector: 'field-email-addresses',
    templateUrl: '../templates/fieldemailaddresses.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldEmailAddresses extends fieldGeneric implements OnInit {
    /**
     * holds the input radio unique name for the primary radio button
     */
    public primaryInputRadioName: string = _.uniqueId('field-email-address-');
    /**
     * holds the can add boolean to display/hide add button
     */
    public canAdd: boolean = false;
    /**
     * true to display/hide input new email address
     */
    public isAdding: boolean = false;
    /**
     * true to set the focus in the input field of new email address
     */
    public hasFocus: boolean = false;
    /**
     * holds the current focused email address
     */
    public focusedEmailAddress: string;
    /**
     * holds the email addresses locally
     */
    public emailAddresses = [];

    /**
     * property for loading spinner
     */
    public isloading: boolean;
    /**
     * when the single mode is active save an email addresses list of other not primary addresses if exist
     */
    public singleModeHiddenAddresses = [];

    /**
     * holds the new input email address data
     */
    public inputNewEmailAddress: {id?, primary_address, invalid_email, email_address, opt_in_status?, isNew?} = {
        primary_address: '', invalid_email: 0, email_address: ''
    };

    constructor(public model: model,
                public view: view,
                public language: language,
                public metadata: metadata,
                public broadcast: broadcast,
                public router: Router,
                public backend: backend,
                public modal: modal) {
        super(model, view, language, metadata, router);
        this.subscribeToDataChange();

    }

    /**
     * call to initialize the field value and subscribe to mode changes
     */
    public ngOnInit() {
        this.initialize();
        this.subscribeToModeChange();
    }

    /**
     * open hidden addresses modal to enable set a hidden address to primary
     */
    public openHiddenAddressesModal() {

        const options = this.singleModeHiddenAddresses.map(e => ({
            value: e.id,
            disabled: !this.view.isEditMode(),
            display: `${e.email_address} ${e.invalid_email == 1 ? `(${this.language.getLabel('LBL_INVALID_EMAIL')})` : ''}`        }));

        this.modal.prompt('input', null, 'LBL_EMAIL_ADDRESSES', 'default', null, options, 'radio')
            .subscribe(answer => {
                if (!answer || !this.view.isEditMode()) return;
                const emailAddress = this.singleModeHiddenAddresses.find(e => e.id == answer);
                emailAddress.invalid_email = 0;
                this.emailAddresses.push(emailAddress);
                this.singleModeHiddenAddresses = this.singleModeHiddenAddresses.filter(e => e.id != answer);
                this.setPrimary(emailAddress);
            });
    }

    /**
     * prepare email addresses to delete
     * @param emailAddress
     */
    public processDelete(emailAddress){

        this.emailAddresses = this.emailAddresses.filter(e => e.id !== emailAddress.id);

        if (!emailAddress.isNew) {
            this.model.removeRelatedRecords('email_addresses', [emailAddress.id]);
        } else {
            this.model.setRelatedRecords('email_addresses', this.emailAddresses);
        }

        if (this.emailAddresses.length == 0) {
            this.setEmail1Field(undefined);
        }

        if (!!this.fieldconfig.singleMode) {
            this.canAdd = true;
            this.startAdding();
        }

        // enforce a duplicate check
        this.model.duplicateCheckOnChange([], true);

    }

    /**
     * delete the email address from the array triggered by delete button
     * @param emailAddress
     */
    public handleOnDelete(emailAddress: { id?, primary_address, invalid_email, email_address, opt_in_status?, isNew?, relid? }) {
        this.isloading = true;
        // check if email address is linked to a prospect list
        this.backend.getRequest(`module/ProspectLists/items/checkExisting/emailAddress/${emailAddress.relid}`, {isPrimary: emailAddress.primary_address == 1}).subscribe(res => {

            if (res.length == 0) {
                this.processDelete(emailAddress);
            } else {
                let text = emailAddress.primary_address == 1 ? this.language.getLabel('LBL_DELETE_PRIMARY_EMAIL') : this.language.getLabelFormatted('LBL_EMAIL_ADDRESS_IN_USE', [res.join(', '), emailAddress.email_address]);
                this.modal.confirm(text, 'QST_REMOVE_ENTRY').subscribe({
                    next: (res) => {
                        if (!res) return;
                        this.processDelete(emailAddress);
                    }
                })
            }
            this.isloading = false;
        });

    }

    /**
     * open the email link by mailto in browser
     * @param emailAddress
     */
    public sendEmail(emailAddress: {id?, primary_address, invalid_email, email_address, opt_in_status?, isNew?}) {
        if (emailAddress.invalid_email == 1) return;
        window.location.assign('mailto:' + emailAddress.email_address);
    }

    /**
     * A function that defines how to track changes for items in the iterable (ngForOf).
     * https://angular.io/api/common/NgForOf#properties
     * @param index
     * @param item
     */
    public trackByFn(index, item): string | number {
        return item.id;
    }

    /**
     * set the primary email address
     * @param emailAddress
     */
    public setPrimary(emailAddress: { id?, primary_address, invalid_email, email_address, opt_in_status?, isNew? }) {

        if (emailAddress.invalid_email == 1) {
            return;
        }

        this.emailAddresses.forEach(addr => {
            if (addr.id == emailAddress.id) {
                addr.primary_address = '1';
                this.setEmail1Field(emailAddress);
            } else {
                addr.primary_address = '0';
            }
        });
        this.model.addRelatedRecords('email_addresses', this.emailAddresses);
    }

    /**
     * push an empty email address to the array
     * disable adding new one before typing in
     */
    public startAdding() {
        this.hasFocus = false;

        if (!this.canAdd) return;

        if(this.canAdd && !this.isAdding) this.hasFocus = true;
        this.isAdding = true;
        this.canAdd = false;
    }

    /**
     * subscribe to model.loaded broadcast message
     * @private
     */
    public subscribeToDataChange() {
        this.subscriptions.add(
            this.broadcast.message$.subscribe(msg => {
                if (msg.messagetype != 'model.loaded') return;
                this.initialize();
            })
        );

        this.subscriptions.add(
            this.model.observeFieldChanges('email_addresses').subscribe(() => {

                this.emailAddresses = this.model.getRelatedRecords('email_addresses');

                if (this.fieldconfig.singleMode && this.emailAddresses.length > 0) {
                    this.singleModeHiddenAddresses = this.emailAddresses.filter(e => e.primary_address != 1);
                    const address = this.emailAddresses.find(e => e.primary_address == 1);
                    this.emailAddresses = address ? [address] : [];
                }

                // check if we have at least one email address and if we are in is adding but no email has been inputted
                // this is the case if we have a new record or edit an existing without email address but from other areas an email address is added
                // then cancel the adding process so only the now one email address remains
                if (this.emailAddresses.length > 0 && this.isAdding) {
                    if (!this.inputNewEmailAddress.email_address) this.isAdding = false;
                }

            })
        );
    }

    /**
     * set email1 field value
     * @param emailAddress
     * @private
     */
    public setEmail1Field(emailAddress: { id?, primary_address, invalid_email, email_address, opt_in_status?, isNew? }) {
        if (emailAddress?.invalid_email == 1 || emailAddress?.email_address == this.model.getField('email1')) {
            return;
        }
        this.model.setField('email1', emailAddress?.email_address);
    }

    /**
     * subscribe to mode change to initialize a new email address if needed
     * @private
     */
    public subscribeToModeChange() {
        this.subscriptions.add(
            this.view.mode$.subscribe(() => {
                this.initialize();
                this.cancelAdding();
            })
        );
    }

    /**
     * if the field is undefined set the initial value
     * set field status and can add value
     * @private
     */
    public initialize() {

        this.emailAddresses = this.model.getRelatedRecords('email_addresses');

        if (this.fieldconfig.singleMode && this.emailAddresses.length > 0) {
            this.singleModeHiddenAddresses = this.emailAddresses.filter(e => e.primary_address != 1);
            const address = this.emailAddresses.find(e => e.primary_address == 1);
            this.emailAddresses = address ? [address] : [];
        }

        if (!this.isEditMode()) return;

        // if(this.fieldconfig.editable != true){
        //     this.view.isEditable = false;
        // }

        if (!Array.isArray(this.emailAddresses) || this.emailAddresses.length == 0) {
            this.model.initializeField('email_addresses', {beans: {}, beans_relations_to_delete: {}});
            this.emailAddresses = [];
            this.canAdd = true;
            this.startAdding();
        } else {
            this.setCanAdd();
        }
    }

    /**
     * set the email addresses field after handling the entries
     * set field invalid status
     * set can add boolean
     * @private
     */
    public setEmailAddressesField() {

        this.pushNewEmailAddress();

        const emailAddresses = this.getUniqueCleanEmailAddresses();
        this.model.addRelatedRecords('email_addresses', emailAddresses.unique);
        // rollback the deleted empty addresses if they were refilled
        this.model.rollbackRemovedRelatedRecords('email_addresses', emailAddresses.unique.map(e => e.id));
        this.model.removeRelatedRecords('email_addresses', emailAddresses.deletedIds);

        this.setEmail1Field(
            emailAddresses.unique.find(e => e.primary_address == '1')
        );

        this.model.duplicateCheckOnChange([], true);

        this.setCanAdd();
    }

    /**
     * push the new input email address to the emailAddresses array
     */
    public pushNewEmailAddress() {

        if (!this.isAdding || this.inputNewEmailAddress.invalid_email == 1 || this.emailAddresses.some(e => e.email_address == this.inputNewEmailAddress.email_address)) return;

        if (this.emailAddresses.length == 0) {
            this.inputNewEmailAddress.primary_address = 1;
        }
        this.inputNewEmailAddress.id = this.model.generateGuid();
        this.inputNewEmailAddress.isNew = true;

        this.focusedEmailAddress = this.inputNewEmailAddress.id;

        this.emailAddresses.push({...this.inputNewEmailAddress});
        this.cancelAdding();
    }

    /**
     * set can add boolean if all email addresses are valid and we are not in single mode
     * @private
     */
    public setCanAdd() {
        this.canAdd = !this.fieldconfig.singleMode ? true : this.emailAddresses.length == 0;
    }

    /**
     * return unique email addresses and filter out the empty once
     * @return any[]
     * @private
     */
    public getUniqueCleanEmailAddresses(): { deletedIds, unique } {

        const unique = [];
        const deletedIds = this.emailAddresses.filter(emailAddress => !emailAddress.email_address).map(e => e.id);

        this.emailAddresses.concat(this.singleModeHiddenAddresses)
            .filter(emailAddress => !!emailAddress.email_address)
            .forEach(emailAddress => {
                if (!unique.some(e => e.email_address == emailAddress.email_address)) {
                    unique.push(emailAddress);
                } else if (!emailAddress.isNew) {
                    deletedIds.push(emailAddress.id);
                }
            });

        return {deletedIds, unique};
    }

    /**
     * clear the email address input data
     */
    public cancelAdding() {

        this.inputNewEmailAddress = {
            id: '', primary_address: '', invalid_email: 0, email_address: ''
        };

        if (this.emailAddresses.length > 0) {
            this.isAdding = false;
            this.setCanAdd();
        }
    }

    /**
     * confirm reset the bounce counter field
     * @param emailAddress
     */
    public confirmResetBounceCounter(emailAddress) {
        this.modal.confirm('MSG_RESET_BOUNCE_COUNTER', 'MSG_RESET_BOUNCE_COUNTER').subscribe(answer => {
            if (!answer) return;
            emailAddress.bounced_count = 0;
            emailAddress.invalid_email = 0;

            if (!this.emailAddresses.some(e => e.primary_address == 1)) {
                this.setPrimary(emailAddress);
            }

            this.setEmailAddressesField();
        });
    }

    /**
     * update opt in status
     * @param status
     * @param emailAddress
     */
    public updateOptInStatus(status: 'opted_in' | 'pending' | 'opted_out', emailAddress) {
        emailAddress.opt_in_status = status;
        this.setEmailAddressesField();
    }

    /**
     * set email address to valid
     * @param emailAddress
     */
    public setValid(emailAddress) {
        emailAddress.invalid_email = 0;
        this.setEmailAddressesField();
    }
}

