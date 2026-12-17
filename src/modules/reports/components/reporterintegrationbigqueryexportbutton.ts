/**
 * @module ModuleReports
 */
import {ChangeDetectionStrategy, Component, inject} from '@angular/core';
import {backend} from '../../../services/backend.service';
import {language} from '../../../services/language.service';
import {model} from '../../../services/model.service';
import {modal} from '../../../services/modal.service';
import {toast} from '../../../services/toast.service';
import {reporterconfig} from '../services/reporterconfig';

/**
 * renders a button that exports the report's current result set into its configured BigQuery table
 */
@Component({
    selector: 'reporter-integration-bigqueryexport-button',
    templateUrl: '../templates/reporterintegrationbigqueryexportbutton.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class ReporterIntegrationBigQueryExportButton {

    private language = inject(language);
    private backend = inject(backend);
    private model = inject(model);
    private modal = inject(modal);
    private reporterconfig = inject(reporterconfig);
    private toast = inject(toast);

    /**
     * whether the current user is allowed to export
     */
    get canExport(): boolean {
        return this.model.checkAccess('export');
    }

    /**
     * runs the export, collecting the viewer's current filters the same way the CSV export does, and toasts the result
     */
    public exportToBigQuery(): void {
        const whereConditions: any[] = this.reporterconfig.userFilters.map(userFilter => ({
            fieldid: userFilter.fieldid,
            operator: userFilter.operator,
            value: userFilter.value,
            valuekey: userFilter.valuekey,
            valueto: userFilter.valueto,
            valuetokey: userFilter.valuetokey
        }));

        const loading = this.modal.await(this.language.getLabel('LBL_LOADING'));

        this.backend.postRequest('module/KReports/plugins/action/kbigqueryexport/export', {}, {
            record: this.model.id,
            dynamicoptions: JSON.stringify(whereConditions)
        }).subscribe({
            next: (res: any) => {
                loading.next(true);
                loading.complete();
                this.toastResult(res);
            },
            error: () => {
                loading.next(true);
                loading.complete();
                this.toast.sendToast(this.language.getLabel('MSG_BIGQUERY_EXPORT_FAILED'), 'error');
            }
        });
    }

    /**
     * toasts the export result according to its status
     * @param res
     */
    private toastResult(res: any): void {
        switch (res.status) {
            case 'error':
                this.toast.sendToast(res.error || this.language.getLabel('MSG_BIGQUERY_EXPORT_FAILED'), 'error');
                break;
            case 'running':
                this.toast.sendToast(this.language.getLabel('MSG_BIGQUERY_EXPORT_RUNNING'), 'info');
                break;
            default:
                this.toast.sendToast(this.language.getLabelFormatted('MSG_BIGQUERY_EXPORT_SUCCESS', [res.rows, res.table]), 'success');
        }
    }
}
