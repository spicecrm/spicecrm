/**
 * @module AdminComponentsModule
 */
import {Component, computed, DestroyRef, inject, Injector, OnInit, signal, WritableSignal} from '@angular/core';
import {forkJoin, Observable, of} from "rxjs";
import {filter, switchMap, take} from "rxjs/operators";
import {backend} from "../../services/backend.service";
import {modal} from "../../services/modal.service";
import {toast} from "../../services/toast.service";
import {modelutilities} from "../../services/modelutilities.service";
import {configurationService} from "../../services/configuration.service";
import {AdministrationJsonSchemaI, AdministrationJsonSchemaOptionI} from "../interfaces/admincomponents.interfaces";
import {language} from "../../services/language.service";
import {outputToObservable, takeUntilDestroyed} from "@angular/core/rxjs-interop";
import {AdministrationJsonSchemaCreateModal} from "./administrationjsonschemacreatemodal";
import {SystemJsonSchemaEditorPaneT} from "../../systemcomponents/interfaces/systemcomponents.interfaces";

/**
 * manages the json schemas: the global and custom schemas are picked in the header, the selected one is edited below with the visual json schema editor or as raw json
 */
@Component({
    selector: 'administration-json-schema-manager',
    templateUrl: '../templates/administrationjsonschemamanager.html',
    standalone: false
})
export class AdministrationJsonSchemaManager implements OnInit {

    /**
     * the global and custom json schemas, sorted by name
     */
    public schemas: WritableSignal<AdministrationJsonSchemaI[]> = signal<AdministrationJsonSchemaI[]>([]);

    /**
     * the id of the selected schema
     */
    public selectedId: WritableSignal<string> = signal<string>('');

    /**
     * the name of the selected schema as edited
     */
    public draftLabel: WritableSignal<string> = signal<string>('');

    /**
     * the package of the selected schema as edited
     */
    public draftPackage: WritableSignal<string> = signal<string>('');

    /**
     * the version of the selected schema as edited
     */
    public draftVersion: WritableSignal<string> = signal<string>('');

    /**
     * the selected schema as edited, as json string
     */
    public draftDefinition: WritableSignal<string> = signal<string>('');

    /**
     * the tab the editor shows, the details tab for a new schema so its name is entered first
     */
    public editorPane: WritableSignal<SystemJsonSchemaEditorPaneT> = signal<SystemJsonSchemaEditorPaneT>('field');

    /**
     * whether the schemas are loaded
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * the global schemas for the schema list
     */
    public readonly globalSchemas = computed<AdministrationJsonSchemaOptionI[]>(() => this.buildOptions('sysjsonschemas'));

    /**
     * the custom schemas for the schema list
     */
    public readonly customSchemas = computed<AdministrationJsonSchemaOptionI[]>(() => this.buildOptions('syscustomjsonschemas'));

    /**
     * the selected schema as stored
     */
    public readonly selectedSchema = computed<AdministrationJsonSchemaI | undefined>(() => this.schemas().find(schema => schema.id == this.selectedId()));

    /**
     * true if the selected schema is a global one, false for a custom one
     */
    public readonly isGlobalSchema = computed<boolean>(() => this.selectedSchema()?.table == 'sysjsonschemas');

    /**
     * whether the selected schema differs from the stored one
     */
    public readonly isDirty = computed<boolean>(() => {
        const schema = this.selectedSchema();
        return !!schema && (schema.isNew || schema.label != this.draftLabel() || schema.schema_definition != this.draftDefinition()
            || (schema.package ?? '') != this.draftPackage() || (schema.version ?? '') != this.draftVersion());
    });

    /**
     * whether the edited schema is valid json describing an object
     */
    public readonly isValid = computed<boolean>(() => {
        try {
            const definition = JSON.parse(this.draftDefinition());
            return definition?.type == 'object' && !!definition.properties && !!this.draftLabel();
        } catch {
            return false;
        }
    });

    /**
     * reads and writes the schema tables
     */
    private backend = inject(backend);

    /**
     * asks before changes are discarded or a schema is deleted
     */
    private modal = inject(modal);

    /**
     * reports the outcome of a save
     */
    private toast = inject(toast);

    /**
     * generates the id of a new schema
     */
    private modelutilities = inject(modelutilities);

    /**
     * reloads the json schemas the forms of the application use
     */
    private configurationService = inject(configurationService);

    /**
     * translates the name shown for a new schema that has none yet
     */
    private language = inject(language);

    /**
     * ends the subscriptions with the component
     */
    private destroyRef = inject(DestroyRef);

    /**
     * hands the context to the dialog creating a schema
     */
    private injector = inject(Injector);

    /**
     * loads the schemas
     */
    public ngOnInit(): void {
        this.loadSchemas();
    }

    /**
     * selects a schema, asking first when the selected one has unsaved changes
     * @param schemaId
     */
    public select(schemaId: string): void {
        if (schemaId == this.selectedId()) return;

        this.confirmDiscard().subscribe(() => {
            this.dropUnsavedNewSchema();
            this.applySelection(schemaId);
        });
    }

    /**
     * asks for name, scope, package and version of a new schema, then adds it empty and selects it; asks first when the selected one has unsaved changes
     */
    public addSchema(): void {
        this.confirmDiscard().pipe(
            switchMap(() => this.modal.openStaticModal(AdministrationJsonSchemaCreateModal, true, this.injector)),
            switchMap(modalRef => outputToObservable(modalRef.instance.response).pipe(take(1)))
        ).subscribe(entries => {
            this.dropUnsavedNewSchema();

            const schema: AdministrationJsonSchemaI = {
                id: this.modelutilities.generateGuid(),
                label: entries.label,
                schema_definition: JSON.stringify({type: 'object', properties: {}}, null, 2),
                table: entries.table,
                package: entries.package,
                version: entries.version,
                isNew: true
            };

            this.schemas.update(schemas => [schema, ...schemas]);
            this.applySelection(schema.id);
            this.editorPane.set('details');
        });
    }

