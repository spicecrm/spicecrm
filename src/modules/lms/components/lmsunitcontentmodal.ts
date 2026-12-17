/**
 * @module ModuleLMS
 */
import {Component, ComponentRef, computed, DestroyRef, inject, OnInit, output, Signal, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {DomSanitizer, SafeResourceUrl} from '@angular/platform-browser';
import {Observable, timer} from 'rxjs';
import {filter, switchMap, take, tap} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {LMSLTIContentI, LMSLTISelectionI} from '../interfaces/lms.interfaces';

/**
 * selects the content of an online unit in the LTI tool by Deep Linking: shows the content selection of the tool in an iframe and emits the content once the tool returned it
 */
@Component({
    selector: 'lms-unit-content-modal',
    templateUrl: '../templates/lmsunitcontentmodal.html',
    standalone: false
})
export class LMSUnitContentModal implements OnInit {

    /**
     * emits the selected content, null when the tool returned none
     */
    public response = output<LMSLTIContentI | null>();

    /**
     * the course of the unit, sent to the tool as context, set by the caller
     */
    public courseId: string;

    /**
     * the reference of the modal, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * the login url at the tool the iframe starts the selection with
     */
    private selectionUrl: WritableSignal<string> = signal<string>(undefined);

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * ends the polling with the modal
     */
    private destroyRef = inject(DestroyRef);

    /**
     * marks the tool url as trusted for the iframe
     */
    private sanitizer = inject(DomSanitizer);

    /**
     * the selection url as trusted resource url for the iframe
     */
    public trustedSelectionUrl: Signal<SafeResourceUrl> = computed(() => this.selectionUrl() ? this.sanitizer.bypassSecurityTrustResourceUrl(this.selectionUrl()) : null);

    /**
     * starts the selection in the tool and waits for the tool to return the content
     */
    public ngOnInit(): void {
        (this.backend.postRequest('module/LMSCourseUnits/lti/selection', {}, {courseId: this.courseId}) as Observable<{url: string, selectionId: string}>).pipe(
            tap(selection => this.selectionUrl.set(selection.url)),
            switchMap(selection => this.waitForContent(selection.selectionId)),
            takeUntilDestroyed(this.destroyRef)
        ).subscribe({
            next: result => this.finish(result.status === 'selected' ? {title: result.title ?? '', url: result.url ?? '', custom: result.custom ?? {}, moodleCourseId: result.moodleCourseId ?? null} : null),
            error: () => this.close()
        });
    }

    /**
     * closes the modal without a selection
     */
    public close(): void {
        this.self.destroy();
    }

    /**
     * asks for the state of the selection every two seconds until the tool returned the content or none
     * @param selectionId
     */
    private waitForContent(selectionId: string): Observable<LMSLTISelectionI> {
        return timer(2000, 2000).pipe(
            switchMap(() => this.backend.getRequest(`module/LMSCourseUnits/lti/selection/${selectionId}`) as Observable<LMSLTISelectionI>),
            filter(result => result.status !== 'pending'),
            take(1)
        );
    }

    /**
     * emits the content and closes the modal
     * @param content
     */
    private finish(content: LMSLTIContentI | null): void {
        this.response.emit(content);
        this.self.destroy();
    }
}
