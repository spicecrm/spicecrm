/**
 * @module SystemComponents
 */
import {ChangeDetectorRef, Component, Renderer2, ChangeDetectionStrategy} from '@angular/core';
import {toast} from '../../services/toast.service';
import {layout} from '../../services/layout.service';

@Component({
    selector: 'system-toast-container',
    templateUrl: '../templates/systemtoastcontainer.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemToastContainer {

    constructor(public toast: toast, public layout: layout, public renderer: Renderer2, public cdr: ChangeDetectorRef) {
        this.renderer.listen('window', 'resize', () => this.cdr.detectChanges());

    }

    get isnarrow() {
        return this.layout.screenwidth == 'small';
    }

    get toastContainerStyle() {
        return !this.isnarrow ? {'width': '30rem', 'margin-left': 'calc(50% - 15rem)'} : {};
    }

    get toastStyle() {
        return this.isnarrow ? {'min-width': 'unset', 'border-radius': 0, 'border-bottom': '1px solid #fff'} : {};
    }

    public getToastClass(type, theme) {
        let toastclass = '';
        switch (theme) {
            case 'alert':
                toastclass = 'slds-notify_alert slds-theme--alert-texture ';
                break;
            default:
                toastclass = 'slds-notify_toast ';
                break;
        }

        switch (type) {
            case 'success':
                toastclass += 'slds-theme_success';
                break;
            case 'warning':
                toastclass += 'slds-theme_warning';
                break;
            case 'error':
                toastclass += 'slds-theme_error';
                break;
        }

        return this.isnarrow ? toastclass + ' slds-size_1-of-1 slds-m-around_none' : toastclass;
    }

    public getToastIcon(type) {
        switch (type) {
            case 'success':
                return 'success';
            case 'warning':
                return 'warning';
            case 'error':
                return 'error';
            default:
                return 'info';
        }
    }
}
