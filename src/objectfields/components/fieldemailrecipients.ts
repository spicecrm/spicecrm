/**
 * @module ObjectFields
 */
import {Component, ElementRef, Injector, NgZone, OnInit, Optional, Renderer2, SkipSelf, ChangeDetectionStrategy, signal, WritableSignal} from '@angular/core';
import {model} from '../../services/model.service';
import {modal} from '../../services/modal.service';
import {view} from '../../services/view.service';
import {language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';
import {backend} from '../../services/backend.service';
import {navigation} from '../../services/navigation.service';
import {fieldGeneric} from './fieldgeneric';
import {Router} from '@angular/router';
import {CdkDragDrop, moveItemInArray} from "@angular/cdk/drag-drop";

/**
 * field to manage recipients email addresses
 */
@Component({
    selector: 'field-email-recipients',
    templateUrl: '../templates/fieldemailrecipients.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldEmailRecipients extends fieldGeneric implements OnInit {
    /**
     * filtered array of emails to be displayed for user
     */
    public displayValue: any[] = [];
    /**
     * show/hide cc input
     */
    public showCCField: boolean = false;
    /**
     * show/hide bcc input
     */
    public showBCCField: boolean = false;
    /**
     * show/hide reply to input
     */
    public showReplyToField: WritableSignal<boolean> = signal<boolean>(false);
    /**
     * true when the email has a reply to address
     */
    public hasReplyToAddress: WritableSignal<boolean> = signal<boolean>(false);
    /**
     * hold field focused value
     */
    public focused: boolean = false;
    /**
     * cdk dragging indicator
     */
    public dragging: boolean = false;
    /**
     * holds the click listener to remove it later
     */
    public clickListener: any;

    constructor(public model: model,
                public navigation: navigation,
                public view: view,
                public language: language,
                public metadata: metadata,
                public router: Router,
                public modal: modal,
                public injector: Injector,
                public backend: backend,
                public renderer: Renderer2,
                public elementRef: ElementRef,
                public zone: NgZone) {
        super(model, view, language, metadata, router);
    }

    /**
     * call to set the initial field value
     */
    public ngOnInit() {
        super.ngOnInit();
        this.subscribeToDataChanges();
        this.setInitialFieldValue();
    }

    /**
     * overwrite getter to write directly to recipient addresses
     */
    get value() {
        return this.model.getField('recipient_addresses');
    }

    /**
     * overwrite setter to write directly to recipient addresses
     *
     * @param val the new value
     */
    set value(val) {
        this.model.setField('recipient_addresses', val, false);
    }

    /**
     * subscribe to model data change and set the value and the display value
     */
    public subscribeToDataChanges() {

        this.subscriptions.add(
            this.model.observeFieldChanges('recipient_addresses').subscribe(() => {

                if (!Array.isArray(this.model.getField('recipient_addresses'))) return;

                this.setDisplayValue();
            })
        );

        this.subscriptions.add(
            this.model.observeFieldChanges('reply_to_addr').subscribe(() => this.setReplyToState())
        );
    }

    /**
     * set the reply to address indicator and show the reply to field when an address is set
     */
    public setReplyToState(): void {
        this.hasReplyToAddress.set(!!this.model.getField('reply_to_addr'));
        if (this.hasReplyToAddress()) this.showReplyToField.set(true);
    }

    /**
     * set the initial field value from recipient_addresses
     */
    public setInitialFieldValue() {

        if (!this.value) {
            this.value = [];
        }

        this.setDisplayValue();

        // check if any condition si met so no determination shoudl happen on the addresses
        if (this.model.getField('recipient_addresses').length > 0 || this.fieldconfig.nodetermination === true || this.fieldconfig.addresstype != 'to' || !this.model.getField('parent_type') || !this.model.getField('parent_id')) return;

        let cachedParent = this.navigation.getRegisteredModel(this.model.getField('parent_id'), this.model.getField('parent_type'));
        if(cachedParent){
            let parentemail = cachedParent.getField('email1');
            if(parentemail) {
                this.value.push({
                    parent_type: cachedParent.module,
                    parent_id: cachedParent.id,
                    email_address: parentemail,
                    id: this.model.generateGuid(),
                    address_type: 'to'
                });
                this.setDisplayValue();
            }
        } else {
            // try to determine addresses from Parent
            this.backend.getRequest(`module/${(this.model.getField('parent_type'))}/${(this.model.getField('parent_id'))}`).subscribe(parent => {
                if (!!parent.email1) {
                    this.value.push({
                        parent_type: this.model.getField('parent_type'),
                        parent_id: this.model.getField('parent_id'),
                        email_address: parent.email1,
                        id: this.model.generateGuid(),
                        address_type: 'to'
                    });
                    this.setDisplayValue();
                }
            });
        }

    }

    /**
     * set the display value
     */
    public setDisplayValue() {

        const addresses = this.model.getField('recipient_addresses');

        addresses.forEach(address => {
            if (address.address_type == 'cc') {
                this.showCCField = true;
            }
            if (address.address_type == 'bcc') {
                this.showBCCField = true;
            }
        });

        this.setReplyToState();

        const configAddressType = this.fieldconfig.addresstype ?? 'from';

        this.displayValue = addresses.filter(address => {
            if (configAddressType == 'to') {
                return address.address_type in {to: true, cc: true, bcc: true};
            } else {
                return address.address_type == configAddressType;
            }
        });
    }

    /**
     * show other recipient field
     * @param field
     * @param event
     */
    public showField(field: 'cc' | 'bcc' | 'replyto', event: MouseEvent) {

        event.stopPropagation();

        if (field == 'cc') {
            this.showCCField = true;
        } else if (field == 'bcc') {
            this.showBCCField = true;
        } else {
            this.showReplyToField.set(true);
        }

        this.setFocused();
    }

    /**
     * write the reply to address to the model
     * @param replyToAddress
     */
    public setReplyToAddress(replyToAddress: string): void {
        this.model.setField('reply_to_addr', replyToAddress);
        this.hasReplyToAddress.set(!!replyToAddress);
    }

    /**
     * handle the document click to check for click outside the search box and hide it
     */
    public addDocumentClickListener() {

        this.clickListener = this.renderer.listen('document', 'click', (event: MouseEvent) => {

            if (!this.elementRef.nativeElement.contains(event.target)) {
                this.setDisplayValue();
                this.focused = false;
                this.clickListener();
                this.clickListener = undefined;
            }
        });
    }

    /**
     * set focused boolean
     */
    public setFocused() {
        this.setDisplayValue();
        this.focused = true;
        if (!this.clickListener) this.addDocumentClickListener();

    }

    /**
     * handle drop move address between types
      * @param event
     */
    public handleDrop(event: CdkDragDrop<any>) {

        const previousIndex = this.value.findIndex(v => v == event.item.data);

        if (event.previousContainer.data != event.container.data) {
            this.value.some(addr => {
                if (event.item.data == addr) {
                    addr.address_type = event.container.data;
                    return true;
                }
            });
        }

        moveItemInArray(this.value, previousIndex, event.currentIndex);

        this.setDisplayValue();
    }
}
