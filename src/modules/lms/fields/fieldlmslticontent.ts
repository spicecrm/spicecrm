/**
 * @module ModuleLMS
 */
import {Component, ComponentRef, computed, DestroyRef, inject, Injector, Signal} from '@angular/core';
import {outputToObservable, takeUntilDestroyed, toSignal} from '@angular/core/rxjs-interop';
import {map, switchMap, tap} from 'rxjs/operators';
import {fieldGeneric} from '../../../objectfields/components/fieldgeneric';
import {modal} from '../../../services/modal.service';
import {LMSUnitContentModal} from '../components/lmsunitcontentmodal';
import {LMSLTIContentI, LMSRecordT} from '../interfaces/lms.interfaces';

/**
 * the content of an online unit, chosen in the LTI tool by Deep Linking: an empty field opens the content selection of the tool, a chosen content shows as a pill that can be removed
 */
@Component({
    selector: 'field-lms-lti-content',
    templateUrl: '../templates/fieldlmslticontent.html',
    standalone: false
})
export class fieldLMSLTIContent extends fieldGeneric {

    /**
     * the modal service
     */
    private modal = inject(modal);

    /**
     * the injector the selection modal is created with
     */
    private injector = inject(Injector);

    /**
     * ends the selection subscription with the field
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the data of the unit as a copy per change, so the field follows its changes although the model emits the same object
     */
    private unitData: Signal<LMSRecordT> = toSignal(this.model.data$.pipe(map(data => ({...data}))));

    /**
     * the mode of the view, so the field switches between display and edit
     */
    private viewMode: Signal<'view' | 'edit'> = toSignal(this.view.mode$);

    /**
     * true when the LTI tool offers a content selection
     */
    public canSelect: boolean = !!this.configurationService.getCapabilityConfig('spicelti').deepLinking;

    /**
     * true when the field is edited
     */
    public isEditing: Signal<boolean> = computed(() => this.viewMode() === 'edit' && !!this.unitData() && this.isEditable());

    /**
     * the title of the selected content
     */
    public contentTitle: Signal<string> = computed(() => (this.unitData()?.[this.fieldname] as string) ?? '');

    /**
     * opens the content selection of the tool and takes over the content it returns
     */
    public selectContent(): void {
        if (!this.canSelect) return;
        this.modal.openStaticModal(LMSUnitContentModal, false, this.injector).pipe(
            tap((selection: ComponentRef<LMSUnitContentModal>) => selection.instance.courseId = this.model.getField('lmscourse_id')),
            switchMap((selection: ComponentRef<LMSUnitContentModal>) => outputToObservable(selection.instance.response)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe(content => {
            if (content) this.setContent(content);
        });
    }

    /**
     * keeps the empty field from taking text: enter or space opens the content selection, tab moves on
     * @param event
     */
    public handleKey(event: KeyboardEvent): void {
        if (event.key === 'Tab') return;
        event.preventDefault();
        if (event.key === 'Enter' || event.key === ' ') this.selectContent();
    }

    /**
     * removes the content from the unit
     */
    public clearContent(): void {
        this.setContent(null);
    }

    /**
     * writes the content to the unit: title, launch url, custom parameters, their id as resource id, and the Moodle course it stands for
     * @param content
     */
    private setContent(content: LMSLTIContentI | null): void {
        this.model.setField('ltilaunchurl', content?.url ?? '');
        this.model.setField('moodlecourseid', content?.moodleCourseId ?? '');
        this.model.setField('lticustom', content && Object.keys(content.custom).length ? JSON.stringify(content.custom) : '');
        this.model.setField('ltiresourceid', content?.custom?.id ?? '');
        this.value = content?.title ?? '';
    }
}
