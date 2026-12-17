/**
 * @module WorkbenchModule
 */
import {Component, ComponentRef, ChangeDetectionStrategy} from '@angular/core';
import {ModalComponentI} from "../../objectcomponents/interfaces/objectcomponents.interfaces";

@Component({
    selector: 'dictionary-manager-query-modal-details',
    templateUrl: '../templates/dictionarymanagerquerymodaldetails.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class DictionaryManagerQueryModalDetails implements ModalComponentI {
    /**
     * reference to this component
     */
    public self: ComponentRef<this>;

    /**
     * the record to be displayed
     */
    public record: any;

    /**
     * the column names for the record
     */
    public get recordColumns(): string[] {
        return this.record ? Object.keys(this.record) : [];
    }

    /**
     * close the modal
     */
    public close() {
        this.self.destroy();
    }
}
