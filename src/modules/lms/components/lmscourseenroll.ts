/**
 * @module ModuleLMS
 */
import {Component, inject, Injector, OnInit} from '@angular/core';
import {Observable, of} from 'rxjs';
import {filter, map, switchMap, take} from 'rxjs/operators';
import {ObjectActionSetItemBase} from '../../../objectcomponents/interfaces/objectactionsetitembase';
import {ObjectModalModuleLookup} from '../../../objectcomponents/components/objectmodalmodulelookup';
import {language} from '../../../services/language.service';
import {modal} from '../../../services/modal.service';
import {model} from '../../../services/model.service';
import {relatedmodels} from '../../../services/relatedmodels.service';
import {LMSLookupRecordI} from '../interfaces/lms.interfaces';

/**
 * action of the enrollments of a course: picks the module of the participant, searches the participant in it and enrolls it in the course
 */
@Component({
    selector: 'lms-course-enroll',
    templateUrl: '../templates/lmscourseenroll.html',
    providers: [model],
    standalone: false
})
export class LMSCourseEnroll extends ObjectActionSetItemBase implements OnInit {

    /**
     * enrolling needs the right to create enrollments
     */
    public aclAction: string = 'create';

    /**
     * the right is checked on the enrollments module
     */
    public aclActionScope: 'model' | 'module' = 'module';

    /**
     * the course the participant is enrolled in
     */
    private course = inject(model, {skipSelf: true});

    /**
     * the enrollments of the course, reloaded after the enrollment
     */
    private relatedmodels = inject(relatedmodels);

    /**
     * the module names of the participant types
     */
    private language = inject(language);

    /**
     * asks for the participant type and opens the lookup
     */
    private modal = inject(modal);

    /**
     * the injector, so the modals share the model of the enrollment
     */
    private injector = inject(Injector);

    /**
     * makes the own model an enrollment, so the right to create enrollments is checked
     */
    public ngOnInit(): void {
        this.model.module = 'LMSEnrollments';
    }

    /**
     * picks the participant type, directly when there is only one, searches the participant and saves its enrollment in the course
     */
    public execute(): void {
        const types = this.getParticipantTypes();
        (types.length == 1 ? of(types[0]) : this.pickType(types)).pipe(
            switchMap(type => this.lookupParticipant(type)),
            switchMap(participant => this.saveEnrollment(participant))
        ).subscribe(isSaved => {
            if (isSaved) this.relatedmodels.getData();
        });
    }

    /**
     * the modules a participant can come from, sorted by their name
     */
    private getParticipantTypes(): string[] {
        const modules: string[] = this.metadata.getFieldDefs('LMSEnrollments', 'parent_name')?.parent_modules ?? [];
        return [...modules].sort((a, b) => this.language.getModuleName(a).localeCompare(this.language.getModuleName(b)));
    }

    /**
     * asks for the participant type in the standard selection dialog and emits the picked module, nothing when the dialog is cancelled
     * @param types
     */
    private pickType(types: string[]): Observable<string> {
        const options = types.map(module => ({value: module, display: this.language.getModuleName(module)}));
        return (this.modal.prompt('input', this.language.getLabel('LBL_MAKE_SELECTION'), this.language.getLabel('LBL_PARTICIPANT_TYPE'), 'shade', types[0], options, 'select') as Observable<string | false>).pipe(
            filter(module => !!module),
            map(module => module as string)
        );
    }

    /**
     * opens the search in the module of the participant and emits the picked record with its module
     * @param module
     */
    private lookupParticipant(module: string): Observable<{module: string, record: LMSLookupRecordI}> {
        return this.modal.openStaticModal(ObjectModalModuleLookup, false, this.injector).pipe(
            switchMap(lookup => {
                lookup.instance.module = module;
                return lookup.instance.selectedItems as Observable<LMSLookupRecordI[]>;
            }),
            take(1),
            map(records => ({module, record: records[0]}))
        );
    }

    /**
     * saves the enrollment of a participant in the course
     * @param participant
     */
    private saveEnrollment(participant: {module: string, record: LMSLookupRecordI}): Observable<boolean> {
        this.model.id = '';
        this.model.initialize(this.course);
        this.model.setFields({
            lmscourse_id: this.course.id,
            lmscourse_name: this.course.getField('name'),
            parent_type: participant.module,
            parent_id: participant.record.id,
            parent_name: participant.record.summary_text ?? participant.record.name ?? '',
            status: 'enrolled'
        });
        return this.model.save(true);
    }
}
