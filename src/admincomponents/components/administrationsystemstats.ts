/**
 * @module AdminComponentsModule
 */
import {ChangeDetectionStrategy, Component, computed, DestroyRef, inject, Signal, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {backend} from '../../services/backend.service';
import {helper} from '../../services/helper.service';
import {
    SystemStatsDatabaseDetailsI,
    SystemStatsElasticEntryI,
    SystemStatsI,
    SystemStatsSearchEngineDetailsI,
    SystemStatsHealthI,
    SystemStatsSortColumnI,
    SystemStatsStreamDetailsI,
    SystemStatsTableI
} from '../interfaces/admincomponents.interfaces';

/**
 * the health of a storage layer that has not reported one
 */
const UNKNOWN_HEALTH: SystemStatsHealthI = {status: undefined, errors: [], warnings: []};

/**
 * renders the storage statistics of the system: the key facts on the database, the search engine and the upload stream plus the record counts and sizes per table
 */
@Component({
    selector: 'administration-system-stats',
    templateUrl: '../templates/administrationsystemstats.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class AdministrationSystemStats {

    /**
     * defines if the stats have been loaded
     *
     * otherwise a spinner is rendered for the user
     */
    public loaded: WritableSignal<boolean> = signal(false);

    /**
     * holds the stats
     */
    public stats: WritableSignal<SystemStatsI> = signal(undefined);

    /**
     * the key facts on the database
     */
    public databasedetails: Signal<SystemStatsDatabaseDetailsI> = computed(() => this.stats()?.databasedetails ?? {engine: '', version: '', name: '', host: '', charset: ''});

    /**
     * the key facts on the search engine
     */
    public searchenginedetails: Signal<SystemStatsSearchEngineDetailsI> = computed(() => this.stats()?.searchenginedetails ?? {name: '', node: '', type: '', version: '', server: '', prefix: '', health: UNKNOWN_HEALTH});

    /**
     * the key facts on the stream the uploaded files are handled by
     */
    public streamdetails: Signal<SystemStatsStreamDetailsI> = computed(() => this.stats()?.streamdetails ?? {name: '', class: '', path: '', health: UNKNOWN_HEALTH});

    /**
     * the bare class name of the wrapper handling the upload stream, without its namespace
     */
    public streamclassname: Signal<string> = computed(() => this.streamdetails().class.split('\\').pop());

    /**
     * the total number of DB records
     */
    public totaldbrecords: Signal<number> = computed(() => (this.stats()?.database ?? []).reduce((total, table) => total + Number(table.records), 0));

    /**
     * the total db size
     */
    public totaldbsize: Signal<number> = computed(() => (this.stats()?.database ?? []).reduce((total, table) => total + Number(table.size), 0));

    /**
     * the total number of files in the upload directory
     */
    public uploadcount: Signal<number> = computed(() => this.stats()?.uploadfiles?.count ?? 0);

    /**
     * the total size consumed in the upload directory
     */
    public uploadsize: Signal<number> = computed(() => this.stats()?.uploadfiles?.size ?? 0);

    /**
     * the full size the system consumes over all storage layers
     */
    public totalsize: Signal<number> = computed(() => this.totaldbsize() + this.totalelasticsize('total') + this.uploadsize());

    /**
     * pixels kept free below the details table so the bottom border and the bottom margin of its box stay on screen
     */
    public readonly detailsBottomMargin: number = 16;

    /**
     * the column the details table is currently sorted by
     */
    public sortfield: WritableSignal<SystemStatsSortColumnI> = signal('name');

    /**
     * defines if the current sort runs ascending
     */
    public sortascending: WritableSignal<boolean> = signal(true);

    private backend: backend = inject(backend);
    private helper: helper = inject(helper);
    private destroyRef: DestroyRef = inject(DestroyRef);

    constructor() {
        this.loadStats();
    }

    /**
     * loads the stats from the backend
     */
    public loadStats(): void {
        this.loaded.set(false);

        this.backend.getRequest('configuration/systemstats').pipe(
            takeUntilDestroyed(this.destroyRef)
        ).subscribe((stats: SystemStatsI) => {
            this.stats.set(stats);
            this.applySort();
            this.loaded.set(true);
        });
    }

    /**
     * reloads
     */
    public refresh(): void {
        this.loadStats();
    }

    /**
     * the full number of records on the search engine
     *
     * @param type
     */
    public totalelasticrecords(type: 'total'|'primaries'): number {
        return this.stats()?.elastic?._all?.[type]?.docs?.count ?? 0;
    }

    /**
     * the total size of all search engine indices
     *
     * @param type
     */
    public totalelasticsize(type: 'total'|'primaries'): number {
        return this.stats()?.elastic?._all?.[type]?.store?.size_in_bytes ?? 0;
    }

    /**
     * sorts the database info by the given column, clicking the column that is already sorted flips the direction
     *
     * @param column the name of the column
     */
    public sortby(column: SystemStatsSortColumnI): void {
        // a new column starts ascending by name and descending on the numbers, where the largest values are the interesting ones
        this.sortascending.set(this.sortfield() == column ? !this.sortascending() : column == 'name');
        this.sortfield.set(column);

        this.applySort();
    }

    /**
     * reorders the loaded tables by the current sort column and direction
     */
    private applySort(): void {
        const column = this.sortfield();
        const direction = this.sortascending() ? 1 : -1;

        this.stats.update(stats => ({
            ...stats,
            database: [...stats.database].sort((a, b) => {
                const valueA = this.sortValue(a, column);
                const valueB = this.sortValue(b, column);
                return valueA == valueB ? 0 : (valueA > valueB ? direction : -direction);
            })
        }));
    }

    /**
     * the direction icon of the sorted column, empty for every other column
     *
     * @param column
     */
    public sortIcon(column: SystemStatsSortColumnI): string {
        if (this.sortfield() != column) return '';

        return this.sortascending() ? 'arrowup' : 'arrowdown';
    }

    /**
     * the value a table is sorted by for the given column, taking the index columns from the search engine stats
     *
     * @param table
     * @param column
     */
    private sortValue(table: SystemStatsTableI, column: SystemStatsSortColumnI): string|number {
        switch (column) {
            case 'indexedrecords':
                return this.ftsIndexEntry(table.name, 'total')?.docs?.count ?? 0;
            case 'indexsize':
                return this.ftsIndexEntry(table.name, 'total')?.store?.size_in_bytes ?? 0;
            default:
                return table[column];
        }
    }

    /**
     * format a number in human readable size
     *
     * @param size the size to be formatted
     */
    public humanReadableSize(size: number): string {
        return this.helper.humanFileSize(size);
    }

    /**
     * counts the number of documents in an fts index if there is one for the object
     *
     * @param tablename
     * @param type
     */
    public ftsDocumentCount(tablename: string, type: 'total'|'primaries'): number|string {
        return this.ftsIndexEntry(tablename, type)?.docs?.count ?? '';
    }

    /**
     * the size of the fts index if there is one for the table
     *
     * @param tablename
     * @param type
     */
    public ftsIndexSize(tablename: string, type: 'total'|'primaries'): string {
        const size = this.ftsIndexEntry(tablename, type)?.store?.size_in_bytes;
        return size === undefined ? '' : this.humanReadableSize(size);
    }

    /**
     * the search engine index entry of a table, undefined if the table is not indexed
     *
     * @param tablename
     * @param type
     */
    private ftsIndexEntry(tablename: string, type: 'total'|'primaries'): SystemStatsElasticEntryI {
        const elastic = this.stats()?.elastic;
        return elastic?.indices?.[elastic._prefix + tablename]?.[type];
    }
}
