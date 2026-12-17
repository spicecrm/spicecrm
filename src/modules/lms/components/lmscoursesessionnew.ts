/**
 * @module ModuleLMS
 */
import {Component, DestroyRef, inject, OnInit, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {Observable, of} from 'rxjs';
import {catchError, filter, map, switchMap} from 'rxjs/operators';
import {ObjectActionSetItemBase} from '../../../objectcomponents/interfaces/objectactionsetitembase';
import {backend} from '../../../services/backend.service';
import {broadcast} from '../../../services/broadcast.service';
import {language} from '../../../services/language.service';
import {modal} from '../../../services/modal.service';
import {model} from '../../../services/model.service';
import {relatedmodels} from '../../../services/relatedmodels.service';
import {LMSSessionUnitOptionI} from '../interfaces/lms.interfaces';

/**
 * action of the sessions of a course, enabled only when the course has a classroom unit: asks for one of its classroom units, unless there is only one, then opens the dialog of a new session of that unit
 */
@Component({
    selector: 'lms-course-session-new',
    templateUrl: '../templates/lmscoursesessionnew.html',
    providers: [model],
    standalone: false
})
export class LMSCourseSessionNew extends ObjectActionSetItemBase implements OnInit {

    /**
     * creating a session needs the right to create sessions
     */
    public aclAction: string = 'create';

    /**
     * the right is checked on the sessions module
     */
    public aclActionScope: 'model' | 'module' = 'module';

    /**
     * the classroom units of the course a session can be added to
     */
    public units: WritableSignal<LMSSessionUnitOptionI[]> = signal<LMSSessionUnitOptionI[]>([]);

    /**
     * the course the session is created for
     */
    private course = inject(model, {skipSelf: true});

    /**
     * the sessions of the course the new session is added to
     */
    private relatedmodels = inject(relatedmodels);

    /**
     * loads the classroom units of the course
     */
    private backend = inject(backend);

    /**
     * asks for the unit
     */
    private modal = inject(modal);

    /**
     * the labels of the unit selection
     */
    private language = inject(language);

    /**
     * tells when a unit of the course is saved or deleted
     */
    private broadcast = inject(broadcast);

    /**
     * ends the listening to the unit changes
     */
    private destroyRef = inject(DestroyRef);

    /**
     * disabled without the right to create sessions or without a classroom unit in the course
     */
    get disabled(): boolean {
        return super.disabled || this.units().length == 0;
    }

    /**
     * makes the own model a session, so the right to create sessions is checked, and loads the classroom units again whenever a unit changes
     */
    public ngOnInit(): void {
        this.model.module = 'LMSCourseSessions';
        this.refreshUnits();
        this.broadcast.message$.pipe(
            filter(message => ['model.save', 'model.delete'].includes(message.messagetype) && message.messagedata?.module == 'LMSCourseUnits'),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(() => this.refreshUnits());
    }

    /**
     * picks the unit and opens the dialog of the new session, then adds it to the sessions of the course
     */
    public execute(): void {
        const units = this.units();
        if (units.length == 0) return;

        (units.length == 1 ? of(units[0]) : this.pickUnit(units)).pipe(
            switchMap(unit => {
                this.model.id = '';
                return this.model.addModel('', this.course, {lmscourseunit_id: unit.id, lmscourseunit_name: unit.name});
            })
        ).subscribe(session => {
            if (session) this.relatedmodels.addItems([session]);
        });
    }

    /**
     * loads the classroom units of the course into the units
     */
    private refreshUnits(): void {
        this.loadUnits().subscribe(units => this.units.set(units));
    }

    /**
     * the classroom units of the course by their sequence
     */
    private loadUnits(): Observable<LMSSessionUnitOptionI[]> {
        type UnitRowsT = Record<string, LMSSessionUnitOptionI>;
        const params = {fieldfilters: JSON.stringify({delivery: 'classroom'}), limit: 100, sort: JSON.stringify({sortfield: 'unitsequence', sortdirection: 'ASC'})};
        return (this.backend.getRequest(`module/LMSCourses/${this.course.id}/related/lmscourseunits`, params) as Observable<UnitRowsT | {list: UnitRowsT}>).pipe(
            map(response => Object.values(('list' in response ? response.list : response) ?? {}).map(unit => ({id: unit.id, name: unit.name}))),
            catchError(() => of([]))
        );
    }

    /**
     * asks for the unit as radio options in the standard selection dialog and emits the picked one, nothing when the dialog is cancelled
     * @param units
     */
    private pickUnit(units: LMSSessionUnitOptionI[]): Observable<LMSSessionUnitOptionI> {
        const options = units.map(unit => ({value: unit.id, display: unit.name}));
        return (this.modal.prompt('input', '', this.language.getLabel('LBL_COURSE_UNIT'), 'shade', units[0]?.id, options, 'radio') as Observable<string | false>).pipe(
            filter(unitId => !!unitId),
            map(unitId => units.find(unit => unit.id == unitId)),
            filter(unit => !!unit)
        );
    }
}
