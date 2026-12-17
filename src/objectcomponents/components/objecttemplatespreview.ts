/**
 * @module ModuleEmails
 */
import {AfterViewInit, ChangeDetectionStrategy, ChangeDetectorRef, Component, computed, Injector, Input, input, signal} from "@angular/core";
import {DomSanitizer, SafeResourceUrl} from '@angular/platform-browser';
import {backend} from "../../services/backend.service";
import {model} from "../../services/model.service";
import {modal} from "../../services/modal.service";
import {metadata} from "../../services/metadata.service";
import {language} from "../../services/language.service";
import {Subscription} from "rxjs";
import {toast} from "../../services/toast.service";

/**
 * renders a preview for the final parsed body html
 */
@Component({
    selector: 'object-templates-preview',
    templateUrl: "../templates/objecttemplatespreview.html",
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class ObjectTemplatesPreview implements AfterViewInit {
    /**
     * the module the template is written for, a value that is no module (e.g. * for all modules) lets the user pick the preview module
     */
    public previewForBean = input<string>();

    /**
     * view type radio options
     */
    public viewTypeOptions = [
        {
            title: 'LBL_DESKTOP',
            icon: 'desktop',
            value: 'desktop',
            width: 1024
        },
        {
            title: 'LBL_TABLET',
            icon: 'tablet_portrait',
            value: 'tablet',
            width: 768
        },
        {
            title: 'LBL_MOBILE',
            icon: 'phone_portrait',
            value: 'mobile',
            width: 320
        }
    ];
    /**
     * holds the view type
     */
    public viewType: { title: string, icon: string, value: string, width: number } = {
        title: 'LBL_DESKTOP',
        icon: 'desktop',
        value: 'desktop',
        width: 1024
    };

    /**
     * save the component subscriptions
     */
    public subscription: Subscription = new Subscription();
    /**
     * the selected item
     */
    public selectedItem: { id: string, module: string, text: string };
    /**
     * holds the search field placeholder
     */
    public placeholder: string;
    /**
     * holds the parsed html value
     * @private
     */
    public parsedHtml: SafeResourceUrl;
    /**
     * holds the mailbox id
     */
    public mailboxId: string;
    /**
     * holds the mailboxes list
     */
    public mailboxes: any[] = [];

    public html: any;
    /**
     * flag to display mailbox selector
     */
    @Input() public displayMailboxSelector: boolean = false;
    /**
     * holds the body html field name from the parent
     * @private
     */
    @Input() public bodyHtmlField: string = 'body_html';
    /**
     * the module picked for the preview while the template is not bound to a single module
     */
    public selectedModule = signal<string>(undefined);

    /**
     * true while the template is written for all modules and the preview module has to be picked
     */
    public isModuleSelectable = computed(() => !!this.previewForBean() && !this.metadata.getModuleDefs(this.previewForBean()));

    /**
     * the module the preview record is looked up in
     */
    public lookupModule = computed(() => this.isModuleSelectable() ? this.selectedModule() : this.previewForBean());

    constructor(public language: language,
                public backend: backend,
                public metadata: metadata,
                public model: model,
                public modal: modal,
                public toast: toast,
                public sanitizer: DomSanitizer,
                public cdRef: ChangeDetectorRef,
                public injector: Injector) {
    }

    /**
     * subscribe to model data changes
     */
    public ngAfterViewInit() {
        this.subscribeToModelChanges();
        this.getMailboxes();
    }

    /**
     * get mailboxes list
     */
    public getMailboxes() {

        this.backend.getRequest("module/Mailboxes/scope", {scope: 'outbound'}).subscribe(
            (results: any) => {
                this.mailboxes = results.sort((a, b) => a.display.localeCompare(b.display));
                this.cdRef.detectChanges();
            });
    }


    /**
     * destroy the subscriptions
     */
    public ngOnDestroy(): void {
        this.subscription.unsubscribe();
    }

    /**
     * subscribe to model data changes to reset the selected item when the model is changed and to recompile if the html value changed
     * @private
     */
    public subscribeToModelChanges() {
        this.subscription.add(
            this.model.data$.subscribe(() => {
                this.setPlaceholder();
                if (!this.selectedItem || this.selectedItem.module != this.lookupModule()) {
                    this.clearSelectedItem();
                }
            })
        );

    }

    /**
     * set the search placeholder
     */
    public setPlaceholder() {
        this.placeholder = !!this.lookupModule() ? this.language.getModuleCombinedLabel('LBL_SEARCH', this.lookupModule()) : this.language.getLabel('LBL_SEARCH');
        this.cdRef.detectChanges();
    }

    /**
     * sets the module the preview record is looked up in and drops the record picked for the previous module
     * @param module
     */
    public selectModule(module: string): void {
        this.selectedModule.set(module);
        this.clearSelectedItem();
        this.setPlaceholder();
    }

    /**
     * opens a model search modal
     */
    public searchWithModal() {
        const lookupModule = this.lookupModule();
        if (!lookupModule) return;
        this.modal.openModal('ObjectModalModuleLookup').subscribe(selectModal => {
            selectModal.instance.module = lookupModule;
            selectModal.instance.multiselect = false;
            this.subscription.add(
                selectModal.instance.selectedItems.subscribe(items => {
                    if (!items || !items.length) return;
                    this.selectedItem = {
                        id: items[0].id,
                        text: items[0].summary_text,
                        module: lookupModule
                    };
                    this.compileBody();
                })
            );
        });
    }

    /**
     * unselect the selected item if the model has changed
     * @private
     */
    public clearSelectedItem() {
        this.selectedItem = undefined;
        this.parsedHtml = undefined;
        this.cdRef.detectChanges();
    }

    /**
     * parse the body by the spice template compiler
     * @private
     */
    public async compileBody() {

        if (!this.model.id) return;

        const loadingModal = this.modal.await('LBL_PARSING_HTML');
        const body = {
            html: this.model.getField(this.bodyHtmlField),
            field: this.bodyHtmlField,
            stylesheet_id: this.getStylesheetId(),
            language: this.language.currentFieldTranslationLanguage()
        };
        this.backend.postRequest(`module/${this.model.module}/${this.model.id}/livecompile/${this.selectedItem.module}/${this.selectedItem.id}`, {}, body)
            .subscribe({
                next: (data: any) => {
                    if (!data || !data.html) {
                        loadingModal.emit(false);
                        return loadingModal.unsubscribe();
                    }
                    this.parsedHtml = this.sanitizer.bypassSecurityTrustResourceUrl('data:text/html;charset=UTF-8,' + encodeURIComponent(data.html));
                    this.html = data.html;
                    this.cdRef.detectChanges();
                    loadingModal.emit(true);
                    loadingModal.unsubscribe();
                },
            error: () => {
            this.toast.sendToast(this.language.getLabel('ERR_FAILED_TO_EXECUTE'), 'error');
            loadingModal.emit(false);
            loadingModal.unsubscribe();
        }
            });
    }

    /**
     * the stylesheet the preview is compiled with, the selected mailbox's one taking precedence over
     * the stylesheet the record itself carries
     */
    public getStylesheetId(): string {

        const mailboxStylesheetId = !this.mailboxId ? undefined : this.mailboxes.find(mailbox => mailbox.value == this.mailboxId)?.stylesheet;

        if (!!mailboxStylesheetId) return mailboxStylesheetId;

        const stylesheetField = Object.values(this.model.fields).find((field: any) => field.name == 'style' || field.name.endsWith('stylesheet_id')) as {name: string};

        return !stylesheetField ? null : this.model.getField(stylesheetField.name) ?? null;
    }

    /**
     * set the view type
     * @param value
     * @private
     */
    public setViewType(value: string) {
        this.viewType = this.viewTypeOptions.find(type => type.value == value);
    }

    public sendEmail(){
        this.modal.openModal('ObjectTemplateSendTestEmailModal', true, this.injector).subscribe(
            modal => {
                modal.instance.parsedHtml = this.parsedHtml;
                modal.instance.email_body = this.html;
            }
        );
    }
}
