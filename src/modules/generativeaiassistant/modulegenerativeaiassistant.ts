/**
 * @module ModuleGenerativeAIAssistant
 */
import {CommonModule} from '@angular/common';
import {NgModule} from '@angular/core';
import {FormsModule} from '@angular/forms';

import {ObjectFields} from '../../objectfields/objectfields';
import {GlobalComponents} from '../../globalcomponents/globalcomponents';
import {ObjectComponents} from '../../objectcomponents/objectcomponents';
import {SystemComponents} from '../../systemcomponents/systemcomponents';
import {DirectivesModule} from '../../directives/directives';

import {GenerativeAIAssistant} from './components/generativeaiassistant';
import {GenerativeAIAssistantDashlet} from './components/generativeaiassistantdashlet';
import {GenerativeAIAssistantRecord} from './components/generativeaiassistantrecord';
import {GenerativeAIAssistantRecords} from './components/generativeaiassistantrecords';
import {GenerativeAIAssistantActions} from './components/generativeaiassistantactions';
import {GenerativeAIAssistantActionComponent} from './components/generativeaiassistantaction';
import {GenerativeAIAssistantResults} from './components/generativeaiassistantresults';
import {GenerativeAIAssistantResult} from './components/generativeaiassistantresult';
import {GenerativeAIAssistantIcon} from './components/generativeaiassistanticon';
import {GenerativeAIAssistantQuestions} from './components/generativeaiassistantquestions';
import {GenerativeAIAssistantSteps} from './components/generativeaiassistantsteps';
import {GenerativeAIAssistantHistory} from './components/generativeaiassistanthistory';
import {GenerativeAIAssistantTaskModal} from './components/generativeaiassistanttaskmodal';
import {GenerativeAIAssistantPublicChat} from './components/generativeaiassistantpublicchat';
import {GenerativeAIAssistantUserMessage} from './components/generativeaiassistantusermessage';
import {GenerativeAIAssistantMessageText} from './components/generativeaiassistantmessagetext';
import {GenerativeAIAssistantImageModal} from './components/generativeaiassistantimagemodal';
import {GenerativeAIAssistantAnswer} from './components/generativeaiassistantanswer';
import {GenerativeAIAssistantCodeBlock} from './components/generativeaiassistantcodeblock';
import {GenerativeAIAssistantImageBlock} from './components/generativeaiassistantimageblock';
import {GenerativeAIAssistantDiagramBlock} from './components/generativeaiassistantdiagramblock';
import {GenerativeAIAssistantChartBlock} from './components/generativeaiassistantchartblock';
import {GenerativeAIAssistantMarkdownPipe} from './pipes/generativeaiassistantmarkdown.pipe';
import {GenerativeAIAssistantRecordLinksPipe} from './pipes/generativeaiassistantrecordlinks.pipe';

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
        GenerativeAIAssistant,
        GenerativeAIAssistantDashlet,
        GenerativeAIAssistantRecord,
        GenerativeAIAssistantRecords,
        GenerativeAIAssistantActions,
        GenerativeAIAssistantActionComponent,
        GenerativeAIAssistantResults,
        GenerativeAIAssistantResult,
        GenerativeAIAssistantIcon,
        GenerativeAIAssistantQuestions,
        GenerativeAIAssistantSteps,
        GenerativeAIAssistantHistory,
        GenerativeAIAssistantTaskModal,
        GenerativeAIAssistantPublicChat,
        GenerativeAIAssistantUserMessage,
        GenerativeAIAssistantMessageText,
        GenerativeAIAssistantImageModal,
        GenerativeAIAssistantAnswer,
        GenerativeAIAssistantCodeBlock,
        GenerativeAIAssistantImageBlock,
        GenerativeAIAssistantDiagramBlock,
        GenerativeAIAssistantChartBlock,
        GenerativeAIAssistantMarkdownPipe,
        GenerativeAIAssistantRecordLinksPipe
    ],
    exports: [
        GenerativeAIAssistant,
        GenerativeAIAssistantPublicChat
    ]
})
export class ModuleGenerativeAIAssistant {
}
