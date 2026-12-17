/**
 * @module WorkbenchModule
 */
import {
  Component, Injector, OnInit,
  ChangeDetectionStrategy
} from '@angular/core';
import {modal} from '../../services/modal.service';
import {dictionarymanager} from '../services/dictionarymanager.service';
import {language} from "../../services/language.service";

/**
 * renders a modal to select the type of the relationship
 */
@Component({
    selector: 'dictionary-manager-relationship-add',
    templateUrl: '../templates/dictionarymanagerrelationshipadd.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class DictionaryManagerRelationshipAdd implements OnInit{

    /**
     * reference to the modal window
     *
     * @private
     */
    public self: any;

    /**
     * the type of the relationship
     * @private
     */
    public selectedType: string;

    /**
     * the id of the related dictionaryitem
     *
     * @private
     */
    public related_id: string;

    /**
     * the selectable related ids based on the type module
     * @private
     */
    public related_ids: any[] = [];

    /**
     * the scope
     *
     * @private
     */
    private _scope: 'c' | 'g';

    /**
     * version of the relationship
     */
    public version: string = ''

    /**
     * package of the relationship
     */
    public package: string = ''

    constructor(public dictionarymanager: dictionarymanager, public language: language, public modal: modal, public injector: Injector) {


    }

    public ngOnInit() {
        this.related_ids = this.dictionarymanager.dictionarydefinitions.filter(d => d.sysdictionary_type == 'module').sort((a, b) => a.name.localeCompare(b.name));
        this._scope = this.dictionarymanager.currentDictionaryScope;

        if(this._scope == 'g'){
            let currentDefinition = this.dictionarymanager.dictionarydefinitions.find(d => d.id == this.dictionarymanager.currentDictionaryDefinition);
            this.package = currentDefinition.package;
            this.version = currentDefinition.version;
        }
    }

    get relationshipTypes(){
        return this.dictionarymanager.dictionaryrelationshiptypes.sort((a, b) => this.language.getLabel(a.label).localeCompare(this.language.getLabel(b.label)));
    }

    get scope(){
        return this._scope;
    }

    set scope(scope){
        this._scope = scope;
        if(scope == 'c') {
            this.package = undefined;
            this.version = undefined;
        } else {
            let currentDefinition = this.dictionarymanager.dictionarydefinitions.find(d => d.id == this.dictionarymanager.currentDictionaryDefinition);
            this.package = currentDefinition.package;
            this.version = currentDefinition.version;
        }
    }

    /**
     * closes the modal
     *
     * @private
     */
    public close() {
        this.self.destroy();
    }

    /**
     * continues adding the relationship
     *
     * @private
     */
    public add() {
        let relType = this.dictionarymanager.dictionaryrelationshiptypes.find(rt => rt.id == this.selectedType);
        this.modal.openModal(relType.component_add, true, this.injector).subscribe(modalRef => {
            modalRef.instance.relationship.scope = this.scope;
            modalRef.instance.type = relType;
            modalRef.instance.relationship.version = this.version;
            modalRef.instance.relationship.package = this.package;
        });
        this.close();
    }
}
