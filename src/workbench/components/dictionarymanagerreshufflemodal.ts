/**
 * @module WorkbenchModule
 */
import {ChangeDetectionStrategy, Component, input, output} from '@angular/core';

/**
 * confirmation for a dictionary reshuffle, warning when the database has to rebuild the table to reorder its columns
 */
@Component({
    selector: 'dictionary-manager-reshuffle-modal',
    templateUrl: '../templates/dictionarymanagerreshufflemodal.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class DictionaryManagerReshuffleModal {

    /**
     * whether the database can reposition the columns without rebuilding the table
     */
    public supportsDirectReshuffle = input<boolean>(false);

    /**
     * number of records that have to be copied when the table is rebuilt
     */
    public recordCount = input<number>(0);

    /**
     * emits true when the reshuffle is confirmed, false when it is cancelled
     */
    public response = output<boolean>();

    /**
     * modal wrapper, set by the modal service when the component is created
     */
    public self: any;

    /**
     * confirm the reshuffle and close
     */
    public confirm(): void {
        this.response.emit(true);
        this.self.destroy();
    }

    /**
     * close without reshuffling
     */
    public close(): void {
        this.response.emit(false);
        this.self.destroy();
    }
}
