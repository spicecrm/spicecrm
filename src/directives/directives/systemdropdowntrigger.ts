/**
 * @module DirectivesModule
 */
import {
    AfterViewInit,
    ChangeDetectorRef, ComponentRef,
    Directive,
    ElementRef,
    HostBinding,
    HostListener, inject, input,
    Input,
    OnDestroy, OnInit,
    Renderer2
} from '@angular/core';
import {footer} from "../../services/footer.service";
import {layout} from "../../services/layout.service";
import {modal} from "../../services/modal.service";
import {SystemDropdownMobileModal} from "../../systemcomponents/components/systemdropdownmobilemodal";
import {DomPortal} from "@angular/cdk/portal";

/**
 * This directive can be added to an element to handle show/hide the dropdown element
 * it also moves the dropdown element to the footer and re position it to prevent any overflow.
 *
 * <div system-dropdown-trigger>
 *      <button>dropdown button</button>
 *      <div class="slds-dropdown">
 *          dropdown content
 *      </div>
 * </div>
 */
@Directive({
    selector: '[system-dropdown-trigger]',
    standalone: false,
    host: {
        'class': 'slds-dropdown-trigger'
    },
    exportAs: 'systemDropdownTrigger'
})
export class SystemDropdownTriggerDirective implements OnInit, OnDestroy, AfterViewInit {

    @HostBinding('class.slds-is-open') public dropDownOpen: boolean = false;
    public hasTriggerButton = false;
    public triggerElementButton: ElementRef;
    public clickListener: any;
    public triggerClickListener: any;
    public previousTriggerRect: any;
    public dropdownElement: HTMLElement;
    public dropdowntriggerdisabled: boolean = false;
    /**
     * if true apply the sticky bottom class for the dropdown container
     * @private
     */
    @Input() public stickyOnMobile: boolean = false;
       /**
     * if true always close the dropdown on click
     * @private
     */
    @Input() public autoClose: boolean = true;
    /**
     * A boolean flag that determines whether the trigger element's width
     * should match the width of its associated dropdown trigger component.
     */
    @Input() public fitTriggerWidth: boolean = false;

    /**
     * A boolean flag that determines whether the trigger element's width
     * should match the width of its associated dropdown trigger component.
     */
    @Input('system-dropdown-trigger') set triggerDisabled(value) {
        if (value === true) {
            this.dropdowntriggerdisabled = true;
        } else {
            this.dropdowntriggerdisabled = false;
        }
    }
    /**
     * holds a reference of the mobile modal
     * @private
     */
    private mobileModalRef: ComponentRef<SystemDropdownMobileModal>;
    /**
     * if true, the dropdown will be opened on hover of the trigger element
     */
    public triggerOnHover = input(false);
    /**
     * the selector for the dropdown element.
     */
    public dropdownSelectorClass = input('slds-dropdown');
    /**
     * register the nested dropdown container element from a child trigger directive to later validate
     * if the click outside the current dropdown element is still inside the nested dropdown element
     */
    public nestedDropdownTriggerContainer: HTMLElement;
    /**
     * reference to the parent dropdown trigger
     * @private
     */
    private parent = inject(SystemDropdownTriggerDirective, {skipSelf: true, optional: true});

    /**
     * the triggers whose dropdown is open. A trigger stops the click on its host from bubbling, so the document
     * listener of an already open dropdown never sees it, which is what would have closed it
     */
    private static openTriggers = new Set<SystemDropdownTriggerDirective>();

    /**
     * lets the open dropdowns handle a click that a component stops from bubbling to the document, so they still close on it
     * @param event
     */
    public static handleStoppedClick(event: MouseEvent): void {
        for (const trigger of [...SystemDropdownTriggerDirective.openTriggers]) trigger.onClick(event);
    }

    constructor(
        public renderer: Renderer2,
        public elementRef: ElementRef,
        public footer: footer,
        public layout: layout,
        public cdRef: ChangeDetectorRef,
        private modal: modal
    ) {

    }

    /**
     * @return trigger element reference either the button element directive if used or this element ref
     */
    get triggerElement() {
        return this.hasTriggerButton ? this.triggerElementButton.nativeElement : this.elementRef.nativeElement;
    }

    /**
     * set dropdown element
     */
    public ngOnInit() {
        this.setDropdownElement();
    }

    /**
     * register the dropdown container element on the parent trigger
     */
    public ngAfterViewInit() {
        if (this.parent) {
            this.parent.nestedDropdownTriggerContainer = this.dropdownElement;
        }
    }

    public ngOnDestroy() {
        SystemDropdownTriggerDirective.openTriggers.delete(this);
        this.removeScrollListener();
        this.restoreDropdownFromFooter();
        if (this.clickListener) this.clickListener();
        if (this.triggerClickListener) this.triggerClickListener();
    }

    /**
     * remove scroll listener
     * @private
     */
    private removeScrollListener() {
        window.removeEventListener("scroll", this.scrollHandlerFn, {capture: true});
    }

