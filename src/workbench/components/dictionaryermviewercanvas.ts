/**
 * @module WorkbenchModule
 */
import {afterRenderEffect, Component, computed, ElementRef, inject, OnDestroy, Renderer2, signal, untracked, viewChild} from '@angular/core';
import {ERM_HEADER_HEIGHT, ERM_ROW_HEIGHT, ErmViewerService} from '../services/ermviewer.service';
import {backend} from '../../services/backend.service';
import {modal} from '../../services/modal.service';
import {toast} from '../../services/toast.service';
import {language} from '../../services/language.service';
import {ErmEdgeViewI, ErmEntityI, ErmNodeRowViewI, ErmNodeViewI, ErmViewportI} from '../interfaces/workbench.interfaces';

/**
 * the largest width or height of an exported png in pixels, larger canvases are not drawn by every browser
 */
const PNG_MAX_SIZE = 16000;

/**
 * the diagram of the ERM viewer with its toolbar: draws the entity boxes and relationships as svg and lets the user pan, zoom, drag boxes and navigate
 */
@Component({
    selector: 'dictionary-erm-viewer-canvas',
    templateUrl: '../templates/dictionaryermviewercanvas.html',
    standalone: false
})
export class DictionaryErmViewerCanvas implements OnDestroy {
    /**
     * the ERM viewer service
     */
    public ermviewer = inject(ErmViewerService);
    /**
     * the backend service requesting the PDF
     */
    private backend = inject(backend);
    /**
     * the modal service showing the wait dialog
     */
    private modal = inject(modal);
    /**
     * the toast service reporting a failed PDF
     */
    private toast = inject(toast);
    /**
     * the language service translating the hint of the second level
     */
    private language = inject(language);
    /**
     * the height of an entity box header
     */
    public headerHeight = ERM_HEADER_HEIGHT;
    /**
     * the height of a field row
     */
    public rowHeight = ERM_ROW_HEIGHT;
    /**
     * the pan and zoom of the diagram
     */
    public viewport = signal<ErmViewportI>({x: 0, y: 0, k: 1});
    /**
     * the svg transform of the pan and zoom
     */
    public viewTransform = computed<string>(() => `translate(${this.viewport().x},${this.viewport().y}) scale(${this.viewport().k})`);
    /**
     * whether the legend is expanded
     */
    public isLegendOpen = signal<boolean>(true);
    /**
     * whether the diagram is being panned
     */
    public isPanning = signal<boolean>(false);
    /**
     * the edges ready to be drawn
     */
    public edgeViews = computed<ErmEdgeViewI[]>(() => {
        this.ermviewer.nodes();
        return this.ermviewer.buildEdgeViews();
    });
    /**
     * the entity boxes ready to be drawn
     */
    public nodeViews = computed<ErmNodeViewI[]>(() => {
        const highlighted = this.ermviewer.getHighlightedIds();
        const selectedId = this.ermviewer.selectedId();
        const selectedField = this.ermviewer.selectedField();
        const focusId = this.ermviewer.mode() === 'focus' ? this.ermviewer.focusId() : null;
        return this.ermviewer.nodes().map(node => {
            const entity = node.entity;
            const isMarked = selectedId === node.id || focusId === node.id;
            return {
                id: node.id,
                transform: `translate(${node.x - node.w / 2},${node.y - node.h / 2})`,
                name: entity.name,
                title: `${entity.name} – ${entity.table}${entity.module ? ' (' + entity.module + ')' : ''}`,
                w: node.w,
                h: node.h,
                headerColor: this.ermviewer.getHeaderColor(entity),
                strokeColor: selectedId === node.id ? '#0176d3' : (focusId === node.id ? '#3e3e3c' : '#8c8c8c'),
                strokeWidth: isMarked ? 2 : 1,
                opacity: highlighted && !highlighted.has(node.id) ? 0.25 : 1,
                rows: node.rows.map((row, index) => ({...row, y: ERM_HEADER_HEIGHT + index * ERM_ROW_HEIGHT, fill: selectedField?.entityId === node.id && selectedField.fieldName === row.name && !row.isSubField ? '#d8e6fe' : (index % 2 ? '#f1f1f1' : '#fff'), isToggle: row.role === 'more' || row.role === 'less'}))
            };
        });
    });
    /**
     * the entities focused before the current one, the last five
     */
    public breadcrumbs = computed<{index: number, entity: ErmEntityI}[]>(() => {
        const history = this.ermviewer.history();
        return history.map((id, index) => ({index, entity: this.ermviewer.getEntity(id)})).slice(-5);
    });
    /**
     * the hint on the second level button when two levels would show too many entities
     */
    public twoLevelsHint = computed<string>(() => this.ermviewer.isTwoLevelsTooMany() ? this.language.getLabelFormatted('MSG_ERM_LEVEL_LIMITED', [this.ermviewer.twoLevelEntityCount()]) : null);
    /**
     * the focused entity
     */
    public focusEntity = computed<ErmEntityI>(() => this.ermviewer.getEntity(this.ermviewer.focusId()));
    /**
     * the svg element
     */
    private svg = viewChild<ElementRef<SVGSVGElement>>('svg');
    /**
     * the group holding the drawn diagram, serialized for the export
     */
    private diagram = viewChild<ElementRef<SVGGElement>>('diagram');
    /**
     * the renderer registering the listeners of a drag
     */
    private renderer = inject(Renderer2);
    /**
     * what is dragged: a box or the whole diagram
     */
    private drag: {nodeId: string, startX: number, startY: number, originX: number, originY: number} = null;
    /**
     * whether the mouse moved since the button went down, which turns the following click into the end of a drag
     */
    private hasMoved = false;
    /**
     * removes the listeners of the current drag
     */
    private dragCleanups: (() => void)[] = [];
    /**
     * fits the diagram into the view whenever the service asks for it
     */
    private fitOnRequest = afterRenderEffect(() => {
        this.ermviewer.fitRequest();
        untracked(() => this.fit());
    });
    /**
     * centers the requested entity in the view
     */
    private centerOnRequest = afterRenderEffect(() => {
        const id = this.ermviewer.centerRequest();
        if (id) untracked(() => this.center(id));
    });

