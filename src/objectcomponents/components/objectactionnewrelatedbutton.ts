/**
 * @module ObjectComponents
 */
import {Component, Injector, OnInit, SkipSelf, ChangeDetectionStrategy, inject} from "@angular/core";
import {configurationService} from "../../services/configuration.service";
import {metadata} from "../../services/metadata.service";
import {model} from "../../services/model.service";
import {relatedmodels} from "../../services/relatedmodels.service";
import {language} from "../../services/language.service";
import {navigation} from "../../services/navigation.service";
import {navigationtab} from "../../services/navigationtab.service";

@Component({
    selector: "object-action-newrelated-button",
    templateUrl: "../templates/objectactionnewbutton.html",
    providers: [model],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectActionNewrelatedButton implements OnInit {

    public disabled: boolean = true;

    /**
     * true when the action is not offered because the backend extension it requires is not active
     */
    public hidden: boolean = false;

    /**
     * the config of the action: presets are field values of the new record, label replaces the label of the button, required_extension names a backend extension that must be active
     */
    public actionconfig: {required_model_state?: string, newtab?: boolean, link_name?: string, componentset?: string, actionset?: string, grow?: string, presets?: Record<string, unknown>, label?: string, required_extension?: string};

    /**
     * tells whether a backend extension is active
     */
    private configuration = inject(configurationService);
    /**
     * if set to true didpslay teh button as icon
     */
    public displayasicon: boolean = false;

    /**
     * the navigation service
     */
    public navigation: navigation;
    public navigationtab: navigationtab;

    constructor(@SkipSelf() public parent: model, public language: language, public metadata: metadata, public model: model, public relatedmodels: relatedmodels, public injector: Injector) {

    }

    /**
     * enables the button if the user may create records of the related module, the new record is related from its own side so no right on the parent is needed; hides it while the backend extension it requires is not active
     */
    public ngOnInit(): void {
        const extension = this.actionconfig?.required_extension;
        this.hidden = !!extension && (!this.configuration.checkCapability(extension) || this.configuration.getCapabilityConfig(extension).isActive === false);
        this.model.module = this.relatedmodels.relatedModule;
        if (this.model.module && this.metadata.checkModuleAcl(this.model.module, "create") && (!this.actionconfig?.required_model_state || this.model.checkModelState(this.actionconfig.required_model_state))) {
            this.disabled = false;
        }
    }

    public execute() {

        if (!this.parent.getField('id')) {
            this.parent.setField('id', this.parent.id);
        }

        if(this.actionconfig.newtab) {
            this.addNewTab();
        } else {
            // make sure we have no id so a new on gets issues
            this.model.id = "";

            let componentconfig: any = undefined;
            if(this.actionconfig.componentset || this.actionconfig.actionset || this.actionconfig.grow) {
                componentconfig = {
                    componentset: this.actionconfig.componentset,
                    actionset: this.actionconfig.actionset,
                    grow: this.actionconfig.grow,
                }
            }

            // add the model
            this.model.addModel("", this.parent, this.actionconfig.presets ?? {}, null, componentconfig).subscribe(response => {
                if (response != false) {
                    this.relatedmodels.addItems([response], this.actionconfig.link_name);
                }
            });
        }
    }


    /**
     * adds in a new tab
     *
     * @private
     */
    private addNewTab(){
        this.navigation = this.injector.get<navigation>(navigation);
        this.navigationtab = this.injector.get<navigationtab>(navigationtab);
        this.model.id = this.model.generateGuid();
        this.model.initialize(this.parent);
        this.navigation.addObjectTab({
            path: 'module/:module/create/:id',
            params: {module: this.model.module, id: this.model.id},
            parentid: this.navigationtab ? this.navigationtab.tabid : undefined,
            id: this.model.generateGuid(),
            active: true,
            pinned: false,
            enablesubtabs: false,
            url: `module/${this.model.module}/create/${this.model.id}`,
            tabdata: {
                module: this.model.module,
                id: this.model.id,
                data: this.model.data
            }
        })
    }

}
