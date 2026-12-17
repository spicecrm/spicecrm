/**
 * @module services
 */
import {Injectable} from '@angular/core';
import {Subject} from 'rxjs';
import {ListFilterHandoverI} from './interfaces.service';

/**
 * hands an aggregate selection to the list of a module, which applies it whether it is already rendered or only opened afterwards
 */
@Injectable({
    providedIn: 'root'
})
export class ListFilterHandoverService {

    /**
     * emits a handed over selection, for the lists that are already rendered
     */
    public handover$ = new Subject<ListFilterHandoverI>();

    /**
     * the selection waiting per module for a list that is rendered later
     */
    private pending = new Map<string, string[]>();

    /**
     * hands a selection to the list of a module: a rendered list picks it up at once, otherwise the next one rendered does
     * @param handover
     */
    public handOver(handover: ListFilterHandoverI): void {
        this.pending.set(handover.module, handover.aggregates);
        this.handover$.next(handover);
    }

    /**
     * returns and forgets the selection waiting for the list of a module, undefined when none is
     * @param module
     */
    public take(module: string): string[] | undefined {
        const aggregates = this.pending.get(module);
        this.pending.delete(module);
        return aggregates;
    }
}
