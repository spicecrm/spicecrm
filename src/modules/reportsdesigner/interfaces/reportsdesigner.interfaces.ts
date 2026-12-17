/**
 * @module ModuleReportsDesigner
 */

/**
 * a type a data series of a chart can be rendered as, offered in the "render as" select of the data series
 */
export interface ReportsDesignerRendererOptionI {
    /**
     * the value stored as renderer of the data series
     */
    value: string;
    /**
     * the label key of the option
     */
    label: string;
}
