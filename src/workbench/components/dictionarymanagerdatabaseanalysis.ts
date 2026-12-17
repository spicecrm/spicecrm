/**
 * @module WorkbenchModule
 */
import {ChangeDetectionStrategy, Component, ComponentRef, computed, DestroyRef, inject, Injector, signal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {filter, switchMap, tap} from 'rxjs/operators';
import {backend} from '../../services/backend.service';
import {language} from '../../services/language.service';
import {modal} from '../../services/modal.service';
import {toast} from '../../services/toast.service';
import {
    DictionaryAnalysisColumnI,
    DictionaryAnalysisDropResultI,
    DictionaryAnalysisFinding,
    DictionaryAnalysisRowI,
    DictionaryAnalysisTab,
    DictionaryItem
} from '../interfaces/dictionarymanager.interfaces';
import {DictionaryManagerDeleteFieldsModal} from './dictionarymanagerdeletefieldsmodal';

/**
 * the label describing each finding a table itself can carry
 */
const FINDING_LABELS: Record<DictionaryAnalysisFinding, string> = {
    tableNotInDictionary: 'LBL_TABLES_NOT_IN_DICTIONARY',
    auditTableNotAudited: 'LBL_AUDIT_TABLE_NOT_AUDITED',
    auditTableMissing: 'LBL_AUDIT_TABLE_MISSING',
    '': ''
};

/**
 * the label heading each tab of findings
 */
const TAB_LABELS: Record<DictionaryAnalysisTab, string> = {
    tables: 'LBL_TABLES_NOT_IN_DICTIONARY',
    audit: 'LBL_AUDIT_TABLES',
    columns: 'LBL_COLUMNS_NOT_IN_DICTIONARY'
};

/**
 * scans the database against the dictionary and lists the tables no definition builds, the audit tables that do not match the audited flag of their definition and the columns a table carries beyond its definition
 */
@Component({
    selector: 'dictionary-manager-database-analysis',
    templateUrl: '../templates/dictionarymanagerdatabaseanalysis.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class DictionaryManagerDatabaseAnalysis {

    /**
     * modal wrapper, set by the modal service when the component is created
     */
    public self: ComponentRef<this>;

    /**
     * indicates that the analysis is still running on the backend
     */
    public loading = signal(true);

    /**
     * every analyzed table with the definition building it and the columns that definition does not cover
     */
    public rows = signal<DictionaryAnalysisRowI[]>([]);

    /**
     * the group of findings the list is showing
     */
    public activeTab = signal<DictionaryAnalysisTab>('tables');

    /**
     * search string for the table names
     */
    public searchTerm = signal('');

    /**
     * the tables no definition of the dictionary builds
     */
    public unknownTableRows = computed<DictionaryAnalysisRowI[]>(() => this.rows().filter(row => row.finding == 'tableNotInDictionary'));

    /**
     * the audit tables that do not match the audited flag of their definition
     */
    public auditTableRows = computed<DictionaryAnalysisRowI[]>(() => this.rows().filter(row => row.finding == 'auditTableNotAudited' || row.finding == 'auditTableMissing'));

    /**
     * the tables carrying columns their definition does not cover, and the ones whose comparison failed
     */
    public orphanedColumnRows = computed<DictionaryAnalysisRowI[]>(() => this.rows().filter(row => row.orphanedColumns.length > 0 || !!row.error));

    /**
     * the rows the list displays: the ones of the active tab, narrowed by the search term
     */
    public filteredRows = computed<DictionaryAnalysisRowI[]>(() => {
        const searchTerm = this.searchTerm().toLowerCase();

        return this.getTabRows(this.activeTab()).filter(row => !searchTerm || row.table.toLowerCase().includes(searchTerm));
    });

    /**
     * whether the rows of the active tab can be picked for a drop, which the columns tab has no button for
     */
    public selectable = computed<boolean>(() => this.activeTab() != 'columns');

    /**
     * the tables picked on the active tab
     */
    public selectedTables = computed<string[]>(() => this.getTabRows(this.activeTab()).filter(row => row.selected).map(row => row.table));

    /**
     * the tabs that have entries, in the order they are shown
     */
    public visibleTabs = computed<DictionaryAnalysisTab[]>(() => {
        const tabs: DictionaryAnalysisTab[] = ['tables', 'audit', 'columns'];

        return tabs.filter(tab => this.getTabRows(tab).length > 0);
    });

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the language service
     */
    private language = inject(language);

    /**
     * the modal service
     */
    private modal = inject(modal);

    /**
     * the toast service
     */
    private toast = inject(toast);

    /**
     * the injector, handed on so that the delete modal reaches the dictionary manager service
     */
    private injector = inject(Injector);

    /**
     * cleans up the running request when the modal is destroyed
     */
    private destroyRef = inject(DestroyRef);

    constructor() {
        this.load();
    }

    /**
     * runs the analysis on the backend again
     */
    public reload(): void {
        this.loading.set(true);
        this.load();
    }

    /**
     * the number of entries of one tab
     * @param tab
     */
    public getTabCount(tab: DictionaryAnalysisTab): number {
        return this.getTabRows(tab).length;
    }

    /**
     * the label heading one tab
     * @param tab
     */
    public getTabLabel(tab: DictionaryAnalysisTab): string {
        return TAB_LABELS[tab];
    }

    /**
     * the label describing what is wrong with the table of one row, empty when only its columns are
     * @param row
     */
    public getFindingLabel(row: DictionaryAnalysisRowI): string {
        return FINDING_LABELS[row.finding];
    }

    /**
     * tracks the rows of the list by their table name
     * @param index
     * @param row
     */
    public trackByFn(index: number, row: DictionaryAnalysisRowI): string {
        return row.table;
    }

    /**
     * whether the table of one row may be dropped: no definition builds it, or it is the audit table of a definition that is not audited
     * @param row
     */
    public canDropTable(row: DictionaryAnalysisRowI): boolean {
        return row.finding == 'tableNotInDictionary' || row.finding == 'auditTableNotAudited';
    }

    /**
     * picks one row for the drop, or takes it off again
     * @param row
     * @param selected
     */
    public setSelected(row: DictionaryAnalysisRowI, selected: boolean): void {
        this.updateRow(row.table, {selected});
    }

    /**
     * drops every picked table in one request after a confirmation naming how many
     */
    public dropSelected(): void {
        const tables = this.selectedTables();

        this.modal.confirm(this.language.getLabel('MSG_DROP_SELECTED_CONFIRM').replace('{count}', `${tables.length}`), 'LBL_DROP_TABLE', 'warning').pipe(
            filter(confirmed => !!confirmed),
            tap(() => tables.forEach(table => this.updateRow(table, {dropping: true}))),
            switchMap(() => this.backend.deleteRequest('dictionary/analysis/tables', {tables})),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe({
            next: (res: DictionaryAnalysisDropResultI) => this.applyDropResult(res),
            error: e => {
                tables.forEach(table => this.updateRow(table, {dropping: false}));
                this.toast.sendToast('LBL_ERROR', 'error', e.error?.error?.message);
            }
        });
    }

    /**
     * opens the modal dropping the columns of one table that its definition does not cover, then takes the dropped ones out of the row
     * @param row
     */
    public deleteOrphanedColumns(row: DictionaryAnalysisRowI): void {
        this.modal.openStaticModal(DictionaryManagerDeleteFieldsModal, true, this.injector).subscribe(modalRef => {
            modalRef.setInput('tablename', row.table);
            modalRef.instance.items = row.orphanedColumns.map(column => ({name: column.name, selected: false} as DictionaryItem));
            modalRef.instance.response.subscribe(droppedColumns => this.removeColumns(row.table, droppedColumns));
        });
    }

    /**
     * closes the modal
     */
    public close(): void {
        this.self.destroy();
    }

    /**
     * loads the analysis from the backend, which runs it in one go, behind an await modal
     */
    private load(): void {
        const analyzing = this.modal.await('LBL_ANALYZING');

        this.backend.getRequest('dictionary/analysis/database').pipe(
            takeUntilDestroyed(this.destroyRef)
        ).subscribe({
            next: (res: {tables: DictionaryAnalysisRowI[]}) => {
                this.rows.set(res.tables.map(table => ({...table, orphanedColumnNames: this.buildColumnNames(table.orphanedColumns), dropping: false, selected: false})));
                analyzing.emit(true);
                this.showResult();
            },
            error: () => {
                this.loading.set(false);
                analyzing.emit(true);
            }
        });
    }

    /**
     * joins the orphaned columns of one table, naming how many records hold a value behind the ones that carry data
     * @param columns
     */
    private buildColumnNames(columns: DictionaryAnalysisColumnI[]): string {
        return columns.map(column => column.records > 0 ? `${column.name} (${column.records})` : column.name).join(', ');
    }

    /**
     * replaces one row of the analysis with a copy carrying the given changes
     * @param table
     * @param changes
     */
    private updateRow(table: string, changes: Partial<DictionaryAnalysisRowI>): void {
        this.rows.update(rows => rows.map(row => row.table == table ? {...row, ...changes} : row));
    }

    /**
     * takes the dropped tables out of the list and reports the ones the backend refused
     * @param result
     */
    private applyDropResult(result: DictionaryAnalysisDropResultI): void {
        result.dropped.forEach(table => this.takeRowOut(table));

        result.failed.forEach(failure => {
            this.updateRow(failure.table, {dropping: false});
            this.toast.sendToast('LBL_ERROR', 'error', `${failure.table}: ${failure.message}`);
        });

        if (result.dropped.length > 0) this.toast.sendToast('LBL_TABLE_DROPPED', 'success');

        this.syncTabs();
    }

    /**
     * takes the dropped columns out of one row, which then leaves the tab once none is left
     * @param table
     * @param droppedColumns
     */
    private removeColumns(table: string, droppedColumns: string[]): void {
        this.takeColumnsOut(table, droppedColumns);

        this.syncTabs();
    }

    /**
     * takes the dropped columns out of one row, leaving the row itself in the analysis
     * @param table
     * @param droppedColumns
     */
    private takeColumnsOut(table: string, droppedColumns: string[]): void {
        const row = this.rows().find(row => row.table == table);

        if (!row || droppedColumns.length == 0) return;

        const orphanedColumns = row.orphanedColumns.filter(column => !droppedColumns.includes(column.name));

        // the table itself is still there, so its row stays in the analysis and only leaves the tab once
        // it has no orphaned column left
        this.updateRow(table, {orphanedColumns, orphanedColumnNames: this.buildColumnNames(orphanedColumns)});
    }

    /**
     * takes one table out of the analysis after it has been dropped, closing the modal when nothing is left to report
     * @param table
     */
    private removeRow(table: string): void {
        this.takeRowOut(table);

        this.syncTabs();
    }

    /**
     * takes one dropped table out of the analysis
     * @param table
     */
    private takeRowOut(table: string): void {
        this.rows.update(rows => rows.filter(row => row.table != table));
    }

    /**
     * moves off a tab that has run out of entries, and closes the modal once no tab is left
     */
    private syncTabs(): void {
        const visibleTabs = this.visibleTabs();

        if (visibleTabs.length == 0) {
            this.close();
            return;
        }

        if (!visibleTabs.includes(this.activeTab())) this.activeTab.set(visibleTabs[0]);
    }

    /**
     * renders the findings, or closes with a toast when the database and the dictionary match
     */
    private showResult(): void {
        const visibleTabs = this.visibleTabs();

        if (visibleTabs.length == 0) {
            this.toast.sendToast('MSG_NO_DICTIONARY_ISSUES_FOUND', 'success');
            this.close();
            return;
        }

        this.activeTab.set(visibleTabs[0]);
        this.loading.set(false);
    }

    /**
     * the rows belonging to one tab
     * @param tab
     */
    private getTabRows(tab: DictionaryAnalysisTab): DictionaryAnalysisRowI[] {
        switch (tab) {
            case 'audit':
                return this.auditTableRows();
            case 'columns':
                return this.orphanedColumnRows();
            default:
                return this.unknownTableRows();
        }
    }
}
