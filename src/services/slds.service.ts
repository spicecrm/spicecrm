/**
 * @module services
 */
import {computed, DestroyRef, inject, Injectable, Signal, signal, WritableSignal} from '@angular/core';

/**
 * the SLDS stylesheets the application can be rendered with
 */
export enum SldsStylesheet {
    slds1 = 'slds1',
    slds2Cosmos = 'slds2.cosmos',
    slds2LightningBlue = 'slds2.lightning-blue'
}

/**
 * the files each stylesheet is built from: the SLDS structure, the SLDS 2 theme layer and the SpiceCRM styles bundle (see angular.json styles) written against that SLDS version
 */
const SLDS_STYLESHEET_FILES: {[stylesheet in SldsStylesheet]: {base: string, theme?: string, themeName: string, spice: string}} = {
    [SldsStylesheet.slds1]: {
        base: 'vendor/sldassets/styles/salesforce-lightning-design-system.min.css',
        themeName: 'slds1',
        spice: 'spicecrm-slds1.css'
    },
    [SldsStylesheet.slds2Cosmos]: {
        base: 'vendor/sldassets/styles/slds2.base.min.css',
        theme: 'vendor/sldassets/styles/slds2.theme.cosmos.min.css',
        themeName: 'cosmos',
        spice: 'spicecrm-slds2.css'
    },
    [SldsStylesheet.slds2LightningBlue]: {
        base: 'vendor/sldassets/styles/slds2.base.min.css',
        theme: 'vendor/sldassets/styles/slds2.theme.lightning-blue.min.css',
        themeName: 'lightning-blue',
        spice: 'spicecrm-slds2.css'
    }
};

/**
 * the colour schemes the application can be rendered in
 */
export enum SldsColorScheme {
    light = 'light',
    dark = 'dark',
    system = 'system'
}

/**
 * the key the configured stylesheet is stored under in the system assets
 */
export const SLDS_STYLESHEET_ASSET = 'sldsstylesheet';

/**
 * the key the chosen colour scheme is stored under in the user preferences
 */
export const SLDS_COLOR_SCHEME_PREFERENCE = 'sldscolorscheme';

/**
 * the prefix of the class SLDS reads the colour scheme from, set on the body element
 */
const COLOR_SCHEME_CLASS_PREFIX = 'slds-color-scheme_';

/**
 * the media query the system colour scheme is read from
 */
const DARK_SCHEME_QUERY = '(prefers-color-scheme: dark)';

/**
 * the key the chosen colour scheme is remembered under, so the login screen and the first render already
 * use it - the user preference it is stored in only arrives once the user is logged in
 */
const COLOR_SCHEME_STORAGE_KEY = 'slds-color-scheme';

/**
 * the id of the link element the entry html files carry for the structure stylesheet
 */
const BASE_LINK_ID = 'sldsStylesheet';

/**
 * the id of the link element that is added for the SLDS 2 theme layer
 */
const THEME_LINK_ID = 'sldsTheme';

/**
 * the id of the link element the entry html files carry for the SpiceCRM styles
 */
const SPICE_LINK_ID = 'spiceStylesheet';

/**
 * the attribute the active theme is published under, so the SpiceCRM styles can vary the few rules that differ between themes without a sheet of their own
 */
const THEME_ATTRIBUTE = 'data-slds-theme';

/**
 * renders the application with one of the SLDS stylesheets
 */
@Injectable({
    providedIn: 'root'
})
export class SldsService {

    /**
     * the stylesheet the application is rendered with
     */
    public stylesheet: WritableSignal<SldsStylesheet> = signal(SldsStylesheet.slds1);

    /**
     * true while the application renders with one of the SLDS 2 stylesheets, for components that need a different template per SLDS version
     */
    public isV2: Signal<boolean> = computed(() => this.stylesheet() != SldsStylesheet.slds1);

    /**
     * the colour scheme the application is rendered in
     */
    public colorScheme: WritableSignal<SldsColorScheme> = signal<SldsColorScheme>(SldsColorScheme.light);

    /**
     * true while the active stylesheet carries dark values for its tokens - only the SLDS 2 Cosmos theme does
     */
    public supportsColorScheme: Signal<boolean> = computed(() => this.stylesheet() == SldsStylesheet.slds2Cosmos);

    /**
     * true while the operating system asks for the dark colour scheme
     */
    private prefersDark: WritableSignal<boolean> = signal<boolean>(window.matchMedia(DARK_SCHEME_QUERY).matches);

    /**
     * true while the application actually renders dark, whether that was chosen or comes from the system
     */
    public isDark: Signal<boolean> = computed(() =>
        this.colorScheme() == SldsColorScheme.dark || (this.colorScheme() == SldsColorScheme.system && this.prefersDark())
    );

