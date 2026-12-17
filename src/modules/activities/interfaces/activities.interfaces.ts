/**
 * @module ModuleActivities
 */

/**
 * the AI summary of the activity history of a record
 */
export interface ActivitiesAISummaryI {
    /**
     * the summary text
     */
    summary: string;
    /**
     * the number of activities the summary was written from
     */
    itemcount: number;
    /**
     * the number of activities the record has in total
     */
    totalcount: number;
}
