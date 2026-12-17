/**
 * @module ModuleACL
 */
import {
  AfterViewInit,
  Component,
  ElementRef,
  NgModule,
  ViewChild,
  ViewContainerRef,
  OnInit,
  Output,
  Input,
  EventEmitter,
  ChangeDetectionStrategy,
  inject,
  signal
} from '@angular/core';
import {model} from '../../../services/model.service';
import {metadata} from '../../../services/metadata.service';
import {view} from '../../../services/view.service';
import {language} from '../../../services/language.service';
import {backend} from '../../../services/backend.service';
import {ACLModuleReference, ACLSelectOptionI} from '../interfaces/aclinterfaces';

@Component({
    selector: 'aclobjects-manager-add-object-modal',
    templateUrl: '../templates/aclobjectsmanageraddobjectmodal.html',
    providers: [model, view],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ACLObjectsManagerAddObjectModal implements OnInit {

    public self: any = {};
    public fieldset: string = '';
    @Input() public sysmodule_id: string = '';

    @Output() public newObjectData: EventEmitter<any> = new EventEmitter<any>();

    /**
     * the references of the acl type the new object can be set up for as related acl object
     */
    public references = signal<ACLSelectOptionI[]>([]);

    /**
     * the reference chosen for the new object, empty for an object on the record itself only
     */
    public referenceId = signal<string>('');

    /**
     * the backend service, loads the references of the acl type
     */
    private backend = inject(backend);

    constructor(public metadata: metadata, public model: model, public view: view, public language: language) {
        // initialize the model
        this.model.module = 'SpiceACLObjects';
        this.model.initialize();

        this.model.setField('status', 'd');

        // set the view as editable
        this.view.isEditable = true;
        this.view.setEditMode();

        // load the config
        let componentconfig = this.metadata.getComponentConfig('ACLObjectsManagerAddObjectModal');
        this.fieldset = componentconfig.fieldset;
    }

    public ngOnInit() {
        this.model.setField('sysmodule_id', this.sysmodule_id);
        this.loadReferences();
    }

    /**
     * loads the references of the acl type, offered when the type has any
     */
    private loadReferences(): void {
        if (!this.sysmodule_id) return;

        this.backend.getRequest('module/SpiceACLObjects/modules/' + this.sysmodule_id).subscribe((typedata: {authtypereferences?: ACLModuleReference[]}) => {
            this.references.set((typedata.authtypereferences ?? []).map(reference => ({
                value: reference.id,
                display: `${this.language.getModuleName(reference.module)} (${reference.linkname})`
            })));
        });
    }

    /**
     * sets the reference the new object is set up for
     * @param referenceId
     */
    public setReference(referenceId: string): void {
        this.referenceId.set(referenceId);
        this.model.setField('spiceaclmodulereference_id', referenceId || undefined);
    }

    public close() {
        this.self.destroy();
    }

    public save() {
        this.model.save().subscribe(success => {
            this.newObjectData.emit(this.model.data);
            this.close();
        });
    }
}
