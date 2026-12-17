/**
 * @module SystemComponents
 */
import {
    ChangeDetectionStrategy,
    Component,
    DestroyRef,
    effect,
    ElementRef,
    inject,
    input,
    signal,
    viewChild
} from '@angular/core';
import {libloader} from '../../services/libloader.service';

declare var SwaggerUIBundle: any;

/**
 * renders an OpenAPI document as browsable documentation, from a document passed in or a url to fetch
 */
@Component({
    selector: 'system-swagger',
    templateUrl: '../templates/systemswagger.html',
    // a document handed over inline is served through an object url, which swagger ui then prints
    // under the title as if it were the API's address - it is an internal handle and is hidden
    styles: [':host ::ng-deep .is-inline .swagger-ui .info hgroup.main a.link { display: none }'],
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class SystemSwagger {

    /**
     * the document itself, as yaml or json text
     */
    public document = input<string>('');

    /**
     * a url to fetch the document from, used when no document is passed in
     */
    public url = input<string>('');

    /**
     * how much of the document is unfolded to begin with
     */
    public docExpansion = input<'list' | 'full' | 'none'>('list');

    /**
     * offers the try-it-out form on every operation, which sends real requests
     */
    public tryItOut = input(false);

    /**
     * true while the library or the document is still being fetched
     */
    public isLoading = signal(true);

    /**
     * the reason the document could not be rendered, empty while all is well
     */
    public error = signal<string>('');

    /**
     * the element swagger ui renders itself into
     */
    private container = viewChild.required<ElementRef>('container');

    /**
     * fetches the library the first time a swagger view is opened
     */
    private libLoader = inject(libloader);

    /**
     * revokes the object url the document was handed over as
     */
    private destroyRef = inject(DestroyRef);

    /**
     * the object url the current document is served to swagger ui as
     */
    private objectUrl = '';

    /**
     * watches the container for the first thing the renderer puts in it
     */
    private watcher: MutationObserver;

    /**
     * the files the renderer needs, which are fetched once and then cached by the loader
     */
    private static readonly SOURCES = [
        './vendor/swagger-ui/swagger-ui.css',
        './vendor/swagger-ui/swagger-ui-bundle.js'
    ];

    constructor() {
        // a new document replaces the rendered one rather than adding a second view to the container
        effect(() => {
            const document = this.document();
            const url = this.url();

            this.render(document, url);
        });

        this.destroyRef.onDestroy(() => {
            this.releaseDocument();
            this.watcher?.disconnect();
        });
    }

    /**
     * loads the library if it is not there yet and renders the document
     * @param document
     * @param url
     */
    private render(document: string, url: string): void {
        this.error.set('');

        if (!document && !url) {
            this.isLoading.set(false);
            return;
        }

        this.isLoading.set(true);

        this.libLoader.loadFromSource(SystemSwagger.SOURCES).subscribe({
            next: () => this.build(document, url),
            error: () => {
                this.isLoading.set(false);
                this.error.set('LBL_ERROR');
            }
        });
    }

    /**
     * hands the document to the renderer, reporting a document it refuses rather than rendering nothing
     * @param document
     * @param url
     */
    private build(document: string, url: string): void {
        this.releaseDocument();
        this.watchForContent();

        try {
            SwaggerUIBundle({
                domNode: this.container().nativeElement,
                url: document ? this.asObjectUrl(document) : url,
                presets: [SwaggerUIBundle.presets.apis],
                docExpansion: this.docExpansion(),
                supportedSubmitMethods: this.tryItOut() ? undefined : [],
                // deep links would rewrite the hash the application routes on
                deepLinking: false,
                filter: true,
                onComplete: () => this.isLoading.set(false)
            });
        } catch (error) {
            this.isLoading.set(false);
            this.error.set('LBL_ERROR');
        }
    }

    /**
     * stops showing the spinner as soon as the renderer has put anything on screen
     *
     * onComplete only fires for a document that loaded, so a document the renderer refuses would
     * otherwise leave the spinner turning on top of the parser error explaining why.
     */
    private watchForContent(): void {
        this.watcher?.disconnect();
        this.watcher = new MutationObserver(() => {
            this.isLoading.set(false);
            this.watcher.disconnect();
        });

        this.watcher.observe(this.container().nativeElement, {childList: true, subtree: true});
    }

    /**
     * serves the document to the renderer as a url, which is what makes it parse yaml as well as json
     * @param document
     */
    private asObjectUrl(document: string): string {
        this.objectUrl = URL.createObjectURL(new Blob([document], {type: 'application/yaml'}));

        return this.objectUrl;
    }

    /**
     * releases the object url of the document rendered before this one
     */
    private releaseDocument(): void {
        if (!this.objectUrl) return;

        URL.revokeObjectURL(this.objectUrl);
        this.objectUrl = '';
    }
}
