/**
 * @module ModulePersons
 */
import {CommonModule} from "@angular/common";
import {NgModule} from "@angular/core";
import {FormsModule} from "@angular/forms";

import {DirectivesModule} from "../../directives/directives";

import {ObjectFields} from "../../objectfields/objectfields";
import {GlobalComponents} from "../../globalcomponents/globalcomponents";
import {ObjectComponents} from "../../objectcomponents/objectcomponents";
import {SystemComponents} from "../../systemcomponents/systemcomponents";
import {PersonCards} from "./components/personcards";
import {PersonCardStencil} from "./components/personcardstencil";
import {PersonCard} from "./components/personcard";
import {PersonVCard} from "./components/personvcard";
import {PersonRelatedCards} from "./components/personrelatedcards";


@NgModule({
    imports: [
        CommonModule,
        FormsModule,
        ObjectFields,
        GlobalComponents,
        ObjectComponents,
        SystemComponents,
        DirectivesModule,
    ],
    declarations: [
        PersonCards,
        PersonCardStencil,
        PersonCard,
        PersonVCard,
        PersonRelatedCards
    ]
})
export class ModulePersons {}
