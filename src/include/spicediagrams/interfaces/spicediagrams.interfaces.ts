import {SafeHtml} from "@angular/platform-browser";
import {SpiceBeanI} from "../../../objectcomponents/interfaces/objectcomponents.interfaces";

export interface BpmnInstanceI {
    get(service: string),
    saveXML(): Promise<{xml: string}>,
    importXML(xml: string),
    destroy(),
    createDiagram(),
    attachTo(el: any),
    detach(),
    clear(),
    saveSVG(): Promise<{svg: string}>,
}

export interface DiagramItemI {
    id: string;
    type: string;
    name: string;
    nextItems: DiagramNextItemI[];
    data: SpiceBeanI
}

export interface DiagramNextItemI {
    id: string;
    name?: string;
}

export interface DiagramOptionsI {
    /**
     * if true show the icon-buttons for each available type in the palette panel
     */
    hideCreateItemButtonsInPalette?: boolean;
}

export interface DiagramLinkChangeI {
    fromId: string;
    nextId: string;
    action: 'change' | 'delete';
}

export interface DiagramItemChangeI {
    id: string;
    type: string;
    name: string;
}

/**
 * bpmn-js diagram element structure
 */
export interface BpmnElementI {
    id: string,
    type: 'bpmn:IntermediateThrowEvent' | 'bpmn:EndEvent' | 'bpmn:StartEvent' | 'bpmn:ExclusiveGateway' | 'bpmn:EventBasedGateway' | 'bpmn:TextAnnotation' | 'label';
    source: BpmnElementI,
    target: BpmnElementI,
    x: number,
    y: number,
    width?: number,
    height?: number,
    incoming?: BpmnElementI[],
    outgoing?: BpmnElementI[],
    waypoints?: {x: number, y: number}[],
    businessObject: {
        name?: string;
        eventDefinitions: { $type: string }[]
        $type?: string;
        incoming?: any[];
        $attrs: {
            taskId: string,
            replacedShapeRefId?: string,
            referenceModule?: string,
            referenceId?: string
        }
        sourceRef: { $attrs: { taskId: string } }
        targetRef: { $attrs: { taskId: string } }
    };
}

/**
 * bpmn-js diagram event structure
 */
export interface BpmnEventI {
    element?: BpmnElementI;
    delegateTarget?: HTMLElement;
    type: string;
    context: {
        element: BpmnElementI,
        newLabel: string,
        shape: BpmnElementI,
        newData: { eventDefinitionType: string, type: string, businessObject: { $attrs: { taskId: string } } },
        oldShape: BpmnElementI,
        newShape: BpmnElementI,
    }

}

export interface BpmnSVGAttributesI {
    viewBox: string;
    width: string;
    height: string;
}
/**
 * the part of the bpmn-js canvas the zoom of a diagram uses: reads the zoom without arguments, sets it with a scale or fits the viewport
 */
export interface DiagramCanvasI {
    zoom(scale?: number | 'fit-viewport', center?: 'auto'): number;
}

/**
 * a shape read from the picture of a diagram: its svg and either the id of its diagram item or the module and id of the record it stands for, the module null for an item
 */
export interface DiagramSvgShapeI {
    id: string;
    html: SafeHtml;
    referenceModule: string | null;
}

/**
 * a request of a diagram editor to its host to link an element to a record: the element, its type and the record it links to so far
 */
export interface DiagramReferenceElementRequestI {
    elementId: string;
    type: string;
    referenceId: string | null;
}

/**
 * a diagram editor as registered with its host: its canvas for the zoom and the function that links an element to a record
 */
export interface DiagramHostEditorI {
    canvas: DiagramCanvasI;
    linkElementReference(elementId: string, reference: DiagramReferenceI): void;
}

/**
 * a shape of the diagram viewer as rendered: its svg, the id of its diagram item and the record it shows, module and record id null when it has none
 */
export interface DiagramShapeViewI {
    elementId: string;
    html: SafeHtml;
    module: string | null;
    recordId: string | null;
}

/**
 * the record an element of a diagram stands for instead of an item: its module, its id and the label shown on the element
 */
export interface DiagramReferenceI {
    referenceModule: string;
    referenceId: string;
    label: string;
}

/**
 * an element of a diagram that stands for a record instead of an item, e.g. a start event for a preceding process: its bpmn type and the record
 */
export interface DiagramReferenceElementI extends DiagramReferenceI {
    type: string;
}
