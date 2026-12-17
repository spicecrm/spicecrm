import BaseRenderer from 'diagram-js/lib/draw/BaseRenderer';

import {
    append as svgAppend,
    attr as svgAttr,
    create as svgCreate,
    remove as svgRemove
} from 'tiny-svg';

import {is} from 'bpmn-js/lib/util/ModelUtil';
import {isAny} from 'bpmn-js/lib/features/modeling/util/ModelingUtil';

import {
    isTypedEvent,
    isThrowEvent,
    isCollection,
    getDi,
    getSemantic,
    getCirclePath,
    getRoundRectPath,
    getDiamondPath,
    getRectPath,
    getFillColor,
    getStrokeColor,
    getLabelColor
} from 'bpmn-js/lib/draw/BpmnRenderUtil';

import {
    isObject,
    assign,
    forEach
} from 'min-dash';

const HIGH_PRIORITY = 1500,
    TASK_BORDER_RADIUS = 2;

/**
 * the task icons the bpmn-font has no glyph for, by icon name: a filled path in a 24 x 24 box drawn inside the event circle
 */
const CUSTOM_ICON_PATHS = {
    // a large and a small four pointed sparkle - the AI task
    'ai-task': 'M10 4 L12.2 10.8 L19 13 L12.2 15.2 L10 22 L7.8 15.2 L1 13 L7.8 10.8 Z M19 1 L20 4 L23 5 L20 6 L19 9 L18 6 L15 5 L18 4 Z',
    // a bell with its clapper - the notification task
    'notification-bell': 'M12 2 C8.4 2 6.5 4.8 6.5 8.2 V12.8 L4.5 16.5 H19.5 L17.5 12.8 V8.2 C17.5 4.8 15.6 2 12 2 Z M9.5 18 A2.5 2.5 0 0 0 14.5 18 Z'
};

/**
 * show the custom icons in the palette and the context pad, which render the bpmn-font class bpmn-icon-<icon>, as event circles like the other task types
 */
function registerCustomIconStyles() {
    if (document.getElementById('spice-bpmn-custom-icons')) return;

    const rules = Object.entries(CUSTOM_ICON_PATHS).map(([icon, path]) => {
        // drawn like the shape in the diagram: an event circle with the icon at 55 percent in its middle
        const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10.8" fill="none" stroke="black" stroke-width="1.4"/><path transform="translate(5.4 5.4) scale(0.55)" d="${path}"/></svg>`;
        const mask = `url("data:image/svg+xml,${encodeURIComponent(svg)}") center / contain no-repeat`;
        return `.bpmn-icon-${icon}::before { content: ''; display: inline-block; width: 1em; height: 1em; background-color: currentColor; -webkit-mask: ${mask}; mask: ${mask}; }`;
    });

    const style = document.createElement('style');
    style.id = 'spice-bpmn-custom-icons';
    style.textContent = rules.join('\n');
    document.head.appendChild(style);
}

export default class SpiceRenderer extends BaseRenderer {

    constructor(eventBus, bpmnRenderer, config, styles, pathMap) {
        super(eventBus, HIGH_PRIORITY);

        this.bpmnRenderer = bpmnRenderer;
        if ( config && config.defaultStrokeColor) {
            this.defaultStrokeColor = config.defaultStrokeColor;
            this.defaultFillColor = config.defaultFillColor;
        }

        this.computeStyle = styles.computeStyle;
        this.pathMap = pathMap;

        registerCustomIconStyles();
    }

    /**
     * necessary to enable draw shape
     * @param element
     * @returns {boolean}
     */
    canRender(element) {
        return is(element, 'bpmn:BaseElement');
    }

    /**
     * customized draw shape
     * @param parentNode
     * @param element
     * @returns {*}
     */
    drawShape(parentNode, element) {

        if (element.type == 'label') {
            return this.bpmnRenderer.drawShape(parentNode, element);
        }

        const icon = element.businessObject.$attrs.icon;

        const eType = element.type;
        /**
         * sms task
         */
        if (icon == 'end-event-message') {
            return this.drawStartEvent(parentNode, element, 'bpmn:MessageEventDefinition', true);
        }
        /**
         * email task
         */
        if (icon == 'start-event-message') {
            return this.drawStartEvent(parentNode, element, 'bpmn:MessageEventDefinition');
        }
        /**
         * system task
         */
        if (icon == 'start-event-condition') {
            return this.drawStartEvent(parentNode, element, 'bpmn:ConditionalEventDefinition');
        }

        // email opt out task
        if (icon == 'end-event-error') {
            return this.drawStartEvent(parentNode, element, 'bpmn:ErrorEventDefinition', true);
        }

        // email event handle task
        if (icon == 'end-event-signal') {
            return this.drawStartEvent(parentNode, element, 'bpmn:SignalEventDefinition', true);
        }

        // ai task, notification task
        if (CUSTOM_ICON_PATHS[icon]) {
            return this.drawCustomIconEvent(parentNode, element, CUSTOM_ICON_PATHS[icon]);
        }

        const shape = this.bpmnRenderer.drawShape(parentNode, element);

        return shape;
    }

    /**
     * customized get shape path
     * @param shape
     * @returns {*}
     */
    getShapePath(shape) {

        const icon = shape.businessObject.$attrs.icon;

        const sType = shape.type;

        if (icon == 'start-event-message') {
            shape.type = 'bpmn:EventBasedGateway';
        }

        const path = this.bpmnRenderer.getShapePath(shape);

        shape.type = sType;

        return path;
    }

