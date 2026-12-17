/**
 * @module ObjectFields
 */
import {ChangeDetectionStrategy, ChangeDetectorRef, Component, DestroyRef, inject, OnInit} from '@angular/core';
import {Router} from '@angular/router';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {configurationService} from '../../services/configuration.service';
import {geolocation, ResolvedLocationI} from '../../services/geolocation.service';
import {language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';
import {model} from '../../services/model.service';
import {toast} from '../../services/toast.service';
import {view} from '../../services/view.service';
import {fieldGeneric} from './fieldgeneric';

/**
 * an address field that can also be filled from where the device currently is: the button beside it reads the position of the browser and has the backend resolve it into an address
 */
@Component({
    selector: 'field-current-location',
    templateUrl: '../templates/fieldcurrentlocation.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class fieldCurrentLocation extends fieldGeneric implements OnInit {

    private geolocation = inject(geolocation);
    private configuration = inject(configurationService);
    private toast = inject(toast);
    private cdRef = inject(ChangeDetectorRef);
    private destroyRef = inject(DestroyRef);

    /**
     * indicates that the position is being looked up, which the button reports rather than looking unresponsive
     */
    public locating: boolean = false;

    constructor(public model: model, public view: view, public language: language, public metadata: metadata, public router: Router) {
        super(model, view, language, metadata, router);
    }

    public ngOnInit(): void {
        super.ngOnInit();

        // running OnPush, neither an address written onto the record elsewhere nor the switch between
        // displaying and editing comes from this template
        this.subscriptions.add(
            this.model.data$.subscribe(() => this.cdRef.markForCheck())
        );
        this.subscriptions.add(
            this.view.mode$.subscribe(() => this.cdRef.markForCheck())
        );

        // a field configured to determine itself does so as the record is opened, so a dialog that is
        // only there to record where the user currently is needs no press at all. Only on a new record -
        // reopening an existing one would overwrite what it already says
        if (this.fieldconfig.autodetermine && this.model.isNew && !this.value) this.locate();
    }

    /**
     * true while the field can be filled from the device: the browser has to offer a position, which it
     * does only on a secure origin, and the backend has to have a google key to resolve it with
     */
    public get canLocate(): boolean {
        return this.geolocation.canLocate;
    }

    /**
     * true while a place can be searched for by name, which needs the google key the search itself checks
     * for. Without it the field falls back to a plain input, so there is an input either way
     */
    public get canSearch(): boolean {
        return !!this.configuration.getCapabilityConfig('google_api')?.key;
    }

    /**
     * fills the field with the address the device is currently at, reporting rather than staying silent when it cannot be established
     */
    public locate(): void {
        if (this.locating || !this.canLocate) return;

        this.locating = true;

        this.geolocation.currentLocation().pipe(
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(location => {
            this.locating = false;

            if (location?.address) {
                this.value = location.address;
            } else {
                // the user pressed a button and nothing happened otherwise - a refused permission looks the same as a broken field
                this.toast.sendToast(this.language.getLabel('MSG_LOCATION_NOT_FOUND'), 'info');
            }

            this.recordCoordinates(location);

            this.cdRef.detectChanges();
        });
    }

    /**
     * takes the place the user picked out of the search: what google calls it, and where it is
     * @param place the address the autocomplete emitted
     */
    public placeSelected(place: {formatted_address?: string, name?: string, latitude?: number, longitude?: number}): void {
        if (!place) return;

        const address = place.formatted_address ?? place.name;
        if (address) this.value = address;

        this.recordCoordinates({address, latitude: place.latitude, longitude: place.longitude});
    }

    /**
     * writes the coordinates the address was read from onto the record, where the module holds them -
     * a domain that carries a position has a latitude and a longitude beside the name, a plain text
     * field has neither. They are recorded even where no address could be resolved: where the device
     * stood is worth keeping whether or not it could be named
     * @param location
     */
    private recordCoordinates(location: ResolvedLocationI): void {
        if (!location || location.latitude === undefined || location.longitude === undefined) return;

        const fields = {
            [`${this.fieldname}_latitude`]: location.latitude,
            [`${this.fieldname}_longitude`]: location.longitude
        };

        const moduleFields = this.metadata.getModuleFields(this.model.module) ?? {};
        const known = Object.keys(fields).filter(field => !!moduleFields[field]);

        if (known.length > 0) this.model.setFields(Object.fromEntries(known.map(field => [field, fields[field]])));
    }
}
