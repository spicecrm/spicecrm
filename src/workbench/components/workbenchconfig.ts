/**
 * @module WorkbenchModule
 */
import {
  Component,
  Input,
  SimpleChanges,
  ViewChild,
  ViewContainerRef,
  OnChanges,
  ChangeDetectionStrategy
} from '@angular/core';
import {metadata} from "../../services/metadata.service";
import {language} from "../../services/language.service";
import {backend} from "../../services/backend.service";

@Component({
    templateUrl: '../templates/workbenchconfig.html',
    selector: 'workbench-config',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class WorkbenchConfig implements OnChanges {

    @ViewChild('optionscontainer', {read: ViewContainerRef, static: true}) public optionscontainer: ViewContainerRef;

    @Input() public component: string = "";
    @Input() public configValues: any = {};
    @Input() public module: string;

    public configOptions: any[] = [];
    public optionsElements: any[] = [];

    constructor(
        public backend: backend,
        public metadata: metadata,
        public language: language
    ) {
    }

    /**
     * rebuild the option components when the component or module changes, otherwise rebind them to the new config values
     * @param changes
     */
    public ngOnChanges(changes: SimpleChanges) {
        if (changes.module || changes.component) {
            this.buildOptionElements();
        } else if (changes.configValues) {
            this.rebindConfigValues();
        }
    }

    /**
     * point the existing option components to the current config values, e.g. when another item with the same component is selected
     */
    private rebindConfigValues(): void {
        for (let optionElement of this.optionsElements) {
            optionElement.instance.configValues = this.configValues;
        }
    }

    /**
     * destroy the current option components and create one for each config option of the component
     */
    private buildOptionElements(): void {
        // build new config options
        this.configOptions = [];

        let options = this.metadata.getComponentConfigOptions(this.component);
        for (let option in options) {
            this.configOptions.push({
                option,
                type: options[option].type ? options[option].type : 'string',
                description: options[option].description ? options[option].description : '',
                schema: options[option].schema ?? ''
            });
        }

        // remove any options elements in case some exist
        for (let option of this.optionsElements) {
            option.destroy();
        }
        this.optionsElements = [];

        for (let fieldconfig of this.configOptions) {
            let component = '';
            let type = fieldconfig.type.charAt(0).toUpperCase() + fieldconfig.type.slice(1);
            component = 'WorkbenchConfigOption' + type;

            // check availability
            if (!this.metadata.checkComponent(component)) {
                component = 'WorkbenchConfigOptionDefault';
            }

            this.metadata.addComponent(component, this.optionscontainer).subscribe(
                cmpref => {
                    this.optionsElements.push(cmpref);
                    cmpref.instance.option = fieldconfig;
                    cmpref.instance.module = this.module;
                    cmpref.instance.configValues = this.configValues;
                }
            );
        }
    }
}
