/**
 * @module ObjectFields
 */
import {ChangeDetectionStrategy, Component, inject, OnInit, signal, WritableSignal} from '@angular/core';
import {modellist} from '../../services/modellist.service';
import {popup} from '../../services/popup.service';
import {fieldRelate} from './fieldrelate';

/**
 * a relate field that lists what it may be set to as radio buttons instead of a lookup dropdown
 *
 * The same field as the one it extends, in every respect but how it is shown: it is configured
 * with the same relate filter, searches the same way and writes the same two fields. What changes
 * is that it does not wait to be typed into. A relate tied to a parent field usually has few
 * candidates - the sites of this account, the locations of this company code - and a seller who
 * has to guess at a search term to discover there are three of them is being asked to work for
 * what the field already knows.
 *
 * So it asks on arrival and lays the answer out. Where the parent has nothing related to it, it
 * renders nothing at all rather than an empty list: a field offering no choice is noise in a form,
 * and the fields around it are what the record is filled in with.
 */
@Component({
    selector: 'field-relate-radio',
    templateUrl: '../templates/fieldrelateradio.html',
    providers: [popup, modellist],
    // Eager, as the relate field this extends is: the field machinery under both of them - the
    // view mode, the model's data, the messages - is plain mutable state that announces itself
    // through observables the template does not read. Under OnPush the field never leaves display
    // mode. It can go OnPush with the rest of the field layer, and not on its own.
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class fieldRelateRadio extends fieldRelate implements OnInit {

    /**
     * how many candidates are offered where the field set says nothing else
     *
     * A radio list is for a choice that can be read at a glance. Past this many the list is the
     * wrong shape for the question, and what comes back is cut off rather than paged.
     */
    private static readonly LIMIT = 50;

    /**
     * what the field may be set to, as the radios draw it
     */
    public candidates: WritableSignal<{ id: string, summary_text: string }[]> =
        signal<{ id: string, summary_text: string }[]>([]);

    /**
     * whether the candidates are being read
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * searches the related module, carrying the relate filter the field is configured with
     */
    private modellist = inject(modellist);

    /**
     * the parent the candidates were last read for, so the same one is not read twice
     */
    private readFor: string = null;

    /**
     * whether the lookup is set up, which it is not while the field is still starting
     *
     * The relate filter the field inherits announces itself through the record, and the record
     * announces itself the moment the field subscribes to it - which is inside the lookup's own
     * setup, before the list behind it exists to be searched.
     */
    private isReady: boolean = false;

    /**
     * how many candidates this field offers
     */
    public get limit(): number {
        return this.fieldconfig.loadlimit ?? fieldRelateRadio.LIMIT;
    }

    /**
     * whether the field has anything to show: a choice to offer, or a value already set
     */
    public get hasContent(): boolean {
        return this.candidates().length > 0 || !!this.id;
    }

    /**
     * sets the lookup up and reads the first set of candidates
     */
    public ngOnInit(): void {
        super.ngOnInit();

        this.modellist.modulefilter = this.fieldconfig.modulefilter;
        this.modellist.loadlimit = this.limit;
        this.modellist.initialize(this.relateType);
        this.isReady = true;

        this.load();
    }

    /**
     * reads the candidates again whenever the parent the field is tied to changes
     */
    public updateRelateFilter(): void {
        super.updateRelateFilter();

        this.load();
    }

    /**
     * takes one candidate onto the record, or lets go of the one it holds
     * @param id the candidate picked, empty to clear the field
     */
    public select(id: string): void {
        const candidate = this.candidates().find(entry => entry.id == id);

        if (!candidate) return this.removeRelated();

        this.setRelated({id: candidate.id, text: candidate.summary_text, data: candidate});
    }

    /**
     * reads what the field may be set to, which is what the relate filter leaves of the module
     */
    private load(): void {
        if (!this.isReady) return;

        // a field tied to a parent with nothing in it has nothing to offer: the lookup would
        // answer the whole module, which is the one list this field must never put on the screen
        if (this.relateFilter && !this.relateFilter.id) {
            this.readFor = null;
            this.candidates.set([]);

            return;
        }

        const parent = this.relateFilter?.id ?? '';

        if (parent == this.readFor) return;

        this.readFor = parent;
        this.isLoading.set(true);
        this.modellist.relatefilter = this.relateFilter;

        this.subscriptions.add(this.modellist.getListData().subscribe({
            next: () => {
                this.candidates.set(this.modellist.listData.list ?? []);
                this.isLoading.set(false);
                this.cdref.detectChanges();
            },
            error: () => {
                this.candidates.set([]);
                this.isLoading.set(false);
                this.cdref.detectChanges();
            }
        }));
    }
}
