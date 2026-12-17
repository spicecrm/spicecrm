/**
 * @module ObjectComponents
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';
import {subscription} from "../../services/subscription.service";
import {model} from "../../services/model.service";
import {metadata} from "../../services/metadata.service";

/**
 * @deprecated - replaced by icon in page header
 *
 * renders an interactive icon in the page header to manage notification subscriptions
 */
@Component({
    selector: 'object-subscription-button',
    templateUrl: '../templates/objectsubscriptionbutton.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectSubscriptionButton {

    /**
     * indicator that we are subscribging or uinsubscribing currently
     *
     * @private
     */
    public inProcess: boolean = false;

    constructor(public subscriptionService: subscription,
                public metadata: metadata,
                public model: model) {
    }

    /**
     * toggle add/remove subscription for a record
     * called from parent
     */
    public toggleSubscribe() {
        this.inProcess = true;
        if (this.subscriptionService.hasSubscription(this.model.id)) {
            this.subscriptionService.unsubscribeBean(this.model.id, this.model.module).subscribe(
                res => this.inProcess = false,
                err => this.inProcess = false
            );
        } else {
            this.subscriptionService.subscribeBean(this.model).subscribe(
                res => this.inProcess = false,
                err => this.inProcess = false
            );
        }
    }
}
