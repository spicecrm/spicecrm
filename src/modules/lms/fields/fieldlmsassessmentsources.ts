/**
 * @module ModuleLMS
 */
import {Component, computed, inject, Signal} from '@angular/core';
import {toSignal} from '@angular/core/rxjs-interop';
import {Observable, of} from 'rxjs';
import {catchError, distinctUntilChanged, map, switchMap} from 'rxjs/operators';
import {fieldGeneric} from '../../../objectfields/components/fieldgeneric';
import {backend} from '../../../services/backend.service';
import {LMSAssessmentSourceI, LMSAssessmentSourceUnitI, LMSRecordT} from '../interfaces/lms.interfaces';

/**
 * selects the units of the course whose content an AI assessment asks about, as a table that only lets units with readable content be selected; the value is the list of their ids as JSON
 */
@Component({
    selector: 'field-lms-assessment-sources',
    templateUrl: '../templates/fieldlmsassessmentsources.html',
    standalone: false
})
export class fieldLMSAssessmentSources extends fieldGeneric {

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the data of the unit as a copy per change, so the field follows its changes although the model emits the same object
     */
    private unitData: Signal<LMSRecordT> = toSignal(this.model.data$.pipe(map(data => ({...data}))));

    /**
     * the mode of the view, so the field switches between display and edit
     */
    private viewMode: Signal<'view' | 'edit'> = toSignal(this.view.mode$);

    /**
     * the other units of the course with the content the backend can read from them, undefined while they load
     */
    private courseUnits: Signal<LMSAssessmentSourceUnitI[] | undefined> = toSignal(this.model.data$.pipe(
        map(data => data?.lmscourse_id as string),
        distinctUntilChanged(),
        switchMap(courseId => this.loadSources(courseId))
    ));

    /**
     * the ids of the selected units
     */
    private selectedIds: Signal<string[]> = computed(() => this.parseIds(this.unitData()?.assessmentsources as string));

    /**
     * true while the units of the course load
     */
    public isLoading: Signal<boolean> = computed(() => this.courseUnits() === undefined);

    /**
     * the rows of the table, with delivery and content as text and whether they are selected
     */
    public sources: Signal<LMSAssessmentSourceI[]> = computed(() => {
        const selectedIds = this.selectedIds();
        return (this.courseUnits() ?? []).map(unit => ({
            id: unit.id,
            name: unit.name,
            delivery: this.language.getFieldDisplayOptionValue('LMSCourseUnits', 'delivery', unit.delivery),
            deliveryColor: this.getDeliveryColor(unit.delivery),
            content: this.describeContent(unit),
            isReadable: unit.isReadable,
            isSelected: unit.isReadable && selectedIds.includes(unit.id)
        }));
    });

    /**
     * the names of the selected units for the display
     */
    public selectedNames: Signal<string> = computed(() => this.sources().filter(source => source.isSelected).map(source => source.name).join(', '));

    /**
     * true when the field is edited
     */
    public isEditing: Signal<boolean> = computed(() => this.viewMode() === 'edit' && !!this.unitData() && this.isEditable());

    /**
     * adds the unit to the sources or removes it; units without readable content cannot be added
     * @param source
     * @param isSelected
     */
    public toggleSource(source: LMSAssessmentSourceI, isSelected: boolean): void {
        if (isSelected && !source.isReadable) return;
        const others = this.selectedIds().filter(id => id !== source.id);
        const selectedIds = isSelected ? [...others, source.id] : others;
        this.value = selectedIds.length ? JSON.stringify(selectedIds) : '';
    }

    /**
     * the units of the course an assessment can ask about, without the unit itself
     * @param courseId
     */
    private loadSources(courseId: string): Observable<LMSAssessmentSourceUnitI[]> {
        if (!courseId) return of([]);
        return (this.backend.getRequest(`module/LMSCourses/${courseId}/assessment/sources`) as Observable<LMSAssessmentSourceUnitI[]>).pipe(
            map(units => (units ?? []).filter(unit => unit.id !== this.model.id)),
            catchError(() => of([]))
        );
    }

    /**
     * the readable content of a unit as text, e.g. Moodle-Kurs 12 · Präsentation.pdf
     * @param unit
     */
    private describeContent(unit: LMSAssessmentSourceUnitI): string {
        const parts = unit.moodleCourseId !== null ? [this.language.getLabelFormatted('LBL_LMS_MOODLE_COURSE_NO', [unit.moodleCourseId]), ...unit.documents] : unit.documents;
        return parts.join(' · ');
    }

    /**
     * the colour of a delivery from its domain value
     * @param delivery
     */
    private getDeliveryColor(delivery: string): string {
        try {
            return this.language.getValidationValueObject('LMSCourseUnits', 'delivery', delivery)?.color ?? '';
        } catch {
            return '';
        }
    }

    /**
     * the unit ids of the JSON value, an empty list for an empty or broken value
     * @param value
     */
    private parseIds(value: string): string[] {
        try {
            const ids: unknown = value ? JSON.parse(value) : [];
            return Array.isArray(ids) ? ids.filter((id): id is string => typeof id === 'string') : [];
        } catch {
            return [];
        }
    }
}
