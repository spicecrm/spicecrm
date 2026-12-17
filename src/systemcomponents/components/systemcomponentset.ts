/**
 * @module SystemComponents
 */
import {Component, Input, OnChanges, ChangeDetectionStrategy, inject} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {layout} from '../../services/layout.service';
import {SystemComponentSetAttributesI} from '../interfaces/systemcomponents.interfaces';

/**
 * renders a dynamic componentset
 */
@Component({
    selector: 'system-componentset',
    templateUrl: '../templates/systemcomponentset.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemComponentSet implements OnChanges {
    /**
     * the componentset
     */
    @Input() public componentset: string = '';

    /**
     * the rendered componentset
     */
    public _componentset: string = '';

    /**
     * the array with the list of components to be rendered
     */
    public components: any[] = [];

    /**
     * the attributes set on each rendered component by componentset item id, the component learns which item it is rendered from
     */
    public componentAttributes: Record<string, SystemComponentSetAttributesI> = {};

    /**
     * tells the screen size category, components configured with hideOnMobile are left out on a small screen
     */
    private layout = inject(layout);

    constructor(public metadata: metadata) {
    }

    /**
     *
     */
    public ngOnChanges() {
        this.renderComnponentset();
    }

    /**
     * redetermins the compponetes and rerenders the componentset
     */
    public renderComnponentset() {
        if (this.componentset != this._componentset) {
            if (this.componentset) {
                const isSmall = this.layout.screenwidth == 'small';
                this.components = this.metadata.getComponentSetObjects(this.componentset).filter(component => !(isSmall && component.componentconfig?.hideOnMobile));
            } else {
                this.components = [];
            }
            this.componentAttributes = Object.fromEntries(this.components.map(component => [component.id, {componentsetitemid: component.id}]));

            // keep the componentset we have rendered in teh object so to onyl reredner on change
            this._componentset = this.componentset;
        }
    }
}
