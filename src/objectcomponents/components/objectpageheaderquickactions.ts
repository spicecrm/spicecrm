/**
 * @module ObjectComponents
 */
import {Component, ComponentRef, inject, OnInit, ChangeDetectionStrategy} from '@angular/core';
import {Router} from '@angular/router';
import {metadata} from '../../services/metadata.service';
import {model} from '../../services/model.service';
import {view} from '../../services/view.service';
import {layout} from "../../services/layout.service";


@Component({
    selector: 'object-page-header-quick-actions',
    templateUrl: '../templates/objectpageheaderquickactions.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectPageHeaderQuickActions implements OnInit {

    /**
     * holds component configuration
     */
    public componentconfig: any = {};

    /**
     * inject the layout
     */
    public layout: layout = inject(layout);

    /**
     * the quickactions
     */
    public quickActions: any[] = [];

    /**
     * the rendered component of each quick action by its id, kept apart from the quick actions as they are shared with the metadata
     */
    private componentRefs = new Map<string, ComponentRef<{hidden?: boolean}>>();

    constructor(
        public router: Router,
        public model: model,
        public metadata: metadata
    ) {
    }

    public ngOnInit() {
        // get the Componentconfig if not set yet
        this.componentconfig = this.metadata.getComponentConfig('ObjectPageHeaderQuickActions', this.model.module);


        // see if we have quickactions
        this.quickActions = this.componentconfig.componentset ? this.metadata.getComponentSetObjects(this.componentconfig.componentset) : [];
    }

    get moduleName() {
        return this.model.module;
    }

    /**
     * checks that the user can navigate to the module
     */
    get canGoToModule() {
        return this.metadata.getModuleDefs(this.moduleName).visible && this.metadata.checkModuleAcl(this.moduleName, 'list');
    }

    /**
     * opens the regular list view
     */
    public goToModule() {
        if (this.canGoToModule) {
            this.router.navigate(['/module/' + this.moduleName]);
        }
    }


    /**
     * keeps the rendered component of a quick action
     * @param quickAction
     * @param componentRef
     */
    public addComponent(quickAction: {id: string}, componentRef: ComponentRef<{hidden?: boolean}>): void {
        this.componentRefs.set(quickAction.id, componentRef);
    }

    /**
     * hides a quick action until its component is rendered, and while the component sets hidden
     * @param quickAction
     */
    public getItemClass(quickAction: {id: string}): Record<string, boolean> {
        const componentRef = this.componentRefs.get(quickAction.id);

        return !componentRef || componentRef.instance.hidden === true ? {'slds-hide': true} : {};
    }

}
