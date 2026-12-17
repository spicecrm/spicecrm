/**
 * @module GlobalComponents
 */
import {ChangeDetectionStrategy, Component, ChangeDetectorRef, effect, inject, OnDestroy, AfterViewInit} from '@angular/core';
import { configurationService } from '../../services/configuration.service';
import { DomSanitizer, SafeResourceUrl } from '@angular/platform-browser';
import { Subscription } from 'rxjs';
import {SldsService} from '../../services/slds.service';

@Component({
    selector: 'global-login-image',
    templateUrl: '../templates/globalloginimage.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class GlobalLoginImage implements OnDestroy, AfterViewInit {

    /**
     * The default image url.
     */
   public defaultImageUrl = 'config/loginimage';

    /**
     * The default image url of the dark colour scheme, served from loginimagedark and falling back to the light file.
     */
   public darkDefaultImageUrl = 'config/loginimagedark';

    /**
     * The URL for the image tag:
     * Either a base64 string from the CRM config (if available) or the default image url.
     */
   public imageUrl: SafeResourceUrl | string = this.defaultImageUrl;

    /**
     * Subscription to configuration service.
     */
   public subscriptions: Subscription = new Subscription();

    /**
     * tells which colour scheme the application renders in, so the dark variant of the image can be picked
     */
   private slds = inject(SldsService);

    constructor(public sanitizer: DomSanitizer,public configuration: configurationService,public cdRef: ChangeDetectorRef ) {

        // the image follows the colour scheme, an installation can store a variant for dark
        effect(() => {
            this.slds.isDark();
            this.setImageUrl();
        });
    }

    public ngAfterViewInit(): void {
        // Set the image url in case there is a CRM config for that:
        if ( this.configuration.hasCapabilityConfig('theme') ) this.setImageUrl();

        // Update the image url in case the configuration data has changed:
        this.subscriptions.add(this.configuration.loaded$.subscribe( loaded => { if( loaded) this.setImageUrl();}));
    }

    /**
     * Unsubscribe from the configuration service when the component is destroyed.
     */
    public ngOnDestroy(): void {
        this.subscriptions.unsubscribe();
    }

   public setImageUrl(): void {
        // Update the image url in case the configuration data has changed an there is a specific login image defined.
        let storedImage = (this.slds.isDark() && this.configuration.getAsset('loginimagedark')) || this.configuration.getAsset('loginimage');

        if(storedImage){
            this.imageUrl = this.sanitizer.bypassSecurityTrustResourceUrl( storedImage );
        } else if ( this.configuration.getCapabilityConfig('theme').login_image ) {
            this.imageUrl = this.sanitizer.bypassSecurityTrustResourceUrl( 'data:'+this.configuration.getCapabilityConfig('theme').login_image );
        } else {
            this.imageUrl = this.slds.isDark() ? this.darkDefaultImageUrl : this.defaultImageUrl;
        }
        this.cdRef.detectChanges();
    }

}

