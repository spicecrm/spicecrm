/**
 * @module ModuleEmployeeAbsences
 */
import {CommonModule} from "@angular/common";
import {NgModule} from "@angular/core";
import {FormsModule} from "@angular/forms";

import {DirectivesModule} from "../../directives/directives";

import {ObjectFields} from "../../objectfields/objectfields";
import {GlobalComponents} from "../../globalcomponents/globalcomponents";
import {ObjectComponents} from "../../objectcomponents/objectcomponents";
import {SystemComponents} from "../../systemcomponents/systemcomponents";

import {EmployeeAbsencesTimelineBar} from "./components/employeeabsencestimelinebar";
import {EmployeeAbsencesTimelineDashlet} from "./components/employeeabsencestimelinedashlet";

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
        EmployeeAbsencesTimelineBar,
        EmployeeAbsencesTimelineDashlet
    ]
})
export class ModuleEmployeeAbsences {

}