    /**
     * removes the listeners of a drag still running
     */
    public ngOnDestroy(): void {
        this.stopDrag();
    }

    /**
     * starts dragging a box
     * @param event
     * @param nodeId
     */
    public startNodeDrag(event: MouseEvent, nodeId: string): void {
        event.stopPropagation();
        const node = this.ermviewer.getNode(nodeId);
        this.startDrag(event, nodeId, node.x, node.y);
    }

    /**
     * starts panning the diagram
     * @param event
     */
    public startPan(event: MouseEvent): void {
        this.isPanning.set(true);
        this.startDrag(event, null, this.viewport().x, this.viewport().y);
    }

    /**
     * selects a box, unless the click ends a drag
     * @param event
     * @param nodeId
     */
    public selectNode(event: MouseEvent, nodeId: string): void {
        event.stopPropagation();
        if (!this.hasMoved) this.ermviewer.select(nodeId);
    }

    /**
     * shows all fields of a box or collapses it again
     * @param event
     * @param nodeId
     */
    public toggleRows(event: MouseEvent, nodeId: string): void {
        event.stopPropagation();
        if (!this.hasMoved) this.ermviewer.toggleExpanded(nodeId);
    }

    /**
     * selects the field of a row and shows its relationships, a composite domain also shows or hides its columns; does nothing when the click ends a drag
     * @param event
     * @param nodeId
     * @param row
     */
    public clickRow(event: MouseEvent, nodeId: string, row: ErmNodeRowViewI): void {
        event.stopPropagation();
        if (this.hasMoved) return;
        if (row.isExpandable) this.ermviewer.toggleDomain(nodeId, row.name);
        if (!row.isSubField) this.ermviewer.selectField(nodeId, row.name);
    }

