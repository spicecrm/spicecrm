/**
 * @module ObjectComponents
 */
import {
  AfterViewInit,
  Component, ElementRef, OnDestroy,
  OnInit, QueryList, Renderer2, ViewChild, ViewChildren, ViewContainerRef,
  ChangeDetectionStrategy, signal, viewChild, inject
} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {model} from '../../services/model.service';
import {language} from '../../services/language.service';
import {session} from '../../services/session.service';
import {TabSelectionService} from '../../services/tabselection.service';
import {Subscription} from "rxjs";

/**
 * renders a tabcontainer with separate tabs
 */
@Component({
    selector: 'object-tab-container',
    templateUrl: '../templates/objecttabcontainer.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectTabContainer implements OnInit, OnDestroy {
    /**
     * whether the overflow dropdown under the more button is open
     */
    public moreOpen = signal<boolean>(false);

    /**
     * the more button, a click outside of it closes the overflow dropdown
     */
    private moreButton = viewChild<ElementRef>('moreButton');

    /**
     * removes the document click listener registered while the overflow dropdown is open
     */
    private documentClickListener: () => void;

    private subscription = new Subscription();

    /**
     * the tab selection of a surrounding component, its requested tabs are opened here
     */
    private tabSelection = inject(TabSelectionService, {optional: true});

    /**
     * the index of the active tab
     */
    public activeTab: string;

    /**
     * holds which tabs have been activated. Since they are only rnedered when clicked or set to forcerender
     */
    public activatedTabs: number[] = [0];

    /**
     * the componentconfig
     */
    public componentconfig: any;

    /**
     * all items
     */
    public items: any[] = [];

    /**
     * the tabs to be rendered
     */
    public tabs: any[] = [];

    constructor(
        public language: language,
        public metadata: metadata,
        public model: model,
        public elementRef: ElementRef,
        public renderer: Renderer2,
        protected session: session) {

        // add a resize listener


        // add a subscription so we ge the information when the model is loaded to han dle ACL visibility
        this.subscription.add(
            this.model.loaded$.subscribe({
                next: (loaded) => {
                    if (loaded) {
                        this.refreshExcluded();
                    }
                }
            })
        )
    }

    /**
     * loads the tabs
     */
    public ngOnInit() {
        this.buildTabs();

        if (this.tabSelection) {
            this.subscription.add(this.tabSelection.tabRequested$.subscribe(tabLabel => this.setActiveTabByLabel(tabLabel)));
        }
    }

    /**
     * unsubscribe and destroy the resizelistener
     */
    public ngOnDestroy() {
        this.subscription.unsubscribe();
        this.removeDocumentClickListener();
    }

    /**
     * builds the tabs
     *
     * @private
     */
    private buildTabs(){
        // reset the tabs
        this.tabs = [];
        // empty items aray
        this.items = [];

        // get the items from teh config
        if (this.componentconfig && this.componentconfig.componentset) {
            this.items = this.metadata.getComponentSetObjects(this.componentconfig.componentset);
        } else {
            let componentconfig = this.metadata.getComponentConfig('ObjectTabContainer', this.model.module);
            this.items = this.metadata.getComponentSetObjects(componentconfig.componentset);
        }

        // iterate over the items
        for (let item of this.items) {
            // check if the tab is admin access only
            if ((item.componentconfig.adminonly && !this.session.isAdmin)) continue;
            let cItem = {...item.componentconfig};
            cItem.tabid = item.id;
            cItem.excluded = this.isHidden(item.componentconfig);
            this.tabs.push(cItem);
        }

        // set the first as actrive tab
        if(!this.activeTab) this.setActiveTab(this.tabs[0].tabid);
    }

    /**
     * whether each tab is kept out of the row by an ACL or a state of the model
     *
     * Recorded on the tab rather than asked for from the template: the check reads the model, and a
     * binding would run it on every change detection cycle of every tab.
     */
    public refreshExcluded(): void {
        this.tabs.forEach(tab => tab.excluded = this.isHidden(tab));
    }

    /**
     * returns if the item is hideden
     * @param itemconfig
     */
    public isHidden(itemconfig){
        // check that we have acl access
        if(itemconfig.acl && !this.model.checkAccess(itemconfig.acl)) return true;

        // check that we have mode state access
        if(itemconfig.requiredmodelstate && !this.model.checkModelState(itemconfig.requiredmodelstate)) return true;

        return false;
    }

    /**
     * chanmge teh active tab and render it
     * @param index
     */
    public setActiveTab(tabid) {
        this.activatedTabs.push(tabid);
        this.activeTab = tabid;
    }

    /**
     * opens the tab with the given label, nothing happens when there is no such tab
     * @param tabLabel
     */
    public setActiveTabByLabel(tabLabel: string): void {
        const tab = this.tabs.find(containerTab => containerTab.name == tabLabel);
        if (tab) this.setActiveTab(tab.tabid);
    }

    /**
     * checks if the tab is to be rendered or forced to be rendered. If not is will be (by ngIf only be rendered when the tab is selected
     * @param tabindex
     */
    public checkRenderTab(tabid) {
        return tabid == this.activeTab || this.activatedTabs.indexOf(tabid) > -1 || (this.tabs && this.tabs.find(t => t.tabid == tabid).forcerender);
    }

    /**
     * opens or closes the overflow dropdown, while open a click anywhere outside the more button closes it
     */
    public toggleOpen(): void {
        this.moreOpen.update(isOpen => !isOpen);

        if (!this.moreOpen()) {
            this.removeDocumentClickListener();
            return;
        }

        this.documentClickListener = this.renderer.listen('document', 'click', (event: MouseEvent) => this.closeOnOutsideClick(event));
    }

    /**
     * closes the overflow dropdown if the click happened outside the more button
     * @param event
     */
    private closeOnOutsideClick(event: MouseEvent): void {
        if (this.moreButton()?.nativeElement.contains(event.target as Node)) return;

        this.moreOpen.set(false);
        this.removeDocumentClickListener();
    }

    /**
     * removes the document click listener if one is registered
     */
    private removeDocumentClickListener(): void {
        this.documentClickListener?.();
        this.documentClickListener = undefined;
    }
}
