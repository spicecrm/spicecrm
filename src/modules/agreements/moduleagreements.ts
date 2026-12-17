/**
 * @module ModuleAgreements
 */
import {CommonModule} from '@angular/common';
import {NgModule} from '@angular/core';
import {FormsModule} from '@angular/forms';

import {ObjectFields} from '../../objectfields/objectfields';
import {GlobalComponents} from '../../globalcomponents/globalcomponents';
import {ObjectComponents} from '../../objectcomponents/objectcomponents';
import {SystemComponents} from '../../systemcomponents/systemcomponents';
import {DirectivesModule} from "../../directives/directives";

import {AgreementsAddRevisionModal} from "./components/agreementsaddrevisionmodal";
import {AgreementPdfFromTemplateButton} from "./actions/agreementpdffromtemplatebutton";

@NgModule({
    imports: [
        CommonModule,
        FormsModule,
        ObjectFields,
        GlobalComponents,
        ObjectComponents,
        SystemComponents,
        DirectivesModule
    ],
    declarations: [
        AgreementsAddRevisionModal,
        AgreementPdfFromTemplateButton
    ],
    exports: [
    ]
})
export class ModuleAgreements {}
