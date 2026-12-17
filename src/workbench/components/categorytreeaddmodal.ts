/**
 * @module WorkbenchModule
 */
import {ChangeDetectionStrategy, Component, inject, OnInit, output, signal, Signal, computed, WritableSignal} from "@angular/core";
import {metadata} from "../../services/metadata.service";
import {backend} from "../../services/backend.service";
import {modelutilities} from "../../services/modelutilities.service";
import {toast} from "../../services/toast.service";
import {modal} from "../../services/modal.service";
import {CategoryTreeI} from "../interfaces/workbench.interfaces";
import {configurationService} from "../../services/configuration.service";
import {JsonSchemaI} from "../../services/interfaces.service";

/**
 * modal to create a category tree or to change the name, the add params component and the add params json schema of an existing one
 */
@Component({
    selector: 'category-tree-add-modal',
    templateUrl: '../templates/categorytreeaddmodal.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})

export class CategoryTreeAddModal implements OnInit {

    /**
     * emits the saved tree back to the category tree manager
     */
    public action = output<CategoryTreeI>();

    /**
     * holds self instance
     */
    public self: any;

    /**
     * the tree to be changed, left unset to create a new one
     */
    public tree: CategoryTreeI;

    /**
     * holds name of the category tree
     */
    public name: WritableSignal<string> = signal(null);

    /**
     * holds value of the selected component name
     */
    public selectedComponent: WritableSignal<string> = signal(null);

    /**
     * the id of the json schema describing the add params of the nodes
     */
    public selectedJsonSchema: WritableSignal<string> = signal<string>('');

    /**
     * the json schemas the add params of the nodes can be described with, sorted by their name
     */
    public jsonSchemas: WritableSignal<JsonSchemaI[]> = signal<JsonSchemaI[]>([]);

    /**
     * holds components
     */
    public components: WritableSignal<{component: string}[]> = signal([]);

    /**
     * indicates that an existing tree is changed rather than a new one created
     */
    public isEdit: Signal<boolean> = computed(() => !!this.tree);

    /**
     * disables save button
     */
    public disabled: Signal<boolean> = computed(() => !this.name());

    /**
     * the metadata service resolving the selectable components
     */
    private metadata = inject(metadata);

    /**
     * the backend service handling the requests
     */
    private backend = inject(backend);

    /**
     * the model utilities used to generate the tree id
     */
    private utils = inject(modelutilities);

    /**
     * the toast service reporting the save result
     */
    private toast = inject(toast);

    /**
     * the modal service rendering the await dialog
     */
    private modal = inject(modal);

    /**
     * the json schemas loaded by the sysjsonschemas load task
     */
    private configurationService = inject(configurationService);

    public ngOnInit(): void {
        this.getComponentsList();
        this.jsonSchemas.set([...this.configurationService.getJsonSchemas()].sort((a, b) => (a.label ?? '').localeCompare(b.label ?? '')));

        if (this.tree) {
            this.name.set(this.tree.name);
            this.selectedComponent.set(this.tree.add_params_component);
            this.selectedJsonSchema.set(this.tree.sysjsonschema_id ?? '');
        }
    }

    /**
     * retrieves an array of components
     */
    public getComponentsList(): void {
        let componentconfig = this.metadata.getComponentConfig('CategoryTreeAddModal');
        this.components.set(this.metadata.getComponentSetObjects(componentconfig.componentset));
    }

    /**
     * closes the modal window
     */
    public close(): void {
        this.self.destroy();
    }

    /**
     * creates the tree or writes back the changed one, emitting the saved tree to the caller
     */
    public save(): void {
        if (this.disabled()) return;

        let tree: CategoryTreeI = {
            id: this.tree ? this.tree.id : this.utils.generateGuid(),
            name: this.name(),
            add_params_component: this.selectedComponent(),
            sysjsonschema_id: this.selectedJsonSchema() ?? ''
        };

        const loadingModal = this.modal.await('LBL_SAVING_DATA');
        const route = `configuration/spiceui/core/categorytrees/${tree.id}`;
        const request = this.tree ? this.backend.putRequest(route, {}, tree) : this.backend.postRequest(route, {}, tree);

        request.subscribe({
            next: () => {
                loadingModal.emit(true);
                this.action.emit(tree);
                this.close();
                this.toast.sendToast('LBL_CATEGORYTREE_SAVED', 'success');
            },
            error: () => {
                loadingModal.emit(true);
                this.toast.sendToast('LBL_SAVING_ERROR', 'error');
            }
        });
    }
}
