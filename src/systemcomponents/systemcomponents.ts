/**
 * @module SystemComponents
 */
import {
    NgModule
} from "@angular/core";
import {DragDropModule} from '@angular/cdk/drag-drop';


// MODULEs
import {CommonModule} from "@angular/common";
import {FormsModule} from "@angular/forms";
import {DirectivesModule} from "../directives/directives";

// Pipes...
import {SystemModuleCustomPipe} from "./pipes/systemmodulecustompipe";
import {SystemModuleGlobalPipe} from "./pipes/systemmoduleglobalpipe";
import {SystemStripHtmlTagsPipe} from "./pipes/systemstriphtmltagspipe";

// COMPONENTs...
import {PaginationControlsComponent, PaginationPipe} from "./components/pagination";
import {SpeechRecognition} from "./components/speechrecognition";
import {SystemActionIcon} from "./components/systemactionicon";
import {SystemButtonCustomIcon} from "./components/systembuttoncustomicon";
import {SystemButtonGroup} from "./components/systembuttongroup";
import {SystemButtonIcon} from "./components/systembuttonicon";
import {SystemCard} from "./components/systemcard";
import {SystemCardHeader} from "./components/systemcardheader";
import {SystemCardBody} from "./components/systemcardbody";
import {SystemCardFooter} from "./components/systemcardfooter";
import {SystemCardStencil} from "./components/systemcardstencil";
import {SystemCheckboxGroup} from "./components/systemcheckboxgroup";
import {SystemCheckboxGroupCheckbox} from "./components/systemcheckboxgroupcheckbox";
import {SystemCheckbox} from "./components/systemcheckbox";
import {SystemCheckboxToggle} from "./components/systemcheckboxtoggle";
import {SystemCollabsableTab} from "./components/systemcollabsabletab";
import {SystemComponentContainer} from "./components/systemcomponentcontainer";
import {SystemComponentMissing} from "./components/systemcomponentmissing";
import {SystemComponentSet} from "./components/systemcomponentset";
import {SystemConfirmDialog} from "./components/systemconfirmdialog";
import {SystemCustomIcon} from "./components/systemcustomicon";
import {SystemDisplayCurrencySymbol} from "./components/systemdisplaycurrencysymbol";
import {SystemDisplayDatetime} from "./components/systemdisplaydatetime";
import {SystemDisplayNumber} from "./components/systemdisplaynumber";
import {SystemDuelingPicklist} from "./components/systemduelingpicklist";
import {SystemDuelingPicklistItem} from "./components/systemduelingpicklistitem";
import {SystemDynamicComponent} from "./components/systemdynamiccomponent";
import {SystemDynamicRouteContainer} from "./components/systemdynamicroutecontainer";
import {SystemDynamicRouteInterceptor} from "./components/systemdynamicrouteinterceptor";
import {SystemGooglePlacesAutocomplete} from "./components/systemgoogleplacesautocomplete";
import {SystemGooglePlacesSearch} from "./components/systemgoogleplacessearch";
import {SystemIcon} from "./components/systemicon";
import {SystemFileIcon} from "./components/systemfileicon";
import {SystemIllustration} from "./components/systemillustration";
import {SystemIllustrationNoAccess} from "./components/systemillustrationnoaccess";
import {SystemIllustrationNoData} from "./components/systemillustrationnodata";
import {SystemIllustrationNoRecords} from "./components/systemillustrationnorecords";
import {SystemIllustrationNoTask} from "./components/systemillustrationnotask";
import {SystemIllustrationPageNotAvailable} from "./components/systemillustrationpagenotavailable";
import {SystemImagePreviewModal} from "./components/systemimagepreviewmodal";
import {SystemImagePreview} from "./components/systemimagepreview";
import {SystemInputText} from "./components/systeminputtext";
import {SystemInputTextArea} from "./components/systeminputtextarea";
import {SystemInputGeneric} from "./components/systeminputgeneric";
import {SystemInputSignature} from './components/systeminputsignature';
import {SystemSignatureModal} from './components/systemsignaturemodal';
import {SystemInputEnum} from "./components/systeminputenum";
import {SystemInputMultiEnum} from "./components/systeminputmultienum";
import {SystemInputInteger} from "./components/systeminputinteger";
import {SystemInputActionset} from "./components/systeminputactionset";
import {SystemInputComponentset} from "./components/systeminputcomponentset";
import {SystemInputCountry} from "./components/systeminputcountry";
import {SystemInputCountryCode} from "./components/systeminputcountrycode";
import {SystemInputDatePicker} from "./components/systeminputdatepicker";
import {SystemInputDate} from "./components/systeminputdate";
import {SystemInputDelayed} from "./components/systeminputdelayed";
import {SystemInputFieldset} from "./components/systeminputfieldset";
import {SystemInputOutputTemplate} from "./components/systeminputoutputtemplate";
import {SystemInputFlter} from "./components/systeminputfilter";
import {SystemInputIcon} from "./components/systeminputicon";
import {SystemInputIconModal} from "./components/systeminputiconmodal";
import {SystemInputLabel} from "./components/systeminputlabel";
import {SystemInputModule} from "./components/systeminputmodule";
import {SystemInputModuleFilter} from "./components/systeminputmodulefilter";
import {SystemInputModuleField} from "./components/systeminputmodulefield";
import {SystemInputNumber} from "./components/systeminputnumber";
import {SystemInputPassword} from "./components/systeminputpassword";
import {SystemInputRadio} from "./components/systeminputradio";
import {SystemInputRadioButtonGroup} from "./components/systeminputradiobuttongroup";
import {SystemInputRelate} from "./components/systeminputrelate";
import {SystemInputState} from "./components/systeminputstate";
import {SystemInputTags} from "./components/systeminputtags";
import {SystemInputTaxCode} from "./components/systeminputtaxcode";
import {SystemInputTime} from "./components/systeminputtime";
import {SystemInputCompanycodes} from "./components/systeminputcompanycodes";
import {SystemInputBackendMethod} from "./components/systeminputbackendmethod";
import {SystemInstallerComponent} from "./components/systeminstallercomponent";
import {SystemLabel} from "./components/systemlabel";
import {SystemLabelEditorModal} from "./components/systemlabeleditormodal";
import {SystemLabelEditorGlobalCustomModal} from "./components/systemlabeleditorglobalcustommodal";
import {SystemLabelFieldname} from "./components/systemlabelfieldname";
import {SystemLabelModulename} from "./components/systemlabelmodulename";
import {SystemLanguageSelector} from "./components/systemlanguageselector";
import {SystemLink} from "./components/systemlink";
import {SystemLoaderProgress} from "./components/systemloaderprogress";
import {SystemLoadingModal} from "./components/systemloadingmodal";
import {SystemModalContent} from "./components/systemmodalcontent";
import {SystemModalFooter} from "./components/systemmodalfooter";
import {SystemModalHeaderRight} from "./components/systemmodalheaderright";
import {SystemModalHeaderTagline} from "./components/systemmodalheadertagline";
import {SystemModalHeader} from "./components/systemmodalheader";
import {SystemModalHeaderEmpty} from "./components/systemmodalheaderempty";
import {SystemModalWrapper} from "./components/systemmodalwrapper";
import {SystemModal} from "./components/systemmodal";
import {SystemNumberSpinner} from "./components/systemnumberspinner";
import {SystemObjectPreviewModal} from "./components/systemobjectpreviewmodal";
import {SystemProgressList} from "./components/systemprogresslist";
import {SystemProgressRing} from "./components/systemprogressring";
import {SystemProgressBar} from "./components/systemprogressbar";
import {SystemPrompt} from "./components/systemprompt";
import {SystemSearchTermAttachmentsModal} from "./components/systemsearchtermattachmentsmodal";
import {SystemRichTextEditor} from "./components/systemrichtexteditor";
import {SystemToolbarGroups} from "./components/systemtoolbargroups";
import {SystemInputRelateRecord} from "./components/systeminputrelaterecord";
import {SystemRichTextLink} from "./components/systemrichtextlink";
import {SystemRichTextSourceModal} from "./components/systemrichtextsourcemodal";
import {SystemRoleSelector} from "./components/systemroleselector";
import {SystemSection} from "./components/systemsection";
import {SystemSelect} from "./components/systemselect";
import {SystemSelectIcon, } from "./components/systemselecticon";
import {SystemSelectIconItem} from "./components/systemselecticonitem";
import {SystemSelectUOM} from "./components/systemselectuom";
import {SystemSpinner} from "./components/systemspinner";
import {SystemSplitView} from "./components/systemsplitview";
import {SystemStencil} from "./components/systemstencil";
import {SystemTableStencils} from "./components/systemtablestencils";
import {SystemSearchresultStencil} from "./components/systemsearchresultstencil";
import {SystemTinyMCEModal} from "./components/systemtinymcemodal";
import {SystemTinyMCE} from "./components/systemtinymce";
import {SystemToastContainer} from "./components/systemtoastcontainer";
import {SystemTooltip} from "./components/systemtooltip";
import {SystemTreeItem} from "./components/systemtreeitem";
import {SystemTree} from "./components/systemtree";
import {SystemUploadImage} from "./components/systemuploadimage";
import {SystemPopover} from "./components/systempopover";
import {SystemUtilityIcon} from "./components/systemutilityicon";
import {SystemViewContainer} from "./components/systemviewcontainer";
import {SystemIconHelpText} from "./components/systemiconhelptext";
import {SystemSwagger} from "./components/systemswagger";
import {SystemMultipleSelect} from "./components/systemmultipleselect";
import {SystemWrappedText} from './components/systemwrappedtext';
import {SystemInputRoles} from "./components/systeminputroles";

