/**
 * @module SystemComponents
 */
import {Component, input, signal} from '@angular/core';
import {takeUntilDestroyed} from '@angular/core/rxjs-interop';
import {Subject, timer} from 'rxjs';
import {map, switchMap} from 'rxjs/operators';
import {ngModelProvider, SystemInputGeneric} from './systeminputgeneric';

/**
 * ngModel two way binding component - a search field with a search icon and a clear button that emits the trimmed search term once the typing pauses, and at once when it is cleared
 */
@Component({
    selector: 'system-input-search',
    templateUrl: '../templates/systeminputsearch.html',
    providers: [ngModelProvider(SystemInputSearch)],
    standalone: false
})
export class SystemInputSearch extends SystemInputGeneric<string> {

    /**
     * the milliseconds the typing has to pause before the search term is emitted
     */
    public delay = input<number>(500);

    /**
     * the label shown while the field is empty
     */
    public placeholder = input<string>('LBL_SEARCH');

    /**
     * the text as it is typed, shown at once
     */
    public text = signal<string>('');

    /**
     * the texts as they are typed, emitted once the typing pauses
     */
    private text$ = new Subject<string>();

    /**
     * emits the typed text once the typing pauses for the delay, a newer text restarting the wait
     */
    constructor() {
        super();
        this.text$.pipe(
            switchMap(text => timer(this.delay()).pipe(map(() => text))),
            takeUntilDestroyed()
        ).subscribe(text => this.emit(text));
    }

    /**
     * shows the search term written by ngModel
     * @param value
     */
    public override writeValue(value: string): void {
        super.writeValue(value);
        this.text.set(value ?? '');
    }

    /**
     * takes the text as it is typed, it is emitted once the typing pauses
     * @param text
     */
    public setText(text: string): void {
        this.text.set(text);
        this.text$.next(text);
    }

    /**
     * clears the search term and emits it at once, dropping a pending one, and focuses the field again
     */
    public clear(): void {
        this.text.set('');
        this.text$.next(null);
        this.emit('');
        this.focus();
    }

    /**
     * emits the trimmed search term unless it did not change
     * @param text null for a cleared wait, which emits nothing
     */
    private emit(text: string | null): void {
        if (text === null) return;
        const searchTerm = text.trim();
        if (searchTerm !== (this.value() ?? '')) this.setValue(searchTerm);
    }
}