    constructor() {
        let query = window.matchMedia(DARK_SCHEME_QUERY);
        let listener = (event: MediaQueryListEvent) => this.prefersDark.set(event.matches);

        query.addEventListener('change', listener);
        inject(DestroyRef).onDestroy(() => query.removeEventListener('change', listener));

        this.applyColorScheme(localStorage.getItem(COLOR_SCHEME_STORAGE_KEY));
    }

    /**
     * renders the application with the given stylesheet, keeping the current one when the name is not a known variant
     * @param stylesheet
     */
    public apply(stylesheet: string): void {
        let files = SLDS_STYLESHEET_FILES[stylesheet as SldsStylesheet];
        if (!files) return;

        let baseLink = document.getElementById(BASE_LINK_ID) as HTMLLinkElement;
        if (!baseLink) return;

        if (!baseLink.getAttribute('href').endsWith(files.base)) this.replaceStylesheet(baseLink, files.base);
        this.applyThemeLayer(files.theme);
        this.applySpiceStyles(files.spice);
        document.documentElement.setAttribute(THEME_ATTRIBUTE, files.themeName);

        this.stylesheet.set(stylesheet as SldsStylesheet);
    }

    /**
     * renders the application in the given colour scheme only when the browser has none stored yet, e.g. the system scheme on the public pages
     * @param colorScheme
     */
    public applyDefaultColorScheme(colorScheme: SldsColorScheme): void {
        if (!localStorage.getItem(COLOR_SCHEME_STORAGE_KEY)) this.applyColorScheme(colorScheme);
    }

    /**
     * renders the application in the given colour scheme, keeping the current one when the name is not a known scheme
     * @param colorScheme
     */
    public applyColorScheme(colorScheme: string): void {
        if (!Object.values(SldsColorScheme).includes(colorScheme as SldsColorScheme)) return;

        for (let scheme of Object.values(SldsColorScheme)) {
            document.body.classList.toggle(COLOR_SCHEME_CLASS_PREFIX + scheme, scheme == colorScheme);
        }

        localStorage.setItem(COLOR_SCHEME_STORAGE_KEY, colorScheme);
        this.colorScheme.set(colorScheme as SldsColorScheme);
    }

    /**
     * points the link element holding the SpiceCRM styles at the bundle written for this SLDS version, keeping the folder the entry html file loads the bundles from
     * @param spice
     */
    private applySpiceStyles(spice: string): void {
        let spiceLink = document.getElementById(SPICE_LINK_ID) as HTMLLinkElement;
        if (!spiceLink) return;

        // resolved against the current sheet, as dev serves the bundles from the root and the production build from app/
        let bundleUrl = new URL(spice, spiceLink.href).href;
        if (spiceLink.href == bundleUrl) return;

        this.replaceStylesheet(spiceLink, bundleUrl);
    }

    /**
     * adds, repoints or removes the link element holding the SLDS 2 theme layer
     * @param theme
     */
    private applyThemeLayer(theme?: string): void {
        let themeLink = document.getElementById(THEME_LINK_ID) as HTMLLinkElement;

        if (!theme) {
            themeLink?.remove();
            return;
        }

        if (!themeLink) {
            themeLink = document.createElement('link');
            themeLink.id = THEME_LINK_ID;
            themeLink.rel = 'stylesheet';
            themeLink.setAttribute('href', theme);
            this.insertStylesheet(themeLink, document.getElementById(BASE_LINK_ID) as HTMLLinkElement);
            return;
        }

        if (themeLink.getAttribute('href') != theme) this.replaceStylesheet(themeLink, theme);
    }

    /**
     * replaces the link element with one loading the given sheet, the current sheet stays applied until the new one has loaded
     * @param link
     * @param href
     */
    private replaceStylesheet(link: HTMLLinkElement, href: string): void {
        let nextLink = link.cloneNode() as HTMLLinkElement;
        nextLink.setAttribute('href', href);
        link.removeAttribute('id');
        this.insertStylesheet(nextLink, link, link);
    }

    /**
     * inserts the link element after the given one and removes the replaced link element once the new sheet has loaded or failed to load
     * @param link
     * @param after
     * @param replacedLink
     */
    private insertStylesheet(link: HTMLLinkElement, after: HTMLLinkElement, replacedLink?: HTMLLinkElement): void {
        // the listeners run in the zone, so the change detection re-measures the layout (e.g. the header height) with the loaded sheet
        link.addEventListener('load', () => replacedLink?.remove(), {once: true});
        link.addEventListener('error', () => replacedLink?.remove(), {once: true});
        after.after(link);
    }
}
