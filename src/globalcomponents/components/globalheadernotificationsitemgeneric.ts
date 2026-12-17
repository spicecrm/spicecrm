/**
 * @module GlobalComponents
 */
import {Component, computed, inject, input, output} from '@angular/core';
import {Router} from '@angular/router';
import {NotificationI} from "../../services/interfaces.service";
import {notification} from "../../services/notification.service";

/**
 * display a generic notification item, a click opens the record the notification is about
 */
@Component({
    selector: 'global-header-notifications-item-generic',
    templateUrl: '../templates/globalheadernotificationsitemgeneric.html',
    standalone: false
})
export class GlobalHeaderNotificationsItemGeneric {
    /**
     * holds the notification data
     */
    public notification = input.required<NotificationI>();

    /**
     * if true render the box template for new pushed notifications
     */
    public asBox = input<boolean>(false);

    /**
     * emits when the record of the notification was opened, the popover listing the notification closes on it
     */
    public recordOpened$ = output<void>();

    /**
     * true when the notification is about a record that can be opened
     */
    public hasRecord = computed<boolean>(() => !!this.notification().bean_module && !!this.notification().bean_id);

    /**
     * the notification service, closes a pushed notification
     */
    public notificationService = inject(notification);

    /**
     * the router, opens the record of the notification
     */
    private router = inject(Router);

    /**
     * opens the record of the notification and emits recordOpened$, does nothing for a notification without a record
     */
    public openRecord(): void {
        if (!this.hasRecord()) return;
        this.router.navigate(['/module/' + this.notification().bean_module + '/' + this.notification().bean_id]);
        this.recordOpened$.emit();
    }
}
