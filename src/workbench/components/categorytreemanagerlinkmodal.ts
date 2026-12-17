import {Component, OnInit, ChangeDetectionStrategy} from "@angular/core";

import { backend } from '../../services/backend.service';
import { model } from '../../services/model.service';
import { modal } from '../../services/modal.service';
import {metadata} from "../../services/metadata.service";
import {SysModuleI} from "../interfaces/workbench.interfaces";
import {CategoryTreeAddParamsMappingI, ObjectJsonSchemaDefinitionI} from "../../services/interfaces.service";

@Component({
    selector: 'category-tree-manager-link-modal',
    templateUrl: '../templates/categorytreemanagerlinkmodal.html',
    providers: [model],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class CategoryTreeManagerLinkModal  implements OnInit {

    /**
     * holds a reference of this component to enable destroy
     */
    public self;

    /**
     * boolean indicator that the component is loading
     */
    public loading: boolean = false;

    /**
     * active tree id
     */
    public activeTreeId: string;

    /**
     * the json schema of the add params of the tree, its properties can be mapped to fields of the linked module
     */
    public addParamsSchema: ObjectJsonSchemaDefinitionI;

    /**
     * the names of the properties of the add params json schema, sorted
     */
    public schemaProperties: string[] = [];

    /**
     * the index of the link whose add params mapping is shown, -1 for none
     */
    public expandedLink: number = -1;

    /**
     * array of input category link and selected model
     */
    public categoriesInputArray: any[] = [];

    /**
     * system modules
     */
    public sysModules: SysModuleI[] = [];

    /**
     * the sorted field names of each module, memoized by module id so the table does not rebuild them on every change detection cycle
     */
    private moduleFields: Record<string, string[]> = {};

    /**
     * the stable empty result returned while the module list is not loaded yet
     */
    private readonly noFields: string[] = [];

    /**
     * boolean indicator - can save on init state
     */
    public canSaveOnInit: boolean = false;

    constructor(
        public backend: backend,
        public model: model,
        public modal: modal,
        public metadata: metadata
    ) {
        // load sys module list
        this.backend.getRequest('system/spiceui/admin/modules').subscribe((modules: SysModuleI[]) => {
            this.sysModules = modules;
        });
    }

    ngOnInit() {
        this.schemaProperties = Object.keys(this.addParamsSchema?.properties ?? {}).sort((a, b) => a.localeCompare(b));
        this.getTreeLinks();
    }

    /**
     * shows or hides the add params mapping of a link
     * @param index
     */
    public toggleMapping(index: number): void {
        this.expandedLink = this.expandedLink == index ? -1 : index;
    }

    /**
     * adds an empty entry to the add params mapping of a link
     * @param link
     */
    public addMapping(link: {add_params_mapping?: CategoryTreeAddParamsMappingI[]}): void {
        this.canSaveOnInit = true;
        link.add_params_mapping = [...(link.add_params_mapping ?? []), {addparam: '', field: ''}];
    }

    /**
     * removes an entry from the add params mapping of a link
     * @param link
     * @param index
     */
    public removeMapping(link: {add_params_mapping?: CategoryTreeAddParamsMappingI[]}, index: number): void {
        this.canSaveOnInit = true;
        link.add_params_mapping = link.add_params_mapping.filter((entry, entryIndex) => entryIndex != index);
    }

    /**
     * get tree links for active category tree
     */
    public getTreeLinks() {
        this.loading = true;
        let awaitModal = this.modal.await('loading...');

        // send data to backend
        this.backend.getRequest(`configuration/spiceui/core/categorytrees/${this.activeTreeId}/links`).subscribe({
            next: (treeLinks) => {
                this.categoriesInputArray = treeLinks;
                this.loading = false;
                
                this.canSaveOnInit = treeLinks.length !== 0;

                awaitModal.emit(true);
            },
            error: () => {
                this.loading = false;
                awaitModal.emit(true);
            }
        })
    }

    /**
     * add input item config in categoriesInputArray
     */
    public addConfig() {
        this.canSaveOnInit = true;
        this.categoriesInputArray.push({id: this.categoriesInputArray.length + 1, module_id: "",module_field: "", module_field_c1: "", module_field_c2: "", module_field_c3: "", module_field_c4: "", add_params_mapping: []});
    }

    /**
     * remove input item config from categoriesInputArray
     * @param id
     */
    public deleteConfig(id) {
        this.canSaveOnInit = true;
        this.expandedLink = -1;
        this.categoriesInputArray.splice(id, 1);
    }

    /**
     * check if we can save
     */
    get canSave() {
        let item = this.categoriesInputArray.find((item) => item.module_id == '' || item.module_field == '');
        return item?.module_id == '' || item?.module_field == '';
    }

    /**
     * returns the sorted field names of a module, empty as long as the module list has not been loaded
     * @param moduleId
     */
    public getModuleFields(moduleId: string): string[] {
        if (!moduleId) return this.noFields;
        if (this.moduleFields[moduleId]) return this.moduleFields[moduleId];

        // the links come back before the module list does, so the module is not resolvable on the first renders
        let sysModule = this.sysModules.find(sm => sm.id == moduleId);
        if (!sysModule) return this.noFields;

        let fields = this.metadata.getModuleFields(sysModule.module);
        this.moduleFields[moduleId] = Object.keys(fields).map(key => fields[key].name).sort((a, b) => a.localeCompare(b));

        return this.moduleFields[moduleId];
    }

    /**
     *  save changes on backend
     */
    saveChanges() {

        let awaitModal = this.modal.await('saving...');

        // Regex to check valid
        // GUID
        let regex = new RegExp(/^[{]?[0-9a-fA-F]{8}-([0-9a-fA-F]{4}-){3}[0-9a-fA-F]{12}[}]?$/);

        let data = this.categoriesInputArray.map((item) => {
            return {
                id: regex.test(item.id) ? item.id : this.model.generateGuid(),
                module_id: item.module_id,
                module_field: item.module_field,
                syscategorytree_id: this.activeTreeId,
                module_field_c1: item.module_field_c1,
                module_field_c2: item.module_field_c2,
                module_field_c3: item.module_field_c3,
                module_field_c4: item.module_field_c4,
                add_params_mapping: (item.add_params_mapping ?? []).filter(entry => entry.addparam && entry.field),
            }
        });

        // send data to backend
        this.backend.postRequest(`configuration/spiceui/core/categorytrees/${this.activeTreeId}/links`, {},  data).subscribe({
            next: () => {
                awaitModal.emit(true)
                this.loading = false;
                this.close();
            },
            error: () => {
                awaitModal.emit(true)
                this.loading = false;
            }
        });
    }

    /**
     * close the modal window
     */
    public close() {
        this.self.destroy();
    }

}
