/**
 * @module ModuleSpiceNotes
 */
import {CommonModule} from "@angular/common";
import {NgModule} from "@angular/core";
import {FormsModule} from "@angular/forms";

import {DirectivesModule} from "../../directives/directives";

import {ObjectFields} from "../../objectfields/objectfields";
import {GlobalComponents} from "../../globalcomponents/globalcomponents";
import {ObjectComponents} from "../../objectcomponents/objectcomponents";
import {SystemComponents} from "../../systemcomponents/systemcomponents";
import {SpiceNotes} from "./components/spicenotes";
import {SpiceNote} from "./components/spicenote";
import {SpiceNotesPanelHeader} from "./components/spicenotespanelheader";
import {SpiceNoteReply} from "./components/spicenotereply";
import {SpiceNotePublisher} from "./components/spicenotepublisher";
import {SpiceNoteAvatar} from "./components/spicenoteavatar";
import {SpiceNoteActionMenu} from "./components/spicenoteactionmenu";
import {SpiceNotesAddNoteButton} from "./actions/spicenotesaddnotebutton";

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
        SpiceNotes,
        SpiceNote,
        SpiceNotesPanelHeader,
        SpiceNoteReply,
        SpiceNotePublisher,
        SpiceNoteAvatar,
        SpiceNoteActionMenu,
        SpiceNotesAddNoteButton
    ]
})
export class ModuleSpiceNotes {

}