    /**
     * move the dropdown element to the footer
     * reset dropdown right and transform
     * set dropdown position
     * toggle open dropdown
     * listen to global click event
     * remove dropdown from footer if it is closed
     * remove global click listener
     */
    public toggleDropdown() {

        if (!this.dropdownElement) {
            this.setDropdownElement();
        }

        if (this.dropdowntriggerdisabled || !this.dropdownElement) return false;

        if (!this.dropDownOpen) {
            this.open();
        } else {
            this.close();
        }
    }

    /**
     * open dropdown
     */
    public open() {

        this.closeOtherDropdowns();

        SystemDropdownTriggerDirective.openTriggers.add(this);

        this.dropDownOpen = true;
        this.renderer.removeClass(this.dropdownElement, 'slds-hidden');

        this.moveDropdownToFooter();
        this.setDropdownElementPosition();

        this.scrollHandlerFn = () => requestAnimationFrame(
            () => this.setDropdownElementPosition()
        );

        if (!this.triggerOnHover()) {
            this.clickListener = this.renderer.listen("document", "click", (e) => this.onClick(e));
        }
        // use window scroll listener with capture to catch any scroll event in the app
        window.addEventListener("scroll", this.scrollHandlerFn, {capture: true});
    }

    /**
     * holds the scroll handler
     * @private
     */
    private scrollHandlerFn: () => void;

    /**
     * open the dropdown on the host click if the trigger button was not defined
     * @private
     */
    @HostListener('click', ['$event'])
    public hostClick(e: MouseEvent) {
        e.stopPropagation();
        if (this.hasTriggerButton || this.triggerOnHover()) return;
        this.toggleDropdown();
    }

    /**
     * open the dropdown on the mouse enter event
     */
    @HostListener('mouseenter')
    public onMouseEnter() {
        if (this.hasTriggerButton || !this.triggerOnHover()) return;
        this.toggleDropdown();
    }

    /**
     * close the dropdown on the mouse leave event
     */
    @HostListener('mouseleave')
    public onMouseExit() {
        if (this.hasTriggerButton || !this.triggerOnHover()) return;
        this.close();
    }

    /*
    * @remove the dropdown element from origin
    * @append the dropdown element to the footer
    */
    public moveDropdownToFooter() {

        if (this.stickyOnMobile && this.layout.screenwidth == 'small') {

            this.modal.openStaticModal(SystemDropdownMobileModal).subscribe((modalRef: ComponentRef<SystemDropdownMobileModal>) => {
                this.mobileModalRef = modalRef;
                modalRef.instance.portalContent = new DomPortal<HTMLElement>(this.dropdownElement);
                modalRef.instance.destroy$.subscribe({
                    complete: () => {
                        if (this.dropDownOpen) this.close();
                    }
                })
            });
        } else {
            this.renderer.removeChild(this.elementRef.nativeElement, this.dropdownElement);
            this.renderer.appendChild(this.footer.footercontainer.element.nativeElement, this.dropdownElement);
        }
    }

    /*
    * @remove the dropdown element from origin
    * @append the dropdown element to the footer
    */
    public restoreDropdownFromFooter() {

        if (this.stickyOnMobile && this.layout.screenwidth == 'small') {
            if (this.mobileModalRef) {
                this.mobileModalRef.instance.self.destroy();
                this.mobileModalRef = undefined;
                this.cdRef.detectChanges();
            }

        } else if (this.dropdownElement && this.footer.footercontainer.element.nativeElement.contains(this.dropdownElement)) {
            this.renderer.removeChild(this.footer.footercontainer.element.nativeElement, this.dropdownElement);
            this.renderer.appendChild(this.elementRef.nativeElement, this.dropdownElement);
            this.clearDropdownElementPosition();
        }
    }

    /**
     * drops what positioning in the footer wrote onto the dropdown, so it takes no space of its own where it is
     * rendered again and is positioned afresh the next time it is opened
     */
    public clearDropdownElementPosition(): void {

        const styles = ['transform', 'top', 'bottom', 'left', 'right', 'max-height', 'z-index'];
        // the width is only this directive's to clear where it fitted the dropdown to its trigger, a dropdown that
        // states a width of its own keeps it: a binding of the same value is not written to the DOM a second time
        if (this.fitTriggerWidth) styles.push('max-width');

        for (const style of styles) {
            this.renderer.removeStyle(this.dropdownElement, style);
        }

        this.renderer.removeClass(this.dropdownElement, 'slds-scrollable');
        // the position is only recomputed for a trigger that moved, which the one it was positioned for no longer is
        this.previousTriggerRect = undefined;
    }

    /*
    * @set dropdownElement from origin children
    */
    public setDropdownElement() {
        if (this.dropdownElement) return;
        for (let child of this.elementRef.nativeElement.children) {
            if (child.classList.contains(this.dropdownSelectorClass())) {
                this.dropdownElement = child;
                break;
            }
        }

        if (this.dropdownElement && !this.dropdownElement.classList.contains('slds-hidden')) {
            this.renderer.addClass(this.dropdownElement, 'slds-hidden');
        }

    }

