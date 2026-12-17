/**
 * @module ModuleProspectLists
 */
import {Component, Injector, ChangeDetectionStrategy} from '@angular/core';
import {Router} from '@angular/router';
import {metadata} from '../../../services/metadata.service';
import {model} from '../../../services/model.service';
import {language} from '../../../services/language.service';
import {layout} from '../../../services/layout.service';
import {relatedmodels} from "../../../services/relatedmodels.service";
import {navigation, routeObject} from "../../../services/navigation.service";

/**
 * an action button to trigger the import
 */
@Component({
    selector: 'prospectlist-import-targets-from-email-address-button',
    templateUrl: '../templates/prospectlistimporttargetsfromemailaddressbutton.html',
    providers: [model],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class PropectListImportTargetsFromEmailAddressButton {

    public actionconfig: {label?: string};
    constructor(public language: language,
                public metadata: metadata,
                public model: model,
                public relatedmodels: relatedmodels,
                public router: Router,
                public layout: layout,
                public navigation: navigation,
                public injector: Injector) {}

    /**
     * navigate to the import route
     */
    public execute() {
       this.router.navigate(['/import/' + this.relatedmodels.module + '/' + this.relatedmodels.id + '/targetmodule/' + this.relatedmodels.relatedModule]);
    }

    /**
     * gets the disabled state for the import button based on the acl rights for the user
     */
    get disabled(): boolean {
        return !this.metadata.checkModuleAcl(this.relatedmodels.relatedModule, 'import') || this.layout.screenwidth == 'small';
    }

}
