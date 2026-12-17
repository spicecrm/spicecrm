import {
  AfterViewInit,
  Component,
  effect,
  ElementRef,
  input,
  InputSignal,
  OnChanges,
  output,
  OutputEmitterRef,
  SimpleChanges,
  ViewChild,
  inject,
  OnDestroy
} from '@angular/core';
import {SpiceDiagramHostService, SpiceDiagramService} from "../services/spicediagrams.service";
import {
    DiagramHostEditorI,
    DiagramItemI,
    DiagramLinkChangeI,
    DiagramOptionsI,
    DiagramItemChangeI,
    DiagramReferenceElementI
} from "../interfaces/spicediagrams.interfaces";
import {model} from "../../../services/model.service";

@Component({
    selector: 'spice-diagram',
    templateUrl: '../templates/spicediagram.html',
    standalone: false,
    providers: [
        SpiceDiagramService,
        model
    ],
    host: {class: 'spice-display-block'},
    styles: [`
        .spice-diagram__container:focus {
            outline: none;
        }
    `]
})
export class SpiceDiagram implements AfterViewInit, OnChanges, OnDestroy {
    /**
     * holds the passed items of the diagram
     */
    public items: InputSignal<DiagramItemI[]> = input();
    /**
     * holds the diagram data
     */
    public diagramData: InputSignal<string> = input();
    /**
     * holds the diagram options
     */
    public options: InputSignal<DiagramOptionsI> = input();
    /**
     * holds the module name for editing
     */
    public module: InputSignal<string> = input();
    /**
     * the elements that stand for records, drawn into the diagram when it is loaded, undefined to leave them as saved
     */
    public referenceElements = input<DiagramReferenceElementI[]>();
    /**
     * emit on item create
     */
    public onItemChange$: OutputEmitterRef<DiagramItemChangeI> = output();
    /**
     * emit on item create
     */
    public onCreate$: OutputEmitterRef<DiagramItemI> = output();
    /**
     * emit on item create
     */
    public onDelete$: OutputEmitterRef<string> = output();
    /**
     * emit on diagram data change
     */
    public onDiagramDataChange$: OutputEmitterRef<{svg: string, xml: string}> = output();
    /**
     * emit when two items are linked
     */
    public onLink$: OutputEmitterRef<DiagramLinkChangeI> = output();

    /**
     * reference to the diagram container
     */
    @ViewChild('diagramContainer', {read: ElementRef}) diagramContainer: ElementRef;

    /**
     * the component around the diagram that zooms it and selects the records of its elements, missing when there is none
     */
    private host = inject(SpiceDiagramHostService, {optional: true});

    /**
     * the editor as registered with the host
     */
    private hostEditor: DiagramHostEditorI | undefined;

    constructor(public spiceDiagramService: SpiceDiagramService) {

        this.listenToCreateEvent();
        this.listenToDataChangeEvent();
        this.listenToLinkEvent();
        this.listenToDeleteEvent();
        this.listenToTypeChange();
    }

    public ngOnChanges(changes: SimpleChanges): void {
        if (changes.items) {
            this.spiceDiagramService.setItems(this.items());
        }

        if (changes.referenceElements) {
            this.spiceDiagramService.setReferenceElements(this.referenceElements());
        }

        if (changes.diagramData) {
            this.spiceDiagramService.loadData(this.diagramData());
        }

        if (changes.module) {
            this.spiceDiagramService.module = this.module();
        }
    }

    public ngAfterViewInit(): void {

        this.spiceDiagramService.initialize(this.diagramContainer.nativeElement, this.options()).subscribe(loaded => {
            if (loaded) {
                this.spiceDiagramService.loadData(this.diagramData());
                this.registerWithHost();
            }
        });
    }

    /**
     * focuses the diagram on a click into it, the editor only receives its keyboard shortcuts such as delete while it has the focus
     */
    public focusDiagram(): void {
        this.diagramContainer.nativeElement.focus({preventScroll: true});
    }

    /**
     * removes the editor from the host
     */
    public ngOnDestroy(): void {
        if (this.hostEditor) this.host?.unregister(this.hostEditor);
    }

    /**
     * registers the editor with the component around the diagram
     */
    private registerWithHost(): void {
        if (!this.host) return;
        this.hostEditor = {
            canvas: this.spiceDiagramService.bpmnJS.get('canvas'),
            linkElementReference: (elementId, reference) => this.spiceDiagramService.linkElementReference(elementId, reference)
        };
        this.host.register(this.hostEditor);
    }

    /**
     * listen to the type change event from the service and emit to the parent
     * @private
     */
    private listenToTypeChange() {
        effect(() => {
            const latestItemChange = this.spiceDiagramService.latestItemChange();
            if (latestItemChange) {
                this.onItemChange$.emit(latestItemChange);
            }
        });
    }

    /**
     * listen to the link event from the service and emit to the parent
     * @private
     */
    private listenToLinkEvent() {
        effect(() => {
            const latestLink = this.spiceDiagramService.latestLinkChange();
            if (latestLink) {
                this.onLink$.emit(latestLink);
            }
        });
    }

    /**
     * listen to the link event from the service and emit to the parent
     * @private
     */
    private listenToDeleteEvent() {
        effect(() => {
            const latestDeletedId = this.spiceDiagramService.latestDeletedItemId();
            if (latestDeletedId) {
                this.onDelete$.emit(latestDeletedId);
            }
        });
    }

    /**
     * listen to the data change event from the service and emit to the parent
     * @private
     */
    private listenToDataChangeEvent() {
        effect(() => {
            const diagramData = this.spiceDiagramService.diagramData();
            if (diagramData && this.diagramData() != diagramData.xml) {
                this.onDiagramDataChange$.emit(diagramData);
            }
        });
    }

    /**
     * listen to the create event from the service and emit to the parent
     * @private
     */
    private listenToCreateEvent() {
        effect(() => {
            const newItem = this.spiceDiagramService.latestCreatedItem();
            if (newItem) {
                this.onCreate$.emit(newItem);
            }
        });
    }
}