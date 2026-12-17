/**
 * @module DirectivesModule
 */
import {
    AfterViewInit,
    contentChild,
    computed,
    contentChildren,
    Directive,
    effect,
    ElementRef,
    inject,
    input,
    OnDestroy,
    Signal,
    signal,
    WritableSignal
} from '@angular/core';

/**
 * marks one tab of a row a system-tab-overflow keeps inside its width
 */
@Directive({
    selector: '[system-tab-overflow-item]',
    standalone: false,
})
export class SystemTabOverflowItemDirective {

    /**
     * what the tab is called by whatever renders the row, so the overflow list can name it back
     */
    public tabId = input<string>('', {alias: 'system-tab-overflow-item'});

    /**
     * whether the tab is kept out of the row for a reason of its own - an ACL, or a condition of the
     * screen - in which case it is neither measured nor offered under the button
     */
    public excluded = input<boolean>(false, {alias: 'system-tab-overflow-item-excluded'});

    /**
     * the element to measure and to hide
     */
    public elementRef = inject(ElementRef);
}

/**
 * marks the button a system-tab-overflow offers the tabs that do not fit under
 *
 * The button sits at the end of the row rather than trailing whichever tab happened to fit last.
 * The margin is set as a style rather than by a bump-left utility because SLDS gives its own tab
 * items a margin-left of -1px to collapse their borders, and that rule is the more specific one.
 * A row that positions the button itself - absolutely, say - is unaffected: it is out of flow.
 */
@Directive({
    selector: '[system-tab-overflow-more]',
    host: {
        '[style.margin-left]': '"auto"',
    },
    standalone: false,
})
export class SystemTabOverflowMoreDirective {

    /**
     * the element whose width has to be left free for it
     */
    public elementRef = inject(ElementRef);
}

/**
 * keeps a row of tabs inside the width it has, moving the ones that do not fit under a button
 *
 * The row measures itself once while every tab is shown and remembers what each one is worth: a
 * hidden element measures zero, so measuring again after hiding one would free up width that then
 * fits the tab back in, and the row would flicker between the two answers. The tab currently open is
 * kept in the row whatever it costs - a user has to be able to see where they are.
 */
@Directive({
    selector: '[system-tab-overflow]',
    exportAs: 'systemTabOverflow',
    standalone: false,
})
export class SystemTabOverflowDirective implements AfterViewInit, OnDestroy {

    /**
     * the tab currently open, which is the one that may never be moved under the button
     */
    public activeTab = input<string>('', {alias: 'system-tab-overflow'});

    /**
     * the tabs of the row, in the order they are rendered
     */
    private items = contentChildren(SystemTabOverflowItemDirective);

    /**
     * the button the tabs that do not fit are offered under
     */
    private more = contentChild(SystemTabOverflowMoreDirective);

    /**
     * the row itself, which is the width the tabs have to fit into
     */
    private elementRef = inject(ElementRef);

    /**
     * what each tab is worth, by the id it is known under
     */
    private widths = new Map<string, number>();

    /**
     * the width the button takes once it is shown
     */
    private moreWidth = 0;

    /**
     * whether the row has been measured against a real layout yet
     *
     * A row inside a tab panel that is not open, or a screen that has not been laid out, measures
     * zero across the board - and a zero width fits nothing, so every tab would be moved under the
     * button. Nothing is decided until there is something real to decide it from.
     */
    private measured = false;

    /**
     * the ids of the tabs that do not fit, which is what the row renders its overflow list from
     */
    public hidden: WritableSignal<string[]> = signal([]);

    /**
     * whether anything is under the button at all
     */
    public hasHidden: Signal<boolean> = computed(() => this.hidden().length > 0);

    /**
     * re-applies whenever the open tab or the set of tabs changes
     *
     * Not something a caller can be asked to do: a host that sets its active tab and then calls
     * apply() in the same breath is calling it before the new value has reached this input, so the
     * row would be laid out for the tab that was open a moment ago.
     */
    private onChange = effect(() => {
        this.activeTab();

        // read every exclusion, so a tab an ACL or a model state turns off later re-lays the row
        this.items().forEach(item => item.excluded());

        this.apply();
    });

    /**
     * re-lays the row whenever it is given a different width - including the first width it has
     *
     * A row inside a tab panel that is not open has no width at all, and is laid out for the first
     * time when the panel opens rather than when the screen was built. Nothing else says when that
     * happens, and a window resize listener does not: the window never moved.
     */
    private sizeObserver = new ResizeObserver(() => this.apply());

