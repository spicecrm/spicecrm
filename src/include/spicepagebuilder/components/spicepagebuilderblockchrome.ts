/**
 * @module ModuleSpicePageBuilder
 */
import {
    ChangeDetectionStrategy,
    Component,
    computed,
    DestroyRef,
    effect,
    inject,
    Injector,
    input,
    OnInit,
    output,
    signal,
    untracked,
    WritableSignal
} from '@angular/core';
import {takeUntilDestroyed} from "@angular/core/rxjs-interop";
import {filter} from "rxjs/operators";
import {SpicePageBuilderService} from "../services/spicepagebuilder.service";
import {
    ColumnI,
    ContentElementI,
    SectionI,
    SpacingSidesI,
    TagElementI
} from "../interfaces/spicepagebuilder.interfaces";

/**
 * wraps a rendered block on the canvas with its selection outline, name chip and action toolbar
 */
@Component({
    selector: 'spice-page-builder-block-chrome',
    templateUrl: '../templates/spicepagebuilderblockchrome.html',
    host: {
        'class': 'spice-pb-block-host'
    },
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SpicePageBuilderBlockChrome implements OnInit {
    /**
     * the element the chrome belongs to
     */
    public element = input.required<TagElementI | ContentElementI | SectionI | ColumnI>();
    /**
     * utility icon shown in the name chip
     */
    public icon = input<string>('text');
    /**
     * label key shown in the name chip
     */
    public label = input<string>('LBL_TEXT');
    /**
     * renders the name chip below the block instead of above it, used for sections
     */
    public chipBelow = input<boolean>(false);
    /**
     * shows the save as custom element action
     */
    public savable = input<boolean>(true);

    /**
     * emits when the edit action is used
     */
    public edit$ = output<void>();
    /**
     * emits when the duplicate action is used
     */
    public duplicate$ = output<void>();
    /**
     * emits when the save as custom element action is used
     */
    public save$ = output<void>();
    /**
     * emits when the delete action is used
     */
    public delete$ = output<void>();

    /**
     * reference to the page builder service holding the current selection
     */
    public spicePageBuilderService = inject(SpicePageBuilderService);
    /**
     * true while this block is the selected one
     */
    public isSelected = computed(() => this.spicePageBuilderService.selection()?.element === this.element());
    /**
     * the margin of the selected block, drawn around it
     */
    public margin: WritableSignal<SpacingSidesI> = signal(undefined);
    /**
     * the padding of the selected block, drawn inside it
     */
    public padding: WritableSignal<SpacingSidesI> = signal(undefined);
    /**
     * the injector at this point of the tree, used by the inspector to build the element's editor
     * where its dependencies still resolve
     */
    private injector = inject(Injector);
    /**
     * reference used to unregister the block when it stops being rendered
     */
    private destroyRef = inject(DestroyRef);

    constructor() {
        effect(() => {
            this.isSelected();
            this.readSpacing();
        });
        // the column reuses a block for another element when elements shift, the registration follows the element the block shows
        effect(onCleanup => {
            const element = this.element();
            untracked(() => this.spicePageBuilderService.registerBlock(element, this.injector));
            onCleanup(() => this.spicePageBuilderService.unregisterBlock(element, this.injector));
        });
    }

    /**
     * follow the spacing the block is given in the inspector
     */
    public ngOnInit(): void {

        this.spicePageBuilderService.elementChange$.pipe(
            filter(element => element === this.element()),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(() => this.readSpacing());
    }

    /**
     * select this block, stopping the click from selecting the blocks it sits in
     * @param event
     */
    public onSelect(event: MouseEvent): void {

        event.stopPropagation();

        this.spicePageBuilderService.selectElement(this.element(), this.element().tagName, this.label(), this.icon());
    }

    /**
     * take the spacing to be drawn from the element, while it is the selected one
     */
    private readSpacing(): void {

        const attributes = this.isSelected() ? (this.element()?.attributes ?? {}) : {};

        this.margin.set(this.splitSides(attributes['margin']));
        this.padding.set(this.splitSides(attributes['padding']));
    }

    /**
     * split a css spacing shorthand into its four sides, following the css shorthand rules
     * @param value
     */
    private splitSides(value: string): SpacingSidesI {

        if (!value) return undefined;

        const sides = value.trim().split(/\s+/);

        if (!sides.length || !sides[0]) return undefined;

        const [top, right = top, bottom = top, left = right] = sides;

        return {top, right, bottom, left};
    }
}