import {PackageLoader} from "./components/packageloader";
import {PackageLoaderPackages} from "./components/packageloaderpackages";
import {PackageLoaderPackage} from "./components/packageloaderpackage";
import {PackageLoaderContent} from "./components/packageloadercontent";
import {PackageLoaderModal} from "./components/packageloadermodal";
import {PackageLoaderLanguages} from "./components/packageloaderlanguages";
import {PackageLoaderLanguage} from "./components/packageloaderlanguage";

import {SystemFilterBuilder} from "./components/systemfilterbuilder";
import {SystemFilterBuilderFilterExpressionFields} from "./components/systemfilterbuilderfilterexpressionfields";
import {SystemFilterBuilderFieldPathModal} from "./components/systemfilterbuilderfieldpathmodal";
import {SystemFilterBuilderFilterExpressionValue} from "./components/systemfilterbuilderfilterexpressionvalue";
import {SystemFilterBuilderFilterExpressionValues} from "./components/systemfilterbuilderfilterexpressionvalues";
import {SystemFilterBuilderFilterExpression} from "./components/systemfilterbuilderfilterexpression";
import {SystemFilterBuilderFilterExpressionGroup} from "./components/systemfilterbuilderfilterexpressiongroup";

import {SystemInputMedia} from './components/systeminputmedia';
import {SystemInputTimezone} from './components/systeminputtimezone';
import {SystemInputBase64} from './components/systeminputbase64';
import {SystemInputFile} from './components/systeminputfile';
import {SystemInputFileContent} from './components/systeminputfilecontent';

