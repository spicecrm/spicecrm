/**
 * @module WorkbenchModule
 */
import {Component, ComponentRef, inject, Injector, model, signal, ChangeDetectionStrategy} from "@angular/core";
import {metadata} from "../../services/metadata.service";
import {modelutilities} from "../../services/modelutilities.service";
import {AdminComponentI} from "../interfaces/systemui.interfaces";
import {backend} from "../../services/backend.service";
import {toast} from "../../services/toast.service";
import {Subject} from "rxjs";
import {modal} from "../../services/modal.service";
import {configurationService} from "../../services/configuration.service";
import {view} from "../../services/view.service";
import {SystemMarkdownEditorModal} from "../../systemcomponents/components/systemmarkdowneditormodal";
import {outputToObservable} from "@angular/core/rxjs-interop";
import {switchMap} from "rxjs/operators";

@Component({
    selector: 'admin-menu-manager-edit-component-modal',
    templateUrl: '../templates/adminmenumanagereditcomponentmodal.html',
    standalone: false,
    changeDetection: ChangeDetectionStrategy.Eager,
    providers: [view]
})
export class AdminMenuManagerEditComponentModal {

    public self: ComponentRef<AdminMenuManagerEditComponentModal>;

    public _newComponent: AdminComponentI = {
        id: '',
        adminaction: '',
        aclaction: '',
        admin_label: '',
        component: '',
        componentconfig: '',
        icon: '',
        version: '',
        package: '',
        disable_in_tenant: 0,
        scope: 'custom',
        scope_icon: '',
    }
    public save$ = new Subject<AdminComponentI>();
    public editMode: 'all' | 'custom' | 'none';
    /**
     * stores the module name
     */
    public moduleName = signal<string>(undefined);
    /**
     * stores a parsed object of the component config
     */
    public componentConfigObject = signal<any>({});

    /**
     * reference to the view service
     */
    public view = inject(view);

    /**
     * injector passed on to the modals opened from here
     */
    private injector = inject(Injector);

    constructor(public metadata: metadata,
                public modelutilities: modelutilities,
                public backend: backend,
                public toast: toast,
                public configurationService: configurationService,
                public modal: modal) {
        this.editMode = this.configurationService.getCapabilityConfig('core').edit_mode;
        if (this.editMode != 'none') {
            this.view.isEditable = true;
            this.view.setEditMode();
        }
    }

    set newComponent(value) {
        this._newComponent = value;
        this.parseComponentConfig();
    }

    get newComponent() {
        return this._newComponent;
    }

    /**
     * close the modal
     */
    public close() {
        this.self.destroy();
    }

    public canSave() {
        if(!this.newComponent.admingroup || !this.newComponent.adminaction) {
            return false;
        }
        return true;
    }

    public saveComponent() {
        if (!this.newComponent.id) {
            this.newComponent.id = this.modelutilities.generateGuid();
        }

        this.newComponent.componentconfig = JSON.stringify(this.componentConfigObject());

        const table = this.newComponent.scope == 'custom' ? 'sysuicustomadmincomponents' : 'sysuiadmincomponents';
        const data: any = {...this.newComponent};
        delete data.scope;
        delete data.scope_icon;

        let loadingModal = this.modal.await('LBL_LOADING');
        this.backend.postRequest(`configuration/configurator/${table}/${this.newComponent.id}`, null, {config: data}).subscribe({
            next: () => {
                this.newComponent.scope_icon = this.newComponent.scope == 'custom' ? 'people' : 'world';
                this.save$.next(this.newComponent);
                this.save$.complete();
                loadingModal.emit(true);
                this.toast.sendToast('LBL_DATA_SAVE', 'success');
            }
        });
        this.self.destroy();
    }

    /**
     * opens the markdown editor for the readme, the edited readme is applied to the component on save of the editor
     */
    public editReadme(): void {
        this.modal.openStaticModal(SystemMarkdownEditorModal, true, this.injector).pipe(
            switchMap(modalRef => {
                modalRef.setInput('markdown', this.newComponent.readme ?? '');
                modalRef.setInput('title', 'LBL_README');
                return outputToObservable(modalRef.instance.response);
            })
        ).subscribe(readme => this.newComponent.readme = readme);
    }

    /**
     * set module name
     * @param module
     */
    public setModuleName(module: {id: string; module: string}) {
        this.moduleName.set(module.module);
    }

    /**
     * parse component config
     */
    public parseComponentConfig() {
        if (!!this.newComponent.componentconfig) {
            const parsedConfig = JSON.parse(this.newComponent.componentconfig);
            this.componentConfigObject.set(parsedConfig);
        } else {
            this.componentConfigObject.set({});
        }
    }
}