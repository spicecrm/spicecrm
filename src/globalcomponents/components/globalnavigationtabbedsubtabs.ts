/**
 * @module GlobalComponents
 */
import {
  Component,
  computed,
  DestroyRef,
  ElementRef,
  inject,
  input,
  QueryList,
  Signal,
  ViewChild,
  ViewChildren,
  ChangeDetectionStrategy
} from '@angular/core';
import {takeUntilDestroyed} from "@angular/core/rxjs-interop";
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {navigation, objectTab} from '../../services/navigation.service';

import {GlobalNavigationTabbedSubtabItem} from "./globalnavigationtabbedsubtabitem";
import {GlobalNavigationTabbedSubTabMoreTab} from "./globalnavigationtabbedsubtabmoretab";

/**
 * renders the sub tab bar for the tabbed navigation with the sub tabs of the passed in parent tab
 */
@Component({
    selector: 'global-navigation-tabbed-subtabs',
    templateUrl: '../templates/globalnavigationtabbedsubtabs.html',
    host: {
        '(window:resize)': 'handleResize()'
    },
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class GlobalNavigationTabbedSubtabs {

    /**
     * the parent tab object
     */
    public parenttab = input<objectTab>();

    /**
     * reference to the navigation tabs
     */
    @ViewChildren(GlobalNavigationTabbedSubtabItem)public subMenuTabs: QueryList<GlobalNavigationTabbedSubtabItem>;

    /**
     * reference to the more item
     */
    @ViewChild(GlobalNavigationTabbedSubTabMoreTab)public subMenuMore: GlobalNavigationTabbedSubTabMoreTab;

    /**
     * the sub tabs of the parent tab with the pinned ones first, recalculated only when the tabs or the parent tab change
     */
    public subtabs: Signal<objectTab[]> = computed(() => {
        this.navigation.objectTabsRevision();
        return this.navigation.getSubTabs(this.parenttab()?.id).sort((t1, t2) => {
            if ((t1.pinned && t2.pinned) || (!t1.pinned && !t2.pinned)) return 0;
            return t1.pinned ? -1 : 1;
        });
    });

    /**
     * the metadata service
     */
    public metadata = inject(metadata);

    /**
     * the language service
     */
    public language = inject(language);

    /**
     * the navigation service
     */
    public navigation = inject(navigation);

    /**
     * the element reference of the component
     */
    public elementRef = inject(ElementRef);

    /**
     * the destroy reference used to clean up the subscriptions
     */
    private destroyRef = inject(DestroyRef);

    constructor() {
        this.navigation.objectTabsChange$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => {
            // little bit of an ugly trick to come after the change detection run
            window.setTimeout(() => {
                this.handleResize();
            });
        });
    }

    /**
     * handle the resize and calculöate the total width as well as overflow
     */
   public handleResize() {

        // caluclate the width of the various items
        let left = this.elementRef.nativeElement.getBoundingClientRect().left;
        let totalWidth = window.innerWidth - left;

        // get the width of the more item
        this.subMenuMore.elementRef.nativeElement.classList.remove('slds-hide');
        this.subMenuMore.elementRef.nativeElement.classList.add('slds-hidden');
        this.subMenuMore.moreObjects = [];
        let moreWidth = this.subMenuMore.tabWidth;

        this.subMenuTabs.forEach(thisitem => {
            thisitem.elementRef.nativeElement.classList.remove('slds-hide');
            thisitem.elementRef.nativeElement.classList.add('slds-hidden');
        });

        let usedWidth = 0;
        let showmore = false;
        this.subMenuTabs.forEach((thisItem, itemIndex) => {
            let itemwidth = thisItem.elementRef.nativeElement.getBoundingClientRect().width;
            usedWidth += itemwidth;
            if (showmore || (itemIndex + 1 == this.subMenuTabs.length && usedWidth > totalWidth) || (itemIndex + 1 < this.subMenuTabs.length &&  usedWidth > totalWidth - moreWidth)) {
                // special handling for last element
                // if (showmore || itemIndex + 1 < this.menuTabs.length || itemwidth < moreWidth) {
                thisItem.elementRef.nativeElement.classList.add('slds-hide');
                // this.moreModules.push(thisitem.element.nativeElement.attributes.getNamedItem('data-module').value);
                showmore = true;

                this.subMenuMore.moreObjects.push(thisItem.object);
                // }
            }
            thisItem.elementRef.nativeElement.classList.remove('slds-hidden');
        });

        if (showmore) {
            this.subMenuMore.elementRef.nativeElement.classList.remove('slds-hidden');
        } else {
            this.subMenuMore.elementRef.nativeElement.classList.add('slds-hide');
        }

        return true;
    }
}
