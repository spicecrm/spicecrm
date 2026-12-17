/**
 * @module ObjectFields
 */
import {AfterViewInit, ChangeDetectionStrategy, ChangeDetectorRef, Component, Injector, OnInit} from '@angular/core';
import {DomSanitizer, SafeResourceUrl} from '@angular/platform-browser';
import {fieldGeneric} from "../../../objectfields/components/fieldgeneric";
import {model} from "../../../services/model.service";
import {modal} from "../../../services/modal.service";
import {Router} from "@angular/router";
import {toast} from "../../../services/toast.service";
import {backend} from "../../../services/backend.service";
import {metadata} from "../../../services/metadata.service";
import {language} from "../../../services/language.service";
import {view} from "../../../services/view.service";
import {StylesheetObjI} from "../interfaces/spicepagebuilder.interfaces";

@Component({
    selector: 'field-page-builder',
    templateUrl: '../templates/fieldpagebuilder.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class fieldPageBuilder extends fieldGeneric implements OnInit, AfterViewInit {
    /**
     * holds the spice page builder html code
     * @private
     */
    public parsedHtml: SafeResourceUrl;
    /**
     * holds the iframe height
     * @private
     */
    public iframeHeight: number = 250;
    /**
     * holds the stylesheet data
     */
    public stylesheet: StylesheetObjI;

    constructor(public model: model,
                public view: view,
                public language: language,
                public metadata: metadata,
                public backend: backend,
                public toast: toast,
                public router: Router,
                public injector: Injector,
                public modal: modal,
                public cdRef: ChangeDetectorRef,
                public sanitizer: DomSanitizer) {
        super(model, view, language, metadata, router);
    }

    /**
     * return the page builder json field name
     */
    get bodySPBFieldName(): string {
        return this.fieldconfig.bodySPBField ?? 'body_spb';
    }

    /**
     * set iframe height
     */
    public ngOnInit() {
        super.ngOnInit();
        this.setIframeHeight();
    }

    /**
     * set the html value and subscribe to model data change
     */
    public ngAfterViewInit() {
        super.ngAfterViewInit();
        this.loadStylesheetData().then(() => {
            this.setHtmlValue();
            this.modelChangesSubscriber();
        });
    }

    /**
     * sets the edit mode on the view and the model into editmode itself
     */
    public setEditMode() {
        this.model.startEdit();
        this.view.setEditMode();
        this.cdRef.detectChanges();
    }

    /**
     * subscribe to model data changes
     * @private
     */
    public modelChangesSubscriber() {
        this.subscriptions.add(
            this.model.data$.subscribe(() =>
                this.setHtmlValue()
            )
        );
        this.subscriptions.add(
            this.view.mode$.subscribe(() =>
                this.cdRef.detectChanges()
            )
        );
    }

    /**
     * set parsed html value
     * @private
     */
    public setHtmlValue() {
        if (!this.value) return;
        const htmlDocument = !this.stylesheet?.content ? this.value : this.value
            .replace('</head>', `<style>${this.stylesheet.content}</style></head>`);
        this.parsedHtml = this.sanitizer.bypassSecurityTrustResourceUrl('data:text/html;charset=UTF-8,' + encodeURIComponent(htmlDocument));
        this.cdRef.detectChanges();
    }

    /**
     * set the iframe initial height
     * @private
     */
    public setIframeHeight() {
        const height = parseInt(this.fieldconfig.initialHeight, 10);
        if (!height || isNaN(height)) return;
        this.iframeHeight = height;
    }

    /**
     * set the page builder field value
     * @param val
     */
    public onPageBuilderChange(val) {

        const fields = {
            [this.bodySPBFieldName]: val.obj,
            [this.fieldname]: val.html
        };

        // an imported email brings its own stylesheet - point the record at it so it is saved with
        // the template and applied to the builder right away
        const stylesheetFieldName = this.getStylesheetFieldName();

        if (!!val.stylesheetId && !!stylesheetFieldName) {
            fields[stylesheetFieldName] = val.stylesheetId;
        }

        this.model.setFields(fields);
        this.model.setField(this.fieldname, val.html);

        if (!!val.stylesheetId && !!stylesheetFieldName) {
            this.loadStylesheetData().then(() => this.cdRef.detectChanges());
        }
    }

    /**
     * name of the field holding the record's html stylesheet id, if the module has one
     */
    public getStylesheetFieldName(): string {
        const field = Object.values(this.model.fields).find(f => f.name == 'style' || f.name.endsWith('stylesheet_id'));
        return field?.name;
    }

    /**
     * load css stylesheet and wrap it with a prefix with less library
     */
    public async loadStylesheetData(): Promise<void> {

        const stylesheetFieldName = this.getStylesheetFieldName();

        if (!stylesheetFieldName) return Promise.resolve();

        this.stylesheet = {
            fieldName: stylesheetFieldName,
            id: this.model.getField(stylesheetFieldName)
        };

        let styleContent = !!this.stylesheet.id ? this.metadata.getHtmlStylesheetCode(this.stylesheet.id) : '';

        if (!styleContent) return Promise.resolve();

        await import('less');

        return less.render(`.spice-page-builder-${this.stylesheet.id} {${this.scopeStylesheet(styleContent)}}`).then(res => {
            this.stylesheet.content = styleContent;
            this.stylesheet.contentResourceUrl = 'data:text/css;base64,' + btoa(res.css);
            this.stylesheet.contentSafeResourceUrl = this.sanitizer.bypassSecurityTrustResourceUrl(this.stylesheet.contentResourceUrl);
        }).catch(error => {
            // a stylesheet the less compiler rejects must not take the whole field down with it -
            // the value still has to render, just without the record's styling
            console.error(`page builder: stylesheet ${this.stylesheet.id} could not be compiled`, error);
            this.stylesheet.content = undefined;
        });
    }

    /**
     * prepare a stylesheet to be nested under the builder's scope class: page level selectors become
     * the canvas itself and imports are dropped, so nothing in it can reach the rest of the app
     * @param styleContent
     */
    private scopeStylesheet(styleContent: string): string {

        return styleContent
            // an import would be pulled in at the top level, outside the scope the rest is nested in
            .replace(/@import[^;]+;/g, '')
            // html, body and :root describe the page the email is rendered as, which here is the canvas
            .replace(/(^|[{},])(\s*)(html|body|:root)\b/g, '$1$2&');
    }
}
