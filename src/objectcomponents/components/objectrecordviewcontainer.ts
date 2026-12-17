/**
 * @module ObjectComponents
 */
import {
  AfterViewInit, Component, ElementRef, ViewChild, ViewContainerRef,
  OnDestroy,
  ChangeDetectionStrategy
} from '@angular/core';
import {ActivatedRoute} from '@angular/router';
import {metadata} from '../../services/metadata.service';
import {model} from '../../services/model.service';
import {broadcast} from '../../services/broadcast.service';
import {navigation} from '../../services/navigation.service';
import {navigationtab} from '../../services/navigationtab.service';
import {Subscription} from "rxjs";

@Component({
    selector: 'object-recordview-container',
    templateUrl: '../templates/objectrecordviewcontainer.html',
    providers: [model],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectRecordViewContainer implements OnDestroy, AfterViewInit {
    @ViewChild('container', {read: ViewContainerRef, static: true}) public container: ViewContainerRef;
    public module: string = '';
    public id: string = '';
    public initialized: boolean = false;
    public componentset: string = '';
    public componentRefs: any[] = [];

    public componentSubscriptions: Subscription = new Subscription();

    constructor(public navigation: navigation,
                public navigationtab: navigationtab,
                public activatedRoute: ActivatedRoute,
                public metadata: metadata,
                public model: model,
                public broadcast: broadcast,
                public elementref: ElementRef) {

        this.componentSubscriptions.add(
            this.navigationtab.activeRoute$.subscribe(route => {
                const module = this.resolveModule(route);

                if (this.module != module || this.id != route.params.id) {
                    this.module = module;
                    this.id = route.params.id;

                    if (this.initialized) {
                        this.buildContainer();
                    }
                }
            })
        );
        this.componentSubscriptions.add(
            this.broadcast.message$.subscribe(message => {
                this.handleMessage(message);
            })
        );
    }

    /**
     * the module of the route, falling back to the module named in the path when the route has no module parameter, and writing it back so the views rendered inside can read it
     * @param route
     */
    private resolveModule(route: {params: any, path?: string}): string {
        if (route.params?.module) return route.params.module;

        // a module specific route like module/Travels/:id names the module in the path rather than passing it as a parameter
        const segments = route.path ? route.path.split('/') : [];
        const moduleIndex = segments.indexOf('module');

        if (moduleIndex == -1) return route.params?.module;

        const module = segments[moduleIndex + 1];
        if (!module || module.substring(0, 1) == ':') return route.params?.module;

        this.navigationtab.activeRoute.params.module = module;

        return module;
    }

    public handleMessage(message) {
        switch (message.messagetype) {
            case 'applauncher.setrole':
                this.buildContainer();
                break;
        }
    }

    public ngAfterViewInit(): void {
        this.initialized = true;
        this.buildContainer();
    }

    public ngOnDestroy() {
        this.componentSubscriptions.unsubscribe();
    }

    public buildContainer() {
        for (let component of this.componentRefs) {
            component.destroy();
        }

        let componentconfig = this.metadata.getComponentConfig('ObjectRecordViewContainer', this.module);
        this.componentset = componentconfig.componentset;

        for (let view of this.metadata.getComponentSetObjects(this.componentset)) {
            this.metadata.addComponent(view.component, this.container).subscribe(componentRef => {
                componentRef.instance.componentconfig = view.componentconfig;
                this.componentRefs.push(componentRef);
            });
        }

    }
}
