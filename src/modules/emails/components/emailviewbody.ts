/**
 * @module ModuleEmails
 */
import {Component, DestroyRef, ElementRef, inject, input, NgZone, OnDestroy, OnInit, signal, viewChild, WritableSignal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {DomSanitizer, SafeResourceUrl} from '@angular/platform-browser';
import {model} from '../../../services/model.service';

/**
 * text of a sent or received email as html without a frame, filling the height its container gives it and scrolling in itself; links open in a new tab
 */
@Component({
    selector: 'email-view-body',
    templateUrl: '../templates/emailviewbody.html',
    host: {
        '(window:resize)': 'fitContent()'
    },
    standalone: false
})
export class EmailViewBody implements OnInit, OnDestroy {

    /**
     * true to make the text as high as its content instead of filling the height of the view, e.g. in the activity timeline
     */
    public isAutoHeight = input<boolean>(false);

    /**
     * the height of the text in pixels while it is as high as its content
     */
    public frameHeight: WritableSignal<number> = signal<number>(undefined);

    /**
     * the address of the email text for the iframe
     */
    public bodyUrl: WritableSignal<SafeResourceUrl> = signal<SafeResourceUrl>(undefined);

    /**
     * the email shown
     */
    private model = inject(model);

    /**
     * the frame showing the text
     */
    private bodyFrame = viewChild<ElementRef<HTMLIFrameElement>>('bodyFrame');

    /**
     * marks the blob address of the email text as trusted
     */
    private sanitizer = inject(DomSanitizer);

    /**
     * ends the subscriptions with the component
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the zone to read the email outside of
     */
    private ngZone = inject(NgZone);

    /**
     * the blob address currently shown, released when the text changes or the component ends
     */
    private objectUrl: string;

    /**
     * the email text the blob address was built for
     */
    private shownBody: string;

    /**
     * follows the text of the email
     */
    public ngOnInit(): void {
        this.model.data$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(() => this.scheduleReadBody());
        this.scheduleReadBody();
    }

    /**
     * releases the blob address
     */
    public ngOnDestroy(): void {
        if (this.objectUrl) URL.revokeObjectURL(this.objectUrl);
    }

    /**
     * scales a text wider than the frame down to its width and, while auto height is on, sets the frame to the height of the text
     */
    public fitContent(): void {
        const frame: HTMLIFrameElement = this.bodyFrame()?.nativeElement;
        const content: Document = frame?.contentDocument;
        if (!content?.body) return;

        // a frame as high as its text never scrolls, a scrollbar would only take width from the text
        if (this.isAutoHeight()) content.documentElement.style.overflowY = 'hidden';
        content.body.style.zoom = '';
        const contentWidth: number = content.documentElement.scrollWidth;
        const zoom: number = Math.min(content.documentElement.clientWidth / contentWidth, 1);
        if (zoom < 1) content.body.style.zoom = String(zoom);
        // the height of the body is not zoomed, the frame needs the zoomed one
        if (this.isAutoHeight()) this.frameHeight.set(Math.ceil(content.body.scrollHeight * zoom));
    }

    /**
     * reads the text of the email once the current render is done
     */
    private scheduleReadBody(): void {
        this.ngZone.runOutsideAngular(() => queueMicrotask(() => this.readBody()));
    }

    /**
     * builds the blob address for the email text when the text changed
     */
    private readBody(): void {
        const body: string = this.model.getField('body') ?? '';
        if (body === this.shownBody) return;

        this.shownBody = body;
        if (this.objectUrl) URL.revokeObjectURL(this.objectUrl);
        this.objectUrl = URL.createObjectURL(new Blob([this.buildDocument(body)], {type: 'text/html'}));
        this.bodyUrl.set(this.sanitizer.bypassSecurityTrustResourceUrl(this.objectUrl));
    }

    /**
     * the email text as html document whose links open in a new tab; plain text keeps its line breaks
     * @param body
     */
    private buildDocument(body: string): string {
        const isHtml: boolean = /<[a-z][\s\S]*>/i.test(body);
        const content: string = isHtml ? body : `<div style="white-space: pre-wrap">${this.escapeHtml(body)}</div>`;
        return `<!doctype html><html><head><meta charset="utf-8"><base target="_blank"><style>body{margin:0;padding:0 0.75rem;font-family:sans-serif;font-size:14px}</style></head><body>${content}</body></html>`;
    }

    /**
     * escapes a plain text for the use in html
     * @param text
     */
    private escapeHtml(text: string): string {
        return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }
}