    /**
     * measures the row once it is rendered and works out how many tabs fit
     */
    public ngAfterViewInit(): void {
        this.sizeObserver.observe(this.elementRef.nativeElement);

        // the button too: its count makes it wider as tabs go under it, and the row has to be told
        const more = this.more();

        if (more) this.sizeObserver.observe(more.elementRef.nativeElement);

        this.apply();
    }

    /**
     * stops watching the row
     */
    public ngOnDestroy(): void {
        this.sizeObserver.disconnect();
    }

    /**
     * measures the row again, for tabs whose set or labels have changed since it was first rendered
     */
    public remeasure(): void {
        this.measured = false;
        this.apply();
    }

    /**
     * works out which tabs fit and hides the rest
     */
    public apply(): void {
        const width = this.elementRef.nativeElement.getBoundingClientRect().width;

        // not on screen: a row nobody is looking at is not a row that has outgrown anything
        if (width == 0) return;

        if (this.hasUnmeasuredItem()) this.measured = false;
        if (!this.measured) this.measure();
        if (!this.measured) return;

        const available = width - this.reservedMoreWidth();
        const hidden: string[] = [];
        let used = 0;

        // the tab that is open is charged for first, so that whatever is left over is what the rest
        // of the row competes for and the open one is never the tab that loses
        const active = this.items().find(item => item.tabId() == this.activeTab() && !item.excluded());

        if (active) used += this.widths.get(active.tabId()) ?? 0;

        for (const item of this.items()) {
            if (item.excluded()) {
                this.show(item, false);
                continue;
            }

            if (item === active) {
                this.show(item, true);
                continue;
            }

            used += this.widths.get(item.tabId()) ?? 0;

            const fits = used <= available;

            this.show(item, fits);

            if (!fits) hidden.push(item.tabId());
        }

        this.hidden.set(hidden);
        this.showMore(hidden.length > 0);
    }

    /**
     * the width to leave free for the button
     *
     * While it is shown its own width is the truth, and that is what is read: the button carries a
     * count of what is under it, so it is wider with nine tabs than with none - and the width that
     * was measured was measured while it was empty. While it is hidden there is nothing to read and
     * the measured width stands in.
     */
    private reservedMoreWidth(): number {
        const element = this.more()?.elementRef.nativeElement;

        if (!element || element.classList.contains('slds-hide')) return this.moreWidth;

        return Math.max(this.moreWidth, element.getBoundingClientRect().width);
    }

    /**
     * whether a shown tab has no recorded width, e.g. because it was still excluded when the row was measured
     */
    private hasUnmeasuredItem(): boolean {
        return this.items().some(item => !item.excluded() && !this.widths.has(item.tabId()));
    }

    /**
     * records what every tab is worth while all of them are still shown
     */
    private measure(): void {
        const items = this.items().filter(item => !item.excluded());

        if (items.length == 0) return;

        // whatever a previous pass hid measures zero, so the row is shown whole to be measured
        items.forEach(item => item.elementRef.nativeElement.classList.remove('slds-hide'));

        const widths = new Map<string, number>();

        for (const item of items) {
            // a tab that cannot say which one it is cannot be remembered: the inputs of the row are
            // not bound yet, and measuring now would file every tab under the same empty name
            if (item.tabId() === '') return;

            const itemWidth = item.elementRef.nativeElement.getBoundingClientRect().width;

            // one tab with no width means the row is not laid out yet, and half a measurement is
            // worse than none: it would hide tabs on the strength of numbers that mean nothing
            if (itemWidth == 0) return;

            widths.set(item.tabId(), itemWidth);
        }

        this.widths = widths;
        this.measured = true;

        const more = this.more();

        if (!more) return;

        // shown for the length of this measurement and hidden again before anything is painted: a
        // hidden button measures zero, nothing would be reserved for it, and it would push the row
        // past its edge the moment it appeared
        const element = more.elementRef.nativeElement;
        const wasHidden = element.classList.contains('slds-hide');

        if (wasHidden) element.classList.remove('slds-hide');

        this.moreWidth = element.getBoundingClientRect().width;

        if (wasHidden) element.classList.add('slds-hide');
    }

    /**
     * shows or hides one tab
     * @param item
     * @param visible
     */
    private show(item: SystemTabOverflowItemDirective, visible: boolean): void {
        item.elementRef.nativeElement.classList.toggle('slds-hide', !visible);
    }

    /**
     * shows or hides the overflow button
     * @param visible
     */
    private showMore(visible: boolean): void {
        this.more()?.elementRef.nativeElement.classList.toggle('slds-hide', !visible);
    }
}
