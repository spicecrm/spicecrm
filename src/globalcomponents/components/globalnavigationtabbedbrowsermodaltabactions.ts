/**
 * @module GlobalComponents
 */
import {
  AfterViewInit, Component, QueryList, ViewChildren, Input, ElementRef,
  ChangeDetectionStrategy
} from '@angular/core';
import {navigation, objectTab} from '../../services/navigation.service';
import {language} from '../../services/language.service';

/**
 * renders a modal with the list of tabs and allows closing them, navigating to as well as providing some additonal informations
 */
@Component({
    selector: 'global-navigation-tabbed-browser-modal-tab-actions',
    templateUrl: '../templates/globalnavigationtabbedbrowsermodaltabactions.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class GlobalNavigationTabbedBrowserModalTabActions {

    @Input()public tab: objectTab;

    constructor(public navigation: navigation,public language: language) {

    }

    /**
     * closes a tab
     *
     * @param tabid
     */
   public closetab(tabid) {
        this.navigation.closeObjectTab(tabid);
    }

    /**
     * close the tab
     */
   public pintab(tab: objectTab) {
        this.navigation.togglePinnedTab(tab);
    }

    /**
     * clones the tab
     *
     * @param tab
     */
   public clonetab(tab: objectTab) {
        this.navigation.cloneTab(tab.id);
    }

}
