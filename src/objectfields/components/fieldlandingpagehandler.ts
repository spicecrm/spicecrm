/**
 * @module ObjectFields
 */
import {Component, computed, DestroyRef, inject, OnInit, Signal, signal, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {merge} from 'rxjs';
import {fieldGeneric} from './fieldgeneric';
import {backend} from '../../services/backend.service';
import {LandingPageHandlerOptionI} from '../interfaces/objectfields.interfaces';

/**
 * handler class field of a landing page (fieldtype landingpagehandler) offering the handler classes the backend lists for the content type of the page
 */
@Component({
    selector: 'field-landing-page-handler',
    templateUrl: '../templates/fieldlandingpagehandler.html',
    standalone: false
})
export class fieldLandingPageHandler extends fieldGeneric implements OnInit {

    /**
     * the stored handler class
     */
    public handlerClass: WritableSignal<string> = signal<string>('');

    /**
     * whether the field shows the selection, follows the view and the model mode
     */
    public isEditing: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the handler classes the backend lists for the content type
     */
    public handlers: WritableSignal<LandingPageHandlerOptionI[]> = signal<LandingPageHandlerOptionI[]>([]);

    /**
     * the handler classes to choose from, including a stored class the backend does not list so it is not lost
     */
    public options: Signal<LandingPageHandlerOptionI[]> = computed(() => {
        const handlerClass = this.handlerClass();
        const isListed = !handlerClass || this.handlers().some(handler => handler.handlerclass == handlerClass);
        return isListed ? this.handlers() : [{handlerclass: handlerClass, name: handlerClass}, ...this.handlers()];
    });

    /**
     * the content type the handlers were loaded for
     */
    private loadedContentType: string;

    /**
     * loads the handler classes
     */
    private backend = inject(backend);

    /**
     * ends the subscriptions when the field is destroyed
     */
    private destroyRef = inject(DestroyRef);

    /**
     * follows the stored value, the content type and the edit mode
     */
    public ngOnInit(): void {
        super.ngOnInit();

        merge(this.model.data$, this.model.mode$, this.view.mode$)
            .pipe(takeUntilDestroyed(this.destroyRef))
            .subscribe(() => this.refresh());
    }

    /**
     * stores the selected handler class
     * @param handlerClass
     */
    public setHandlerClass(handlerClass: string): void {
        this.value = handlerClass;
        this.handlerClass.set(handlerClass);
    }

    /**
     * reads value and mode, loading the handler classes when editing a content type they are not loaded for
     */
    private refresh(): void {
        this.handlerClass.set(this.value ?? '');
        this.isEditing.set(this.isEditMode());

        const contentType: string = this.model.getField('content_type') ?? '';
        if (!this.isEditing() || contentType == this.loadedContentType) return;

        this.loadedContentType = contentType;
        this.backend.getRequest('module/LandingPages/handlers', {contenttype: contentType})
            .pipe(takeUntilDestroyed(this.destroyRef))
            .subscribe((handlers: LandingPageHandlerOptionI[]) => this.handlers.set(handlers ?? []));
    }
}
