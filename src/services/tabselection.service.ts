/**
 * @module services
 */
import {Injectable} from '@angular/core';
import {Subject} from 'rxjs';

/**
 * provided by a component to open tabs of the tab containers inside it by the label of the tab
 */
@Injectable()
export class TabSelectionService {

    /**
     * emits the label of the tab to open
     */
    public tabRequested$ = new Subject<string>();

    /**
     * asks the tab containers inside the providing component to open the tab with the given label
     * @param tabLabel
     */
    public selectTab(tabLabel: string): void {
        this.tabRequested$.next(tabLabel);
    }
}
