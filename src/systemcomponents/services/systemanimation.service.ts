import {DestroyRef, Injectable, NgZone, inject, signal} from '@angular/core';

/**
 * runs the progress of an animation from zero to one, meant to be provided by the component animating with it
 */
@Injectable()
export class SystemAnimationService {

    /**
     * the progress of the running animation, from zero to one, eased out towards its end
     */
    public progress = signal<number>(0);

    /**
     * the zone the animation frames are requested outside of, so a running animation does not check the whole app on every frame
     */
    private zone = inject(NgZone);

    /**
     * the animation frame currently pending
     */
    private frame: number;

    constructor() {
        inject(DestroyRef).onDestroy(() => cancelAnimationFrame(this.frame));
    }

    /**
     * restarts the animation from zero, a duration of zero jumps straight to the end
     * @param duration in milliseconds
     */
    public start(duration: number): void {

        cancelAnimationFrame(this.frame);
        this.progress.set(0);

        this.zone.runOutsideAngular(() => {
            const startedAt = performance.now();

            const step = (now: number) => {
                const elapsed = Math.min((now - startedAt) / duration, 1);
                this.progress.set(this.ease(elapsed));

                if (elapsed < 1) this.frame = requestAnimationFrame(step);
            };

            this.frame = requestAnimationFrame(step);
        });
    }

    /**
     * eases the given progress so the animation slows down towards its end
     * @param progress
     */
    private ease(progress: number): number {
        return 1 - Math.pow(1 - progress, 3);
    }
}
