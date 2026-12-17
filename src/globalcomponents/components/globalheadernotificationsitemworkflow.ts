/**
 * @module GlobalComponents
 */
import {Component, computed, inject, input, output} from '@angular/core';
import {Router} from '@angular/router';
import {NotificationI, WorkflowNotificationInfosI} from "../../services/interfaces.service";
import {notification} from "../../services/notification.service";

/**
 * display a notification item for a workflow task assigned on the record of the notification
 */
@Component({
    selector: 'global-header-notifications-item-workflow',
    templateUrl: '../templates/globalheadernotificationsitemworkflow.html',
    standalone: false
})
export class GlobalHeaderNotificationsItemWorkflow {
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
     * the workflow task the notification is about
     */
    public workflowTask = computed<WorkflowNotificationInfosI | undefined>(() => this.notification().additional_infos as WorkflowNotificationInfosI);

    /**
     * the notification service, closes a pushed notification
     */
    public notificationService = inject(notification);

    /**
     * the router, opens the record of the notification
     */
    private router = inject(Router);

    /**
     * opens the record of the workflow the task was assigned on and emits recordOpened$
     */
    public openRecord(): void {
        this.router.navigate(['/module/' + this.notification().bean_module + '/' + this.notification().bean_id]);
        this.recordOpened$.emit();
    }
}
