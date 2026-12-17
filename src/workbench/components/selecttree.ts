/**
 * @module WorkbenchModule
 */
import {
  Component,
  ChangeDetectionStrategy
} from '@angular/core';
import {modelutilities} from '../../services/modelutilities.service';
import {backend} from '../../services/backend.service';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {toast} from "../../services/toast.service";
import {configurationService} from "../../services/configuration.service";

import { modal } from '../../services/modal.service';
import {SelectTreeAddDialog} from "./selecttreeadddialog";

@Component({
    templateUrl: '../templates/selecttree.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SelectTreeComponent {
    currentSelectTree: string = '';

    category_tree = [];
    levels = [];
    max_levels = 4;
    loading = true;
    selected_categorys = [];
    edit_category: any = null;
    service_queues = [];
    trees = [];

    constructor(
        public backend: backend,
        public metadata: metadata,
        public language: language,
        public config: configurationService,
        public utils: modelutilities,
        public toast: toast,
        public modalservice: modal
    ) {
        this.loadTrees(true);
    }


    public addTree() {
        this.modalservice.openModal('SelectTreeAddDialog').subscribe( modal => {
            modal.instance.tree$.subscribe( event => { this.updateTree(event); });
        });
    }

    public updateTree(e) {
        this.loadTrees();
        this.currentSelectTree = e.id;
        this.loadSelectTree(this.currentSelectTree);
    }


    public loadTrees(selectloadfirst = false) {
        if( !this.config.getData('select_trees')) {
            this.backend.getRequest('configuration/spiceui/core/selecttree/trees').subscribe(
                (res: any) => {
                    // this.config.setData('select_trees', res);
                    this.trees = res;

                    if(selectloadfirst) {
                        if(this.trees.length > 0) {
                            this.currentSelectTree = this.trees[0].id;
                            this.loadSelectTree(this.currentSelectTree);
                        }else {
                            this.loading = false;
                        }
                    }
                }
            );
        }
    }

    public loadSelectTree(currentSelectTree) {

        this.edit_category = null;

        this.backend.getRequest('configuration/spiceui/core/selecttree/tree/'+ currentSelectTree).subscribe(
            (res: any) => {
                this.config.setData('select_tree', res);
                this.initializeTree(res);
            }
        );
    }



    public initializeTree(tree) {
        this.category_tree = tree;





        // getting max levels...

        for(let i = 0; i < this.max_levels; i++) {
            this.levels[i] = [];
        }
        this.levels[0] = this.category_tree;
        this.loading = false;
    }


    public resetLevels(start_lvl = 0) {
        for(let lvl = start_lvl; lvl < this.max_levels; lvl++) {
            this.levels[lvl] = [];
        }
        this.selected_categorys.splice(start_lvl,this.max_levels - start_lvl);
    }

    /**
     * triggered on mouseenter, selects a category to go deeper
     */
    public select(cat) {
        this.selected_categorys[cat.level] = cat;
        if(cat.childs) {
            this.levels[cat.level + 1] = cat.childs;
            this.resetLevels(cat.level + 2);
        }else {
            this.resetLevels(cat.level+1);
        }
    }

    public addCategory(parent = null) {
        let cat = {
            id: this.utils.generateGuid(),
            name: 'new Field...',
            keyname: null,
            parent_id: null,
            tree: this.currentSelectTree,
            selectable: 0,
            favorite: 0,
            level: 0,
        };

        if( parent ) {
            if( !parent.childs ) {
                parent.childs = [];
            }
            cat.parent_id = parent.id;
            cat.level = parent.level + 1;
            if( cat.level > this.max_levels ) {
                this.max_levels = cat.level;
            }
            parent.childs.push(cat);
            this.levels[parent.level + 1] = parent.childs;
        }else {
            this.category_tree.push(cat);
            this.levels[0] = this.category_tree;
        }

        this.select(cat);
        this.edit(cat);
    }

    public removeCategory(cat) {
        if( cat.childs ) {
            let r = confirm('Are you sure you want to delete this Category? There are '+cat.childs.length+' Subcategories which will be get deleted too!');
            if( !r ) {
                return false;
            }
        }

        if(cat == this.edit_category ) {
            this.edit_category = null;
        }

        let i = 0;
        for(let c of this.category_tree)
        {

            if( c == cat ) {
                this.category_tree.splice(i,1);
                return true;
            }

            searchThroughTree(c, cat);
            i++;
        }

        function searchThroughTree(current, searched) {
            if(current.childs) {
                for(let i = 0; i < current.childs.length; i++) {
                    if(current.childs[i] == searched) {
                        current.childs.splice(i,1);
                        return true;
                    }
                    searchThroughTree(current.childs[i], searched);
                }
            }
            return false;
        }
    }
    public edit(cat) {
        this.selected_categorys[cat.level] = cat;
        this.edit_category = cat;
    }

    public save() {
        this.backend.postRequest('configuration/spiceui/core/selecttree/tree', null, this.category_tree).subscribe(
            (success) => {
                this.config.reloadTaskData('select_tree');
                this.toast.sendToast('changes saved');
            },
            (error) => {
                this.toast.sendAlert('saving failed!');
                console.error(error);
            }
        );
    }

    public isCategorySelected(cat): boolean {
        for(let c of this.selected_categorys)
        {
            if( c.id == cat.id ) {
                return true;
            }
        }
        return false;
    }
}
