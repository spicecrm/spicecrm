/**
 * @module ModuleEmails
 */
import {CommonModule} from "@angular/common";
import {NgModule} from "@angular/core";
import {FormsModule} from "@angular/forms";

import {DirectivesModule} from "../../directives/directives";

import {ObjectFields} from "../../objectfields/objectfields";
import {GlobalComponents} from "../../globalcomponents/globalcomponents";
import {ObjectComponents} from "../../objectcomponents/objectcomponents";
import {SystemComponents} from "../../systemcomponents/systemcomponents";

import {EmailToObjectEmailText} from "./components/emailtoobjectemailtext";
import {EmailToObjectModal} from "./components/emailtoobjectmodal";
import {EmailToObjectButton} from "./components/emailtoobjectbutton";
import {EmailPreviewModal} from "./components/emailpreviewmodal";
import {EmailMSGPreviewModal} from "./components/emailmsgpreviewmodal";
import {EmailsPopoverBody} from "./components/emailspopoverbody";
import {fieldEmailStatus} from "./components/fieldemailstatus";
import {EmailReplyButton} from "./components/emailreplybutton";
import {EmailReplyModal} from "./components/emailreplymodal";
import {EmailForwardButton} from "./components/emailforwardbutton";
import {EmailForwardModal} from "./components/emailforwardmodal";
import {EmailSendButton} from "./components/emailsendbutton";
import {EmailSaveDraftButton} from "./components/emailsavedraftbutton";
import {EmailSchedulesButton} from "./components/emailschedulesbutton";
import {EmailSchedulesCancelButton} from "./components/emailschedulescancelbutton";
import {EmailSchedulesModal} from "./components/emailschedulesmodal";
import {EmailSchedulesRelatedButton} from "./components/emailschedulesrelatedbutton";
import {EmailSchedulesRelatedModal} from "./components/emailschedulesrelatedmodal";
import {EmailSchedulesView} from "./components/emailschedulesview";
import {EmailSchedulesBeans} from "./components/emailschedulesbeans";
import {EmailActionSetReadButton} from "./components/emailactionsetreadbutton";
import {fieldEmailSubject} from "./fields/fieldemailsubject";
import {fieldEmailActivityOpenness} from "./fields/fieldemailactivityopenness";
import {EmailParentAddressesModal} from "./components/emailparentaddressesmodal";
import {EmailToLeadModal} from "./components/emailtoleadmodal";
import {EmailToLeadEmailText} from "./components/emailtoleademailtext";
import {EmailToLeadButton} from "./components/emailtoleadbutton";
import {EmailCloneAttachmentsButton} from "./components/emailcloneattachmentsbutton";
import {EmailCloneAttachmentsModal} from "./components/emailcloneattachmentsmodal";
import {fieldZipCompress} from "./fields/fieldzipcompress";
import {fieldReadReceipt} from "./fields/fieldreadreceipt";
import {fieldEmailBody} from "./fields/fieldemailbody";
import {EmailForwardToTargetListButton} from "./components/emailforwardtotargetlistbutton";
import {EmailsDetailsContainer} from "./components/emailsdetailscontainer";
import {EmailPlanButton} from "./components/emailplanbutton";
import {EmailPlanModal} from "./components/emailplanmodal";
import {EmailCreateContactButton} from "./components/emailcreatecontactbutton";
import {EmailComposerPanel} from "./components/emailcomposerpanel";
import {EmailComposerAttachments} from "./components/emailcomposerattachments";
import {EmailComposerHeader} from "./components/emailcomposerheader";
import {EmailViewHeader} from "./components/emailviewheader";
import {EmailViewBody} from "./components/emailviewbody";
import {EmailTrackingTimeline} from "./components/emailtrackingtimeline";
import {EmailAssignmentItem} from "./components/emailassignmentitem";
import {EmailAssignmentList} from "./components/emailassignmentlist";
import {EmailView} from "./components/emailview";
import {EmailComposerRecipientRow} from "./components/emailcomposerrecipientrow";
import {EmailComposerTemplatePicker} from "./components/emailcomposertemplatepicker";
import {EmailComposerTemplatePickerModal} from "./components/emailcomposertemplatepickermodal";
import {EmailComposerOptionsMenu} from "./components/emailcomposeroptionsmenu";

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
        EmailToObjectButton,
        EmailToObjectEmailText,
        EmailToObjectModal,
        EmailPreviewModal,
        EmailMSGPreviewModal,
        EmailsPopoverBody,
        fieldEmailStatus,
        EmailReplyButton,
        EmailForwardToTargetListButton,
        EmailReplyModal,
        EmailSendButton,
        EmailPlanButton,
        EmailPlanModal,
        EmailSaveDraftButton,
        EmailForwardButton,
        EmailForwardModal,
        EmailSchedulesButton,
        EmailSchedulesModal,
        EmailSchedulesRelatedButton,
        EmailSchedulesCancelButton,
        EmailSchedulesRelatedModal,
        EmailSchedulesView,
        EmailSchedulesBeans,
        EmailActionSetReadButton,
        EmailParentAddressesModal,
        fieldEmailSubject,
        fieldEmailActivityOpenness,
        EmailToLeadModal,
        EmailToLeadEmailText,
        EmailToLeadButton,
        EmailCloneAttachmentsButton,
        EmailCloneAttachmentsModal,
        fieldZipCompress,
        fieldReadReceipt,
        fieldEmailBody,
        EmailsDetailsContainer,
        EmailCreateContactButton,
        EmailComposerPanel,
        EmailComposerAttachments,
        EmailComposerHeader,
        EmailViewHeader,
        EmailViewBody,
        EmailTrackingTimeline,
        EmailAssignmentItem,
        EmailAssignmentList,
        EmailView,
        EmailComposerRecipientRow,
        EmailComposerTemplatePicker,
        EmailComposerTemplatePickerModal,
        EmailComposerOptionsMenu
    ]
})
export class ModuleEmails {}
