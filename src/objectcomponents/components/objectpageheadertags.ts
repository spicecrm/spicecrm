/**
 * @module ObjectComponents
 */
import {ChangeDetectionStrategy, Component, ElementRef, inject, signal, viewChild} from '@angular/core';
import {Router} from '@angular/router';
import {metadata} from '../../services/metadata.service';
import {model} from '../../services/model.service';
import {language} from '../../services/language.service';
import {toast} from '../../services/toast.service';
import {ListFilterHandoverService} from '../../services/listfilterhandover.service';
import {SystemInputTags} from '../../systemcomponents/components/systeminputtags';

/**
 * renders the tags of a record in the page header: a tag opens the list of the module filtered by it, and in edit mode tags are added and removed with every change saved at once
 */
@Component({
    selector: 'object-page-header-tags',
    templateUrl: '../templates/objectpageheadertags.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectPageHeaderTags {

    /**
     * the record the tags belong to
     */
    public model = inject(model);

    /**
     * the metadata, to check if the module uses tagging
     */
    public metadata = inject(metadata);

    /**
     * the language service, for the toast texts
     */
    public language = inject(language);

    /**
     * the toast service, to report a tag the record already holds
     */
    private toast = inject(toast);

    /**
     * the router, to open the list filtered by a tag
     */
    private router = inject(Router);

    /**
     * hands the tag filter over to the list
     */
    private listFilterHandover = inject(ListFilterHandoverService);

    /**
     * the tag input, to focus it when editing starts and after a tag was added or removed
     */
    private tagInput = viewChild(SystemInputTags);

    /**
     * the element holding the tags and the input, editing ends when the focus leaves it
     */
    private tagContainer = viewChild<ElementRef<HTMLElement>>('tagContainer');

    /**
     * true while the tags are edited
     */
    public isEditing = signal<boolean>(false);

    /**
     * true when the module uses tagging
     */
    public taggingEnabled: boolean = this.metadata.checkTagging(this.model.module);

    /**
     * true when the user may create tags no record holds yet, otherwise only existing tags can be added
     */
    public canCreateTags: boolean = !!this.metadata.checkModuleAcl('Application', 'createtags');

    /**
     * the raw value of the tags field the parsed tags were built from
     */
    private parsedSource: string = null;

    /**
     * the tags parsed from the tags field
     */
    private parsedTags: string[] = [];

    /**
     * the tags of the record, parsed again only when the tags field changed
     */
    get objecttags(): string[] {
        const source = this.model.getField('tags') ?? '';
        if (source !== this.parsedSource) {
            this.parsedSource = source;
            this.parsedTags = this.parseTags(source);
        }
        return this.parsedTags;
    }

    /**
     * true when the user may edit the tags: edit rights and the record itself is not in edit mode
     */
    get canEdit(): boolean {
        return this.model.checkAccess('edit') && !this.model.isEditing;
    }

    /**
     * starts or ends editing the tags, focusing the input when it starts
     */
    public toggleEdit(): void {
        this.isEditing.update(isEditing => !isEditing);
        if (this.isEditing()) this.focusInput();
    }

    /**
     * ends editing the tags
     */
    public closeEdit(): void {
        this.isEditing.set(false);
    }

    /**
     * ends editing when the focus moves to an element outside the tags, e.g. the user clicks elsewhere or tabs out
     * @param event
     */
    public handleFocusOut(event: FocusEvent): void {
        const target = event.relatedTarget as Node;
        if (this.isEditing() && !(target && this.tagContainer()?.nativeElement.contains(target))) this.closeEdit();
    }

    /**
     * adds a tag and saves at once; a tag the record already holds in any spelling is reported instead
     * @param tag
     */
    public addTag(tag: string): void {
        const newTag = tag.trim();
        if (!newTag || this.model.isSaving) return;

        if (this.objecttags.some(existing => existing.toLowerCase() === newTag.toLowerCase())) {
            this.toast.sendToast(this.language.getLabel('LBL_TAG_EXISTS', '', 'short'), 'warning');
            return;
        }

        this.saveTags([...this.objecttags, newTag]);
        this.focusInput();
    }

    /**
     * removes the tag at the given index and saves at once
     * @param index
     */
    public removeByIndex(index: number): void {
        if (this.model.isSaving) return;
        this.saveTags(this.objecttags.filter((_tag, tagIndex) => tagIndex !== index));
        this.focusInput();
    }

    /**
     * focuses the tag input once it is rendered
     */
    private focusInput(): void {
        setTimeout(() => this.tagInput()?.focus());
    }

    /**
     * opens the list of the module filtered by the tag
     * @param tag
     */
    public openTagList(tag: string): void {
        this.listFilterHandover.handOver({module: this.model.module, aggregates: ['tags::' + this.encodeAggregateValue(tag)]});
        this.router.navigate(['/module', this.model.module]);
    }

    /**
     * saves only the tags field, without putting the record into edit mode; restores the previous tags when the save fails
     * @param tags
     */
    private saveTags(tags: string[]): void {
        this.model.startEdit(true, true);
        this.model.setField('tags', JSON.stringify(tags));
        this.model.save().subscribe({error: () => this.model.cancelEdit()});
    }

    /**
     * parses the tags field, an empty list when it holds no valid tag list
     * @param source
     */
    private parseTags(source: string): string[] {
        if (!source) return [];
        try {
            const tags = JSON.parse(source);
            return Array.isArray(tags) ? tags : [];
        } catch (e) {
            return [];
        }
    }

    /**
     * encodes a tag the way the search returns it as aggregate value, base64 of json with non-ASCII characters and slashes escaped like PHP's json_encode, so the list matches it to its tag bucket
     * @param tag
     */
    private encodeAggregateValue(tag: string): string {
        const json = JSON.stringify({key: tag, displayName: tag})
            .replace(/\//g, '\\/')
            .replace(/[\u0080-￿]/g, character => '\\u' + character.charCodeAt(0).toString(16).padStart(4, '0'));
        return btoa(json);
    }
}
