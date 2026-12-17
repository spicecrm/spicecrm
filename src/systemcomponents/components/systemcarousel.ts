import {Component, ChangeDetectionStrategy, input, signal, computed} from '@angular/core';

@Component({
    selector: 'system-carousel',
    templateUrl: '../templates/systemcarousel.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false,
    host: {
        '(keydown)': 'handleKeyDown($event)'
    }
})
export class SystemCarousel {
    /**
     * the images to be displayed
     */
    public images = input<{title?: string; description?: string, url: string}[]>();
    /**
     * input if the description should be shown
     */
    public showDescription = input(false);
    /**
     * input if the title should be shown
     */
    public showTitle = input(false);
    /**
     * calculates the transform value for the carousel
     */
    public carouselTransform = computed(() => `translateX(-${this.activeIndex() * 100}%)`);
    /**
     * stores the active index
     */
    public activeIndex = signal(0);

    /**
     * sets the active index
     * @param index
     */
    public setActiveSlide(index: number) {
        if (index >= 0 && index < this.images().length) {
            this.activeIndex.set(index);
        }
    }

    /**
     * Keyboard Logic - Triggered by the host property
     */
    public handleKeyDown(event: KeyboardEvent): void {
        const total = this.images().length;
        const current = this.activeIndex();

        if (event.key === 'ArrowRight') {
            this.setActiveSlide((current + 1) % total);
        } else if (event.key === 'ArrowLeft') {
            this.setActiveSlide((current - 1 + total) % total);
        }
    }
}
