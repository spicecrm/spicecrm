/**
 * @module ObjectComponents
 */
import {afterNextRender, ChangeDetectorRef, Component, computed, DestroyRef, DoCheck, effect, ElementRef, inject, Injector, OnInit, Renderer2, Signal, signal, viewChild, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {filter} from 'rxjs/operators';
import {relatedmodels} from '../../services/relatedmodels.service';
import {model} from '../../services/model.service';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {broadcast} from '../../services/broadcast.service';
import {ObjectRelatedList} from './objectrelatedlist';
import {
    ObjectRelatedlistFlowConfigI,
    ObjectRelatedlistFlowEntryI,
    ObjectRelatedlistFlowStatusI
} from '../interfaces/objectcomponents.interfaces';

declare var moment: any;

/**
 * the related records as chronological flow: each record a card on a time axis by its date, with a status pill and a today line
 */
@Component({
    selector: 'object-relatedlist-flow',
    templateUrl: '../templates/objectrelatedlistflow.html',
    providers: [relatedmodels],
    standalone: false
})
export class ObjectRelatedlistFlow extends ObjectRelatedList implements OnInit, DoCheck {

    /**
     * the colour of an overdue record
     */
    public readonly overdueColor: string = '#ba0517';

    /**
     * the colour of a record whose status has no colour
     */
    private readonly neutralColor: string = '#706e6b';

    /**
     * the placeholder entries shown while the records load
     */
    public readonly stencils: number[] = [1, 2, 3];

    /**
     * the fields of the sub fieldset, a placeholder each in the small line of a loading entry
     */
    public subStencils: string[] = [];

    /**
     * the fields of the main fieldset, a placeholder each in the main line of a loading entry; one when the fieldset is empty
     */
    public mainStencils: string[] = [];

    /**
     * the app event bus, reports saved and deleted records
     */
    private broadcast = inject(broadcast);

    /**
     * ends the broadcast subscription with the component
     */
    private destroyRef = inject(DestroyRef);

    /**
     * runs the scroll to the newest record after the flow is rendered
     */
    private injector = inject(Injector);

    /**
     * registers the window resize listener of a full height flow
     */
    private renderer = inject(Renderer2);

    /**
     * true while the list is narrower than 480px, the dates then sit above the cards and the cards reach over the axis column
     */
    public isNarrow = signal<boolean>(false);

    /**
     * the scrollable list of the records
     */
    private flowList = viewChild<ElementRef<HTMLElement>>('flowlist');

    /**
     * the number of records loaded at once, the next page loads when the list is scrolled to its older end
     */
    private pageSize: number = 10;

    /**
     * true when the list fills the space down to the bottom of the window
     */
    public isFullHeight: boolean = false;

    /**
     * the height of the list, a maximum height unless it fills the window
     */
    public listHeight: WritableSignal<string | null> = signal<string | null>(null);

    /**
     * true while the next page of records loads
     */
    public isLoadingMore: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the flow settings read from the componentconfig
     */
    public config: ObjectRelatedlistFlowConfigI;

    /**
     * true when the newest record is shown first
     */
    public isDescending: boolean = false;

    /**
     * the values of the status domain in their sequence, with their colours
     */
    public statusOptions: ObjectRelatedlistFlowStatusI[] = [];

    /**
     * the date, status and loading state of the related records, changes whenever the related models change them; loading until the first load is done
     */
    private recordsFingerprint: WritableSignal<string> = signal<string>('1|');

    /**
     * all related records as flow nodes, by date and then by creation
     */
    public entries: Signal<ObjectRelatedlistFlowEntryI[]> = computed(() => this.buildEntries());

    /**
     * the position in the shown records the today line is drawn before, the number of shown records when the line belongs after all of them
     */
    public todayIndex: Signal<number> = computed(() => {
        const index = this.entries().findIndex(entry => this.isDescending ? entry.isPast : !entry.isPast);
        return index < 0 ? this.entries().length : index;
    });

    /**
     * true while the related models hold fewer records than the parent has
     */
    public hasMore: Signal<boolean> = computed(() => {
        this.recordsFingerprint();
        return this.relatedmodels.count > this.relatedmodels.items.length;
    });

    /**
     * true while the related models load the records
     */
    public isLoading: Signal<boolean> = computed(() => this.recordsFingerprint().startsWith('1|'));

    /**
     * hands the injected services to the related list base class
     */
    constructor() {
        super(inject(language), inject(metadata), inject(relatedmodels), inject(model), inject(ChangeDetectorRef));
    }

    /**
     * reads the flow settings and the status domain, then loads the related records
     */
    public ngOnInit(): void {
        this.config = {openstatuses: [], cancelledstatuses: [], completedstatuses: [], sortdirection: 'DESC', height: 400, ...this.componentconfig};
        this.isDescending = String(this.config.sortdirection).toUpperCase() == 'DESC';
        this.pageSize = parseInt(String(this.config.items ?? ''), 10) || this.pageSize;
        this.statusOptions = this.loadStatusOptions();
        this.subStencils = this.config.subfieldset ? this.metadata.getFieldSetFields(this.config.subfieldset).map(field => field.field) : [];
        this.mainStencils = this.config.fieldset ? this.metadata.getFieldSetFields(this.config.fieldset).map(field => field.field) : [];
        if (this.mainStencils.length == 0) this.mainStencils = [''];
        this.initializeHeight();
        effect(onCleanup => this.observeListWidth(onCleanup), {injector: this.injector});
        super.ngOnInit();
    }

    /**
     * notices records the related models loaded, changed or removed, they change them in place
     */
    public ngDoCheck(): void {
        const fingerprint = this.buildFingerprint();
        if (fingerprint != this.recordsFingerprint()) this.recordsFingerprint.set(fingerprint);
    }


    /**
     * sets up the related models like every related list, loading the newest page of records by date
     */
    public initializeRelatedModelService(): void {
        super.initializeRelatedModelService();
        // the newest records load first and the older ones page in, whatever direction the flow shows them in
        this.relatedmodels.loaditems = this.pageSize;
        this.relatedmodels.sort.sortfield = this.config.datefield;
        this.relatedmodels.sort.sortdirection = 'DESC';
        this.refreshAfterEveryLoad();
    }

    /**
     * refreshes the flow whenever the related models finished loading, whoever started the load
     */
    private refreshAfterEveryLoad(): void {
        // the related models report no load and are this component's own instance; the first load, a reload after a broadcast and the reload of the header all go through getData
        const getData = this.relatedmodels.getData.bind(this.relatedmodels);
        this.relatedmodels.getData = (silent: boolean = false) => {
            const result = getData(silent);
            // a load that is not silent has emptied the records, the stencils show until it is done
            this.refreshEntries();
            result.subscribe({
                next: () => {
                    this.refreshEntries();
                    this.scrollToNewest();
                },
                error: () => this.refreshEntries()
            });
            return result;
        };

        this.broadcast.message$.pipe(
            filter(message => ['model.save', 'model.delete'].includes(message.messagetype) && message.messagedata?.module == this.config.object),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(() => this.refreshEntries());
    }

    /**
     * rebuilds the flow from the records the related models hold now and repaints the card around it
     */
    private refreshEntries(): void {
        this.recordsFingerprint.set(this.buildFingerprint());
        // the card decides on its own whether it shows, the flow signals are only read inside it
        this.cdref.markForCheck();
    }

    /**
     * scrolls the list to the newest record once it is rendered, the end of an ascending and the top of a descending flow
     */
    private scrollToNewest(): void {
        afterNextRender(() => {
            this.updateFullHeight();
            const list = this.flowList()?.nativeElement;
            if (!list) return;
            list.scrollTop = this.isDescending ? 0 : list.scrollHeight;
            this.loadMoreIfNotScrollable(list);
        }, {injector: this.injector});
    }

    /**
     * loads the next page when the list is scrolled to its older end, the top of an ascending and the end of a descending flow
     */
    public onScroll(): void {
        const list = this.flowList()?.nativeElement;
        if (!list || this.isLoadingMore() || !this.hasMore()) return;

        const distanceToOlderEnd = this.isDescending ? list.scrollHeight - list.scrollTop - list.clientHeight : list.scrollTop;
        if (distanceToOlderEnd < 40) this.loadMore();
    }

    /**
     * loads the next page of older records; an ascending flow keeps the records in view that were shown before
     */
    private loadMore(): void {
        const list = this.flowList()?.nativeElement;
        const previousHeight = list?.scrollHeight ?? 0;
        this.isLoadingMore.set(true);

        this.relatedmodels.getMoreData(this.pageSize).subscribe({
            next: () => {
                this.isLoadingMore.set(false);
                this.refreshEntries();
                afterNextRender(() => {
                    if (!list) return;
                    if (!this.isDescending) list.scrollTop += list.scrollHeight - previousHeight;
                    this.loadMoreIfNotScrollable(list);
                }, {injector: this.injector});
            },
            error: () => this.isLoadingMore.set(false)
        });
    }

    /**
     * loads the next page while the records do not fill the list, scrolling could not load it then
     * @param list
     */
    private loadMoreIfNotScrollable(list: HTMLElement): void {
        if (this.hasMore() && !this.isLoadingMore() && list.scrollHeight <= list.clientHeight) this.loadMore();
    }

    /**
     * reads the height option: a number of pixels or a css height as maximum height, full to fill the window down to its bottom, following window resizes
     */
    private initializeHeight(): void {
        const height = String(this.config.height ?? '').trim();
        this.isFullHeight = height.toLowerCase() == 'full';

        if (!this.isFullHeight) {
            this.listHeight.set(height ? (/^\d+$/.test(height) ? height + 'px' : height) : null);
            return;
        }

        const removeResizeListener = this.renderer.listen('window', 'resize', () => this.updateFullHeight());
        this.destroyRef.onDestroy(() => removeResizeListener());
    }

    /**
     * follows the width of the list, so the layout fits the container the list is placed in rather than the window
     * @param onCleanup
     */
    private observeListWidth(onCleanup: (cleanup: () => void) => void): void {
        const list = this.flowList()?.nativeElement;
        if (!list) return;

        const narrowWidth = 480;
        const observer = new ResizeObserver(entries => this.isNarrow.set(entries[0].contentRect.width < narrowWidth));
        observer.observe(list);
        onCleanup(() => observer.disconnect());
    }

    /**
     * sets the height of a full height list to the space between its top and the bottom of the window, leaving room for the card footer
     */
    private updateFullHeight(): void {
        const list = this.flowList()?.nativeElement;
        if (!this.isFullHeight || !list) return;
        this.listHeight.set(Math.max(200, window.innerHeight - list.getBoundingClientRect().top - 72) + 'px');
    }

    /**
     * the loading state and the id, date and status of every related record
     */
    private buildFingerprint(): string {
        const records = this.relatedmodels.items.map(item => [item.id, this.getDate(item), item[this.config.statusfield]].join(':'));
        return (this.relatedmodels.isloading ? '1' : '0') + '|' + records.join(',');
    }

    /**
     * the active values of the status domain sorted by their sequence
     */
    private loadStatusOptions(): ObjectRelatedlistFlowStatusI[] {
        const validation = this.metadata.getFieldOptions(this.config.object, this.config.statusfield);
        return Object.values(this.metadata.getDomainValidationValues(validation) ?? {})
            .filter(value => value.status != 'i')
            .sort((a, b) => (a.sequence ?? 0) - (b.sequence ?? 0))
            .map(value => ({value: value.enumvalue, label: value.label, color: value.color || null}));
    }

    /**
     * the related records as flow nodes by date and creation in the sort direction, records without a date latest
     */
    private buildEntries(): ObjectRelatedlistFlowEntryI[] {
        this.recordsFingerprint();
        const today = moment().format('YYYY-MM-DD');

        const ascending = this.relatedmodels.items
            .map(item => this.buildEntry(item, today))
            .sort((a, b) => (a.date || '9999-12-31').localeCompare(b.date || '9999-12-31') || this.toDateString(a.data.date_entered).localeCompare(this.toDateString(b.data.date_entered)));

        return this.isDescending ? ascending.reverse() : ascending;
    }

    /**
     * one related record as flow node, a record with an end date lies in the past once the end date has passed
     * @param data
     * @param today
     */
    private buildEntry(data: Record<string, unknown>, today: string): ObjectRelatedlistFlowEntryI {
        const date = this.getDate(data);
        const status = String(data[this.config.statusfield] ?? '');
        const isPast = date !== '' && date < today;
        const isOpen = this.config.openstatuses.includes(status);
        const isOverdue = !!this.config.showoverdue && isPast && isOpen;
        const statusOption = this.statusOptions.find(option => option.value == status) ?? null;

        return {
            data,
            date,
            day: date ? moment(date).format('DD.MM.') : '',
            year: date ? moment(date).format('YYYY') : '',
            status,
            statusOption,
            color: isOverdue ? this.overdueColor : statusOption?.color || this.neutralColor,
            isOverdue,
            isOpen,
            isCancelled: this.config.cancelledstatuses.includes(status),
            isCompleted: this.config.completedstatuses.includes(status),
            isPast
        };
    }

    /**
     * the date of a record as YYYY-MM-DD: the date field, or the first filled fallback date field while it is empty
     * @param data
     */
    private getDate(data: Record<string, unknown>): string {
        return [this.config.datefield, ...(this.config.fallbackdatefields ?? [])]
            .map(field => this.toDateString(data[field]))
            .find(date => date !== '') ?? '';
    }

    /**
     * a date value of a record as YYYY-MM-DD, the related models hold dates as moments or strings
     * @param value
     */
    private toDateString(value: unknown): string {
        if (!value) return '';
        if (moment.isMoment(value)) return (value as {format: (pattern: string) => string}).format('YYYY-MM-DD');
        return String(value).substring(0, 10);
    }
}
