/**
 * @module ModuleLMS
 */
import {CommonModule} from "@angular/common";
import {NgModule} from "@angular/core";
import {FormsModule} from "@angular/forms";
import {DragDropModule} from "@angular/cdk/drag-drop";

import {DirectivesModule} from "../../directives/directives";
import {ObjectComponents} from "../../objectcomponents/objectcomponents";
import {SystemComponents} from "../../systemcomponents/systemcomponents";
import {ObjectFields} from "../../objectfields/objectfields";
import {LMSUnitLaunchModal} from "./components/lmsunitlaunchmodal";
import {LMSUnitAssessmentModal} from "./components/lmsunitassessmentmodal";
import {LMSUnitProgressAction} from "./actions/lmsunitprogressaction";
import {LMSUnitSessionsModal} from "./components/lmsunitsessionsmodal";
import {LMSEnrollmentSkillPreview} from "./components/lmsenrollmentskillpreview";
import {LMSCourseEnrollmentSummary} from "./components/lmscourseenrollmentsummary";
import {LMSMyTrainingsDashlet} from "./components/lmsmytrainingsdashlet";
import {LMSMyLearningDashlet} from "./components/lmsmylearningdashlet";
import {LMSMySkillsDashlet} from "./components/lmsmyskillsdashlet";
import {LMSMyCourses} from "./components/lmsmycourses";
import {LMSTrainingRow} from "./components/lmstrainingrow";
import {fieldLMSAssessmentAttempts} from "./fields/fieldlmsassessmentattempts";
import {fieldLMSUnitCompletionRule} from "./fields/fieldlmsunitcompletionrule";
import {fieldLMSAssessmentSources} from "./fields/fieldlmsassessmentsources";
import {fieldLMSAssessmentAgent} from "./fields/fieldlmsassessmentagent";
import {fieldLMSUnitMaterials} from "./fields/fieldlmsunitmaterials";
import {fieldLMSSelfStudyDocuments} from "./fields/fieldlmsselfstudydocuments";
import {fieldLMSLTIContent} from "./fields/fieldlmslticontent";
import {LMSUnitContentModal} from "./components/lmsunitcontentmodal";
import {LMSCourseAssessmentStats} from "./components/lmscourseassessmentstats";
import {fieldLMSSessionSeats} from "./fields/fieldlmssessionseats";
import {fieldLMSEnrollmentProgress} from "./fields/fieldlmsenrollmentprogress";
import {LMSSessionCheckin} from "./components/lmssessioncheckin";
import {LMSCourseSessionSeries} from "./components/lmscoursesessionseries";
import {LMSCourseSessionSeriesModal} from "./components/lmscoursesessionseriesmodal";
import {LMSEnrollmentStatusPath} from "./components/lmsenrollmentstatuspath";
import {LMSCourseSessionsFlow} from "./components/lmscoursesessionsflow";
import {LMSCourseSessionNew} from "./components/lmscoursesessionnew";
import {LMSCourseEnroll} from "./components/lmscourseenroll";

@NgModule({
    imports: [
        CommonModule,
        FormsModule,
        DragDropModule,
        ObjectComponents,
        ObjectFields,
        SystemComponents,
        DirectivesModule,
    ],
    declarations: [
        LMSUnitLaunchModal,
        LMSUnitAssessmentModal,
        LMSUnitProgressAction,
        LMSUnitSessionsModal,
        LMSEnrollmentSkillPreview,
        LMSCourseEnrollmentSummary,
        LMSMyTrainingsDashlet,
        LMSMyLearningDashlet,
        LMSMySkillsDashlet,
        LMSMyCourses,
        LMSTrainingRow,
        fieldLMSAssessmentAttempts,
        fieldLMSUnitCompletionRule,
        fieldLMSAssessmentSources,
        fieldLMSAssessmentAgent,
        fieldLMSUnitMaterials,
        fieldLMSSelfStudyDocuments,
        fieldLMSLTIContent,
        LMSUnitContentModal,
        LMSCourseAssessmentStats,
        fieldLMSSessionSeats,
        fieldLMSEnrollmentProgress,
        LMSSessionCheckin,
        LMSCourseSessionSeries,
        LMSCourseSessionSeriesModal,
        LMSEnrollmentStatusPath,
        LMSCourseSessionsFlow,
        LMSCourseSessionNew,
        LMSCourseEnroll
    ]
})
export class ModuleLMS {

}
