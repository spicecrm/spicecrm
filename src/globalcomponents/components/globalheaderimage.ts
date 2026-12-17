/**
 * @module GlobalComponents
 */
import {ChangeDetectionStrategy, ChangeDetectorRef, Component, effect, inject} from '@angular/core';
import {configurationService} from '../../services/configuration.service';
import {DomSanitizer, SafeResourceUrl} from '@angular/platform-browser';
import {Subscription} from 'rxjs';
import {SldsService} from '../../services/slds.service';

@Component({
    selector: 'global-header-image',
    templateUrl: '../templates/globalheaderimage.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class GlobalHeaderImage {

    /**
     * Default image url.
     */
   public defaultImageUrl = 'config/headerimage';

    /**
     * Default image url of the dark colour scheme, served from headerimage_dark and falling back to the light file.
     */
   public darkDefaultImageUrl = 'config/headerimagedark';

    /**
     * The URL for the image tag:
     * Either a base64 string from the CRM config (if available) or the default image url.
     */
   public imageUrl: SafeResourceUrl | string = this.defaultImageUrl;

    /**
     * Subscription to configuration service.
     */
   public subscription: Subscription;

    /**
     * tells which colour scheme the application renders in, so the dark variant of the image can be picked
     */
   private slds = inject(SldsService);

    constructor(public sanitizer: DomSanitizer, public cdref: ChangeDetectorRef, public configuration: configurationService) {

        // Set the image url in case there is a CRM config for that:
        if (this.configuration.hasCapabilityConfig('theme')) this.setImageUrl();

        // Update the image url in case the configuration data has changed:
        this.subscription = this.configuration.loaded$.subscribe(loaded => {
                if (loaded) this.setImageUrl();
            }
        );

        // the image follows the colour scheme, an installation can store a variant for dark
        effect(() => {
            this.slds.isDark();
            this.setImageUrl();
        });

    }

    /**
     * Update the image url  an there is a specific header image defined.
     */
   public setImageUrl(): void {
        // Update the image url in case the configuration data has changed an there is a specific header image defined.
        let storedImage = (this.slds.isDark() && this.configuration.getAsset('headerimagedark')) || this.configuration.getAsset('headerimage');

        if(storedImage){
            this.imageUrl = this.sanitizer.bypassSecurityTrustResourceUrl( storedImage );
        } else if (this.configuration.getCapabilityConfig('theme').header_image) {
            this.imageUrl = this.sanitizer.bypassSecurityTrustResourceUrl('data:' + this.configuration.getCapabilityConfig('theme').header_image);
        } else {
            this.imageUrl = this.slds.isDark() ? this.darkDefaultImageUrl : this.defaultImageUrl;
        }

        // detect changes
        // this.cdref.detectChanges();
    }

    /**
     * Unsubscribe from the configuration service when the component is destroyed.
     */
    public ngOnDestroy(): void {
        this.subscription.unsubscribe();
    }

}
