/**
 * @module SystemComponents
 */
import {afterNextRender, Component, computed, effect, ElementRef, inject, Injector, input, OnDestroy, Signal, signal, viewChild, viewChildren, WritableSignal} from '@angular/core';
import {RichTextToolbarGroupI} from '../interfaces/systemcomponents.interfaces';

/**
 * button groups of an editor toolbar on one line, the groups that do not fit move into an overflow dropdown that lists their actions
 */
@Component({
    selector: 'system-toolbar-groups',
    templateUrl: '../templates/systemtoolbargroups.html',
    standalone: false
})
export class SystemToolbarGroups implements OnDestroy {

    /**
     * the action groups in their order
     */
    public groups = input.required<RichTextToolbarGroupI[]>();

    /**
     * the active state per command, marks the actions whose activeCommand is set to true
     */
    public activeCommands = input<Record<string, boolean>>({});

    /**
     * disables all actions
     */
    public disabled = input<boolean>(false);

    /**
     * how many action groups fit, the others are listed in the overflow dropdown
     */
    public visibleGroupCount: WritableSignal<number> = signal<number>(Number.MAX_SAFE_INTEGER);

    /**
     * the action groups that do not fit
     */
    public overflowGroups: Signal<RichTextToolbarGroupI[]> = computed(() => this.groups().slice(this.visibleGroupCount()));

    /**
     * true while the groups are measured, the overflow trigger then takes its space without being seen
     */
    public isMeasuring: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * the element holding the groups, its width is the space the groups have
     */
    private container = viewChild.required<ElementRef<HTMLElement>>('container');

    /**
     * the button groups of the actions
     */
    private groupElements = viewChildren<ElementRef<HTMLElement>>('group');

    /**
     * the overflow trigger, the first button of the group with the projected buttons
     */
    private overflowElement = viewChild.required<ElementRef<HTMLElement>>('overflow');

    /**
     * the buttons the editor projects behind the actions, they always stay visible
     */
    private extrasElement = viewChild.required<ElementRef<HTMLElement>>('extras');

    /**
     * the right edge of each group in px from the container start, measured while all groups are shown
     */
    private groupEdges: number[];

    /**
     * the width of the overflow trigger in px, measured with the groups
     */
    private overflowWidth: number = 0;

    /**
     * the width of the projected buttons in px, measured with the groups
     */
    private extrasWidth: number = 0;

    /**
     * watches the width of the container
     */
    private resizeObserver: ResizeObserver;

    /**
     * the injector for the render hooks
     */
    private injector = inject(Injector);

    /**
     * shows all groups again whenever the groups change, measures them and fits them once rendered
     */
    constructor() {
        effect(() => {
            this.groups();
            this.groupEdges = undefined;
            this.isMeasuring.set(true);
            this.visibleGroupCount.set(Number.MAX_SAFE_INTEGER);
            afterNextRender(() => this.fitGroups(), {injector: this.injector});
        });

        afterNextRender(() => {
            this.resizeObserver = new ResizeObserver(() => this.fitGroups());
            this.resizeObserver.observe(this.container().nativeElement);
        });
    }

    /**
     * stops watching the width
     */
    public ngOnDestroy(): void {
        this.resizeObserver?.disconnect();
    }

    /**
     * shows as many groups as fit next to the projected buttons and the overflow trigger
     */
    private fitGroups(): void {
        const container = this.container().nativeElement;
        if (container.clientWidth == 0) return;

        if (!this.groupEdges) this.measureGroups();
        if (this.groupEdges.length == 0) return;

        const availableWidth = container.clientWidth - this.extrasWidth;
        if (this.groupEdges.at(-1) <= availableWidth) {
            this.visibleGroupCount.set(Number.MAX_SAFE_INTEGER);
            return;
        }

        this.visibleGroupCount.set(this.groupEdges.filter(edge => edge <= availableWidth - this.overflowWidth).length);
    }

    /**
     * measures the groups, the overflow trigger and the projected buttons while all of them are laid out
     */
    private measureGroups(): void {
        this.groupEdges = this.groupElements().map(group => group.nativeElement.offsetLeft + group.nativeElement.offsetWidth);
        this.overflowWidth = this.overflowElement().nativeElement.offsetWidth;
        this.extrasWidth = this.extrasElement().nativeElement.offsetWidth - this.overflowWidth;
        this.isMeasuring.set(false);
    }
}
