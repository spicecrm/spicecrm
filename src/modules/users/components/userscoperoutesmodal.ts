import {Component, ComponentRef, ChangeDetectionStrategy} from '@angular/core';
import {backendRouteI} from "../interfaces/users.interfaces";

/**
 * read only modal listing the backend routes covered by a given scope
 */
@Component({
    selector: 'user-scope-routes-modal',
    templateUrl: '../templates/userscoperoutesmodal.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class UserScopeRoutesModal {
    /**
     * the routes to display, set by the caller right after the modal opens
     */
    public routes: backendRouteI[] = [];
    /**
     * reference to the modal itself
     */
    public self: ComponentRef<this>;

    /**
     * close the modal
     */
    public close() {
        this.self.destroy();
    }
}
