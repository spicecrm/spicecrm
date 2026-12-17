/**
 * @module ObjectComponents
 */
import { Component, ElementRef, Input, ViewChild, OnInit, ChangeDetectionStrategy } from '@angular/core';
import {
    trigger,
    state,
    style,
    animate,
    transition
} from '@angular/animations';
import {relatedmodels} from '../../services/relatedmodels.service';
import {language} from '../../services/language.service';
import { model } from '../../services/model.service';
import { metadata } from '../../services/metadata.service';

/**
 * the header in the object-related-card
 *
 * displays the header with icon for the module, the title, the count and a open/close trigger, and also an actionset
 */
@Component({
    selector: 'object-related-card-header',
    templateUrl: '../templates/objectrelatedcardheader.html',
    animations: [
        trigger('animateicon', [
            state('open', style({ transform: 'scale(1, 1)' })),
            state('closed', style({ transform: 'scale(1, -1)' })),
            transition('open => closed', [
                animate('.5s'),
            ]),
            transition('closed => open', [
                animate('.5s'),
            ])
        ])
    ],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectRelatedCardHeader implements OnInit {

    /**
     * the component config as key paramater into the component
     */
    @Input() public componentconfig: any = {};

    /**
     * indicates if the panel is open ... this is checked fromt eh vcard to render the content or not
     */
    public isopen: boolean = true;
    public disabled: boolean = true;

    /**
     * the sprite of the icon configured for the panel, the icon of the module is used when none is configured
     */
    public iconSprite: string = 'standard';

    /**
     * Reference to <ng-content></ngcontent>. Is needed in the template.
     */
    // @ViewChild('ngContent', {static:true}) public ngContent: ElementRef;

    constructor( public language: language, public relatedmodels: relatedmodels, public model: model, public metadata: metadata ) { }

    public ngOnInit(): void {
        if (this.componentconfig.icon) this.iconSprite = this.componentconfig.icon.split(':')[0];
        if ( this.componentconfig.collapsed ) {
            // use setTimeout to avoid ExpressionChangedAfterItHasBeenCheckedError
            setTimeout(() => this.isopen = !this.componentconfig.collapsed);
        }
        if (!!this.componentconfig.displaysearch) this.disabled = false;
    }

    /**
     * a getter for the Title to be displayed. This either translates a tilte if set int he config or it renders the module name
     */
    get panelTitle() {
        if ( this.componentconfig.title ) return this.language.getLabel( this.componentconfig.title );
        if ( this.relatedmodels._linkName && this.metadata.fieldDefs[this.relatedmodels.module][this.relatedmodels._linkName] && this.metadata.fieldDefs[this.relatedmodels.module][this.relatedmodels._linkName].vname ) {
            return this.language.getLabel( this.metadata.fieldDefs[this.relatedmodels.module][this.relatedmodels._linkName].vname );
        }
        return this.language.getModuleName( this.module );
    }

    /**
     * a getter to extract the actionset from the componentconfig
     */
    get actionset() {
        return this.componentconfig.actionset;
    }

    /**
     * a getter to extract the module from the componentconfig
     */
    get module() {
        return this.componentconfig.object;
    }

    /**
     * toggle Open or Close the panel
     */
    public toggleOpen(e: MouseEvent) {
        e.stopPropagation();
        this.isopen = !this.isopen;
    }

    /**
     * triggers the reload of the related models service
     */
    public reload() {
        this.relatedmodels.getData();
    }

    /**
     * true if the actions of the panel are shown: the link field is editable and the user may relate records to the parent record or create records of the related module, each action checks its own rights
     */
    get isEditable(): boolean {
        let linkField = this.relatedmodels.linkName != "" ? this.relatedmodels.linkName : this.relatedmodels.relatedModule?.toLowerCase();
        let fieldStatus = this.model.getFieldAccess(linkField);
        if (fieldStatus && fieldStatus <= 2) return false;

        return this.relatedmodels.canAddRelations() || !!this.metadata.checkModuleAcl(this.relatedmodels.relatedModule, 'create');
    }

    set searchTerm(value: string) {

        if (value == this.relatedmodels.searchTerm) return;

        this.relatedmodels.searchTerm = value;
        this.reloadList();
    }

    get searchTerm(): string {
        return this.relatedmodels.searchTerm;
    }

    /**
     * clears the searchterm
     * @private
     */
    public clearSearchTerm() {
        this.searchTerm = '';
    }

    /**
     * reload the model list on 1 second timeout
     * @private
     */
    public reloadList() {
        this.relatedmodels.offset = 0;
        this.relatedmodels.getData();
    }
}
