import {Pipe, PipeTransform} from '@angular/core';
import {AdminGroupI} from "../interfaces/systemui.interfaces";

/**
 * filters the admin groups by a search term matched against the group and its admin components
 */
@Pipe({
    name: 'adminMenuManagerFilterGroups',
    pure: true
})
export class AdminMenuManagerFilterGroupsPipe implements PipeTransform {

    /**
     * return the admin groups whose name, label or admin components contain the search term, or all groups when no term is set
     * @param groups
     * @param searchTerm
     * @param componentSearchTexts the lower case search text of the admin components per group name
     */
    public transform(groups: AdminGroupI[], searchTerm: string, componentSearchTexts: Record<string, string> = {}): AdminGroupI[] {

        const term = searchTerm?.toLowerCase().trim();

        if (!term) return groups;

        return groups.filter(group => group.name?.toLowerCase().includes(term) || group.label?.toLowerCase().includes(term) || componentSearchTexts[group.name]?.includes(term));
    }
}
