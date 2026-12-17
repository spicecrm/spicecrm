import {
  AfterViewInit,
  Component,
  ElementRef,
  input,
  InputSignal,
  OnChanges, Renderer2, SimpleChanges,
  signal,
  ViewChild,
  WritableSignal,
  ChangeDetectionStrategy,
  computed,
  inject,
  OnDestroy
} from '@angular/core';
import {DomSanitizer} from "@angular/platform-browser";
import {BpmnSVGAttributesI, DiagramShapeViewI, DiagramSvgShapeI} from "../interfaces/spicediagrams.interfaces";

@Component({
    selector: 'spice-diagram-viewer',
    templateUrl: '../templates/spicediagramviewer.html',
    standalone: false,
    changeDetection: ChangeDetectionStrategy.Eager,
    host: {class: 'slds-grid', '[class.slds-grid_align-center]': '!fill()'}
})
export class SpiceDiagramViewer implements OnChanges, AfterViewInit, OnDestroy {
    /**
     * holds the module name
     */
    public module: InputSignal<string> = input();
    /**
     * holds the svg data
     */
    public svg: InputSignal<string> = input();
    /**
     * true to scale the diagram into the whole size of the viewer, centered
     */
    public fill = input<boolean>(false);
    /**
     * the zoom of a filled diagram, 1 fits it into the viewer
     */
    public zoom = input<number>(1);
    /**
     * holds the svg attributes
     */
    public svgAttributes: WritableSignal<BpmnSVGAttributesI> = signal(undefined);
    /**
     * the size of the viewer, followed while the diagram is filled
     */
    private viewerSize = signal<{width: number, height: number}>({width: 0, height: 0});
    /**
     * the size of the filled picture in pixels: fitted into the viewer with its proportions, times the zoom
     */
    private filledSize = computed<{width: number, height: number} | null>(() => {
        const [, , boxWidth, boxHeight] = (this.svgAttributes()?.viewBox ?? '').split(/[\s,]+/).map(Number);
        const {width, height} = this.viewerSize();
        if (!this.fill() || !boxWidth || !boxHeight || !width || !height) return null;
        const scale = Math.min(width / boxWidth, height / boxHeight) * this.zoom();
        return {width: Math.floor(boxWidth * scale), height: Math.floor(boxHeight * scale)};
    });
    /**
     * the width of the svg: the filled size when filled, otherwise the width of the picture
     */
    public svgWidth = computed<string>(() => this.filledSize() ? String(this.filledSize().width) : this.fill() ? '100%' : this.svgAttributes()?.width);
    /**
     * the height of the svg: the filled size when filled, otherwise the height of the picture
     */
    public svgHeight = computed<string>(() => this.filledSize() ? String(this.filledSize().height) : this.fill() ? '100%' : this.svgAttributes()?.height);
    /**
     * the element of the viewer, measured while the diagram is filled
     */
    private elementRef = inject(ElementRef<HTMLElement>);
    /**
     * follows the size of the viewer
     */
    private resizeObserver: ResizeObserver | undefined;
    /**
     * the elements of the picture appended to the svg directly, removed again before the picture is rendered anew
     */
    private appendedElements: Element[] = [];
    /**
     * holds the svg shape elements array
     */
    public svgShapeElements: WritableSignal<DiagramSvgShapeI[]> = signal([]);
    /**
     * the shapes as rendered: each with the module and id of the record it shows and opens, the linked record for an element that links to a record
     */
    public shapes = computed<DiagramShapeViewI[]>(() => this.svgShapeElements().map(shape => ({
        elementId: shape.id,
        html: shape.html,
        module: shape.referenceModule ?? this.module(),
        recordId: shape.id
    })));

    /**
     * reference to the svg container
     * @private
     */
    @ViewChild('svgContainer', {read: ElementRef}) private svgContainer: ElementRef;

    constructor(private sanitizer: DomSanitizer,
                private renderer: Renderer2) {
    }

    /**
     * renders the picture again when it changed, other inputs such as the zoom only change its size
     * @param changes
     */
    public ngOnChanges(changes: SimpleChanges) {
        if (changes.svg) this.setSvgDocument();
    }

    public ngAfterViewInit() {
        this.setSvgDocument();
        this.followViewerSize();
    }

    /**
     * stops following the size of the viewer
     */
    public ngOnDestroy(): void {
        this.resizeObserver?.disconnect();
    }

    /**
     * follows the size of the viewer, the filled picture is fitted into it
     */
    private followViewerSize(): void {
        const element: HTMLElement = this.elementRef.nativeElement;
        this.resizeObserver = new ResizeObserver(() => this.viewerSize.set({width: element.clientWidth, height: element.clientHeight}));
        this.resizeObserver.observe(element);
    }

    /**
     * set the svg document content from the svg image
     * @private
     */
    private setSvgDocument() {

        if (!this.svgContainer || !this.svg()) return;

        const parser = new DOMParser();
        const svgString = atob(this.svg().replace('data:image/svg+xml;base64,', ''));
        const svgDoc = parser.parseFromString(svgString, 'image/svg+xml');
        const svgElement = svgDoc.getElementsByTagName('svg')[0];

        this.svgAttributes.set({
            height: svgElement.getAttribute('height'),
            width: svgElement.getAttribute('width'),
            viewBox: svgElement.getAttribute('viewBox'),
        });

        // a picture rendered before is removed first, otherwise its elements stay below the new ones
        this.appendedElements.forEach(element => this.renderer.removeChild(this.svgContainer.nativeElement, element));
        this.appendedElements = [];
        const shapeElements: DiagramSvgShapeI[] = [];

        Array.from(svgElement.children).forEach(c => {
            const dataset = (c.firstChild as HTMLElement).dataset;
            // other children are rendered normally
            if (!dataset.taskId && !dataset.referenceId) {
                this.renderer.appendChild(this.svgContainer.nativeElement, c);
                this.appendedElements.push(c);
            } else {
                // diagram shapes will be rendered in the template with additional directives
                shapeElements.push({
                    id: dataset.taskId || dataset.referenceId,
                    html: this.sanitizer.bypassSecurityTrustHtml(c.innerHTML),
                    referenceModule: dataset.taskId ? null : dataset.referenceModule
                });
            }
        });
        this.svgShapeElements.set(shapeElements);
    }
}