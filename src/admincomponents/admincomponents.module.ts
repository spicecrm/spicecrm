/**
 * @module AdminComponentsModule
 */
import {CommonModule} from '@angular/common';
import {FormsModule, ReactiveFormsModule} from '@angular/forms';
import {NgModule} from '@angular/core';
import {DragDropModule} from '@angular/cdk/drag-drop';

import {DirectivesModule} from "../directives/directives";
import {SystemComponents} from '../systemcomponents/systemcomponents';
import {ObjectComponents} from "../objectcomponents/objectcomponents";
import {ObjectFields} from "../objectfields/objectfields";


import { AdministrationMain } from './components/administrationmain';
import { AdministrationMenu } from './components/administrationmenu';
import { AdministrationMenuRouteItem } from './components/administrationmenurouteitem';
import { AdministrationConfigurator } from './components/administrationconfigurator';
import { AdministrationJsonSchemaManager } from './components/administrationjsonschemamanager';
import { AdministrationJsonSchemaCreateModal } from './components/administrationjsonschemacreatemodal';
import { AdministrationConfiguratorItem } from './components/administrationconfiguratoritem';
import { AdministrationConfiguratorItemModal } from './components/administrationconfiguratoritemmodal';
import { AdministrationConfiguratorItemRole } from './components/administrationconfiguratoritemrole';
import { AdministrationQuotaManager } from './components/administrationquotamanager';
import { AdministrationQuotaManagerField } from './components/administrationquotamanagerfield';


import { AdministrationFTSStatus } from './components/administrationftsstatus';
import { AdministrationFTSManager } from './components/administrationftsmanager';
import { AdministrationFTSManagerFields } from './components/administrationftsmanagerfields';
import { AdministrationFTSManagerFieldsList } from './components/administrationftsmanagerfieldslist';
import { AdministrationFTSManagerDetails } from './components/administrationftsmanagerdetails';
import { AdministrationFTSManagerModuleAdd } from './components/administrationftsmanagermoduleadd';
import { AdministrationFTSManagerFieldsAdd } from './components/administrationftsmanagerfieldsadd';
import { AdministrationFTSStats } from './components/administrationftsstats';
import { AdministrationFtsManagerIndexModal } from './components/administrationftsmanagerindexmodal';
import {AdministrationHomeScreen} from "./components/administrationhomescreen";
import {AdministrationHomeScreenCard} from "./components/administrationhomescreencard";
import {AdministrationHomeScreenCardItem} from "./components/administrationhomescreencarditem";

import { AdministrationSystemStats } from './components/administrationsystemstats';
import {AdministrationSystemCacheViewer} from "./components/administrationsystemcacheviewer";
import {AdministrationSystemCacheViewerDetails} from "./components/administrationsystemcacheviewerdetails";
import {AdministrationSystemSessionViewer} from "./components/administrationsystemsessionviewer";
import {AdministrationSystemSessionViewerDetails} from "./components/administrationsystemsessionviewerdetails";
import { AdministrationSystemVersions } from './components/administrationsystemversions';

import { AdministrationAPIInspector } from './components/administrationapiinspector';
import { AdministrationAPIInspectorDetails } from './components/administrationapiinspectordetails';
import { AdministrationApiInspectorMethodParameters } from "./components/administrationapiinspectormethodparameters";
import { AdministrationApiInspectorMethods } from "./components/administrationapiinspectormethods";
import { AdministrationapiinspectorMethodResponses } from "./components/administrationapiinspectormethodresponses";
import { AdministrationApiInspectorMethodTest } from "./components/administrationapiinspectormethodtest";
import { AdministrationAPIInspectorSwaggerModal } from "./components/administrationapiinspectorswaggermodal";


import { AdministrationSysTrashcanManager } from './components/administrationsystrashcanmanager';
import { AdministrationSysTrashcanRecover } from './components/administrationsystrashcanrecover';

import {AdministrationDictRepairACLRoles} from "./components/administrationdictrepairaclroles";
import {AdministrationDictRepairDbColumnsModal} from "./components/administrationdictrepairdbcolumnsmodal";
import {AdministrationDictRepairConvertDBCharsetModal} from "./components/administrationdictrepairconvertdbcharsetmodal";
import { AdministrationConfigEditor } from './components/administrationconfigeditor';
import {AdministrationConfigEditorEnum} from "./components/administrationconfigeditorenum";

import { AdministrationJobMethods } from './components/administrationjobmethods';
import { AdministrationJobLog } from './components/administrationjoblog';
import { AdministrationJobRunButton } from './components/administrationjobrunbutton';
import { AdministrationJobScheduleButton } from './components/administrationjobschedulebutton';
import { AdministrationJobKillButton } from './components/administrationjobkillbutton';
import { AdministrationJobTaskRunButton } from './components/administrationjobtaskrunbutton';
import { AdministrationJobRunningList } from './components/administrationjobrunninglist';
import { AdministrationJobFailedList } from './components/administrationjobfailedlist';
import { AdministrationJobCockpit } from './components/administrationjobcockpit';

