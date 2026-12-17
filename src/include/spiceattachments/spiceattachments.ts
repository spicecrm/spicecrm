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
import {SpiceAttachmentsPanel} from "./components/spiceattachmentspanel";
import {SpiceAttachmentsPanelHeader} from "./components/spiceattachmentspanelheader";
import {SpiceAttachmentsList} from "./components/spiceattachmentslist";
import {SpiceAttachmentsPopupList} from "./components/spiceattachmentspopuplist";
import {SpiceAttachmentFile} from "./components/spiceattachmentfile";
import {SpiceAttachmentAddImageModal} from "./components/spiceattachmentaddimagemodal";
import {SpiceAttachmentAddFromPhoneModal} from "./components/spiceattachmentaddfromphonemodal";
import {SpiceAttachmentsCount} from "./components/spiceattachmentscount";
import {fieldSpiceAttachmentsCount} from "./fields/fieldspiceattachmentscount";
import {SpiceAttachmentsEditModal} from "./components/spiceattachmentseditmodal";
import {SpiceAttachmentStats} from "./components/spiceattachmentstats";
import {fieldModelAttachment} from "./fields/fieldmodelattachment";
import {fieldModelAttachmentPreview} from "./fields/fieldmodelattachmentpreview";
import {SpiceAttachmentsContainer} from "./components/spiceattachmentscontainer";
import {SpiceAttachmentAddFromRecordModal} from "./components/spiceattachmentaddfromrecordmodal";
import {SpiceAttachmentsSetFolderModal} from "./components/spiceattachmentssetfoldermodal";
import {SpiceAttachmentsModelFieldPreview} from "./components/spiceattachmentsmodelfieldpreview";
import {SpiceAttachmentsModelFieldFilesPreview} from "./components/spiceattachmentsmodelfieldfilespreview";
import {fieldModelAttachments} from "./fields/fieldmodelattachments";
import {SpiceAttachmentsFieldTile} from "./components/spiceattachmentsfieldtile";
import {SpiceAttachmentsFieldSlot} from "./components/spiceattachmentsfieldslot";
import {SpiceAttachmentsFieldStage} from "./components/spiceattachmentsfieldstage";
import {SpiceAttachmentsFieldViewerModal} from "./components/spiceattachmentsfieldviewermodal";
import {DragDropModule} from "@angular/cdk/drag-drop";

@NgModule({
    imports: [
        CommonModule,
        FormsModule,
        ObjectFields,
        GlobalComponents,
        ObjectComponents,
        SystemComponents,
        DirectivesModule,
        DragDropModule
    ],
    exports: [
        SpiceAttachmentsList,
    ],
    declarations: [
        SpiceAttachmentsPanel,
        SpiceAttachmentsPanelHeader,
        SpiceAttachmentFile,
        SpiceAttachmentAddImageModal,
        SpiceAttachmentAddFromPhoneModal,
        SpiceAttachmentsList,
        SpiceAttachmentsPopupList,
        SpiceAttachmentsCount,
        fieldSpiceAttachmentsCount,
        SpiceAttachmentsEditModal,
        SpiceAttachmentStats,
        fieldModelAttachment,
        fieldModelAttachmentPreview,
        SpiceAttachmentsContainer,
        SpiceAttachmentAddFromRecordModal,
        SpiceAttachmentsSetFolderModal,
        SpiceAttachmentsModelFieldPreview,
        fieldModelAttachments,
        SpiceAttachmentsModelFieldFilesPreview,
        SpiceAttachmentsFieldTile,
        SpiceAttachmentsFieldSlot,
        SpiceAttachmentsFieldStage,
        SpiceAttachmentsFieldViewerModal
    ]
})
export class ModuleSpiceAttachments {

}
