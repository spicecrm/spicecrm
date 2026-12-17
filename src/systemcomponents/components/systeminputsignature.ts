/**
 * @module SystemComponents
 */
import {Component, ElementRef, viewChild} from '@angular/core';
import {ngModelProvider, SystemInputGeneric} from './systeminputgeneric';

/**
 * ngModel two way binding component - a pad a signature is drawn on with a finger or a mouse
 *
 * The value is the drawing as a png data url, which is what makes it a field rather than a
 * gadget: it binds like any other control, it is saved like any other value, and whatever is
 * holding it decides whether that means a column, an attachment or a line in a document.
 */
@Component({
    selector: 'system-input-signature',
    templateUrl: '../templates/systeminputsignature.html',
    providers: [ngModelProvider(SystemInputSignature)],
    standalone: false
})
export class SystemInputSignature extends SystemInputGeneric<string> {

    /**
     * the surface drawn on, queried rather than searched for
     */
    private pad = viewChild<ElementRef<HTMLCanvasElement>>('pad');

    /**
     * whether the pointer is down, which is what tells a stroke from a hover
     */
    private isDrawing: boolean = false;

    /**
     * whether anything has been drawn, so a caller can tell an empty pad from a signed one
     */
    public get isEmpty(): boolean {
        return !this.value();
    }

    /**
     * begins a stroke where the pointer went down
     * @param event
     */
    public start(event: PointerEvent): void {
        if (this.disabled()) return;

        const context = this.drawingContext(event);

        if (!context) return;

        this.isDrawing = true;
        this.pad().nativeElement.setPointerCapture(event.pointerId);
        context.beginPath();
        context.moveTo(...this.pointOf(event));
    }

    /**
     * carries the stroke to where the pointer now is
     * @param event
     */
    public draw(event: PointerEvent): void {
        if (!this.isDrawing) return;

        const context = this.drawingContext(event);

        if (!context) return;

        context.lineTo(...this.pointOf(event));
        context.stroke();
    }

    /**
     * ends the stroke and writes what has been drawn out as the value
     * @param event
     */
    public end(event: PointerEvent): void {
        if (!this.isDrawing) return;

        this.isDrawing = false;
        this.pad().nativeElement.releasePointerCapture(event.pointerId);
        this.onChange(this.drawn());
    }

    /**
     * wipes the pad, which somebody unhappy with their own signature asks for
     */
    public clear(): void {
        const canvas = this.pad()?.nativeElement;

        if (!canvas) return;

        canvas.getContext('2d')?.clearRect(0, 0, canvas.width, canvas.height);
        this.onChange('');
    }

    /**
     * what has been drawn, as a png data url over a white ground
     *
     * White rather than transparent: the pad is drawn on nothing, and a transparent signature on
     * a printed page or a dark panel is a signature nobody can see.
     */
    private drawn(): string {
        const canvas = this.pad()?.nativeElement;

        if (!canvas) return '';

        const flattened = document.createElement('canvas');

        flattened.width = canvas.width;
        flattened.height = canvas.height;

        const context = flattened.getContext('2d');

        if (!context) return '';

        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, flattened.width, flattened.height);
        context.drawImage(canvas, 0, 0);

        return flattened.toDataURL('image/png');
    }

    /**
     * the drawing context, set up the way a signature is drawn
     * @param event the pointer event the stroke is being drawn for
     */
    private drawingContext(event: PointerEvent): CanvasRenderingContext2D {
        const context = this.pad()?.nativeElement?.getContext('2d');

        if (!context) return null;

        event.preventDefault();
        context.lineWidth = 2;
        context.lineCap = 'round';
        context.lineJoin = 'round';
        context.strokeStyle = '#16325c';

        return context;
    }

    /**
     * where a pointer event sits on the pad, in the pad's own pixels
     *
     * The pad is drawn at whatever width it is given and holds a fixed number of pixels, so a
     * stroke has to be scaled from the one to the other or it lands beside the pointer.
     * @param event
     */
    private pointOf(event: PointerEvent): [number, number] {
        const canvas = this.pad().nativeElement;
        const bounds = canvas.getBoundingClientRect();

        return [(event.clientX - bounds.left) * (canvas.width / bounds.width),
                (event.clientY - bounds.top) * (canvas.height / bounds.height)];
    }
}
