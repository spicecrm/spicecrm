/**
 * @module SpiceInstallerModule
 */
import {CommonModule} from "@angular/common";
import {FormsModule}   from "@angular/forms";
import {DirectivesModule} from "../../directives/directives";
import {NgModule} from "@angular/core";
import {RouterModule} from "@angular/router";
import {spiceinstaller} from "./services/spiceinstaller.service";
import {SystemComponents} from "../../systemcomponents/systemcomponents";


import {SpiceInstaller} from "./components/spiceinstaller";
import {SpiceInstallerProgressIndicator} from "./components/spiceinstallerprogressindicator";
import {SpiceInstallerDetailContainer} from "./components/spiceinstallerdetailcontainer";
import {SpiceInstallerSetBackEnd} from "./components/spiceinstallersetbackend";
import {SpiceInstallerDatabase} from "./components/spiceinstallerdatatabase";
import {SpiceInstallerFTS} from "./components/spiceinstallerfts";
import {SpiceInstallerSystemCheck} from "./components/spiceinstallersystemcheck";
import {SpiceInstallerSetPreferences} from "./components/spiceinstallersetpreferences";
import {SpiceInstallerReview} from "./components/spiceinstallerreview";
import {SpiceinstallerMySQLi} from "./components/spiceinstallermysqli";
import {SpiceinstallerPostgreSQL} from "./components/spiceinstallerpgsql";
import {SpiceinstallerOCI8} from "./components/spiceinstalleroci8";
import {SpiceInstallerFirstStartup} from "./components/spiceinstallerfirststartup";
import {SpiceInstallerFirstStartupModal} from "./components/spiceinstallerfirststartupmodal";

@NgModule({
    imports: [
        CommonModule,
        FormsModule,
        DirectivesModule,
        SystemComponents
    ],
    declarations: [
        SpiceInstaller,
        SpiceInstallerProgressIndicator,
        SpiceInstallerDetailContainer,
        SpiceInstallerSetBackEnd,
        SpiceInstallerSystemCheck,
        SpiceInstallerDatabase,
        SpiceinstallerMySQLi,
        SpiceinstallerPostgreSQL,
        SpiceinstallerOCI8,
        SpiceInstallerFTS,
        SpiceInstallerSetPreferences,
        SpiceInstallerReview,
        SpiceInstallerFirstStartup,
        SpiceInstallerFirstStartupModal
    ],
    exports:[
        SpiceInstaller,
        SpiceInstallerFirstStartup
    ],
    providers: [spiceinstaller]
})

export class SpiceInstallerModule {}
