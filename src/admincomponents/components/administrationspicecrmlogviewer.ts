/**
 * @module AdminComponentsModule
 */
import {Component, DestroyRef, ElementRef, inject, OnDestroy, OnInit, ViewChild, ChangeDetectionStrategy} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {backend} from "../../services/backend.service";
import {toast} from "../../services/toast.service";
import {language} from "../../services/language.service";
import {modal} from "../../services/modal.service";

/**
 * tails the spicecrm and php error logs from the backend, with a grep filter and download options
 */
@Component({
    selector: 'administration-spicecrm-log-viewer',
    templateUrl: '../templates/administrationspicecrmlogviewer.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class AdministrationSpiceCRMLogViewer implements OnInit, OnDestroy {

    /**
     * the logs available to read on this server
     */
    public logs: {key: string, label: string, available: boolean}[] = [];

    /**
     * the log currently selected to tail/download
     */
    public selectedLog: string = 'spicecrm';

    /**
     * only lines containing this string are returned by the backend, if set
     */
    public grep: string = '';

    /**
     * the log lines collected so far
     */
    public lines: string[] = [];

    /**
     * true while polling for new lines is active
     */
    public running: boolean = false;

    /**
     * reference to the scrollable container, used to keep the view pinned to the bottom
     */
    @ViewChild('logContainer') public logContainer: ElementRef<HTMLDivElement>;

    /**
     * the byte offset to poll from next, null until the first response
     */
    private offset: number = null;

    /**
     * handle of the currently scheduled poll, used to cancel polling on destroy/pause
     */
    private pollTimeout: any;

    /**
     * handle of the pending scroll-to-bottom, used to cancel it on destroy/pause
     */
    private scrollTimeout: any;

    /**
     * delay between polls, in milliseconds
     */
    private readonly pollInterval = 1500;

    /**
     * used to cancel in-flight requests and pending timeouts when the component is destroyed
     */
    private destroyRef = inject(DestroyRef);

    constructor(public backend: backend, public toast: toast, public language: language, public modal: modal) {
    }

    public ngOnInit() {
        this.loadLogInfo();
    }

    public ngOnDestroy() {
        this.running = false;
        this.stopPolling();
    }

    /**
     * loads the logs available on this server and preselects the first available one
     */
    private loadLogInfo() {
        this.backend.getRequest(`admin/log/info`).pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
            next: (res: any) => {
                this.logs = res.logs;
                if (!this.logs.find(log => log.key === this.selectedLog)?.available) {
                    this.selectedLog = this.logs.find(log => log.available)?.key ?? this.selectedLog;
                }
            },
            error: (err) => {
                this.toast.sendToast('LBL_ERROR', 'error', err.error?.error?.message);
            }
        });
    }

    /**
     * toggles polling for new log lines on/off
     */
    public toggleRunning() {
        this.running = !this.running;
        if (this.running) {
            this.poll();
        } else {
            this.stopPolling();
        }
        this.focusLogContainer();
    }

    /**
     * removes focus from the currently focused element (e.g. the button that was just clicked) and moves it
     * to the log container instead
     */
    private focusLogContainer() {
        (document.activeElement as HTMLElement)?.blur();
        this.logContainer?.nativeElement.focus();
    }

    /**
     * clears the currently displayed lines, polling continues from the current offset
     */
    public clear() {
        this.lines = [];
    }

    /**
     * called when the selected log is changed: restarts the tail from scratch for the new log
     */
    public onLogChange() {
        this.restart();
    }

    /**
     * called when the grep filter is applied: restarts the tail from scratch with the new filter
     */
    public applyGrep() {
        this.restart();
    }

    /**
     * asks the user whether to download the full log file from the backend or just the lines currently
     * displayed in the component
     */
    public downloadLog() {
        const options = [
            {value: 'full', display: 'LBL_DOWNLOAD_FULL_LOG'},
            {value: 'displayed', display: 'LBL_DOWNLOAD_DISPLAYED_LOG'},
        ];

        this.modal.prompt('input', null, 'LBL_SELECT_SCOPE', 'shade', 'full', options, 'radio').subscribe(answer => {
            if (!answer) return;

            if (answer === 'full') {
                this.downloadFullLog();
            } else {
                this.downloadDisplayedLog();
            }
        });
    }

    /**
     * downloads the full selected log file from the backend
     */
    private downloadFullLog() {
        const filename = this.selectedLog === 'phperror' ? 'php_error.log' : 'spicecrm.log';
        this.backend.downloadFile({route: `admin/log/download`, params: {log: this.selectedLog}}, filename, 'text/plain').subscribe({
            error: (err) => {
                this.toast.sendToast('LBL_ERROR', 'error', err.error?.error?.message);
            }
        });
    }

    /**
     * downloads the lines currently displayed in the component as a local text file, without a backend call
     */
    private downloadDisplayedLog() {
        const blob = new Blob([this.lines.join('\n')], {type: 'text/plain'});
        const url = window.URL.createObjectURL(blob);

        const a = document.createElement('a');
        document.body.appendChild(a);
        a.href = url;
        a.download = 'spicecrm-log-view.txt';
        a.click();
        a.remove();

        window.URL.revokeObjectURL(url);
    }

    /**
     * resets the currently displayed lines and read position, restarting the poll if it is currently running
     */
    private restart() {
        this.stopPolling();
        this.lines = [];
        this.offset = null;
        if (this.running) {
            this.poll();
        }
    }

    /**
     * cancels the scheduled poll and the pending scroll, if any
     */
    private stopPolling() {
        if (this.pollTimeout) {
            clearTimeout(this.pollTimeout);
            this.pollTimeout = null;
        }
        if (this.scrollTimeout) {
            clearTimeout(this.scrollTimeout);
            this.scrollTimeout = null;
        }
    }

    /**
     * polls for new log lines and schedules the next poll
     */
    private poll() {
        const params: any = {log: this.selectedLog};
        if (this.offset !== null) params.offset = this.offset;
        if (this.grep) params.grep = this.grep;

        this.backend.getRequest(`admin/log/tail`, params).pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
            next: (res: any) => {
                this.offset = res.offset;
                if (res.lines?.length) {
                    this.lines.push(...res.lines);
                    this.scrollToBottom();
                }
                this.scheduleNextPoll();
            },
            error: (err) => {
                this.toast.sendToast('LBL_ERROR', 'error', err.error?.error?.message);
                this.scheduleNextPoll();
            }
        });
    }

    /**
     * schedules the next poll, unless polling has been paused or the component has been destroyed
     */
    private scheduleNextPoll() {
        if (this.running) {
            this.pollTimeout = setTimeout(() => this.poll(), this.pollInterval);
        }
    }

    /**
     * keeps the log view scrolled to the newest line
     */
    private scrollToBottom() {
        this.scrollTimeout = setTimeout(() => {
            if (this.logContainer) {
                this.logContainer.nativeElement.scrollTop = this.logContainer.nativeElement.scrollHeight;
            }
        });
    }
}