import {SystemModuleTree} from "./components/systemmoduletree";
import {SystemModuleTreeItem} from "./components/systemmoduletreeitem";
import {SystemTrendIndicator} from "./components/systemtrendindicator";
import {SystemImageModal} from './components/systemimagemodal';
import {SystemSlider} from "./components/systemslider";

import {SystemNavigationCollector} from "./components/systemnavigationcollector";
import {SystemNavigationManager} from "./components/systemnavigationmanager";
import {SystemNavigationManagerRouteContainer} from "./components/systemnavigationmanagerroutecontainer";

import {SystemPreferencesPanel} from "./components/systempreferencespanel";
import {SystemPreferencesPanelItem} from "./components/systempreferencespanelitem";
import {SystemPreferencesPanelItemDisplay} from "./components/systempreferencespanelitemdisplay";
import {SystemPreferencesPanelItemEdit} from "./components/systempreferencespanelitemedit";
import {SystemPDFContainer} from "./components/systempdfcontainer";
import {SystemIframeModal} from "./components/systemiframemodal";
import {SystemInputColor} from "./components/systeminputcolor";
import {SystemInputDuration} from "./components/systeminputduration";
import {SystemRichTextEditorContent} from "./components/systemrichtexteditorcontent";
import {SystemHtmlEditor} from "./components/systemhtmleditor";
import {SystemInputDashboardset} from "./components/systeminputdashboardset";
import {SystemInputDashboard} from "./components/systeminputdashboard";
import {SystemSplitContainer} from "./components/systemsplitcontainer";
import {SystemSplitContainerRight} from "./components/systemsplitcontainerright";
import {SystemSplitContainerLeft} from "./components/systemsplitcontainerleft";
import {SystemInputSearchTerm} from "./components/systeminputsearchterm";



