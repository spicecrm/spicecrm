/**
 * @module GlobalComponents
 */
import {
    ChangeDetectionStrategy,
    Component,
    computed,
    DestroyRef,
    ElementRef,
    inject,
    Signal,
    Renderer2,
    signal,
    WritableSignal
} from '@angular/core';
import {takeUntilDestroyed, toSignal} from '@angular/core/rxjs-interop';
import {Router} from "@angular/router";
import {metadata} from '../../services/metadata.service';
import {recent} from '../../services/recent.service';
import {language} from '../../services/language.service';
import {favorite} from '../../services/favorite.service';
import {broadcast} from '../../services/broadcast.service';
import {navigation} from '../../services/navigation.service';

/**
 * one entry of the module list, with the flag whether it offers a submenu resolved once
 */
interface ModuleMenuRowI {
    /**
     * the module the row navigates to
     */
    module: string;
    /**
     * whether the row offers recent items, favorites or item actions
     */
    hasTrigger: boolean;
}

/**
 * the module dropdown list in the tabbed navigation
 */
@Component({
    selector: 'global-navigation-tabbed-menu-modules',
    templateUrl: '../templates/globalnavigationtabbedmenumodules.html',
    host: {
        'class': 'slds-context-bar__item slds-context-bar__item_divider-right slds-context-bar__dropdown-trigger slds-dropdown-trigger',
        '[class.slds-is-active]': 'isActive()',
        '[class.slds-dropdown-trigger_hover]': '!isKeyboardOpen()',
        '[class.slds-dropdown-trigger_click]': 'isKeyboardOpen()',
        '[class.slds-is-open]': 'isKeyboardOpen()',
        '(mouseenter)': 'prepareMenu()',
        '(mouseleave)': 'endKeyboardOpen()',
        '(document:keydown.control.m)': 'quickLaunch()'
    },
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class GlobalNavigationTabbedMenuModules {

    /**
     * resolves the module list and the per module menu configuration
     */
    public metadata = inject(metadata);

    /**
     * listens for the role change that rebuilds the module list
     */
    public broadcast = inject(broadcast);

    /**
     * holds the module the app currently shows
     */
    public navigation = inject(navigation);

    /**
     * routes to the module a user picks
     */
    public router = inject(Router);

    /**
     * translates the module names
     */
    public language = inject(language);

    /**
     * source of the recent items shown next to the module list
     */
    public recent = inject(recent);

    /**
     * source of the favorites shown next to the module list
     */
    public favorite = inject(favorite);

    /**
     * the host element and dropdown trigger, measured by the navigation
     */
    public elementRef = inject(ElementRef);

    /**
     * registers the keyboard listener while the menu is opened by keyboard
     */
    private renderer = inject(Renderer2);

    /**
     * ends the broadcast subscription with the component
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the menu items derived from the role
     */
    public menuItems: WritableSignal<string[]> = signal([]);

    /**
     * hides the dropdown after a pick even though the cursor still hovers the trigger, until the mouse enters again
     */
    public isSuppressed: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * keeps the dropdown open without hover after it was opened with control-m
     */
    public isKeyboardOpen: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the current active module
     */
    public activeModule: WritableSignal<string> = signal('');

    /**
     * the module list with the submenu flag resolved once per rebuild rather than on every check
     */
    public menuRows: Signal<ModuleMenuRowI[]> = computed(() =>
        this.menuItems().map(module => ({module, hasTrigger: this.showModuleTrigger(module)}))
    );

    /**
     * the id of the currently active tab
     */
    private activeTabId: Signal<string> = toSignal(this.navigation.activeTab$, {initialValue: this.navigation.activeTab});

    /**
     * whether the main tab is the active tab
     */
    public isActive: Signal<boolean> = computed(() => this.activeTabId() == 'main');

    /**
     * is initialized indicates if we have built the module list or need to rebuild it
     */
    private initialized: boolean = false;

    /**
     * removes the keyboard listener
     */
    private keyboardListener: () => void;

    constructor() {
        this.broadcast.message$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(message => {
            this.handleMessage(message);
        });
        this.destroyRef.onDestroy(() => this.endKeyboardOpen());
    }

    /**
     * opens the quick launcher on control-space
     */
    public quickLaunch(): void {
        this.toggleMenu();
    }

    /**
     * build the menu items based on the role
     */
    public buildMenuItems(): void {
        const menuItems: string[] = [];

        for (let module of this.metadata.getRoleModules(true)) {
            if (menuItems.some(i => i == module)) continue;
            menuItems.push(module);
        }

        this.menuItems.set(menuItems);
    }

    /**
     * whether the module offers anything behind its own submenu trigger
     * @param module
     */
    public showModuleTrigger(module: string): boolean {
        return this.trackRecent(module) || this.hasFavorites(module) || this.hasItemActions(module);
    }

    /**
     * set to true when the model is tracking and thus has recent items
     * @param module
     */
    public trackRecent(module: string): boolean {
        if (module) {
            return this.metadata.getModuleDefs(module)?.track == '1';
        }

        return false;
    }

    /**
     * whether the module keeps favorites
     * @param module
     */
    public hasFavorites(module: string): boolean {
        if (module) {
            return this.metadata.getModuleDefs(module)?.favorites == '1';
        }

        return false;
    }

    /**
     * whether the module has any action items configured
     * @param module
     */
    public hasItemActions(module: string): boolean {
        let itemMenu = [];
        // get the config and the menu for the module
        let componentconfig = this.metadata.getComponentConfig('GlobalNavigationMenuItem', module);
        if (componentconfig.actionset) {
            itemMenu = this.metadata.getActionSetItems(componentconfig.actionset);
        } else {
            itemMenu = this.metadata.getModuleMenu(module);
        }

        return itemMenu.length > 0;
    }


    /**
     * returns the tab with
     */
    get tabWidth(): number {
        return this.elementRef.nativeElement.getBoundingClientRect().width;
    }

    /**
     * sets the current tab as the active tab
     */
    public setActive(): void {
        this.navigation.setActiveTab('main');
    }

    /**
     * whether the module the app currently shows is part of the module list itself
     */
    get activeModuleVisible(): boolean {
        return this.menuItems().some(item => item == this.navModule);
    }

    /**
     * handle the message .. mainly needed to requild the menu when the role is shifted
     *
     * @param message
     */
    public handleMessage(message): void {
        switch (message.messagetype) {
            case 'applauncher.setrole':
                this.buildMenuItems();
                break;
        }
    }

    /**
     * the module the app currently shows
     */
    get navModule(): string {
        return this.navigation.activeModule;
    }

    /**
     * opens the menu by keyboard, or closes it when it is already open by keyboard
     */
    private toggleMenu(): void {
        if (this.isKeyboardOpen()) {
            this.closeMenu();
        } else {
            this.prepareMenu();
            this.isKeyboardOpen.set(true);
            this.keyboardListener ??= this.renderer.listen('document', 'keyup', (event: KeyboardEvent) => this.handleKeyBoardEvent(event));
        }
    }

    /**
     * lets the dropdown follow the hover again and stops listening for the arrow and enter keys
     */
    public endKeyboardOpen(): void {
        this.isKeyboardOpen.set(false);
        this.keyboardListener?.();
        this.keyboardListener = undefined;
    }

    /**
     * builds the module list on first use and preselects the current module before the dropdown shows
     */
    public prepareMenu(): void {
        this.isSuppressed.set(false);

        // if we are not initialized do this now
        if (!this.initialized) {
            this.buildMenuItems();
            this.initialized = true;
        }

        this.activeModule.set(this.navigation.activeModule);
    }

    /**
     * shows the submenu of another module without closing the list
     * @param event
     * @param module
     */
    public setActiveModule(event: MouseEvent, module: string): void {
        event.stopPropagation();
        this.activeModule.set(module);
    }

    /**
     * hides the dropdown until the mouse enters again
     */
    public closeMenu(): void {
        this.isSuppressed.set(true);
        this.endKeyboardOpen();
    }

    /**
     * moves through the module list and opens the selected one with the arrow and enter keys while the menu is opened by keyboard
     * @param e
     */
    private handleKeyBoardEvent(e: KeyboardEvent): void {
        const menuItems = this.menuItems();
        let i = menuItems.indexOf(this.activeModule());
        switch (e.key) {
            case 'ArrowDown':
                this.activeModule.set(menuItems[i + 1 >= menuItems.length ? 0 : i + 1]);
                break;
            case 'ArrowUp':
                this.activeModule.set(menuItems[i - 1 < 0 ? menuItems.length - 1 : i - 1]);
                break;
            case 'Enter':
                this.navigateTo(this.activeModule());
                break;
        }
    }

    /**
     * closes the menu and routes to the module
     * @param module
     */
    public navigateTo(module: string): void {
        this.closeMenu();
        this.router.navigate(['/module/' + module]);
    }
}
