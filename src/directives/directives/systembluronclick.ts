/**
 * @module DirectivesModule
 */
import {Directive, ElementRef, inject} from '@angular/core';

/**
 * drops the focus from the element once it was clicked, so a button does not keep the focus ring after it acted
 */
@Directive({
    selector: '[system-blur-on-click]',
    standalone: false,
    host: {
        '(click)': 'blur()'
    }
})
export class SystemBlurOnClickDirective {

    private elementRef = inject(ElementRef);

    /**
     * drops the focus from the element
     */
    public blur(): void {
        this.elementRef.nativeElement.blur();
    }
}
