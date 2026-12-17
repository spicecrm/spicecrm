/**
 * @module AdminComponentsModule
 */
import {
  Component,
  ViewChild,
  ViewContainerRef,
  ElementRef, OnDestroy, AfterViewInit, Injector,
  ChangeDetectionStrategy, signal, inject, DestroyRef
} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {filter} from 'rxjs/operators';
import {Router} from '@angular/router';
import {metadata} from '../../services/metadata.service';
import {navigation} from '../../services/navigation.service';
import {language} from '../../services/language.service';
import {navigationtab} from '../../services/navigationtab.service';
import {session} from '../../services/session.service';
import {broadcast} from '../../services/broadcast.service';
import {administration} from '../services/administration.service';
import {WorkbenchService} from "../../workbench/services/workbench.service";
import {AdministrationNavigationComponentI} from "../interfaces/admincomponents.interfaces";

/**
 * administration main screen with the admin menu and the opened admin component, shows the no access illustration when the session has no access to the administration
 */
@Component({
    selector: 'administration-main',
    templateUrl: '../templates/administrationmain.html',
    providers: [administration, WorkbenchService],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class AdministrationMain implements AfterViewInit {

    /**
     * the right hand side container that is populated dynamically
     */
    @ViewChild('admincontentcontainer', {
        read: ViewContainerRef,
        static: true
    }) public admincontentcontainer: ViewContainerRef;

    /**
     * the currently opened and renders Object
     */
    public admincontentObject: any = null;

    /**
     * the readme of the opened admin component, empty if it has none
     */
    public readme = signal<string>('');

    /**
     * true while the readme panel is shown over the admin component
     */
    public isReadmeOpen = signal<boolean>(false);

    /**
     * true when the session has access to the administration, updated when the load tasks are reloaded, e.g. after a relogin switched the session back to regular user
     */
    public hasAccess = signal<boolean>(false);

    /**
     * the current user session
     */
    private session = inject(session);

    /**
     * the app wide event bus
     */
    private broadcast = inject(broadcast);

    /**
     * the destroy ref to clean up the broadcast subscription
     */
    private destroyRef = inject(DestroyRef);

    constructor(
        public administration: administration,
        public metadata: metadata,
        public language: language,
        public navigation: navigation,
        public injector: Injector,
        public navigationtab: navigationtab,
    ) {
        this.navigationtab.setTabInfo({
            displayname: this.language.getLabel('LBL_ADMINISTRATION'),
            displayicon: 'settings'
        });

        this.setHasAccess();
        this.broadcast.message$.pipe(
            filter(message => message.messagetype === 'loader.reloaded'),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(() => this.setHasAccess());
    }

    /**
     * sets whether the session is admin or has acl access to the administration
     */
    private setHasAccess(): void {
        this.hasAccess.set(!!this.session.authData.admin || !!this.metadata.checkModuleAcl('Administration'));
    }

    /**
     * render the default home screen after view init
     */
    public ngAfterViewInit(): void {
        this.administration.admincomponent$.subscribe(admincomponent => {
            this.openContent(admincomponent);
        });

    }

    /**
     * returns the width for the menu bar
     */
    get menuWidth(){
        return {
            'width': this.administration.minimized ? '40px' : '220px',
            'min-width': this.administration.minimized ? '40px' : '220px',
        }
    }

    /**
     * toggles the readme panel
     */
    public toggleReadme(): void {
        this.isReadmeOpen.update(isOpen => !isOpen);
    }

    /**
     * renders the given admin component in the content area and closes the readme panel
     * @param admincomponent
     */
    public openContent(admincomponent: AdministrationNavigationComponentI): void {

        if (this.admincontentObject) {
            this.admincontentObject.destroy();
        }

        this.isReadmeOpen.set(false);
        this.readme.set(admincomponent.readme ?? '');

        // this.router.navigate(['admin/'+block+'/'+item.adminaction]);
        this.metadata.addComponent(admincomponent.component, this.admincontentcontainer, this.injector).subscribe(admObject => {
            admObject.instance.componentconfig = admincomponent.componentconfig;
            admObject.instance.admincomponentid = admincomponent.id;
            this.admincontentObject = admObject;
        });


    }
}
