/**
 * @module ModuleSpicePageBuilder
 */
import {
    ChangeDetectionStrategy,
    Component,
    ComponentRef,
    effect,
    inject,
    Type,
    viewChild,
    ViewContainerRef
} from '@angular/core';
import {SpicePageBuilderService} from "../services/spicepagebuilder.service";
import {SelectionI} from "../interfaces/spicepagebuilder.interfaces";
import {SpicePageBuilderElementText} from "./spicepagebuilderelementtext";
import {SpicePageBuilderElementHeading} from "./spicepagebuilderelementheading";
import {SpicePageBuilderElementImage} from "./spicepagebuilderelementimage";
import {SpicePageBuilderElementImageUrl} from "./spicepagebuilderelementimageurl";
import {SpicePageBuilderElementButton} from "./spicepagebuilderelementbutton";
import {SpicePageBuilderElementDivider} from "./spicepagebuilderelementdivider";
import {SpicePageBuilderElementSpacer} from "./spicepagebuilderelementspacer";
import {SpicePageBuilderElementCode} from "./spicepagebuilderelementcode";
import {SpicePageBuilderElementDynamicForm} from "./spicepagebuilderelementdynamicform";
import {SpicePageBuilderElementDynamicFormSubmit} from "./spicepagebuilderelementdynamicformsubmit";
import {SpicePageBuilderElementMobileUpload} from "./spicepagebuilderelementmobileupload";
import {SpicePageBuilderElementRSS} from "./spicepagebuilderelementrss";
import {SpicePageBuilderElementSocial} from "./spicepagebuilderelementsocial";
import {SpicePageBuilderElementSection} from "./spicepagebuilderelementsection";
import {SpicePageBuilderElementColumn} from "./spicepagebuilderelementcolumn";
import {SpicePageBuilderElementBody} from "./spicepagebuilderelementbody";

/**
 * docked properties panel rendering the editor of the block currently selected on the canvas
 */
@Component({
    selector: 'spice-page-builder-inspector',
    templateUrl: '../templates/spicepagebuilderinspector.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SpicePageBuilderInspector {
    /**
     * reference to the page builder service holding the current selection
     */
    public spicePageBuilderService = inject(SpicePageBuilderService);
    /**
     * container the selected block's editor is rendered into
     */
    private editorHost = viewChild('editorHost', {read: ViewContainerRef});
    /**
     * the editor component rendered for each kind of block
     */
    private readonly editors: {[tagName: string]: Type<unknown>} = {
        'text': SpicePageBuilderElementText,
        'heading': SpicePageBuilderElementHeading,
        'image': SpicePageBuilderElementImage,
        'image-url': SpicePageBuilderElementImageUrl,
        'button': SpicePageBuilderElementButton,
        'divider': SpicePageBuilderElementDivider,
        'spacer': SpicePageBuilderElementSpacer,
        'raw': SpicePageBuilderElementCode,
        'dynamic-form': SpicePageBuilderElementDynamicForm,
        'dynamic-form-submit': SpicePageBuilderElementDynamicFormSubmit,
        'mobile-upload': SpicePageBuilderElementMobileUpload,
        'rss': SpicePageBuilderElementRSS,
        'social': SpicePageBuilderElementSocial,
        'section': SpicePageBuilderElementSection,
        'column': SpicePageBuilderElementColumn,
        'body': SpicePageBuilderElementBody
    };
    /**
     * the input each editor takes its element on, where it is not called element
     */
    private readonly editorInputs: {[tagName: string]: string} = {
        'section': 'section',
        'column': 'column',
        'body': 'body'
    };
    /**
     * the editor currently rendered, kept to be destroyed on the next selection
     */
    private editorRef: ComponentRef<unknown>;

    constructor() {
        effect(() => this.renderEditor(this.spicePageBuilderService.selection()));
    }

    /**
     * build the editor of the selected block in the injector it was selected from, so the services
     * its parent section and column provide still resolve
     * @param selection
     */
    private renderEditor(selection: SelectionI): void {

        const host = this.editorHost();

        if (!host) return;

        host.clear();
        this.editorRef = undefined;

        if (!selection || !this.editors[selection.tagName]) return;

        this.editorRef = host.createComponent(this.editors[selection.tagName], {injector: selection.injector});
        this.editorRef.setInput(this.editorInputs[selection.tagName] ?? 'element', selection.element);
        this.editorRef.setInput('isEditMode', true);
    }
}
