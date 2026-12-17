/**
 * @module ModuleActivities
 */
import {
  AfterViewInit,
  Component,
  OnInit,
  QueryList,
  ViewChildren,
  ViewContainerRef,
  ElementRef,
  Renderer2,
  OnDestroy, ViewChild, ComponentRef,
  ChangeDetectionStrategy
} from '@angular/core';
import {metadata} from '../../../services/metadata.service';
import {model} from '../../../services/model.service';
import {language} from '../../../services/language.service';
import {activitiytimeline} from '../../../services/activitiytimeline.service';
import {navigation} from '../../../services/navigation.service';
import {modal} from '../../../services/modal.service';
import {trigger, state, style, transition, animate} from '@angular/animations';
import {Subscription} from "rxjs";

@Component({
    selector: 'activitytimeline-add-container',
    templateUrl: '../templates/activitytimelineaddcontainer.html',
    animations: [
        trigger('slideIn', [
            state('void', style({
                transform: 'translateX(-100%)',
                opacity: 0
            })),
            state('*', style({
                transform: 'translateX(0)',
                opacity: 1
            })),
            transition('void => *', [
                animate('0.3s ease-in')
            ]),
            transition('* => void', [
                animate('0.3s ease-out')
            ])
        ])
    ],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class ActivityTimelineAddContainer implements OnInit, OnDestroy {

    @ViewChildren('maintabs', {read: ViewContainerRef}) public maintabs: QueryList<any>;


    public currenttab: string = '';
    public tabs: any[] = [];
    public moreOpen: boolean = false;
    private subscription = new Subscription();

    constructor(public model: model,
                public language: language,
                public activitiytimeline: activitiytimeline,
                public metadata: metadata,
                public elementRef: ElementRef,
                public renderer: Renderer2,
                public modal: modal,
                public navigation: navigation) {

    }

    public ngOnInit() {
        let config = this.metadata.getComponentConfig('ActivityTimelineAddContainer', this.model.module);
        if (config && config.componentset) {
            let componentsetComponents = this.metadata.getComponentSetObjects(config.componentset);
            for (let componentsetComponent of componentsetComponents) {
                // check if we have erdit right on the module
                if (componentsetComponent.componentconfig.module && this.metadata.checkModuleAcl(componentsetComponent.componentconfig.module, 'create')) {
                    this.tabs.push({
                        module: componentsetComponent.componentconfig.module,
                        label: componentsetComponent.componentconfig.label,
                        component: componentsetComponent.component,
                        componentconfig: componentsetComponent.componentconfig
                    });
                }
            }
            this.currenttab = this.tabs[0].module;
        } else if (config && config.tabs && config.tabs.length > 0) {
            this.tabs = config.tabs;
            this.currenttab = config.tabs[0].module;
        }
    }

    public ngOnDestroy(): void {
        this.subscription.unsubscribe();
    }

    public setTab(tab) {
        if (tab.module == this.currenttab) return;
        this.currenttab = tab.module;

        if (!tab.cRef.instance.model.isDirty()) tab.cRef.instance.cancel();
    }

    public checkTab(object) {
        return this.currenttab == object;
    }

    public tabClass(object) {
        return this.currenttab == object.module ? 'slds-show' : 'slds-hide';
    }

    public toggleOpen() {
        this.moreOpen = !this.moreOpen;
    }

    public pushChildComponentRef(tab, cRef: ComponentRef<any>) {
        tab.cRef = cRef;
    }

    public checkTabDirty(module: string): boolean {
        const tab = this.tabs.find(tab => tab.module === module);
        return tab?.cRef?.instance?.model?.isDirty() ?? false;
    }
}