    /**
     * selects the relationship of an edge, unless the click ends a drag
     * @param event
     * @param edgeId
     */
    public selectEdge(event: MouseEvent, edgeId: string): void {
        event.stopPropagation();
        if (this.hasMoved) return;
        this.ermviewer.selectEdge(this.ermviewer.edges().find(edge => edge.id === edgeId));
    }

    /**
     * clears the selection on a click into the empty diagram, unless the click ends a drag
     */
    public clickBackground(): void {
        if (!this.hasMoved) this.ermviewer.clearSelection();
    }

    /**
     * highlights the neighbours of the box under the mouse in the overview
     * @param nodeId
     */
    public setHover(nodeId: string): void {
        if (this.ermviewer.mode() === 'overview' && !this.drag) this.ermviewer.hoverId.set(nodeId);
    }

    /**
     * zooms around the mouse position
     * @param event
     */
    public zoomWheel(event: WheelEvent): void {
        event.preventDefault();
        const bounds = this.svg().nativeElement.getBoundingClientRect();
        this.zoomAt(Math.exp(-event.deltaY * 0.0015), event.clientX - bounds.left, event.clientY - bounds.top);
    }

    /**
     * zooms in or out around the center of the view
     * @param factor
     */
    public zoom(factor: number): void {
        const bounds = this.svg().nativeElement.getBoundingClientRect();
        this.zoomAt(factor, bounds.width / 2, bounds.height / 2);
    }

    /**
     * fits the whole diagram into the view
     */
    public fit(): void {
        const nodes = this.ermviewer.nodes();
        const svg = this.svg()?.nativeElement;
        if (!nodes.length || !svg) return;
        const bounds = svg.getBoundingClientRect();
        const box = this.getDiagramBounds();
        const k = Math.min(1.4, Math.min((bounds.width - 60) / (box.w || 1), (bounds.height - 60) / (box.h || 1)));
        this.viewport.set({k, x: bounds.width / 2 - (box.x0 + box.w / 2) * k, y: bounds.height / 2 - (box.y0 + box.h / 2) * k});
    }

    /**
     * downloads the current diagram as svg file
     */
    public exportSvg(): void {
        this.downloadBlob(new Blob([this.buildSvg()], {type: 'image/svg+xml'}), 'svg');
    }

    /**
     * downloads the current diagram as png file, rendered at twice its size as long as the browser can draw it
     */
    public exportPng(): void {
        const svg = this.buildSvg();
        const box = this.getDiagramBounds();
        const scale = Math.min(2, PNG_MAX_SIZE / Math.max(box.w + 80, box.h + 80));
        const image = new Image();
        image.onload = () => {
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(image.width * scale);
            canvas.height = Math.round(image.height * scale);
            canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
            canvas.toBlob(blob => this.downloadBlob(blob, 'png'), 'image/png');
        };
        image.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
    }

    /**
     * downloads the PDF documentation of the focus view generated by the backend: the diagram, then all definitions on the canvas starting with the focused one, with their fields, domains and domain validations
     */
    public exportPdf(): void {
        const focusId = this.ermviewer.focusId();
        const otherIds = this.ermviewer.nodes()
            .filter(node => node.id !== focusId)
            .sort((a, b) => a.entity.name.localeCompare(b.entity.name))
            .map(node => node.id);
        const awaitModal = this.modal.await('LBL_ERM_GENERATING_PDF');
        this.backend.downloadFile(
            {route: 'dictionary/erm/pdf', method: 'POST', body: {definitionIds: [focusId, ...otherIds], svg: this.buildSvg()}},
            this.getFileName('pdf'),
            'application/pdf'
        ).subscribe({
            next: () => awaitModal.emit(true),
            error: () => {
                awaitModal.emit(true);
                this.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
            }
        });
    }

