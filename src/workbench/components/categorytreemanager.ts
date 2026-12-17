/**
 * @module WorkbenchModule
 */
import {ChangeDetectionStrategy, Component, computed, inject, Injector, signal, Signal, WritableSignal} from '@angular/core';
import {CdkDragDrop, moveItemInArray} from '@angular/cdk/drag-drop';
import {HttpErrorResponse} from '@angular/common/http';
import {modelutilities} from '../../services/modelutilities.service';
import {backend} from '../../services/backend.service';
import {toast} from "../../services/toast.service";
import {configurationService} from "../../services/configuration.service";

import {modal} from '../../services/modal.service';
import {CategoryTreeAddModal} from "./categorytreeaddmodal";
import {CategoryTreeI, CategoryTreeNodeI} from "../interfaces/workbench.interfaces";

declare var moment: any;

/**
 * the number of hierarchy levels the manager renders side by side
 */
const TREE_LEVELS = 4;

/**
 * the date a new node is valid to, far enough out that a node does not expire unless an end date is set on it
 */
const NODE_VALID_TO_DEFAULT = '2099-12-31';

/**
 * workbench screen to maintain the nodes of the category trees on up to four levels
 */
@Component({
    selector: 'category-tree-manager',
    templateUrl: '../templates/categorytreemanager.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class CategoryTreeManager {

    /**
     * indicator that we are loading
     */
    public loading: WritableSignal<boolean> = signal(false);

    /**
     * the active tree
     */
    private _activeTree: WritableSignal<string> = signal(null);

    /**
     * the current tree nodes
     */
    public activeTreeNodes: WritableSignal<CategoryTreeNodeI[]> = signal([]);

    /**
     * the list of category trees
     */
    public categoryTrees: WritableSignal<CategoryTreeI[]> = signal([]);

    /**
     * holds the selected tree nodes on any of the levels
     */
    public selectedTreeNodes: WritableSignal<string[]> = signal(new Array(TREE_LEVELS).fill(null));

    /**
     * the nodes to be rendered on each of the levels, in their sequence
     */
    public levelNodes: Signal<CategoryTreeNodeI[][]> = computed(() => Array.from({length: TREE_LEVELS}, (unused, level) => this.getLevelNodes(level)));

    /**
     * the ids of all nodes that hold at least one child node
     */
    public parentNodeIds: Signal<Set<string>> = computed(() => new Set(this.activeTreeNodes().filter(node => node.deleted == 0 && !!node.parent_id).map(node => node.parent_id)));

    /**
     * the color class to render each node with, keyed by the node id
     */
    public nodeStyles: Signal<Record<string, string>> = computed(() => {
        const styles: Record<string, string> = {};
        for (let node of this.activeTreeNodes()) {
            styles[node.id] = this.getNodeStyle(node);
        }
        return styles;
    });

    /**
     * the backend service handling the requests
     */
    private backend = inject(backend);

    /**
     * the configuration service holding the cached trees
     */
    private config = inject(configurationService);

    /**
     * the model utilities used to generate the node ids
     */
    private utils = inject(modelutilities);

    /**
     * the toast service reporting load and save errors
     */
    private toast = inject(toast);

    /**
     * the modal service opening the node and tree dialogs
     */
    private modal = inject(modal);

    /**
     * the injector passed on to the modals
     */
    private injector = inject(Injector);

    constructor() {
        this.loadTrees();
    }

    /**
     * opens the modal to create a tree and activates the new tree once it was saved
     */
    public addTree(): void {
        this.modal.openStaticModal(CategoryTreeAddModal, true, this.injector).subscribe(modalRef => {
            modalRef.instance.action.subscribe(tree => {
                this.categoryTrees.update(trees => [...trees, tree]);
                this.activeTree = tree.id;
            });
        });
    }

    /**
     * opens the modal to change the name, the add params component and the add params json schema of the active tree
     */
    public editTree(): void {
        this.modal.openStaticModal(CategoryTreeAddModal, true, this.injector).subscribe(modalRef => {
            modalRef.instance.tree = this.categoryTrees().find(tree => tree.id == this.activeTree);

            modalRef.instance.action.subscribe(tree => {
                this.categoryTrees.update(trees => trees.map(existing => existing.id == tree.id ? tree : existing));
            });
        });
    }

    /**
     * opens a modal to allow linking the tree and storing the values in table syscategorytreelinks
     */
    public linkTree() {
        this.modal.openModal('CategoryTreeManagerLinkModal',true, this.injector).subscribe(selectModal => {
            selectModal.instance.activeTreeId = this.activeTree;
            selectModal.instance.addParamsSchema = this.config.getObjectJsonSchemaDefinition(this.activeTreeData?.sysjsonschema_id);
        });

    }

    /**
     * a getter for the active tree
     */
    get activeTree(): string {
        return this._activeTree();
    }

    /**
     * setter for the ative tree - used to also load the tree nodes
     *
     * @param treeid
     */
    set activeTree(treeid: string) {
        this._activeTree.set(treeid);

        this.loadActiveTree();
    }

    /**
     * retrieves the list of trees available
     */
    public loadTrees() {
        this.loading.set(true);
        if (!this.config.getData('select_trees')) {
            this.backend.getRequest('configuration/spiceui/core/categorytrees').subscribe(
                (res: CategoryTreeI[]) => {
                    this.loading.set(false);

                    // this.config.setData('select_trees', res);
                    this.categoryTrees.set(res);

                    if (res.length > 0) {
                        this.activeTree = res[0].id;
                    }
                },
                err => {
                    this.loading.set(false);
                    this.toast.sendToast('Error Loading Data', 'error');
                }
            );
        }
    }

    /**
     * loads the active tree
     */
    public loadActiveTree() {
        this.loading.set(true);
        this.activeTreeNodes.set([]);
        this.selectedTreeNodes.set(new Array(TREE_LEVELS).fill(null));
        this.backend.getRequest(`configuration/spiceui/core/categorytrees/${this.activeTree}/categorytreenodes`, {all: true}).subscribe(
            (treenodes: CategoryTreeNodeI[]) => {
                //  this.config.setData('select_tree', treenodes);
                this.activeTreeNodes.set(treenodes);
                this.loading.set(false);
            },
            err => {
                this.loading.set(false);
                this.toast.sendToast('Error Loading Data', 'error');
            }
        );
    }

    /**
     * returns a color class for the node dpending on status and dates
     *
     * @param node
     */
    private getNodeStyle(node: CategoryTreeNodeI): string {
        // created to be displayed green
        if (node.node_status == 'c') {
            return 'slds-text-color_success';
        }

        // inactive or not in date range to be displayed red
        let now = new moment();
        if (node.node_status == 'i' || now.isBefore(node.valid_from) || now.isAfter(node.valid_to)) {
            return 'slds-text-color_error';
        }

        return '';
    }

    /**
     * returns the nodes of one level, filtered by the node selected on the level above and sorted by their sequence
     *
     * @param level
     */
    private getLevelNodes(level: number): CategoryTreeNodeI[] {
        let parentId = level == 0 ? null : this.selectedTreeNodes()[level - 1];
        if (level > 0 && !parentId) return [];

        return this.activeTreeNodes()
            .filter(node => node.deleted == 0 && (level == 0 ? !node.parent_id : node.parent_id == parentId))
            .sort((a, b) => a.node_sequence - b.node_sequence);
    }

    /**
     * pushes a new array into the node signal so all derived values recompute after nodes were changed in place
     */
    private refreshNodes(): void {
        this.activeTreeNodes.update(nodes => [...nodes]);
    }

    /**
     * writes the given nodes to the backend right away, reporting what the backend answered and reloading the tree
     * when the request fails, so the screen never keeps a change the backend did not accept
     *
     * @param nodes
     */
    private saveNodes(nodes: CategoryTreeNodeI[]): void {
        this.refreshNodes();

        this.backend.postRequest(`configuration/spiceui/core/categorytrees/${this.activeTree}/categorytreenodes`, null, nodes).subscribe({
            error: (error) => {
                this.toast.sendError('MSG_ERROR_SAVING_RECORD', this.saveErrorMessage(error), false);
                console.error(error);
                this.loadActiveTree();
            }
        });
    }

    /**
     * the message the backend reported for a failed save, empty when it sent none, the toast then renders its
     * heading alone
     *
     * @param error
     */
    private saveErrorMessage(error: HttpErrorResponse): string {
        return error?.error?.error?.message ?? '';
    }

    /**
     * set the selected node
     *
     * @param level
     * @param id
     */
    public setSelectedNodeID(level: number, id: string): void {
        if (this.selectedTreeNodes()[level] == id) return;

        this.selectedTreeNodes.update(selected => {
            let updated = [...selected];
            updated[level] = id;

            // reset all higher level
            for (let higherLevel = level + 1; higherLevel < TREE_LEVELS; higherLevel++) {
                updated[higherLevel] = null;
            }

            return updated;
        });
    }

    /**
     * renumbers the nodes of the level the dragged node was dropped on, marking all of them as changed
     *
     * @param event
     */
    public onDrop(event: CdkDragDrop<CategoryTreeNodeI[]>): void {
        let nodes = [...event.container.data];
        moveItemInArray(nodes, event.previousIndex, event.currentIndex);

        nodes.forEach((node, index) => node.node_sequence = index + 1);

        this.saveNodes(nodes);
    }

    /**
     * returns if the add for the level can be enabled
     *
     * @param level
     */
    public addEnabled(level: number): boolean {
        return level == 0 ? !!this.activeTree : !!this.selectedTreeNodes()[level - 1];
    }

    /**
     * edits the node
     *
     * @param node
     */
    public editNode(node: CategoryTreeNodeI): void {
        let upd = {...node};
        this.modal.openModal('CategoryTreeManagerNode').subscribe(modalref => {

            // pass the node
            modalref.instance.node = upd;

            // pass all other nodes
            modalref.instance.nodes = this.getSiblings(node.parent_id);

            // pass a component if set
            modalref.instance.addParamsComponent = this.activeTreeParamsComponent;

            // pass the json schema of the add params if set
            modalref.instance.addParamsSchema = this.config.getObjectJsonSchemaDefinition(this.activeTreeData?.sysjsonschema_id);

            modalref.instance.action.subscribe(add => {
                if (add) {
                    node.node_name = upd.node_name;
                    node.node_description = upd.node_description;
                    node.node_key = upd.node_key;
                    node.selectable = upd.selectable;
                    node.favorite = upd.favorite;
                    node.color = upd.color;
                    node.add_params = upd.add_params;
                    node.valid_from = upd.valid_from;
                    node.valid_to = upd.valid_to;
                    node.node_status = upd.node_status;
                    node.deleted = 0;

                    this.saveNodes([node]);
                }
            })
        })
    }

    /**
     * toggles the favorite flag of the node
     *
     * @param node
     */
    public toggleFavorite(node: CategoryTreeNodeI): void {
        node.favorite = !node.favorite;
        this.saveNodes([node]);
    }

    /**
     * toggles the selectable flag of the node
     *
     * @param node
     */
    public toggleSelectable(node: CategoryTreeNodeI): void {
        node.selectable = !node.selectable;
        this.saveNodes([node]);
    }

    /**
     * deletes a node and all of its children after a confirmation
     *
     * @param node
     */
    public deleteNode(node: CategoryTreeNodeI): void {
        this.modal.confirm('MSG_DELETE_NODE', 'MSG_DELETE_NODE').subscribe(
            answer => {
                if (answer) {
                    node.deleted = 1;
                    this.saveNodes([node, ...this.deleteChildren(node)]);
                }
            }
        )
    }

    /**
     * marks all children of the node as deleted, recursively, and returns every node it touched
     *
     * @param node
     */
    private deleteChildren(node: CategoryTreeNodeI): CategoryTreeNodeI[] {
        let deleted: CategoryTreeNodeI[] = [];

        for (let child of this.activeTreeNodes().filter(n => n.parent_id == node.id && n.deleted == 0)) {
            child.deleted = 1;
            deleted.push(child, ...this.deleteChildren(child));
        }

        return deleted;
    }

    /**
     * the active tree, undefined while none is selected
     */
    private get activeTreeData(): CategoryTreeI | undefined {
        return this.categoryTrees().find(tree => tree.id == this.activeTree);
    }

    /**
     * returns the name of the component rendering the additional parameters of a node of the active tree
     */
    private get activeTreeParamsComponent(): string {
        return this.activeTreeData?.add_params_component;
    }

    /**
     * returns all nodes sharing the given parent, deleted ones included
     *
     * @param parentId
     */
    private getSiblings(parentId: string): CategoryTreeNodeI[] {
        return this.activeTreeNodes().filter(n => (!parentId && !n.parent_id) || (parentId && n.parent_id == parentId));
    }

    /**
     * retrieves the next free node key for the siblings of the given parent
     *
     * @param parentId
     */
    private getNextNumber(parentId: string): number {
        let highest = 0;
        for (let node of this.getSiblings(parentId)) {
            let keyInt = parseInt(node.node_key, 10);
            if (keyInt > highest) highest = keyInt;
        }
        return highest + 1;
    }

    /**
     * retrieves the sequence placing a new node at the end of the siblings of the given parent
     *
     * @param parentId
     */
    private getNextSequence(parentId: string): number {
        let highest = 0;
        for (let node of this.getSiblings(parentId)) {
            if (node.node_sequence > highest) highest = node.node_sequence;
        }
        return highest + 1;
    }

    /**
     * adds a new node on a given level
     *
     * @param level
     */
    public addNode(level: number): void {

        let parentId = level == 0 ? null : this.selectedTreeNodes()[level - 1];

        // get the next number
        let node: CategoryTreeNodeI = {
            id: this.utils.generateGuid(),
            node_name: null,
            node_description: null,
            node_key: `${this.getNextNumber(parentId)}`,
            node_sequence: this.getNextSequence(parentId),
            parent_id: parentId,
            syscategorytree_id: this.activeTree,
            selectable: true,
            node_status: 'c',
            favorite: false,
            valid_to: NODE_VALID_TO_DEFAULT,
            deleted: 0
        }

        this.modal.openModal('CategoryTreeManagerNode').subscribe(modalref => {
            // pass through the node
            modalref.instance.node = node;

            // pass through the other nodes
            modalref.instance.nodes = this.getSiblings(parentId);

            // pass a component if set
            modalref.instance.addParamsComponent = this.activeTreeParamsComponent;

            // pass the json schema of the add params if set
            modalref.instance.addParamsSchema = this.config.getObjectJsonSchemaDefinition(this.activeTreeData?.sysjsonschema_id);

            // wait for the response
            modalref.instance.action.subscribe(add => {
                if (add) {
                    this.activeTreeNodes.update(nodes => [...nodes, node]);
                    this.saveNodes([node]);
                }
            })
        })
    }

}
