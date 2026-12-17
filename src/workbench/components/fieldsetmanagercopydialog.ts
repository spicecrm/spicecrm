/**
 * @module WorkbenchModule
 */
import {
    ChangeDetectionStrategy,
    Component,
    OnInit,
    ComponentRef, OnDestroy, inject,
} from '@angular/core';
import {language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';
import {Subject} from "rxjs";
import {FieldsetManagerService} from "../services/fieldsetmanager.service";

/**
 * modal dialog for customizing (copying) a fieldset into a new fieldset under a chosen module/scope/name
 */
@Component({
    selector: 'fieldsetmanager-copy-dialog',
    templateUrl: '../templates/fieldsetmanagercopydialog.html',
    standalone: false,
    changeDetection: ChangeDetectionStrategy.OnPush
})
export class FieldsetManagerCopyDialog implements OnInit, OnDestroy {

    /**
     * the fieldset being copied
     */
    public fieldset: any;
    /**
     * emits the chosen copy settings once the user confirms; completed on destroy
     */
    public response: Subject<any> = new Subject<any>();

    /**
     * the list of modules
     */
    public modules: string[] = [];

    /**
     * the name of the new fieldset
     */
    public currentName: string = '';
    /**
     * the scope of the new fieldset
     */
    public currentType: string = 'custom';
    /**
     * the module of the new fieldset
     */
    public currentModule: string = '';

    /**
     * reference to this dialog's own component, used to destroy it
     */
    public self: ComponentRef<this>;

    public language = inject(language);
    public fieldsetManager = inject(FieldsetManagerService);
    private metadata = inject(metadata);

    constructor() {
        this.modules = this.metadata.getModules().sort();
    }

    /**
     * seed the copy defaults from the source fieldset
     */
    public ngOnInit(){
        this.currentName = this.fieldset.name + ' (custom)';
        this.currentModule = this.fieldset.module;
    }

    /**
     * complete the response subject on destroy
     */
    public ngOnDestroy() {
        this.response.complete();
    }

    /**
     * close the dialog
     */
    public close() {
        this.self.destroy();
    }

    /**
     * close the dialog when the user presses escape
     */
    public onModalEscX() {
        this.close();
    }

    /**
     * emit the chosen copy settings
     */
    public copy() {
        this.response.next({fieldset: this.fieldset, type: this.currentType, module: this.currentModule, name: this.currentName});
    }

    /**
     * @return true when required fields are missing and the copy button should stay disabled
     */
    public validate(){
        return !(this.fieldset && this.currentModule && this.currentType);
    }
}