    /**
     * serializes the drawn diagram into a standalone svg document with a white background
     */
    private buildSvg(): string {
        const box = this.getDiagramBounds();
        const [x0, y0, w, h] = [box.x0 - 40, box.y0 - 40, box.w + 80, box.h + 80];
        const content = new XMLSerializer().serializeToString(this.diagram().nativeElement).replace(/ filter="url\(#erm-shadow\)"/g, '');
        return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${x0} ${y0} ${w} ${h}" width="${w}" height="${h}"><rect x="${x0}" y="${y0}" width="${w}" height="${h}" fill="#fff"/>${content}</svg>`;
    }

    /**
     * offers a file to the browser for download, named after the focused entity
     * @param blob
     * @param extension
     */
    private downloadBlob(blob: Blob, extension: string): void {
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = this.getFileName(extension);
        link.click();
        URL.revokeObjectURL(link.href);
    }

    /**
     * the name of a downloaded file: erm_ followed by the focused entity or overview
     * @param extension
     */
    private getFileName(extension: string): string {
        return 'erm_' + (this.ermviewer.mode() === 'focus' ? this.focusEntity().name : 'overview') + '.' + extension;
    }

    /**
     * registers the listeners following the mouse until the button is released
     * @param event
     * @param nodeId
     * @param originX
     * @param originY
     */
    private startDrag(event: MouseEvent, nodeId: string, originX: number, originY: number): void {
        this.stopDrag();
        this.hasMoved = false;
        this.drag = {nodeId, startX: event.clientX, startY: event.clientY, originX, originY};
        this.dragCleanups = [
            this.renderer.listen('document', 'mousemove', (moveEvent: MouseEvent) => this.moveDrag(moveEvent)),
            this.renderer.listen('document', 'mouseup', () => this.stopDrag())
        ];
    }

    /**
     * moves the dragged box or pans the diagram
     * @param event
     */
    private moveDrag(event: MouseEvent): void {
        const dx = event.clientX - this.drag.startX;
        const dy = event.clientY - this.drag.startY;
        if (Math.abs(dx) + Math.abs(dy) > 3) this.hasMoved = true;
        if (!this.drag.nodeId) {
            this.viewport.update(viewport => ({...viewport, x: this.drag.originX + dx, y: this.drag.originY + dy}));
        } else if (this.hasMoved) {
            const k = this.viewport().k;
            this.ermviewer.moveNode(this.drag.nodeId, this.drag.originX + dx / k, this.drag.originY + dy / k);
        }
    }

    /**
     * ends the current drag and removes its listeners
     */
    private stopDrag(): void {
        this.dragCleanups.forEach(cleanup => cleanup());
        this.dragCleanups = [];
        this.drag = null;
        this.isPanning.set(false);
    }

    /**
     * zooms by a factor keeping the given point of the view in place
     * @param factor
     * @param x
     * @param y
     */
    private zoomAt(factor: number, x: number, y: number): void {
        this.viewport.update(viewport => {
            const k = Math.max(0.08, Math.min(3, viewport.k * factor));
            return {k, x: x - (x - viewport.x) * (k / viewport.k), y: y - (y - viewport.y) * (k / viewport.k)};
        });
    }

    /**
     * centers an entity in the view, zooming in when the view is too far out
     * @param id
     */
    private center(id: string): void {
        const node = this.ermviewer.getNode(id);
        const svg = this.svg()?.nativeElement;
        if (!node || !svg) return;
        const bounds = svg.getBoundingClientRect();
        const k = Math.max(this.viewport().k, 0.9);
        this.viewport.set({k, x: bounds.width / 2 - node.x * k, y: bounds.height / 2 - node.y * k});
        this.ermviewer.centerRequest.set(null);
    }

    /**
     * returns the bounding box of all boxes
     */
    private getDiagramBounds(): {x0: number, y0: number, w: number, h: number} {
        const nodes = this.ermviewer.nodes();
        const x0 = Math.min(...nodes.map(node => node.x - node.w / 2));
        const y0 = Math.min(...nodes.map(node => node.y - node.h / 2));
        const x1 = Math.max(...nodes.map(node => node.x + node.w / 2));
        const y1 = Math.max(...nodes.map(node => node.y + node.h / 2));
        return {x0, y0, w: x1 - x0, h: y1 - y0};
    }
}