import {AdministrationGeneralSettings} from "./components/administrationgeneralsettings";
import {AdministrationLanguages} from "./components/administrationlanguages";
import {AdministrationDefaultPreferences} from './components/administrationdefaultpreferences';
import {AdministrationUserAccessLogViewer} from './components/administrationuseraccesslogviewer';
import {AdministrationRateLimiterBlocks} from './components/administrationratelimiterblocks';

import {AdministrationLoginRestriction} from './components/administrationloginrestriction';
import {AdministrationLoginRestrictionIpAddresses} from './components/administrationloginrestrictionipaddresses';
import {AdministrationLoginRestrictionIpAddressesRow} from './components/administrationloginrestrictionipaddressesrow';
import {AdministrationPasswordConfig} from './components/administrationpasswordconfig';
import {AdministrationBlockedUsers} from './components/administrationblockedusers';
import {AdministrationLoginManagement} from './components/administrationloginmanagement';
import {AdministrationLoginMethods} from './components/administrationloginmethods';

import {AdministrationGDPRRetentionManager} from "./components/administrationgdprretentionmanager";
import {AdministrationAssetManager} from "./components/administrationassetmanager";
import {AdministrationMigrateLegacyDoms} from "./components/administrationmigratelegacydoms";
import {WorkbenchModule} from "../workbench/workbench.module";
import {AdministrationBackupManager} from "./components/administrationbackupmanager";
import {AdministrationBackupManagerPreviewModal} from "./components/administrationbackupmanagerpreviewmodal";
import {AdministrationFTSDeleteIndexesModal} from "./components/administrationftsdeleteindexesmodal";
import {AdministrationHealthCircle} from "./components/administrationhealthcircle";

import { AdministrationIpClients } from "./components/administrationipclients";
import { AdministrationApiInspectorMethodIpClients } from './components/administrationapiinspectormethodipclients';
import { AdministrationSpiceCRMLogViewer } from './components/administrationspicecrmlogviewer';

@NgModule({
    imports: [
        CommonModule,
        FormsModule,
        SystemComponents,
        DirectivesModule,
        DragDropModule,
        ObjectComponents,
        ObjectFields,
        WorkbenchModule,
        ReactiveFormsModule
    ],
    declarations: [
        AdministrationAPIInspector,
        AdministrationApiInspectorMethods,
        AdministrationApiInspectorMethodParameters,
        AdministrationAPIInspectorDetails,
        AdministrationapiinspectorMethodResponses,
        AdministrationApiInspectorMethodTest,
        AdministrationAPIInspectorSwaggerModal,
        AdministrationGDPRRetentionManager,
        AdministrationMain,
        AdministrationMenu,
        AdministrationMenuRouteItem,
        AdministrationConfigurator,
        AdministrationJsonSchemaManager,
        AdministrationJsonSchemaCreateModal,
        AdministrationConfiguratorItem,
        AdministrationConfiguratorItemModal,
        AdministrationConfiguratorItemRole,
        AdministrationQuotaManager,
        AdministrationQuotaManagerField,
        AdministrationFTSStatus,
        AdministrationFTSManager,
        AdministrationFTSManagerModuleAdd,
        AdministrationFTSManagerFields,
        AdministrationFTSManagerFieldsList,
        AdministrationFTSManagerDetails,
        AdministrationFTSManagerFieldsAdd,
        AdministrationFTSStats,
        AdministrationSysTrashcanManager,
        AdministrationSysTrashcanRecover,
        AdministrationDictRepairACLRoles,
        AdministrationDictRepairDbColumnsModal,
        AdministrationConfigEditor,
        AdministrationConfigEditorEnum,
        AdministrationJobMethods,
        AdministrationJobLog,
        AdministrationJobRunButton,
        AdministrationJobScheduleButton,
        AdministrationJobKillButton,
        AdministrationJobTaskRunButton,
        AdministrationJobRunningList,
        AdministrationJobFailedList,
        AdministrationJobCockpit,
        AdministrationSystemStats,
        AdministrationSystemCacheViewer,
        AdministrationSystemCacheViewerDetails,
        AdministrationSystemSessionViewer,
        AdministrationSystemSessionViewerDetails,
        AdministrationSystemVersions,
        AdministrationFtsManagerIndexModal,
        AdministrationHomeScreen,
        AdministrationHomeScreenCard,
        AdministrationHomeScreenCardItem,
        AdministrationGeneralSettings,
        AdministrationLanguages,
        AdministrationMigrateLegacyDoms,
        AdministrationDefaultPreferences,
        AdministrationUserAccessLogViewer,
        AdministrationRateLimiterBlocks,
        AdministrationDictRepairConvertDBCharsetModal,
        AdministrationLoginRestriction,
        AdministrationLoginRestrictionIpAddresses,
        AdministrationLoginRestrictionIpAddressesRow,
        AdministrationPasswordConfig,
        AdministrationBlockedUsers,
        AdministrationLoginManagement,
        AdministrationAssetManager,
        AdministrationLoginMethods,
        AdministrationBackupManager,
        AdministrationBackupManagerPreviewModal,
        AdministrationFTSDeleteIndexesModal,
        AdministrationHealthCircle,
        AdministrationIpClients,
        AdministrationApiInspectorMethodIpClients,
        AdministrationSpiceCRMLogViewer
    ]

})
export class AdminComponentsModule {
}
