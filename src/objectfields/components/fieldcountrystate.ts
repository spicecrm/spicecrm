/**
 * @module ObjectFields
 */

import {Component, Injector, ChangeDetectionStrategy} from '@angular/core';
import {Router} from "@angular/router";
import {model} from "../../services/model.service";
import {view} from "../../services/view.service";
import {language} from "../../services/language.service";
import {metadata} from "../../services/metadata.service";
import {configurationService} from "../../services/configuration.service";
import { fieldGeneric } from './fieldgeneric';

@Component({
    selector: 'field-country-state',
    templateUrl: '../templates/fieldcountrystate.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldCountryState extends fieldGeneric
{
    public states = {};

    constructor(
        public model: model,
        public view: view,
        public language: language,
        public metadata: metadata,
        public router: Router,
        public configuration: configurationService,
        public injector: Injector
    ) {
        super(model, view, language, metadata, router);
    }

    public ngOnInit() {
        super.ngOnInit();
        if ( this.fieldconfig.countryfield )
            this.subscriptions.add(
                this.model.observeFieldChanges( this.fieldconfig.countryfield ).subscribe( ()=> {
                    this.states = this.getStates();
                    this.showInvalidityMessage( this.view.isEditMode() && !this.isValueValid );
                })
            );
        this.view.mode$.subscribe( mode => {
            this.showInvalidityMessage( this.view.isEditMode() && !this.isValueValid );
        });
    }

    /**
     * Get the list of federal states belonging to the country.
     */
    public getStates(): {} {
        let states = {};
        let countries = this.configuration.getData('countries');
        if ( countries ) countries.states.forEach( (state: any) => {
            if ( state.cc === this.country ) states[state.cc+'_'+state.sc] = state.label;
        });
        return states;
    }

    /**
     * Is the value valid?
     * This means: Is the given country state in the list of available states?
     */
    public get isValueValid(): boolean
    {
        return !this.value || !!this.states[this.value];
    }

    /**
     * a getter for the country
     */
    get country() {
        return ( this.fieldconfig.country || this.model.getFieldValue( this.fieldconfig.countryfield ) || undefined );
    }

    /**
     * Shows a invalidity message below the field - or not.
     * @param show Boolean. Show message or not.
     */
    private showInvalidityMessage( show: boolean ) {
        if ( show ) this.model.setFieldMessage('error', this.language.getLabel('LBL_INPUT_INVALID'), this.fieldname, 'validitycheck' );
        else this.model.resetFieldMessages(this.fieldname, 'error', 'validitycheck' );
    }

    /**
     * a setter for the value, sets '' in case there is no value (undefined)
     *
     * @param val the new value
     */
    set value( val: string ) {
        this.model.setField( this.fieldname, val ?? '' );
    }

    /**
     * a getter for the value
     */
    get value() {
        return this.model.getFieldValue(this.fieldname);
    }

}
