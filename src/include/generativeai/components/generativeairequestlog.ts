import {Component, DestroyRef, inject, OnInit, signal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {Observable} from 'rxjs';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {toast} from '../../../services/toast.service';
import {AIRequestLogEntriesI, AIRequestLogEntryI, AIRequestLogSummaryI, AIRequestLogTabI} from '../interfaces/generativeai.interfaces';

/**
 * @ignore
 */
declare var moment: any;

/**
 * admin viewer of the AI request log: a summary of requests and tokens for a period and the latest requests with their agent, user and tokens
 */
@Component({
    selector: 'generative-ai-request-log',
    templateUrl: '../templates/generativeairequestlog.html',
    standalone: false
})
export class GenerativeAIRequestLog implements OnInit {
    /**
     * the number of entries loaded per page
     */
    private static readonly PAGE_SIZE = 100;

    /**
     * the days the summary period can be chosen from
     */
    public readonly periodOptions: number[] = [7, 30, 90];

    /**
     * the statuses the list can be filtered by
     */
    public readonly statusOptions: string[] = ['success', 'error', 'stopped'];

    /**
     * the tab shown: the summary or the detailed log
     */
    public activeTab = signal<AIRequestLogTabI>('summary');

    /**
     * true once the log tab has been opened and its entries were requested
     */
    private isLogRequested = false;

    /**
     * the number of days the summary covers
     */
    public periodDays = signal<number>(30);

    /**
     * the summary of the period, undefined until it is loaded
     */
    public summary = signal<AIRequestLogSummaryI>(undefined);

    /**
     * true while the summary is loaded
     */
    public isLoadingSummary = signal<boolean>(false);

    /**
     * the loaded entries, newest first
     */
    public entries = signal<AIRequestLogEntryI[]>([]);

    /**
     * true while entries are loaded
     */
    public isLoadingEntries = signal<boolean>(false);

    /**
     * true when the last page was full, so older entries may exist
     */
    public hasMoreEntries = signal<boolean>(false);

    /**
     * only entries whose agent contains this text
     */
    public agentFilter = signal<string>('');

    /**
     * only entries with this status, all when empty
     */
    public statusFilter = signal<string>('');

    /**
     * the language service for the labels of the select options
     */
    public language = inject(language);

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the toast service for load errors
     */
    private toast = inject(toast);

    /**
     * ends the subscriptions when the viewer is closed
     */
    private destroyRef = inject(DestroyRef);

    /**
     * loads the summary, the log is loaded when its tab is opened
     */
    public ngOnInit(): void {
        this.loadSummary();
    }

    /**
     * shows a tab, the log tab loads its entries the first time it is opened
     * @param tab
     */
    public setTab(tab: AIRequestLogTabI): void {
        this.activeTab.set(tab);
        if (tab === 'log' && !this.isLogRequested) this.loadEntries();
    }

    /**
     * reloads the content of the tab shown
     */
    public reload(): void {
        if (this.activeTab() === 'summary') {
            this.loadSummary();
        } else {
            this.loadEntries();
        }
    }

    /**
     * sets the number of days the summary covers and reloads it
     * @param days
     */
    public setPeriod(days: number): void {
        this.periodDays.set(days);
        this.loadSummary();
    }

    /**
     * loads the summary of the chosen period
     */
    public loadSummary(): void {
        this.isLoadingSummary.set(true);
        const dateStart = moment.utc().subtract(this.periodDays(), 'days').format('YYYY-MM-DD HH:mm:ss');

        this.backend.getRequest('admin/ailog/summary', {date_start: dateStart}).pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
            next: (summary: AIRequestLogSummaryI) => {
                this.summary.set(summary);
                this.isLoadingSummary.set(false);
            },
            error: () => {
                this.toast.sendToast('LBL_ERROR', 'error');
                this.isLoadingSummary.set(false);
            }
        });
    }

    /**
     * loads the first page of entries matching the filters, replacing the loaded ones
     */
    public loadEntries(): void {
        this.isLogRequested = true;
        this.entries.set([]);
        this.fetchEntries(null);
    }

    /**
     * loads the next page of older entries
     */
    public loadMoreEntries(): void {
        this.fetchEntries(this.entries().at(-1)?.date_entered);
    }

    /**
     * loads a page of entries before the given date and appends it
     * @param dateEnd the date of the last loaded entry, null for the first page
     */
    private fetchEntries(dateEnd: string | null): void {
        if (this.isLoadingEntries()) return;
        this.isLoadingEntries.set(true);

        this.requestEntries(dateEnd).pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
            next: (page: AIRequestLogEntriesI) => {
                this.entries.update(entries => [...entries, ...page.entries]);
                this.hasMoreEntries.set(page.count === GenerativeAIRequestLog.PAGE_SIZE);
                this.isLoadingEntries.set(false);
            },
            error: () => {
                this.toast.sendToast('LBL_ERROR', 'error');
                this.isLoadingEntries.set(false);
            }
        });
    }

    /**
     * the request for a page of entries matching the filters before the given date
     * @param dateEnd the date of the last loaded entry, null for the first page
     */
    private requestEntries(dateEnd: string | null): Observable<AIRequestLogEntriesI> {
        const params: Record<string, string | number> = {limit: GenerativeAIRequestLog.PAGE_SIZE};
        if (this.agentFilter()) params.agent = this.agentFilter();
        if (this.statusFilter()) params.status = this.statusFilter();
        if (dateEnd) params.date_end = dateEnd;

        return this.backend.getRequest('admin/ailog', params);
    }
}
