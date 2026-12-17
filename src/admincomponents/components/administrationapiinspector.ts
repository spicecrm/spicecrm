/**
 * @module Admin Inspector Module
 */
import {Component, inject, Injector, ChangeDetectionStrategy} from '@angular/core';
import {toast} from '../../services/toast.service';
import {modal} from '../../services/modal.service';
import {administrationapiinspectorService} from "../services/administrationapiinspector.service";
import {SystemSelectModuleModal} from "../../systemcomponents/components/systemselectmodulemodal";
import {AdministrationAPIInspectorSwaggerModal} from "./administrationapiinspectorswaggermodal";
import {metadata} from "../../services/metadata.service";
import {language} from "../../services/language.service";
import {finalize, map, switchMap} from "rxjs/operators";

/**
 * renders the api inspector, a tree of all registered routes with the details of the methods of the selected one
 */
@Component({
    selector: '[administration-api-inspector]',
    templateUrl: '../templates/administrationapiinspector.html',
    providers: [administrationapiinspectorService],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class AdministrationAPIInspector {

    /**
     * holds all the endpoints
     *
     * @private
     */
    public toggleClassSub = [];

    /**
     * the toast service to report errors
     */
    public toast = inject(toast);

    /**
     * the modal service to open the module selection and the swagger modal
     */
    public modal = inject(modal);

    /**
     * the injector passed on to the opened modals
     */
    public injector = inject(Injector);

    /**
     * the service holding the endpoints, the tree and the selection
     */
    public apiinspector = inject(administrationapiinspectorService);

    /**
     * the metadata service to determine the modules offered for a bean route
     */
    private metadata = inject(metadata);

    /**
     * the language service to sort the offered modules by their translated name
     */
    private language = inject(language);

    /**
     * toggels the unauthorized filter
     *
     * @param e
     * @private
     */
    public toggleUnauthorized(e: MouseEvent) {
       e.preventDefault();
       e.stopPropagation();
       this.apiinspector.apiFilterUnauthorized = !this.apiinspector.apiFilterUnauthorized;
    }

    /**
     * toggels the admin only filter
     *
     * @param e
     * @private
     */
    public toggleAdminOnly(e: MouseEvent) {
       e.preventDefault();
       e.stopPropagation();
       this.apiinspector.apiFilterAdminOnly = !this.apiinspector.apiFilterAdminOnly;
    }

    /**
     * toggels the admin only filter
     *
     * @param e
     * @private
     */
    public toggleValidatedOnly(e: MouseEvent) {
       e.preventDefault();
       e.stopPropagation();
       this.apiinspector.apiFilterValidatedOnly = !this.apiinspector.apiFilterValidatedOnly;
    }

    /**
     * opens a modal to details more details
     *
     * @param apiendpoint
     * @private
     */

    public selectNode(selectedId: string) {

        this.apiinspector.selectAPI(selectedId);
    }

    /**
     * generates the swagger definition for the selected route and renders it in a modal it can be downloaded from, asking for the module first when the route is a bean route
     */
    public exportSwagger(): void {
        if (!this.apiinspector.selectedAPI) {
            return;
        }

        const route = this.apiinspector.selectedAPI.route;
        const includeSubroutes = this.apiinspector.apiSubMethods;

        // if the route is a bean route, prompt to select a module to generate the swagger definition for
        if (route.includes('{beanName}')) {
            this.modal.openStaticModal(SystemSelectModuleModal, true, this.injector).pipe(
                switchMap(modalRef => {
                    modalRef.instance.modules = this.metadata.getModules().sort((a, b) => this.language.getModuleName(a).localeCompare(this.language.getModuleName(b)));
                    return modalRef.instance.module$;
                })
            ).subscribe({
                next: (module: string) => this.displaySwagger(route, includeSubroutes, [module])
            });
        } else {
            this.displaySwagger(route, includeSubroutes);
        }
    }

    /**
     * generates the swagger definition and hands it over to the modal rendering it
     *
     * @param route
     * @param includeSubroutes
     * @param modules
     */
    private displaySwagger(route: string, includeSubroutes: boolean, modules?: string[]): void {

        const isGenerating = this.modal.await('LBL_LOADING');

        this.apiinspector.exportSwagger(route, includeSubroutes, modules).pipe(
            // close the loading modal as soon as the definition is there, before the modal displaying it opens
            finalize(() => {
                isGenerating.next(true);
                isGenerating.complete();
            }),
            switchMap(swagger => this.modal.openStaticModal(AdministrationAPIInspectorSwaggerModal, true, this.injector).pipe(
                map(modalRef => ({modalRef, swagger}))
            ))
        ).subscribe({
            next: ({modalRef, swagger}) => {
                modalRef.instance.route.set(route);
                modalRef.instance.swagger.set(swagger);
            },
            error: () => this.toast.sendToast('Error exporting Swagger file', 'error')
        });
    }
}
