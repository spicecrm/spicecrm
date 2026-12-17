/**
 * @module ModuleEmails
 */
import {Directive, ElementRef, inject, OnDestroy, Renderer2, signal, WritableSignal} from '@angular/core';

/**
 * base of the dropdowns in the email composer: opens and closes the dropdown, upward when there is more room above, and closes it on a click outside the component
 */
@Directive()
export abstract class EmailComposerDropdown implements OnDestroy {

    /**
     * true while the dropdown is open
     */
    public isOpen: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * true when the dropdown opens upward because there is more room above the component than below it
     */
    public isOpenUpward: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the host element, a click outside of it closes the dropdown
     */
    protected elementRef = inject(ElementRef);

    /**
     * the renderer to listen to clicks on the document
     */
    private renderer = inject(Renderer2);

    /**
     * removes the document click listener registered while the dropdown is open
     */
    private removeClickListener: () => void;

    /**
     * opens or closes the dropdown
     */
    public toggle(): void {
        if (this.isOpen()) {
            this.close();
        } else {
            this.open();
        }
    }

    /**
     * opens the dropdown and closes it again on a click outside the component
     */
    public open(): void {
        const rect: DOMRect = this.elementRef.nativeElement.getBoundingClientRect();
        this.isOpenUpward.set(rect.top > window.innerHeight - rect.bottom);
        this.isOpen.set(true);
        this.removeClickListener ??= this.renderer.listen('document', 'click', (event: MouseEvent) => {
            // the path of the click, not the target: the click that opened the dropdown reaches this listener too, and its target may already be re-rendered
            if (!event.composedPath().includes(this.elementRef.nativeElement)) this.close();
        });
    }

    /**
     * closes the dropdown
     */
    public close(): void {
        this.isOpen.set(false);
        this.removeClickListener?.();
        this.removeClickListener = undefined;
    }

    /**
     * removes the document click listener
     */
    public ngOnDestroy(): void {
        this.removeClickListener?.();
    }
}