import {SystemObjectPreview} from "./components/systemobjectpreview";
import {SystemMarkdownViewer} from "./components/systemmarkdownviewer";
import {SystemMarkdownEditor} from "./components/systemmarkdowneditor";
import {SystemMarkdownEditorModal} from "./components/systemmarkdowneditormodal";
import {SystemInputCronExpression} from "./components/systeminputcronexpression";
import {SystemChartOneDimensional} from "./components/systemchartonedimensional";
import {SystemChartJSOneDimensional} from "./components/systemchartjsonedimensional";
import {SystemChartDataRow} from "./components/systemchartdatarow";
import {SystemSelectOption} from "./components/systemselectoption";
import {SystemChartMultiDimensional} from "./components/systemchartmultidimensional";
import {SystemChartFunnel} from "./components/systemchartfunnel";
import {SystemChartDataColumn} from "./components/systemchartdatacolumn";
import {SystemChartGauge} from "./components/systemchartgauge";
import {SystemSpiceGauge} from "./components/systemspicegauge";
import {SystemSpiceChartOneDimensional} from "./components/systemspicechartonedimensional";
import {SystemChartMultipleValues} from "./components/systemchartmultiplevalues";
import {SystemGanttChart} from "./components/systemganttchart";
import {SystemRichTextEditorMentionDropdown} from "./components/systemrichtexteditormentiondropdown";
import {SystemProgressIndicator} from "./components/systemprogressindicator";
import {SystemProgressIndicatorItem} from "./components/systemprogressindicatoritem";
import {PackageLoaderReloadLoadedModal} from "./components/packageloaderreloadloadedmodal";
import {SystemInputDictionary} from "./components/systeminputdictionary";
import {SystemSelectModuleModal} from "./components/systemselectmodulemodal";
import {SystemDropdownMobileModal} from "./components/systemdropdownmobilemodal";
import {CdkPortalOutlet} from "@angular/cdk/portal";
import {SystemInputPackage} from "./components/systeminputpackage";
import {SystemInputVersion} from "./components/systeminputversion";
import {SystemSourceEditor} from "./components/systemsourceeditor";
import {SystemGenerativeAIPromptModal} from "./components/systemgenerativeaipromptmodal";
import {PackageValidationResultModal} from "./components/packagevalidationresultmodal";
import {SystemCarousel} from "./components/systemcarousel";
import {SystemHeatmap} from "./components/systemheatmap";
import {SystemWordCloud} from "./components/systemwordcloud";
import {SystemVennToggleButton} from "./components/systemvenntogglebutton";
import {SystemChartTimeStreamHeatmap} from "./components/systemcharttimestreamheatmap";
import {SystemInputSearch} from "./components/systeminputsearch";
import {SystemInputComponent} from "./components/systeminputcomponent";
import {SystemJsonArray} from "./components/systemjsonarray";
import {SystemJsonObject} from "./components/systemjsonobject";
import {SystemInputAddress} from "./components/systeminputaddress";
import {SystemJsonSchemaEditor} from "./components/systemjsonschemaeditor";
import {SystemJsonSchemaEditorModal} from "./components/systemjsonschemaeditormodal";
import {SystemJsonSchemaEditorAddModal} from "./components/systemjsonschemaeditoraddmodal";
import {SystemJsonArrayOptionsEditorModal} from "./components/systemjsonarrayoptionseditormodal";
import {SystemJsonArrayObjectEditorModal} from "./components/systemjsonarrayobjecteditormodal";
import {SystemInnerDropListItemDirective} from "./directives/systeminnerdroplistitem";
import {SystemInnerDropListDirective} from "./directives/systeminnerdroplist";
import {SystemInnerDropListGroupDirective} from "./directives/systeminnerdroplistgroup";


