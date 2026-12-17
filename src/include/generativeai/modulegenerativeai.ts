import {NgModule} from '@angular/core';
import {GenerativeAIManager} from "./components/generativeaimanager";
import {GenerativeAIManagerPromptList} from "./components/generativeaimanagerpromptlist";
import {GenerativeAIManagerPromptDetail} from "./components/generativeaimanagerpromptdetail";
import {FormsModule} from "@angular/forms";
import {DecimalPipe, NgClass, NgForOf, NgIf, NgTemplateOutlet} from "@angular/common";
import {DragDropModule} from "@angular/cdk/drag-drop";
import {SystemComponents} from "../../systemcomponents/systemcomponents";
import {WorkbenchModule} from "../../workbench/workbench.module";
import {DirectivesModule} from "../../directives/directives";
import {WorkbenchConfigOptionAiprompt} from "./components/workbenchconfigoptionaiprompt";
import {GenerativeAIManagerLinkPromptsModal} from "./components/generativeaimanagerlinkpromptsmodal";
import {GenerativeAIRequestLog} from "./components/generativeairequestlog";
import {GenerativeAIRequestLogSummary} from "./components/generativeairequestlogsummary";


@NgModule({
    imports: [
        FormsModule,
        NgForOf,
        NgIf,
        SystemComponents,
        NgClass,
        NgTemplateOutlet,
        DragDropModule,
        WorkbenchModule,
        DirectivesModule,
        DecimalPipe
    ],
    exports: [],
    declarations: [
        GenerativeAIManager,
        GenerativeAIManagerPromptList,
        GenerativeAIManagerPromptDetail,
        WorkbenchConfigOptionAiprompt,
        GenerativeAIManagerLinkPromptsModal,
        GenerativeAIRequestLog,
        GenerativeAIRequestLogSummary
    ],
    providers: [],
})
export class ModuleGenerativeAI {

}