    /*
    * set the dropdown element position
    */
    public setDropdownElementPosition() {

        if (this.stickyOnMobile && this.layout.screenwidth == 'small') {
            return;
        }

        let triggerRect = this.triggerElement.getBoundingClientRect();

        if (this.previousTriggerRect && JSON.stringify(this.previousTriggerRect) == JSON.stringify(triggerRect)) return;

        // clear the nubbin class for popovers
        if (this.dropdownSelectorClass() == 'slds-popover-container') {
            const popover = this.dropdownElement.querySelector('.slds-popover');
            popover.classList.forEach((className) => {
                if (!className.startsWith('slds-nubbin_')) return;
                this.renderer.removeClass(popover, className);
            });
        }

        const nubbinDirection = {x: 'left', y: 'bottom'};

        this.previousTriggerRect = triggerRect;

        this.renderer.setStyle(this.dropdownElement, 'transform', 'translateX(0)');
        this.renderer.addClass(this.dropdownElement, 'slds-scrollable');


        // from bottom to top direction
        if (triggerRect.bottom > window.innerHeight * 0.70 && triggerRect.bottom + this.dropdownElement.clientHeight > window.innerHeight) {
            this.renderer.setStyle(this.dropdownElement, 'bottom', (window.innerHeight - triggerRect.top) + 'px');
            this.renderer.setStyle(this.dropdownElement, 'top', 'auto');

            // on overflow adjust the height
            this.renderer.setStyle(this.dropdownElement, 'max-height', (triggerRect.top - 10) + 'px');
            // from top to bottom direction
        } else {
            this.renderer.setStyle(this.dropdownElement, 'top', triggerRect.bottom + 'px');
            this.renderer.setStyle(this.dropdownElement, 'bottom', 'auto');

            // on overflow adjust the height
            if (triggerRect.bottom < window.innerHeight * 0.70) {
                this.renderer.setStyle(this.dropdownElement, 'max-height', (window.innerHeight - triggerRect.bottom - 10) + 'px');
            }

            nubbinDirection.y = 'top';
        }

        if (this.fitTriggerWidth) {
            // set the max width of the dropdown to match the trigger element width.
            this.renderer.setStyle(this.dropdownElement, 'max-width', this.elementRef.nativeElement.getBoundingClientRect().width + 'px');
        }

        // from right to left direction
        if (triggerRect.right - this.dropdownElement.clientWidth > 10 || triggerRect.right > window.innerWidth * 0.30) {
            this.renderer.setStyle(this.dropdownElement, 'right', (window.innerWidth - triggerRect.right) + 'px');
            this.renderer.setStyle(this.dropdownElement, 'left', 'auto');

            nubbinDirection.x = 'right';

            // from left to right direction
        } else {
            this.renderer.setStyle(this.dropdownElement, 'left', triggerRect.left + 'px');
            this.renderer.setStyle(this.dropdownElement, 'right', 'auto');
        }

        // add the nubbin class for popovers
        if (this.dropdownSelectorClass() == 'slds-popover-container') {
            const popover = this.dropdownElement.querySelector('.slds-popover');
            this.renderer.addClass(popover, `slds-nubbin_${nubbinDirection.y}-${nubbinDirection.x}`);
        }

        this.renderer.setStyle(this.dropdownElement, 'z-index', '999999');

        // make sure we detect changes in case we are on a push strategy
        this.cdRef.markForCheck();
    }

    /*
    * @set dropDownOpen
    * @remove dropdown from footer
    * @append dropdown to origin
    * @remove global click listener
    */
    public onClick(event): void {

        if (this.nestedDropdownTriggerContainer?.contains(event.target)) {
            return;
        }

        if (this.autoClose || (!this.elementRef.nativeElement.contains(event.target) && !this.dropdownElement.contains(event.target))) {
            this.close();
        }
    }

    /**
     * closes every open dropdown this one does not hang in, so only one menu of a level is open at a time while a
     * dropdown nested in another one leaves the one it was opened from alone
     */
    private closeOtherDropdowns(): void {

        for (const trigger of SystemDropdownTriggerDirective.openTriggers) {
            if (trigger != this && !this.hangsIn(trigger)) trigger.close();
        }
    }

    /**
     * true when the dropdown of this trigger is rendered inside the dropdown of the given one
     * @param trigger
     */
    private hangsIn(trigger: SystemDropdownTriggerDirective): boolean {

        for (let ancestor = this.parent; !!ancestor; ancestor = ancestor.parent) {
            if (ancestor == trigger) return true;
        }

        return false;
    }

    /**
     * close dropdown
     */
    public close() {

        SystemDropdownTriggerDirective.openTriggers.delete(this);

        this.dropDownOpen = false;
        if (!this.dropdownElement.classList.contains('slds-hidden')) {
            this.renderer.addClass(this.dropdownElement, 'slds-hidden');
        }
        this.removeScrollListener();
        this.restoreDropdownFromFooter();
        if (this.clickListener) {
            this.clickListener();
        }
        // make sure we detect changes in case we are on a push strategy
        this.cdRef.markForCheck();
    }
}