@NgModule({
    imports: [
        DirectivesModule,
        CommonModule,
        FormsModule,
        DragDropModule,
        CdkPortalOutlet
    ],
    declarations: [
        PackageLoader,
        PackageLoaderContent,
        PackageLoaderModal,
        PackageLoaderLanguage,
        PackageLoaderLanguages,
        PackageLoaderPackage,
        PackageLoaderPackages,
        PaginationControlsComponent,
        PaginationPipe,
        SpeechRecognition,
        SystemActionIcon,
        SystemButtonCustomIcon,
        SystemButtonGroup,
        SystemButtonIcon,
        SystemCard,
        SystemCardBody,
        SystemCardFooter,
        SystemCardHeader,
        SystemCardStencil,
        SystemCheckbox,
        SystemCheckboxGroup,
        SystemCheckboxGroupCheckbox,
        SystemCheckboxToggle,
        SystemCollabsableTab,
        SystemComponentContainer,
        SystemComponentMissing,
        SystemComponentSet,
        SystemConfirmDialog,
        SystemCustomIcon,
        SystemDisplayCurrencySymbol,
        SystemDisplayDatetime,
        SystemDisplayNumber,
        SystemDuelingPicklist,
        SystemDuelingPicklistItem,
        SystemDynamicComponent,
        SystemDynamicRouteContainer,
        SystemDynamicRouteInterceptor,
        SystemGooglePlacesAutocomplete,
        SystemGooglePlacesSearch,
        SystemIcon,
        SystemFileIcon,
        SystemIframeModal,
        SystemIllustration,
        SystemIllustrationNoAccess,
        SystemIllustrationNoData,
        SystemIllustrationNoRecords,
        SystemIllustrationNoTask,
        SystemIllustrationPageNotAvailable,
        SystemImagePreviewModal,
        SystemInputTaxCode,
        SystemInputText,
        SystemInputTextArea,
        SystemInputGeneric,
        SystemInputSignature,
        SystemSignatureModal,
        SystemInputInteger,
        SystemInputEnum,
        SystemInputMultiEnum,
        SystemInputActionset,
        SystemInputColor,
        SystemInputDuration,
        SystemInputComponentset,
        SystemInputCountry,
        SystemInputCountryCode,
        SystemInputDate,
        SystemInputDatePicker,
        SystemInputDelayed,
        SystemInputFieldset,
        SystemInputOutputTemplate,
        SystemInputFlter,
        SystemInputIcon,
        SystemInputIconModal,
        SystemInputLabel,
        SystemInputModule,
        SystemInputModuleFilter,
        SystemInputModuleField,
        SystemInputNumber,
        SystemInputPackage,
        SystemInputPassword,
        SystemInputRadio,
        SystemInputRadioButtonGroup,
        SystemInputRelate,
        SystemInputState,
        SystemInputTags,
        SystemInputTime,
        SystemInputCompanycodes,
        SystemInputBackendMethod,
        SystemInputBase64,
        SystemInputVersion,
        SystemInstallerComponent,
        SystemLabel,
        SystemLabelFieldname,
        SystemLabelModulename,
        SystemLanguageSelector,
        SystemLink,
        SystemLoaderProgress,
        SystemLoadingModal,
        SystemModal,
        SystemModalContent,
        SystemModalFooter,
        SystemModalHeader,
        SystemModalHeaderEmpty,
        SystemModalHeaderRight,
        SystemModalHeaderTagline,
        SystemModalWrapper,
        SystemModuleCustomPipe,
        SystemModuleGlobalPipe,
        SystemNumberSpinner,
        SystemObjectPreviewModal,
        SystemObjectPreview,
        SystemMarkdownViewer,
        SystemMarkdownEditor,
        SystemMarkdownEditorModal,
        SystemPDFContainer,
        SystemInputModuleFilter,
        SystemFilterBuilder,
        SystemFilterBuilderFilterExpressionGroup,
        SystemFilterBuilderFilterExpression,
        SystemFilterBuilderFilterExpressionFields,
        SystemFilterBuilderFieldPathModal,
        SystemFilterBuilderFilterExpressionValues,
        SystemFilterBuilderFilterExpressionValue,
        SystemPopover,
        SystemProgressList,
        SystemProgressRing,
        SystemProgressBar,
        SystemPrompt,
        SystemSearchTermAttachmentsModal,
        SystemRichTextEditor,
        SystemToolbarGroups,
        SystemInputRelateRecord,
        SystemRichTextSourceModal,
        SystemRichTextLink,
        SystemRoleSelector,
        SystemSection,
        SystemSelect,
        SystemSelectIcon,
        SystemSelectIconItem,
        SystemSelectUOM,
        SystemSpinner,
        SystemSplitView,
        SystemStencil,
        SystemSearchresultStencil,
        SystemTableStencils,
        SystemTinyMCE,
        SystemTinyMCEModal,
        SystemToastContainer,
        SystemTooltip,
        SystemTree,
        SystemTreeItem,
        SystemUploadImage,
        SystemUtilityIcon,
        SystemViewContainer,
        SystemIconHelpText,
        SystemSwagger,
        SystemMultipleSelect,
        SystemModuleTree,
        SystemModuleTreeItem,
        SystemInputMedia,
        SystemInputTimezone,
        SystemTrendIndicator,
        SystemSlider,
        SystemTrendIndicator,
        SystemImageModal,
        SystemImagePreview,
        SystemNavigationCollector,
        SystemNavigationManager,
        SystemNavigationManagerRouteContainer,
        SystemLabelEditorModal,
        SystemLabelEditorGlobalCustomModal,
        SystemPreferencesPanel,
        SystemPreferencesPanelItem,
        SystemPreferencesPanelItemDisplay,
        SystemPreferencesPanelItemEdit,
        SystemInputFile,
        SystemInputFileContent,
        SystemWrappedText,
        SystemRichTextEditorContent,
        SystemHtmlEditor,
        SystemStripHtmlTagsPipe,
        SystemInputDashboardset,
        SystemInputDashboard,
        SystemSplitContainer,
        SystemSplitContainerLeft,
        SystemSplitContainerRight,
        SystemInputSearchTerm,
        SystemInputCronExpression,
        SystemChartOneDimensional,
        SystemChartJSOneDimensional,
        SystemChartDataRow,
        SystemChartDataColumn,
        SystemChartMultiDimensional,
        SystemChartFunnel,
        SystemChartGauge,
        SystemSpiceGauge,
        SystemSpiceChartOneDimensional,
        SystemChartMultipleValues,
        SystemGanttChart,
        SystemSelectOption,
        SystemRichTextEditorMentionDropdown,
        SystemProgressIndicator,
        SystemProgressIndicatorItem,
        PackageLoaderReloadLoadedModal,
        SystemInputDictionary,
        SystemInputRoles,
        SystemSelectModuleModal,
        SystemDropdownMobileModal,
        SystemSourceEditor,
        SystemGenerativeAIPromptModal,
        SystemSourceEditor,
        PackageValidationResultModal,
        SystemCarousel,
        SystemHeatmap,
        SystemWordCloud,
        SystemVennToggleButton,
        SystemChartTimeStreamHeatmap,
        SystemInputSearch,
        SystemInputComponent,
        SystemJsonArray,
        SystemJsonObject,
        SystemInputAddress,
        SystemJsonSchemaEditor,
        SystemJsonSchemaEditorModal,
        SystemJsonSchemaEditorAddModal,
        SystemJsonArrayOptionsEditorModal,
        SystemJsonArrayObjectEditorModal,
        SystemInnerDropListItemDirective,
        SystemInnerDropListDirective,
        SystemInnerDropListGroupDirective
    ],
    exports: [
        PaginationControlsComponent,
        PaginationPipe,
        SystemStripHtmlTagsPipe,
        SpeechRecognition,
        SystemActionIcon,
        SystemButtonCustomIcon,
        SystemButtonGroup,
        SystemButtonIcon,
        SystemCard,
        SystemCardBody,
        SystemCardFooter,
        SystemCardHeader,
        SystemCheckbox,
        SystemCheckboxGroup,
        SystemCheckboxGroupCheckbox,
        SystemCheckboxToggle,
        SystemCollabsableTab,
        SystemComponentMissing,
        SystemComponentSet,
        SystemCustomIcon,
        SystemDisplayDatetime,
        SystemDisplayNumber,
        SystemDuelingPicklist,
        SystemDuelingPicklistItem,
        SystemDynamicComponent,
        SystemFilterBuilderFilterExpression,
        SystemFilterBuilderFilterExpressionFields,
        SystemFilterBuilderFieldPathModal,
        SystemFilterBuilderFilterExpressionValues,
        SystemFilterBuilderFilterExpressionGroup,
        SystemGooglePlacesAutocomplete,
        SystemGooglePlacesSearch,
        SystemIcon,
        SystemFileIcon,
        SystemIllustrationNoAccess,
        SystemIllustrationNoData,
        SystemIllustrationNoRecords,
        SystemIllustrationNoTask,
        SystemIllustrationPageNotAvailable,
        SystemInputText,
        SystemInputTextArea,
        SystemInputGeneric,
        SystemInputSignature,
        SystemSignatureModal,
        SystemInputInteger,
        SystemInputEnum,
        SystemInputMultiEnum,
        SystemInputActionset,
        SystemInputComponentset,
        SystemInputCountry,
        SystemInputCountryCode,
        SystemInputDate,
        SystemInputDatePicker,
        SystemInputDelayed,
        SystemInputFieldset,
        SystemInputOutputTemplate,
        SystemInputIcon,
        SystemInputIconModal,
        SystemInputLabel,
        SystemInputModule,
        SystemInputModuleFilter,
        SystemInputModuleField,
        SystemInputNumber,
        SystemInputPassword,
        SystemInputRadio,
        SystemInputRadioButtonGroup,
        SystemInputRelate,
        SystemInputState,
        SystemInputTags,
        SystemInputTime,
        SystemInputCompanycodes,
        SystemInputBackendMethod,
        SystemInputBase64,
        SystemInstallerComponent,
        SystemLabel,
        SystemLabelFieldname,
        SystemLabelModulename,
        SystemLanguageSelector,
        SystemLink,
        SystemLoaderProgress,
        SystemModal,
        SystemModalContent,
        SystemModalFooter,
        SystemModalHeader,
        SystemModalHeaderEmpty,
        SystemModalHeaderRight,
        SystemModalHeaderTagline,
        SystemModalWrapper,
        SystemNumberSpinner,
        SystemProgressList,
        SystemProgressRing,
        SystemProgressBar,
        SystemPrompt,
        SystemSearchTermAttachmentsModal,
        SystemInputRelateRecord,
        SystemRichTextEditor,
        SystemToolbarGroups,
        SystemRoleSelector,
        SystemSection,
        SystemSelect,
        SystemSpinner,
        SystemSplitView,
        SystemStencil,
        SystemSearchresultStencil,
        SystemTableStencils,
        SystemTinyMCE,
        SystemToastContainer,
        SystemTooltip,
        SystemTree,
        SystemTreeItem,
        SystemUtilityIcon,
        SystemViewContainer,
        SystemIconHelpText,
        SystemSwagger,
        SystemMultipleSelect,
        SystemInputModuleFilter,
        SystemFilterBuilder,
        SystemFilterBuilderFilterExpressionGroup,
        SystemFilterBuilderFilterExpression,
        SystemSelectUOM,
        SystemInputMedia,
        SystemSelectUOM,
        SystemModuleTree,
        SystemModuleTreeItem,
        SystemInputTimezone,
        SystemTrendIndicator,
        SystemSlider,
        SystemTrendIndicator,
        SystemImageModal,
        SystemNavigationCollector,
        SystemNavigationManager,
        SystemInputCountry,
        SystemInputState,
        SystemPreferencesPanel,
        SystemPreferencesPanelItem,
        SystemPreferencesPanelItemDisplay,
        SystemPreferencesPanelItemEdit,
        SystemInputFile,
        SystemInputFileContent,
        SystemModalHeaderEmpty,
        SystemWrappedText,
        SystemPDFContainer,
        SystemInputColor,
        SystemInputDuration,
        SystemLabelEditorModal,
        SystemHtmlEditor,
        SystemCardStencil,
        SystemSelectIcon,
        SystemSelectIconItem,
        SystemInputTaxCode,
        SystemDisplayCurrencySymbol,
        SystemInputDashboardset,
        SystemInputDashboard,
        SystemSplitContainer,
        SystemSplitContainerLeft,
        SystemSplitContainerRight,
        SystemInputSearchTerm,
        SystemSelectIconItem,
        SystemObjectPreview,
        SystemMarkdownViewer,
        SystemMarkdownEditor,
        SystemMarkdownEditorModal,
        SystemImagePreview,
        SystemInputCronExpression,
        SystemChartOneDimensional,
        SystemChartJSOneDimensional,
        SystemChartDataRow,
        SystemChartDataColumn,
        SystemChartMultiDimensional,
        SystemChartFunnel,
        SystemModuleCustomPipe,
        SystemModuleGlobalPipe,
        SystemSelectOption,
        SystemSelectOption,
        SystemInputFlter,
        SystemProgressIndicator,
        SystemProgressIndicatorItem,
        PackageLoaderReloadLoadedModal,
        SystemInputDictionary,
        SystemInputRoles,
        SystemSelectModuleModal,
        SystemDropdownMobileModal,
        SystemInputPackage,
        SystemInputVersion,
        SystemIllustration,
        SystemChartGauge,
        SystemSpiceGauge,
        SystemSpiceChartOneDimensional,
        SystemChartMultipleValues,
        SystemGanttChart,
        SystemSourceEditor,
        SystemCarousel,
        SystemHeatmap,
        SystemWordCloud,
        SystemVennToggleButton,
        SystemChartTimeStreamHeatmap,
        SystemInputSearch,
        SystemInputComponent,
        SystemJsonArray,
        SystemJsonObject,
        SystemInputAddress,
        SystemJsonSchemaEditor,
        SystemJsonSchemaEditorModal,
        SystemJsonSchemaEditorAddModal,
        SystemJsonArrayOptionsEditorModal,
        SystemJsonArrayObjectEditorModal,
        SystemInnerDropListItemDirective,
        SystemInnerDropListDirective,
        SystemInnerDropListGroupDirective
    ]
})
export class SystemComponents {}
