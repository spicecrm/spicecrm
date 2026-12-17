/**
 * @module SystemComponents
 */
import {Component, ComponentRef, computed, inject, output, OutputEmitterRef, Signal, signal, WritableSignal} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {SystemFilterBuilderStartLinkI, SystemFilterBuilderTreeNodeI} from '../interfaces/systemcomponents.interfaces';

/**
 * picks a field of a module reached through one or more links: the link tree on the left, the fields of the selected module on the right
 */
@Component({
    selector: 'system-filter-builder-field-path-modal',
    templateUrl: '../templates/systemfilterbuilderfieldpathmodal.html',
    standalone: false
})
export class SystemFilterBuilderFieldPathModal {

    /**
     * emits the selected field as a path, e.g. parent:Leads::link:Leads:emails::field:name, or null when the dialog was closed without a selection
     */
    public response: OutputEmitterRef<string | null> = output<string | null>();

    /**
     * reference to the modal itself
     */
    public self: ComponentRef<this>;

    /**
     * the module of the filter, the start of the link tree
     */
    public module: WritableSignal<string> = signal<string>('');

    /**
     * the node of the link tree that is selected
     */
    public selectedNode: WritableSignal<SystemFilterBuilderTreeNodeI | null> = signal<SystemFilterBuilderTreeNodeI | null>(null);

    /**
     * true when the dialog was opened for a linked field: its module is fixed and the link tree is not shown
     */
    public isLinkFixed: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the link the dialog was opened for, the tree starts at the module it leads to; null to start at the module of the filter
     */
    public startLink: WritableSignal<SystemFilterBuilderStartLinkI | null> = signal<SystemFilterBuilderStartLinkI | null>(null);

    /**
     * the module the tree starts at: the module of the start link, otherwise the module of the filter
     */
    public treeModule: Signal<string> = computed(() => this.startLink()?.targetModule ?? this.module());

    /**
     * the start module as a list of one, the tree is rendered per entry so another start module creates a new tree
     */
    public treeModules: Signal<string[]> = computed(() => [this.treeModule()]);

    /**
     * the name of the start link as it is shown above the tree
     */
    public startLinkLabel: Signal<string> = computed(() => this.startLink() ? this.language.getFieldDisplayName(this.startLink().module, this.startLink().link) : '');

    /**
     * the name of the selected field of the module of the selected node
     */
    public selectedField: WritableSignal<string> = signal<string>('');

    /**
     * the search term the field list is filtered with
     */
    public searchTerm: WritableSignal<string> = signal<string>('');

    /**
     * the metadata service, holds the fields of the modules
     */
    private metadata = inject(metadata);

    /**
     * the language service
     */
    public language = inject(language);

    /**
     * true when a module reached through a link is selected; the start of the tree only counts when the dialog starts from a link
     */
    public isLinkSelected: Signal<boolean> = computed(() => !!this.selectedNode() && (this.selectedNode().nodeId != 'root' || !!this.startLink()));

    /**
     * the fields of the module of the selected node that match the search term, sorted by name: database and non-db fields, without links, linked and relate fields
     */
    public fields: Signal<{name: string, displayName: string, isNonDb: boolean}[]> = computed(() => {
        if (!this.isLinkSelected()) return [];

        const module = this.selectedNode().module;
        const term = this.searchTerm().trim().toLowerCase();
        return Object.values(this.metadata.getModuleFields(module) ?? {})
            .filter((field: {type?: string}) => !['link', 'linked', 'linkeduser', 'relate'].includes(field.type))
            .map((field: {name: string, source?: string}) => ({name: field.name, displayName: this.language.getFieldDisplayName(module, field.name), isNonDb: field.source == 'non-db'}))
            .filter(field => !term || field.displayName.toLowerCase().includes(term) || field.name.toLowerCase().includes(term))
            .sort((a, b) => a.displayName.toLowerCase().localeCompare(b.displayName.toLowerCase()));
    });

    /**
     * true when a field of a module reached through a link is selected
     */
    public canConfirm: Signal<boolean> = computed(() => this.isLinkSelected() && !!this.selectedField());

    /**
     * starts the dialog from a link: the tree starts at the module the link leads to, or without a tree only the fields of that module are offered
     * @param startLink
     * @param showTree false for a linked field, which leads to exactly one record
     */
    public startFromLink(startLink: SystemFilterBuilderStartLinkI, showTree: boolean): void {
        this.startLink.set(startLink);
        this.isLinkFixed.set(!showTree);
        if (!showTree) this.selectNode({path: 'root:' + startLink.targetModule, module: startLink.targetModule, nodeId: 'root'});
    }

    /**
     * selects a node of the link tree and drops the field selected for the previous one
     * @param node
     */
    public selectNode(node: SystemFilterBuilderTreeNodeI): void {

        this.selectedNode.set(node);
        this.selectedField.set('');
        this.searchTerm.set('');
    }

    /**
     * emits the path to the selected field and closes
     */
    public confirm(): void {
        if (!this.canConfirm()) return;

        const startLink = this.startLink();
        const nodePath = this.selectedNode().path;

        // a tree started at the module of the start link is prefixed with that link, its own start module drops out of the path
        const path = startLink
            ? `parent:${startLink.module}::link:${startLink.module}:${startLink.link}` + nodePath.replace(/^root:[^:]+/, '')
            : nodePath.replace(/^root:/, 'parent:');

        this.response.emit(path + '::field:' + this.selectedField());
        this.self.destroy();
    }

    /**
     * closes without a selection
     */
    public cancel(): void {
        this.response.emit(null);
        this.self.destroy();
    }
}
