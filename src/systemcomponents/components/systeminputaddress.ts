/**
 * @module SystemComponents
 */
import {Component, computed, inject, input} from '@angular/core';
import {ngModelProvider, SystemInputGeneric} from "./systeminputgeneric";
import {SystemAddressI, SystemAddressPartT} from "../interfaces/systemcomponents.interfaces";
import {configurationService} from "../../services/configuration.service";
import {language} from "../../services/language.service";

/**
 * ngModel two way binding component - edits a postal address in its parts like the address field of a record, with the google place search filling in the parts and the coordinates
 */
@Component({
    selector: 'system-input-address',
    templateUrl: '../templates/systeminputaddress.html',
    providers: [ngModelProvider(SystemInputAddress)],
    standalone: false
})
export class SystemInputAddress extends SystemInputGeneric<SystemAddressI> {

    /**
     * when true the street number, suffix, attention, district and state are hidden regardless of the address format of the system
     */
    public compact = input<boolean>(false);

    /**
     * the address as one line in the format of the system, with the names of the country and the state
     */
    public readonly formattedAddress = computed<string>(() => this.formatAddress(this.value() ?? {}));

    /**
     * whether the address holds coordinates
     */
    public readonly isGeocoded = computed<boolean>(() => this.value()?.latitude != null && this.value()?.longitude != null);

    /**
     * the coordinates as text for the title of the geocoding indicator
     */
    public readonly coordinatesText = computed<string>(() => this.isGeocoded() ? `${this.value().latitude}, ${this.value().longitude}` : '');

    /**
     * the address format settings of the system, telling which parts are hidden
     */
    private configurationService = inject(configurationService);

    /**
     * the names of the countries and states
     */
    private language = inject(language);

    /**
     * the parts of the address the system hides, from its address format settings
     */
    public readonly hidden = computed<{[part: string]: boolean}>(() => {
        const format = this.configurationService.getCapabilityConfig('address_format') ?? {};
        const compact = this.compact();

        return {
            street_number: compact || !!format.hidestreetnumber,
            street_number_suffix: compact || !!format.hidenumbersuffix,
            attn: compact || !!format.hideattn,
            district: compact || !!format.hidedistrict,
            state: compact || !!format.hidestate
        };
    });

    /**
     * sets a part of the address; the coordinates are dropped since they no longer belong to the changed address
     * @param part
     * @param partValue
     */
    public setPart(part: SystemAddressPartT, partValue: string): void {
        const {latitude, longitude, ...address} = this.value() ?? {};
        this.updateAddress({...address, [part]: partValue});
    }

    /**
     * takes over the parts and the coordinates of the place picked in the google search
     * @param place
     */
    public placeSelected(place: {street?: string, street_name?: string, street_number?: string, city?: string, district?: string, postalcode?: string, state?: string, country?: string, latitude?: number, longitude?: number}): void {
        const hasNumber = !this.hidden().street_number;

        this.updateAddress({
            ...this.value(),
            street: hasNumber ? place.street_name : place.street,
            street_number: hasNumber ? place.street_number : undefined,
            city: place.city,
            district: place.district,
            postalcode: place.postalcode,
            state: place.state,
            country: place.country,
            latitude: place.latitude,
            longitude: place.longitude
        });
    }

    /**
     * shows the changed address and hands it on, an address without any value is handed on as null
     * @param address
     */
    private updateAddress(address: SystemAddressI): void {
        const isEmpty = Object.values(address).every(part => part === undefined || part === null || part === '');
        this.value.set(address);
        this.onChange(isEmpty ? null : address);
    }

    /**
     * the address as one line: street with number, postal code and city, state, country
     * @param address
     */
    private formatAddress(address: SystemAddressI): string {
        const street = [address.street, address.street_number, address.street_number_suffix].filter(part => !!part).join(' ');
        const city = [address.postalcode, address.city].filter(part => !!part).join(' ');

        return [address.attn, street, city, this.getStateName(address), this.getCountryName(address.country)].filter(part => !!part).join(', ');
    }

    /**
     * the translated name of the country of a country code, the code itself when it is no known country
     * @param countryCode
     */
    private getCountryName(countryCode: string | undefined): string | undefined {
        const country = countryCode ? this.configurationService.getData('countries')?.countries?.find(candidate => candidate.cc == countryCode) : undefined;
        return country ? this.language.getLabel(country.label) : countryCode;
    }

    /**
     * the translated name of the state of the address, the code itself when it is no known state of the country
     * @param address
     */
    private getStateName(address: SystemAddressI): string | undefined {
        const state = address.state ? this.configurationService.getData('countries')?.states?.find(candidate => candidate.cc == address.country && candidate.sc == address.state) : undefined;
        return state ? this.language.getLabel(state.label) : address.state;
    }
}
