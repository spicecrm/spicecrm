/**
 * @module ObjectFields
 */
import {ChangeDetectorRef, Component, OnChanges, OnInit, SimpleChanges, ChangeDetectionStrategy} from '@angular/core';
import {Router} from '@angular/router';

import {model} from '../../../services/model.service';
import {view} from '../../../services/view.service';
import {language} from '../../../services/language.service';
import {metadata} from '../../../services/metadata.service';
import {configurationService} from '../../../services/configuration.service';
import {backend} from "../../../services/backend.service";
import {userpreferences} from "../../../services/userpreferences.service";

import {fieldGeneric} from "../../../objectfields/components/fieldgeneric";

declare var _: any;

/**
 * list all available mailboxes
 */
@Component({
    templateUrl: '../templates/fieldmailboxes.html',
    selector: 'field-mailboxes',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldMailboxes extends fieldGeneric implements OnInit {
    /**
     * the available mailboxes
     */
    public options: any[] = [];

    /**
     * config for zip compress
     */
    public mailboxZipConfig: string;

    /**
     * config for send read receipt
     */
    public mailboxReadReceiptConfig: string;

    /**
     * config for attachments as download link
     */
    public mailboxDownloadLinkConfig: string;

    constructor(
        public model: model,
        public view: view,
        public language: language,
        public metadata: metadata,
        public router: Router,
        public backend: backend,
        public configuration: configurationService,
        public userpreferences: userpreferences,
        public cdRef: ChangeDetectorRef
    ) {
        super(model, view, language, metadata, router);
    }

    /**
     * getter for the value
     */
    get value() {
        return this.model.getField(this.fieldname);
    }

    /**
     * overrides the setter and stores the value also in the preferences
     *
     * @param val the new value
     */
    set value(val) {
        this.model.setField(this.fieldname, val);
    }

    /**
     * returns the scope for the mailbox field from teh config
     */
    get scope() {
        return this.fieldconfig.scope ? this.fieldconfig.scope : 'outboundsingle';
    }

    /**
     * returns the css classes
     */
    public getFieldClass() {
        if (this.hasOptionsMenu) {
            this.addCssClass('slds-has-flexi-truncate');
            return this.css_classes;
        }

        let sum = this.receiptHidden + this.zipHidden + this.downloadLinkHidden;
        switch (sum){
            case 0:
                this.addCssClass('slds-size_1-of-4');
                break;
            case 1:
                this.addCssClass('slds-size_1-of-2');
                break;
            case 2:
                this.addCssClass('slds-size_3-of-4');
                break;
            case 3:
                this.addCssClass('slds-size_1-of-1');
                break;
        }
        return this.css_classes;
    }

    /**
     * set the value from the user preferences
     * get the options
     */
    public ngOnInit() {
        super.ngOnInit();
        this.getOptions();
        this.setConfigSettings(this.value);
    }

    /**
     * gets the mailbox options for the select
     */
    public getOptions() {

        const options = this.configuration.getData(`mailboxes${this.scope}`);

        if (_.isEmpty(options)) {
            this.backend.getRequest("module/Mailboxes/scope", {scope: this.scope}).subscribe(
                (results: any) => {

                    this.options = results.sort((a, b) => a.display.localeCompare(b.display));

                    // cache the options
                    this.configuration.setData(`mailboxes${this.scope}`, this.options);

                    // set teh value from teh preferences
                    this.setValueFromPreferences();

                    this.cdRef.detectChanges();
                });
        } else {
            this.options = options;

            // set teh value from the preferences
            this.setValueFromPreferences();
        }
    }

    /**
     * defines how to track changes for items in the iterable (ngForOf).
     * https://angular.io/api/common/NgForOf#properties
     * @param index
     * @param item
     * @return item.value
     */
    public trackByFn(index, item) {
        return item.value;
    }

    /**
     * loads teh default value from the preferences and sets it
     * @private
     */
    public setValueFromPreferences() {

        if (!!this.value || !!this.fieldconfig.disableCache) return;

        const fromPreferences = this.userpreferences.getPreference(`defaultmailbox_${this.scope}`);
        if (fromPreferences && this.isEditMode()) {
            this.model.setField(this.fieldname, fromPreferences, false);
            this.setConfigSettings(fromPreferences);
        }

        this.subscriptions.add(
            this.model.mode$.subscribe(mode => {
                if (mode != 'edit' || !!this.value) return;
                const fromPreferences = this.userpreferences.getPreference(`defaultmailbox_${this.scope}`);
                if (fromPreferences) {
                    this.model.setField(this.fieldname, fromPreferences)
                } else if (this.options.length > 0){
                    this.model.setField(this.fieldname, this.options[0].id)
                }
            })
        );
    }

    /**
     * set the value to the preferences as default mailbox
     * @param value
     * @private
     */
    public setToPreferences(value: string) {

        if (!!this.fieldconfig.disableCache) return;

        this.userpreferences.setPreference(`defaultmailbox_${this.scope}`, value);
    }

    /**
     * react to changes in the chosen mailbox
     * @param value
     */
    public onChange(value){
        this.setConfigSettings(value);
        this.setZip(undefined);
        this.setReadReceipt(undefined);
        this.setDownloadLink(undefined);
        this.setToPreferences(value);
    }

    /**
     * get config to disable zip compress checkbox
     */
    get zipDisabled() {
        const isDisabled = !this.mailboxZipConfig || this.mailboxZipConfig == '0' || this.model.getField('downloadlink_attachments') == 1;

        if (isDisabled) {
            this.model.setField('zip_compress', undefined, false);
        }

        return isDisabled;
    }

    /**
     * get config to disable send read receipt checkbox
     */
    get receiptDisabled() {
        return !this.mailboxReadReceiptConfig || this.mailboxReadReceiptConfig == '0';
    }

    /**
     * get config to disable send download link checkbox
     */
    get downloadLinkDisabled() {
        return !this.mailboxDownloadLinkConfig || this.mailboxDownloadLinkConfig == '0';
    }

    /**
     * true when the mailbox options are offered in the options menu of the emails module instead of as checkboxes
     */
    get hasOptionsMenu(): boolean {
        return !!this.fieldconfig.optionsMenu;
    }

    /**
     * get config to hide zip compress checkbox
     */
    get zipHidden() {
        return this.fieldconfig.hideZipCompress || this.hasOptionsMenu;
    }

    /**
     * get config to hide send read receipt checkbox
     */
    get receiptHidden() {
        return this.fieldconfig.hideReadReceipt || this.hasOptionsMenu;
    }

    /**
     * get config to hide downloadlink checkbox
     * Hide when disabled
     */
    get downloadLinkHidden() {
        return this.fieldconfig.hideDownloadLink || this.downloadLinkDisabled || this.hasOptionsMenu;
    }

    /**
     * get congig for specific mailbox if zip compress and send read receipt are enabled
     * @param mailboxId
     * @private
     */
    private setConfigSettings(mailboxId: string) {
        if (!!mailboxId) {
            let mailboxData = this.configuration.getData(`mailboxes${this.scope}`);
            if (!mailboxData) {
                this.backend.getRequest("module/Mailboxes/scope", {scope: this.scope}).subscribe(
                    (results: any) => {
                        this.options = results.sort((a, b) => a.display.localeCompare(b.display));
                        this.mailboxZipConfig = this.options.find(id => id.value == mailboxId).zip_compress;
                        this.mailboxReadReceiptConfig = this.options.find(id => id.value == mailboxId).send_read_receipt;
                        this.mailboxDownloadLinkConfig = this.options.find(id => id.value == mailboxId).downloadlink_attachments;
                    })
            } else {
                const selectedMailboxData = this.configuration.getData(`mailboxes${this.scope}`).find(id => id.value == mailboxId);
                this.mailboxZipConfig = selectedMailboxData.zip_compress;
                this.mailboxReadReceiptConfig = selectedMailboxData.send_read_receipt;
                this.mailboxDownloadLinkConfig = selectedMailboxData.downloadlink_attachments;
            }
        }
    }

    /**
     * set zip compress value
     * @param value
     */
    public setZip(value) {
        if (this.zipDisabled) {
            value = 0;
        }

        this.model.setField('zip_compress', value);
    }

    /**
     * set send read receipt value
     * @param value
     */
    public setReadReceipt(value){
        if (this.receiptDisabled) {
            value = 0;
        }
        this.model.setField('send_read_receipt', value);
    }

    /**
     * set send download link value
     * @param value
     */
    public setDownloadLink(value){
        if (this.downloadLinkDisabled) {
            value = 0;
        }
        this.model.setField('downloadlink_attachments', value);
    }
}
