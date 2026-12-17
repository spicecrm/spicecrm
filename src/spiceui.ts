/**
 * @module SpiceUI
 */
import {BrowserModule, platformBrowser, Title} from "@angular/platform-browser";
import {BrowserAnimationsModule} from "@angular/platform-browser/animations";
import {environment} from 'environments/environment';
import {
  NgModule,
  Component,
  Renderer2,
  enableProdMode, ViewChild,
  provideZoneChangeDetection, inject,
  ChangeDetectionStrategy
} from "@angular/core";
import {FormsModule} from "@angular/forms";
import {RouterModule, Routes, UrlMatchResult, UrlSegment} from "@angular/router";
import {LocationStrategy, HashLocationStrategy} from "@angular/common";
import {provideHttpClient, withXhr} from "@angular/common/http";

// spicecrm generic modules
import {SystemComponents} from "./systemcomponents/systemcomponents";
import {GlobalComponents} from "./globalcomponents/globalcomponents";
import {ObjectComponents} from "./objectcomponents/objectcomponents";

// various services we need on global app level
import {GlobalHeader} from "./globalcomponents/components/globalheader";
import {SpiceInstallerModule} from "./include/spiceinstaller/spiceinstallermodule";
import {ModuleTOTPAuthentication} from "./include/totpauthentication/moduletotpauthentication";
import {ModuleSpiceDiagrams} from "./include/spicediagrams/modulespicediagrams";
import {configurationService} from "./services/configuration.service";
import {appRoutes} from "./approutes";
import {lazyModules} from "virtual:spice-lazy-modules";

// declarations for TS
/**
 * @ignore
 */
declare var moment: any;
declare global {
    interface Date {
        format(format): string;
    }
}

moment.defaultFormat = "YYYY-MM-DD HH:mm:ss";

/**
 * the bootstrap target from the meta tag of the html page; a dev server serves only one page, so there it can also be passed as ?bootstrap=
 */
const bootstrap = (document.querySelector('meta[name="bootstrap"]') as HTMLMetaElement)?.content
    ?? (!environment.production ? new URLSearchParams(location.search).get('bootstrap') ?? undefined : undefined);

/**
 * gives the page the root element of the bootstrapped module when the page was written for another one, i.e. the dev page bootstrapped via ?bootstrap=
 * @param selector
 */
function ensureRootElement(selector: string): void {
    if (document.querySelector(selector)) return;
    document.querySelector('spicecrm')?.replaceWith(document.createElement(selector));
}

/**
 * resolves a lazy ngModule file registered in the system dynamic module registry by its full path
 * @param path
 */
function resolveLazyModule(path: string): () => Promise<any> {

    if (!lazyModules[path]) {
        throw new Error(`no lazy module file registered for path ${path}`);
    }
    return lazyModules[path];
}

/**
 * the main component that gets bootstrapped withthe main module
 */
@Component({
    selector: "spicecrm",
    template: `
        @if (configuration.data.startupMode === 'install') {
            <spice-installer-first-startup/>
        } @else {
            <global-header></global-header>
            <div [ngStyle]='outletstyle'>
                <router-outlet></router-outlet>
                <system-navigation-manager></system-navigation-manager>
            </div>
        }
        <global-footer></global-footer>
    `,
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SpiceUI {
    /**
     * reference to the module menu item
     */
    @ViewChild(GlobalHeader) public globalHeader: GlobalHeader;

    public configuration = inject(configurationService);

    constructor(public render: Renderer2) {
        // stop just dropping files on the app
        this.render.listen('window', 'dragover', e => {
            e.preventDefault();
            e.dataTransfer.effectAllowed = "none";
            e.dataTransfer.dropEffect = "none";
        });
        this.render.listen('window', 'drop', e => {
            e.preventDefault();
        });
    }

    /**
     * sets the top margin the headers that is set static requires
     */
    get outletstyle() {
        const headerHeight = (this.globalHeader ? this.globalHeader.headerHeight : 0);
        return {
            'margin-top': headerHeight + 'px',
            'height': `calc(100vh - ${headerHeight}px)`
        };
    }
}

/**
 * the main module
 */
@NgModule({
    imports: [
        BrowserModule,
        BrowserAnimationsModule,
        FormsModule,
        SystemComponents,
        GlobalComponents,
        ObjectComponents,
        ModuleTOTPAuthentication,
        SpiceInstallerModule,
        RouterModule.forRoot(appRoutes),
        ModuleSpiceDiagrams
    ],
    declarations: [SpiceUI],
    bootstrap: [SpiceUI],
    providers: [

        {provide: LocationStrategy, useClass: HashLocationStrategy},
        Title,
        // Angular 22 defaults to fetch, which reports no upload progress and hides large response bodies in DevTools
        provideHttpClient(withXhr()),
    ]
})
export class SpiceUIModule {
}

/**
 * sets the prod mode. this reduces angular unnecessary checks in prod mode
 */
if (environment.production) {
    enableProdMode();
    // console.log('production mode enabled');
}

/**
 * browser detection .. IE is not supported
 */
declare global {
    interface Document {
        documentMode?: any;
    }
}
if (/*@cc_on!@*/false || !!document.documentMode) {
    document.getElementsByClassName("loaderspinner")[0].setAttribute('style', 'display:none');
    document.getElementById('loadstatus').innerHTML = '';
    document.getElementById('loadermessage').innerHTML = 'Internet Explorer is not supported. Please use a supported Browser like Chrome, Safari, Edge, etc.';
} else {
    document.getElementById('loadstatus').innerHTML = '...preparing..';
    // ToDo: Prep for Angular 9 - ZoneEventCoalsecing - to be tried for reduced change detection cycles
    // platformBrowserDynamic().bootstrapModule(SpiceUIModule, { ngZoneEventCoalescing: true });

    switch (bootstrap) {
        case 'gsuite':
            resolveLazyModule('extensions/include/gsuite/gsuite')()
                .then(m => platformBrowser().bootstrapModule(m.ModuleGSuite, {applicationProviders: [provideZoneChangeDetection()]}))
                .catch(error => console.error(error));
            break;
        case 'outlook':
            window['Office'].onReady()
                .then(() => resolveLazyModule('extensions/include/outlook/outlook')())
                .then(m => platformBrowser().bootstrapModule(m.Outlook, {applicationProviders: [provideZoneChangeDetection()]}))
                .catch(error => console.error(error));
            break;
        case 'landingpages':
            ensureRootElement('landingpages');
            resolveLazyModule('extensions/modules/landingpages/landingpagecomponents')()
                .then(m => platformBrowser().bootstrapModule(m.LandingPageComponents, {applicationProviders: [provideZoneChangeDetection()]}))
                .catch(error => console.error(error));
            break;
        default:
            platformBrowser().bootstrapModule(SpiceUIModule, {applicationProviders: [provideZoneChangeDetection()]}).catch(error => console.error(error));
            break;
    }
}

/**
 * a handler for using an existing window if a link is clicked e.g. in an email so SpiceCRM is not started for a second time but the existing one navigates properly to the requested ressource
 */
window.name = 'SpiceCRM';
(() => {
    if (window.hasOwnProperty('BroadcastChannel')) { // Does the browser know the Broadcast API?
        let bc = new BroadcastChannel('spiceCRM_channel');
        bc.onmessage = e => {
            if (e.data.url && e.data.url.startsWith(window.location.origin + window.location.pathname)) {
                window.location = e.data.url;
                bc.postMessage({urlReceived: true});
            }
        };
    }
})();
