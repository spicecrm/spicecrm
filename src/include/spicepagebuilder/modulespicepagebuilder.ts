/**
 * @module ModuleSpicePageBuilder
 */
import {CommonModule} from '@angular/common';
import {NgModule} from '@angular/core';

import {ObjectFields} from '../../objectfields/objectfields';
import {SystemComponents} from '../../systemcomponents/systemcomponents';

import * as interfaces from './interfaces/spicepagebuilder.interfaces';

import {SpicePageBuilderService} from './services/spicepagebuilder.service';

import {SpicePageBuilderInputText} from './components/spicepagebuilderinputtext';
import {SpicePageBuilderInputWidth} from './components/spicepagebuilderinputwidth';
import {SpicePageBuilderInputSides} from './components/spicepagebuilderinputsides';
import {SpicePageBuilderInputPadding} from './components/spicepagebuilderinputpadding';
import {SpicePageBuilderInputColor} from './components/spicepagebuilderinputcolor';
import {SpicePageBuilderInputBorder} from "./components/spicepagebuilderinputborder";
import {SpicePageBuilderInputBorders} from "./components/spicepagebuilderinputborders";
import {SpicePageBuilderInputHorizontalAlign} from "./components/spicepagebuilderinputhorizontalalign";
import {SpicePageBuilderInputVerticalAlign} from "./components/spicepagebuilderinputverticalalign";
import {SpicePageBuilderInputTextDecoration} from "./components/spicepagebuilderinputtextdecoration";
import {SpicePageBuilderInputTextTransform} from "./components/spicepagebuilderinputtexttransform";
import {SpicePageBuilderInputFontStyle} from "./components/spicepagebuilderinputfontstyle";
import {SpicePageBuilderInputFontWeight} from "./components/spicepagebuilderinputfontweight";
import {SpicePageBuilderInputDirection} from "./components/spicepagebuilderinputdirection";
import {SpicePageBuilderElement} from './components/spicepagebuilderelement';
import {SpicePageBuilderElementImage} from './components/spicepagebuilderelementimage';
import {SpicePageBuilderElementText} from './components/spicepagebuilderelementtext';
import {SpicePageBuilderElementDivider} from './components/spicepagebuilderelementdivider';
import {SpicePageBuilderElementSpacer} from './components/spicepagebuilderelementspacer';
import {SpicePageBuilderElementButton} from './components/spicepagebuilderelementbutton';
import {SpicePageBuilderElementCode} from './components/spicepagebuilderelementcode';
import {SpicePageBuilderElementDynamicForm} from './components/spicepagebuilderelementdynamicform';
import {SpicePageBuilderElementDynamicFormSubmit} from './components/spicepagebuilderelementdynamicformsubmit';
import {SpicePageBuilderElementMobileUpload} from './components/spicepagebuilderelementmobileupload';
import {ObjectComponents} from '../../objectcomponents/objectcomponents';
import {SpicePageBuilderElementColumn} from './components/spicepagebuilderelementcolumn';
import {SpicePageBuilderElementSection} from './components/spicepagebuilderelementsection';
import {SpicePageBuilderElementBody} from './components/spicepagebuilderelementbody';
import {SpicePageBuilderRenderer} from './components/spicepagebuilderrenderer';
import {SpicePageBuilderPanel} from './components/spicepagebuilderpanel';
import {SpicePageBuilderEmailImport} from './components/spicepagebuilderemailimport';
import {SpicePageBuilderEmailImportModal} from './components/spicepagebuilderemailimportmodal';
import {SpicePageBuilderEditor} from './components/spicepagebuildereditor';
import {SpicePageBuilder} from './components/spicepagebuilder';
import {SpicePageBuilderBlockChrome} from './components/spicepagebuilderblockchrome';
import {SpicePageBuilderInspector} from './components/spicepagebuilderinspector';
import {SpicePageBuilderTreeRow} from './components/spicepagebuildertreerow';

import {fieldPageBuilder} from './fields/fieldpagebuilder';

import {FormsModule, ReactiveFormsModule} from "@angular/forms";
import {DirectivesModule} from "../../directives/directives";
import {DragDropModule} from "@angular/cdk/drag-drop";
import {ScrollingModule} from "@angular/cdk/scrolling";
import {SpicePageBuilderElementRSS} from "./components/spicepagebuilderelementrss";
import {SpicePageBuilderElementHeading} from "./components/spicepagebuilderelementheading";
import {SpicePageBuilderElementAttributes} from "./components/spicepagebuilderelementattributes";


import {SpicePageBuilderElementImageUrl} from "./components/spicepagebuilderelementimageurl";
import {SpicePageBuilderElementSocial} from "./components/spicepagebuilderelementsocial";
import {SpicePageBuilderInputOptions} from "./components/spicepagebuilderinputoptions";
import {SpicePageBuilderInputArticle} from "./components/spicepagebuilderinputarticle";
import {SpicePageBuilderInputArticlePart} from "./components/spicepagebuilderinputarticlepart";
import {SystemTranslatePipe} from "../../systemcomponents/pipes/systemtranslate.pipe";

@NgModule({
    declarations: [
        SpicePageBuilder,
        SpicePageBuilderBlockChrome,
        SpicePageBuilderInspector,
        SpicePageBuilderTreeRow,
        SpicePageBuilderPanel,
        SpicePageBuilderEmailImport,
        SpicePageBuilderEmailImportModal,
        SpicePageBuilderRenderer,
        SpicePageBuilderElement,
        SpicePageBuilderElementAttributes,
        SpicePageBuilderInputText,
        SpicePageBuilderInputWidth,
        SpicePageBuilderInputHorizontalAlign,
        SpicePageBuilderInputVerticalAlign,
        SpicePageBuilderInputTextDecoration,
        SpicePageBuilderInputTextTransform,
        SpicePageBuilderInputSides,
        SpicePageBuilderInputPadding,
        SpicePageBuilderInputBorder,
        SpicePageBuilderInputBorders,
        SpicePageBuilderInputColor,
        SpicePageBuilderInputFontStyle,
        SpicePageBuilderInputFontWeight,
        SpicePageBuilderInputDirection,
        SpicePageBuilderEditor,
        SpicePageBuilderElement,
        SpicePageBuilderElementBody,
        SpicePageBuilderElementSection,
        SpicePageBuilderElementColumn,
        SpicePageBuilderElementImage,
        SpicePageBuilderElementText,
        SpicePageBuilderElementHeading,
        SpicePageBuilderElementDivider,
        SpicePageBuilderElementSpacer,
        SpicePageBuilderElementButton,
        SpicePageBuilderElementCode,
        SpicePageBuilderElementDynamicForm,
        SpicePageBuilderElementDynamicFormSubmit,
        SpicePageBuilderElementMobileUpload,
        SpicePageBuilderElementRSS,
        fieldPageBuilder,
        SpicePageBuilderElementImageUrl,
        SpicePageBuilderElementSocial,
        SpicePageBuilderInputOptions,
        SpicePageBuilderInputArticle,
        SpicePageBuilderInputArticlePart,
    ],
    exports: [
        SpicePageBuilder
    ],
    imports: [
        CommonModule,
        ObjectFields,
        ObjectComponents,
        SystemComponents,
        FormsModule,
        DirectivesModule,
        DragDropModule,
        ScrollingModule,
        ReactiveFormsModule,
        SystemTranslatePipe
    ]
})
export class ModuleSpicePageBuilder {
}
