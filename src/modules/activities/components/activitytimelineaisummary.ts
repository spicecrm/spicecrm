/**
 * @module ModuleActivities
 */
import {ChangeDetectorRef, Component, ChangeDetectionStrategy} from '@angular/core';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {toast} from '../../../services/toast.service';
import {ActivitiesAISummaryI} from '../interfaces/activities.interfaces';

/**
 * modal that displays the AI generated summary of a record's activity history. The activities
 * themselves are never sent from here - the modal only passes the parent record and the backend
 * reads the history from the activity index and hands it to the AI agent
 */
@Component({
    selector: 'activitytimeline-ai-summary',
    templateUrl: '../templates/activitytimelineaisummary.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ActivityTimelineAISummary {

    /**
     * reference to the modal self, set by the modal service
     */
    public self: any = {};

    /**
     * the module of the parent record the history belongs to, set by the component opening the modal
     */
    public parentmodule: string;

    /**
     * the id of the parent record the history belongs to, set by the component opening the modal
     */
    public parentid: string;

    /**
     * true while the summary is being generated
     */
    public loading: boolean = false;

    /**
     * the summary text returned by the AI
     */
    public summary: string = '';

    /**
     * the number of activities the summary was generated from, and how many the record has in
     * total - they differ when the history was longer than the maximum the backend hands to the AI
     */
    public itemcount: number = 0;
    public totalcount: number = 0;

    constructor(
        public language: language,
        public backend: backend,
        public toast: toast,
        public cdRef: ChangeDetectorRef
    ) {
    }

    /**
     * true when only part of the history could be summarized, so the modal can say so rather than
     * presenting the summary as covering everything
     */
    get isTruncated(): boolean {
        return this.totalcount > this.itemcount;
    }

    /**
     * requests the summary from the backend. Called by the component that opened the modal once
     * the parent record is set
     */
    public loadSummary() {
        if (this.loading) return;

        this.loading = true;

        this.backend.postRequest(`module/History/fts/${this.parentmodule}/${this.parentid}/aisummary`).subscribe({
            next: (res: any) => {
                this.loading = false;
                this.summary = res?.summary ?? '';
                this.itemcount = res?.itemcount ?? 0;
                this.totalcount = res?.totalcount ?? 0;
                this.cdRef.detectChanges();
            },
            error: () => {
                this.loading = false;
                this.toast.sendToast(this.language.getLabel('ERR_FAILED_TO_EXECUTE'), 'error');
                this.closeModal();
            }
        });
    }

    /**
     * shows a summary an agent already wrote, instead of requesting it
     * @param result
     */
    public showSummary(result: ActivitiesAISummaryI): void {
        this.summary = result.summary;
        this.itemcount = result.itemcount;
        this.totalcount = result.totalcount;
        this.cdRef.detectChanges();
    }

    /**
     * close the modal
     */
    public closeModal() {
        this.self.destroy();
    }
}
