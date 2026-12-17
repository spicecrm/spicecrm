/**
 * @module ModuleReports
 */
import {ComponentRef} from '@angular/core';

/**
 * an item of the visualization of a report as the layout route returns it before the data is loaded
 */
export interface ReporterVisualizationLayoutItemI {
    /**
     * the visualization plugin the item is rendered with
     */
    plugin: string;
    /**
     * the position and size of the item within the visualization as css percentages
     */
    layout: {[style: string]: string};
    /**
     * the id of the item in the visualization params of the report
     */
    uid: string;
    /**
     * the settings of a chart rendered as placeholder while loading, without values; null for a plugin that renders no placeholder
     */
    data: unknown;
}

/**
 * what the visualization host sets on the component of a visualization item
 */
export interface ReporterVisualizationInstanceI {
    /**
     * the item with its position, size and data
     */
    vizdata: unknown;
    /**
     * true when the visualization is rendered in a dashlet
     */
    displayEmbedded: boolean;
    /**
     * true while the component renders a placeholder for the data that is loading, set only on components that render one
     */
    loading?: boolean;
}

/**
 * a component rendered for an item of the visualization, with the plugin and id it was rendered for
 */
export interface ReporterVisualizationComponentI {
    /**
     * the visualization plugin the component renders
     */
    plugin: string;
    /**
     * the id of the item in the visualization params of the report
     */
    uid: string;
    /**
     * the rendered component
     */
    ref: ComponentRef<ReporterVisualizationInstanceI>;
    /**
     * true while the component is a placeholder that never showed the data of the report
     */
    isPlaceholder: boolean;
}

/**
 * a list field of a report as the report record holds it
 */
export interface ReporterListFieldI {
    /**
     * the id of the field in the report
     */
    fieldid: string;
    /**
     * the name the column is labeled with
     */
    name: string;
    /**
     * 'yes' for a column shown, 'no' for one hidden by default, 'hidden' for one never shown
     */
    display: string;
    /**
     * the position of the column
     */
    sequence: number | string;
    /**
     * the width of the column
     */
    width: number | string;
    /**
     * the sort setting of the column
     */
    sort?: string;
}
