/**
 * @module SystemComponents
 */
import {Component, Output, EventEmitter, ElementRef, Renderer2, Input, ChangeDetectorRef, OnDestroy, Signal, viewChild, ChangeDetectionStrategy, inject} from "@angular/core";
import {SystemDropdownTriggerDirective} from "../../directives/directives/systemdropdowntrigger";
import {backend} from "../../services/backend.service";
import {language} from "../../services/language.service";
import {configurationService} from "../../services/configuration.service";
import {session} from "../../services/session.service";

@Component({
    selector: "system-googleplaces-autocomplete",
    templateUrl: "../templates/systemgoogleplacesautocomplete.html",
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemGooglePlacesAutocomplete implements OnDestroy {
    @Output() public address: EventEmitter<any> = new EventEmitter<any>();
    @Input() public disabled: boolean = false;

    /**
     * what the search field shows, for a consumer that keeps the text itself - a field bound to a record.
     * Seeded without starting a search, so setting it back does not look the term up again
     */
    @Input() public set value(val: string) {
        if ((val ?? '') != this.autocompletesearchterm) this.autocompletesearchterm = val ?? '';
    }

    /**
     * emits what the user typed or picked, so a consumer holding the text follows the field
     */
    @Output() public valueChange: EventEmitter<string> = new EventEmitter<string>();

    /**
     * the trigger of the results dropdown, which renders it outside of the search so that a modal or a
     * scrollable panel around it cannot clip the list of places
     */
    private resultsDropdown: Signal<SystemDropdownTriggerDirective> = viewChild(SystemDropdownTriggerDirective);

    public isenabled: boolean = false;

    /**
     * the place search runs on authenticated backend routes, so it is only offered with a session
     */
    private session = inject(session);
    public autocompletesearchterm: string = '';
    public autocompleteTimeout: any = undefined;
    public autocompleteResults: any[] = [];
    public autocompleteClickListener: any = undefined;
    public displayAutocompleteResults: boolean = false;
    public isSearching: boolean = false;

    constructor(public language: language,
                public backend: backend,
                public configuration: configurationService,
                public elementref: ElementRef,
                public cdRef: ChangeDetectorRef,
                public renderer: Renderer2) {
        let googleAPIConfig = this.configuration.getCapabilityConfig('google_api');
        if (googleAPIConfig.key && googleAPIConfig.key != '' && !!this.session.authData.sessionId) {
            this.isenabled = true;
        }
    }

    get searchterm() {
        return this.autocompletesearchterm;
    }

    set searchterm(value) {
        this.autocompletesearchterm = value;
        this.valueChange.emit(value);

        // set the timeout for the search
        if (this.autocompleteTimeout) {
            window.clearTimeout(this.autocompleteTimeout);
        }
        this.autocompleteTimeout = window.setTimeout(() => this.doAutocomplete(), 500);
    }

    public ngOnDestroy() {
        if (this.autocompleteClickListener) {
            this.autocompleteClickListener();
        }

        // the dropdown lives in the footer while it is open, so it has to come back before the component goes
        this.closeDropdown();
    }

    public onSearchFocus() {
        if (this.autocompletesearchterm.length > 1 && this.autocompleteResults.length > 0) {
            this.openSearchResults();
        }
    }

    public openSearchResults() {
        this.displayAutocompleteResults = true;
        this.openDropdown();
        this.autocompleteClickListener = this.renderer.listen('document', 'click', (event) => this.onClick(event));
        this.cdRef.detectChanges();
    }

    /**
     * hands the results dropdown to its trigger, which moves it out of the search and positions it against the input
     */
    private openDropdown(): void {

        const dropdown = this.resultsDropdown();

        // the search opens its results more than once while the user types, and the trigger moves the dropdown out
        // of the component when it opens it, which it must not do a second time
        if (!dropdown || dropdown.dropDownOpen) return;

        dropdown.setDropdownElement();
        dropdown.open();
    }

    /**
     * takes the results dropdown back into the search
     */
    private closeDropdown(): void {

        const dropdown = this.resultsDropdown();

        if (dropdown?.dropDownOpen) dropdown.close();
    }

    public onClick(event: MouseEvent): void {
        const clickedInside = this.elementref.nativeElement.contains(event.target);
        if (!clickedInside) {
            this.closeSearchResutls();
        }
    }

    public closeSearchResutls() {
        if (this.autocompleteClickListener) {
            this.autocompleteClickListener();
        }
        this.displayAutocompleteResults = false;
        this.closeDropdown();
        this.cdRef.detectChanges();
    }

    public doAutocomplete() {
        if (this.autocompletesearchterm.length > 5) {
            this.isSearching = true;
            const term = encodeURIComponent(this.autocompletesearchterm);

            this.backend.getRequest('channels/google/places/autocomplete/' + term).subscribe((res: any) => {
                    if (res.predictions && res.predictions.length > 0) {
                        this.autocompleteResults = res.predictions;
                        this.openSearchResults();
                        this.isSearching = false;
                    } else {
                        this.autocompleteResults = [];
                        this.closeSearchResutls();
                        this.isSearching = false;
                    }
                },
                error => {
                    this.isSearching = false;
                }
            );
        } else {
            this.closeSearchResutls();
        }
    }

    public getAddressDetail(placeid) {
        this.displayAutocompleteResults = false;
        this.closeDropdown();
        this.autocompletesearchterm = '';
        this.backend.getRequest('channels/google/places/' + placeid).subscribe((res: any) => {
            let address = {
                street: res.address.street,
                street_name: res.address.street_name,
                street_number: res.address.street_number,
                city: res.address.city,
                district: res.address.district,
                postalcode: res.address.postalcode,
                state: res.address.state,
                country: res.address.country,
                latitude: parseFloat(res.address.location.lat),
                longitude: parseFloat(res.address.location.lng),
                // what google itself calls the place and how it writes the address out, for a consumer
                // that records a place as one line rather than in its parts
                formatted_address: res.formatted_address,
                name: res.name
            };
            this.address.emit(address);
            this.autocompletesearchterm = res.formatted_address;
            this.valueChange.emit(res.formatted_address);
            this.cdRef.detectChanges();
        });
    }
}