    /**
     * customized draw start event
     * @see bpmnRenderer.handlers['bpmn:StartEvent']
     * @param parentGfx
     * @param element
     * @returns {*}
     */
    drawStartEvent(parentGfx, element, innerType, fill = false) {

        var attrs = {
            fill: getFillColor(element, this.defaultFillColor),
            stroke: getStrokeColor(element, this.defaultStrokeColor)
        };

        var circle = this.bpmnRenderer.handlers['bpmn:Event'](parentGfx, element, attrs);

        this.renderEventContent(element, parentGfx, innerType, fill);

        return circle;
    }

    /**
     * draw an event circle with a custom icon inside
     * @param parentGfx
     * @param element
     * @param iconPath the filled path of the icon in a 24 x 24 box
     * @returns {*}
     */
    drawCustomIconEvent(parentGfx, element, iconPath) {

        const stroke = getStrokeColor(element, this.defaultStrokeColor);

        const circle = this.bpmnRenderer.handlers['bpmn:Event'](parentGfx, element, {
            fill: getFillColor(element, this.defaultFillColor),
            stroke: stroke
        });

        // the 24 x 24 icon scaled to 60 percent of the circle and centered in it
        const size = Math.min(element.width, element.height) * 0.6;
        const scale = size / 24;
        const icon = svgCreate('path');
        svgAttr(icon, {
            d: iconPath,
            fill: stroke,
            stroke: 'none',
            transform: `translate(${(element.width - size) / 2}, ${(element.height - size) / 2}) scale(${scale})`
        });
        svgAppend(parentGfx, icon);

        return circle;
    }

    renderEventContent(element, parentGfx, innerType, fill = false) {

        if (innerType == 'bpmn:MessageEventDefinition') {
            return this.bpmnRenderer.handlers['bpmn:MessageEventDefinition'](parentGfx, element, fill);
        }

        if (innerType == 'bpmn:TimerEventDefinition') {
            return this.bpmnRenderer.handlers['bpmn:TimerEventDefinition'](parentGfx, element, fill);
        }

        if (innerType == 'bpmn:ConditionalEventDefinition') {
            return this.bpmnRenderer.handlers['bpmn:ConditionalEventDefinition'](parentGfx, element);
        }

        if (innerType == 'bpmn:SignalEventDefinition') {
            return this.bpmnRenderer.handlers['bpmn:SignalEventDefinition'](parentGfx, element, fill);
        }

        if (innerType == 'bpmn:EscalationEventDefinition') {
            return this.bpmnRenderer.handlers['bpmn:EscalationEventDefinition'](parentGfx, element, fill);
        }

        if (innerType == 'bpmn:LinkEventDefinition') {
            return this.bpmnRenderer.handlers['bpmn:LinkEventDefinition'](parentGfx, element, fill);
        }

        if (innerType == 'bpmn:ErrorEventDefinition') {
            return this.bpmnRenderer.handlers['bpmn:ErrorEventDefinition'](parentGfx, element, fill);
        }

        if (innerType == 'bpmn:CancelEventDefinition') {
            return this.bpmnRenderer.handlers['bpmn:CancelEventDefinition'](parentGfx, element, fill);
        }

        if (innerType == 'bpmn:CompensateEventDefinition') {
            return this.bpmnRenderer.handlers['bpmn:CompensateEventDefinition'](parentGfx, element, fill);
        }

        if (innerType == 'bpmn:TerminateEventDefinition') {
            return this.bpmnRenderer.handlers['bpmn:TerminateEventDefinition'](parentGfx, element, fill);
        }

        return null;
    }

    drawEvent(element, parentGfx) {

        var pathData = this.pathMap.getScaledPath('GATEWAY_EVENT_BASED', {
            xScaleFactor: 0.18,
            yScaleFactor: 0.18,
            containerWidth: element.width,
            containerHeight: element.height,
            position: {
                mx: 0.36,
                my: 0.44
            }
        });

        var attrs = {
            strokeWidth: 2,
            fill: getFillColor(element, 'none'),
            stroke: getStrokeColor(element, this.defaultStrokeColor)
        };

        /* event path */ this.drawPath(parentGfx, pathData, attrs);
    }


    drawCircle(parentGfx, width, height, offset, attrs) {

        if (isObject(offset)) {
            attrs = offset;
            offset = 0;
        }

        offset = offset || 0;

        attrs = this.computeStyle(attrs, {
            stroke: 'black',
            strokeWidth: 2,
            fill: 'white'
        });

        if (attrs.fill === 'none') {
            delete attrs.fillOpacity;
        }

        var cx = width / 2,
            cy = height / 2;

        var circle = svgCreate('circle');
        svgAttr(circle, {
            cx: cx,
            cy: cy,
            r: Math.round((width + height) / 4 - offset)
        });
        svgAttr(circle, attrs);

        svgAppend(parentGfx, circle);

        return circle;
    }

    drawPath(parentGfx, d, attrs) {

        attrs = this.computeStyle(attrs, [ 'no-fill' ], {
            strokeWidth: 2,
            stroke: 'black'
        });

        var path = svgCreate('path');
        svgAttr(path, { d: d });
        svgAttr(path, attrs);

        svgAppend(parentGfx, path);

        return path;
    }
}

SpiceRenderer.$inject = ['eventBus', 'bpmnRenderer', 'config.bpmnRenderer', 'styles', 'pathMap'];
