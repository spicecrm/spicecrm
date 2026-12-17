/**
 * @module ObjectComponents
 */
import {ChangeDetectionStrategy, Component, inject, signal} from "@angular/core";
import {relatedmodels} from "../../services/relatedmodels.service";
import {modelutilities} from "../../services/modelutilities.service";
import {ObjectRelatedlistList} from './objectrelatedlistlist';
import {ObjectRelatedLinkConfigI, ObjectRelatedLinkDisplayI} from '../interfaces/objectcomponents.interfaces';

/**
 * related list of one module fed by several links of the parent, each record once with pills for the links it is related through in a first column
 */
@Component({
    selector: "object-relatedlist-list-multiple",
    templateUrl: "../templates/objectrelatedlistlistmultiple.html",
    providers: [relatedmodels],
    // the inherited list state is not reactive, OnPush would never repaint the loaded records
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectRelatedlistListMultiple extends ObjectRelatedlistList {

    /**
     * how the configured links are shown as pills, by link name
     */
    public linkDisplays = signal<Record<string, ObjectRelatedLinkDisplayI>>({});

    /**
     * the width of the relationship column when the links are shown short, null to size it like the other columns
     */
    public linkColumnWidth = signal<string>(null);

    /**
     * picks a readable text colour for the link pills
     */
    private modelutilities = inject(modelutilities);

    /**
     * sets up the related models for the configured links, new and selected records are related through the default link
     */
    public initializeRelatedModelService(): void {
        super.initializeRelatedModelService();

        const links: ObjectRelatedLinkConfigI[] = (this.componentconfig.links ?? []).filter((linkConfig: ObjectRelatedLinkConfigI) => !!linkConfig.link);
        if (links.length == 0) return;

        const defaultLink: string = (links.find(linkConfig => linkConfig.default) ?? links[0]).link;
        this.relatedmodels.linkName = defaultLink;
        this.relatedmodels.additionalLinks = links.map(linkConfig => linkConfig.link).filter(linkName => linkName != defaultLink);
        this.linkDisplays.set(Object.fromEntries(links.map(linkConfig => [linkConfig.link, this.getLinkDisplay(linkConfig)])));

        // a pill with one letter and the gap to the next one need about 2.25rem, plus the cell padding
        if (this.componentconfig.shortlinklabels) this.linkColumnWidth.set(`${links.length * 2.25 + 1.5}rem`);
    }

    /**
     * how a configured link is shown, labelled with the label of its link field when none is configured, with its first letter only when the componentconfig sets shortlinklabels
     * @param linkConfig
     */
    private getLinkDisplay(linkConfig: ObjectRelatedLinkConfigI): ObjectRelatedLinkDisplayI {
        const labelName = linkConfig.label || this.metadata.fieldDefs[this.model.module]?.[linkConfig.link]?.vname;
        const label: string = labelName ? this.language.getLabel(labelName) : linkConfig.link;

        return {
            label: this.componentconfig.shortlinklabels ? label.charAt(0).toUpperCase() : label,
            title: label,
            color: linkConfig.color || undefined,
            textColor: linkConfig.color ? this.modelutilities.getReadableTextColor(linkConfig.color) : undefined
        };
    }
}