    /**
     * saves the selected schema to its table and reloads the json schemas of the application
     */
    public save(): void {
        const schema = this.selectedSchema();
        if (!schema || !this.isValid()) return;

        const saved: AdministrationJsonSchemaI = {...schema, label: this.draftLabel(), schema_definition: this.draftDefinition(), package: this.draftPackage(), version: this.draftVersion(), isNew: false};
        const config = {id: saved.id, label: saved.label, schema_definition: saved.schema_definition, package: saved.package, version: saved.version};

        this.backend.postRequest(`configuration/configurator/${schema.table}/${schema.id}`, {}, {config})
            .pipe(takeUntilDestroyed(this.destroyRef))
            .subscribe({
                next: () => {
                    this.schemas.update(schemas => this.sortSchemas(schemas.map(row => row.id == saved.id ? saved : row)));
                    this.configurationService.reloadTaskData('sysjsonschemas');
                    this.toast.sendToast('LBL_DATA_SAVED', 'success');
                },
                error: () => this.toast.sendToast('MSG_ERROR_SAVING_RECORD', 'error')
            });
    }

    /**
     * deletes the selected schema after asking, a schema that was never saved is just dropped
     */
    public delete(): void {
        const schema = this.selectedSchema();
        if (!schema) return;

        this.modal.confirm('MSG_DELETE_RECORD', 'LBL_DELETE_RECORD').pipe(
            filter(isConfirmed => !!isConfirmed),
            switchMap(() => schema.isNew ? of(true) : this.backend.deleteRequest(`configuration/configurator/${schema.table}/${schema.id}`)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(() => {
            this.schemas.update(schemas => schemas.filter(row => row.id != schema.id));
            this.applySelection('');
            if (!schema.isNew) this.configurationService.reloadTaskData('sysjsonschemas');
        });
    }

    /**
     * loads the global and the custom schemas
     */
    private loadSchemas(): void {
        forkJoin({
            global: this.backend.getRequest('configuration/configurator/entries/sysjsonschemas'),
            custom: this.backend.getRequest('configuration/configurator/entries/syscustomjsonschemas')
        }).pipe(takeUntilDestroyed(this.destroyRef)).subscribe({
            next: ({global, custom}: {global: AdministrationJsonSchemaI[], custom: AdministrationJsonSchemaI[]}) => {
                this.schemas.set(this.sortSchemas([
                    ...(global ?? []).map(row => ({...this.toSchema(row), table: 'sysjsonschemas' as const})),
                    ...(custom ?? []).map(row => ({...this.toSchema(row), table: 'syscustomjsonschemas' as const}))
                ]));
                this.isLoading.set(false);
            },
            error: () => this.isLoading.set(false)
        });
    }

    /**
     * the stored fields of a schema row, without its table
     * @param row
     */
    private toSchema(row: AdministrationJsonSchemaI): Omit<AdministrationJsonSchemaI, 'table'> {
        return {id: row.id, label: row.label, schema_definition: row.schema_definition, package: row.package ?? '', version: row.version ?? ''};
    }

    /**
     * shows the stored state of a schema in the editor, an empty id clears the editor
     * @param schemaId
     */
    private applySelection(schemaId: string): void {
        const schema = this.schemas().find(row => row.id == schemaId);

        this.selectedId.set(schema?.id ?? '');
        this.draftLabel.set(schema?.label ?? '');
        this.draftPackage.set(schema?.package ?? '');
        this.draftVersion.set(schema?.version ?? '');
        this.draftDefinition.set(schema?.schema_definition ?? '');
    }

    /**
     * drops a new schema that was never saved from the list
     */
    private dropUnsavedNewSchema(): void {
        const schema = this.selectedSchema();
        if (schema?.isNew) this.schemas.update(schemas => schemas.filter(row => row.id != schema.id));
    }

    /**
     * emits once the user may leave the selected schema, right away when it has no unsaved changes
     */
    private confirmDiscard(): Observable<boolean> {
        return (this.isDirty() ? this.modal.confirm('MSG_DISCARD_UNSAVED_CHANGES', 'LBL_RESET') : of(true)).pipe(
            filter(isConfirmed => !!isConfirmed),
            takeUntilDestroyed(this.destroyRef)
        );
    }

    /**
     * the entries of the schema list for one table, the selected schema shows its name as edited and a new one without a name shows as new
     * @param table
     */
    private buildOptions(table: AdministrationJsonSchemaI['table']): AdministrationJsonSchemaOptionI[] {
        const selectedId = this.selectedId();
        const draftLabel = this.draftLabel();

        return this.schemas().filter(schema => schema.table == table).map(schema => {
            const label = schema.id == selectedId ? draftLabel : schema.label;
            return {id: schema.id, display: label || (schema.isNew ? this.language.getLabel('LBL_NEW') : schema.id)};
        });
    }

    /**
     * the schemas sorted by name
     * @param schemas
     */
    private sortSchemas(schemas: AdministrationJsonSchemaI[]): AdministrationJsonSchemaI[] {
        return [...schemas].sort((a, b) => (a.label ?? '').localeCompare(b.label ?? ''));
    }
}
