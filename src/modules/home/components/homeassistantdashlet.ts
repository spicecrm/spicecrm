/**
 * @module ModuleHome
 */
import {Component, ViewChild, ViewContainerRef, ChangeDetectionStrategy} from '@angular/core';
import {language} from '../../../services/language.service';
import {navigationtab} from '../../../services/navigationtab.service';
import {assistant} from '../../../services/assistant.service';
import {Router} from "@angular/router";

@Component({
    selector: 'home-assistant-dashlet',
    templateUrl: '../templates/homeassistantdashlet.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class HomeAssistantDashlet {

    constructor(
        public assistant: assistant,
        public language: language,
        public router: Router
    ) {

    }

    public reload(e: MouseEvent) {
        e.stopPropagation();
        this.assistant.loadItems(false);
    }

    get loading() {
        return this.assistant.loading;
    }

    get noActivities() {
        return !this.assistant.loading && this.assistant.assitantItems.length == 0;
    }

    public trackByFn(index, item) {
        return item.id;
    }

    public goAssistant(){
        this.router.navigate(['/assistant']);
    }
}
