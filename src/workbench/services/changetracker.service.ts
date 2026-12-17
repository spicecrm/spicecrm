import {computed, Injectable, Signal, signal} from '@angular/core';
import {ChangeReport, TrackerChangeEvent, TrackerDatasetState} from "../interfaces/workbench.interfaces";

/**
 * per-view change tracker for admin datasets - records every add/delete/property-edit as a single atomic step that
 * serves both as an undo/redo entry and as the source for the added/removed/modified report used to save a dataset.
 * records handed out via data() are wrapped in a shallow edit-tracking proxy: assigning a top-level property
 * (as `[(ngModel)]` does) is tracked automatically. the proxy is deliberately shallow - a change nested inside a
 * field must replace the field wholesale (e.g. `item.tags = [...item.tags, x]`), not mutate it in place. dirty
 * state is detected by comparing a record to its saved baseline as a whole, and undo/redo swap whole-record
 * snapshots, so there is no per-field-path bookkeeping to keep in sync.
 * not providedIn: 'root' - add it to the providers array of the component that owns the edited view, the same way
 * `model`/`view` are, so two open instances of the same manager never collide over dataset names.
 */
@Injectable()
export class ChangeTrackerService {

    /**
     * time window in ms within which consecutive edits of the same property merge into a single undo step
     */
    private static readonly COALESCE_WINDOW_MS = 1000;

    /**
     * registered datasets keyed by dataset name
     */
    private datasets = new Map<string, TrackerDatasetState<any>>();

    /**
     * dataset names currently registered, tracked as a signal purely so `changes` knows to recompute when a dataset is added
     */
    private datasetKeys = signal<string[]>([]);

    /**
     * caches the proxy created for a given raw record so repeated access returns the same reference
     */
    private proxyCache = new WeakMap<object, any>();

    /**
     * chronological log of every add/delete/update event across all datasets; doubles as the undo/redo stack.
     * held in a signal so canUndo/canRedo also react to the log itself changing (truncation, purge, reset),
     * not only to the pointer moving
     */
    private history = signal<TrackerChangeEvent[]>([]);

    /**
     * pointer to the current position in the history stack
     */
    private historyIndex = signal<number>(-1);

    /**
     * id stamped on every event recorded while a batch() callback runs, grouping them into one undo/redo step
     */
    private currentBatchId: string;

    /**
     * running counter to generate unique batch ids
     */
    private batchCounter = 0;

    /**
     * set by commit() so the first edit afterwards starts a fresh history event instead of coalescing into a
     * pre-commit one - a save is a hard boundary, edits across it must be independent undo steps
     */
    private coalesceSuspended = false;

    /**
     * signal indicating if an undo operation is currently available
     */
    public canUndo = computed(() => this.historyIndex() >= 0);

    /**
     * signal indicating if a redo operation is currently available
     */
    public canRedo = computed(() => this.historyIndex() < this.history().length - 1);

    /**
     * computed report of added/removed/modified records for every registered dataset, plus a 'hasAnyChanges' flag;
     * only the datasets actually touched since the last read are re-diffed, not the whole registry
     */
    public readonly changes = computed(() => {
        const result: Record<string, ChangeReport<any>> = {};
        let hasAnyChanges = false;

        this.datasetKeys().forEach(key => {
            const report = this.datasets.get(key)!.report();
            result[key] = report;
            if (report.hasChanges) hasAnyChanges = true;
        });

        Object.defineProperty(result, 'hasAnyChanges', {value: hasAnyChanges, enumerable: false});
        return result as Record<string, ChangeReport<any>> & { hasAnyChanges: boolean };
    });

    /**
     * initializes/resets tracking for a dataset from its current saved state. re-initializing a dataset that was
     * already registered repopulates its existing state in place instead of replacing it, so a signal obtained from
     * data()/changes before a reload (e.g. right after construction, before the backend has responded) keeps
     * receiving updates afterwards instead of being silently orphaned. any history events previously recorded for
     * the dataset are dropped, so undo can never replay stale values into freshly loaded data.
     * @param datasetName unique identifier for the dataset
     * @param data the saved records to track
     * @param idKey property that uniquely identifies a record, defaults to 'id'
     */
    public init<T extends object>(datasetName: string, data: T[], idKey: string = 'id'): void {
        this.purgeHistory(datasetName);

        const existing = this.datasets.get(datasetName);

        if (existing) {
            this.populateDatasetState(existing, datasetName, data, idKey);
            return;
        }

        this.datasets.set(datasetName, this.createDatasetState(datasetName, data, idKey));
        this.datasetKeys.update(keys => keys.includes(datasetName) ? keys : [...keys, datasetName]);
    }

    /**
     * a live signal of the currently visible records for a dataset, in order, as edit-tracking proxies
     * @param datasetName the name of the dataset to retrieve
     */
    public data<T extends object>(datasetName: string): Signal<T[]> {
        return this.requireState<T>(datasetName).data;
    }

    /**
     * registers a brand-new record, not yet present in the saved dataset, and returns its edit-tracking proxy.
     * throws on a missing or duplicate id - restoring a soft-deleted record goes through undo()/redo(), not a re-add.
     * @param datasetName the dataset to add the record to
     * @param item the new record; must already carry its id field
     * @param index position to insert at, defaults to the end
     */
    public addItem<T extends object>(datasetName: string, item: T, index?: number): T {
        const state = this.requireState<T>(datasetName);
        const id = (item as any)[state.idKey];

        if (!id) throw new Error(`ChangeTrackerService: item added to "${datasetName}" carries no "${state.idKey}" value`);
        if (state.records.has(id)) throw new Error(`ChangeTrackerService: dataset "${datasetName}" already tracks a record with ${state.idKey} "${id}" - restore a deleted or undone record via undo()/redo() instead of re-adding it`);

        const record = this.deepClone(item);
        state.records.set(id, record);
        state.proxies.set(id, this.wrap(datasetName, id, record));

        const at = index ?? state.order().length;
        state.order.update(ids => this.insertAt(ids, id, at));

        this.pushHistory({type: 'add', datasetName, id, index: at});
        state.version.update(v => v + 1);

        return state.proxies.get(id) as T;
    }

    /**
     * merges records into a dataset as already-saved baseline data, without registering them as a pending change -
     * no undo/redo step is recorded, and they never appear in changes()'s added/modified/removed report. records
     * whose id is already tracked (baseline or pending) are left untouched, so this is safe to call repeatedly with
     * overlapping data. use this to bring in read-only reference data alongside an edit that itself should be
     * tracked normally - e.g. pulling in a fieldset's own subtree when it gets linked in from elsewhere: only the
     * link itself is a real change, not the fieldset it points to.
     * @param datasetName the dataset to merge into
     * @param items the records to merge, each already carrying its id field
     */
    public addUntracked<T extends object>(datasetName: string, items: T[]): void {
        const state = this.requireState<T>(datasetName);
        let changed = false;

        items.forEach(item => {
            const id = (item as any)[state.idKey];

            if (!id) {
                throw new Error(`ChangeTrackerService: item merged into "${datasetName}" carries no "${state.idKey}" value`);
            }

            if (state.records.has(id)) return;

            const record = this.deepClone(item);
            state.records.set(id, record);
            state.baseline.set(id, this.deepClone(item));
            state.proxies.set(id, this.wrap(datasetName, id, record));
            state.order.update(ids => ids.includes(id) ? ids : [...ids, id]);
            changed = true;
        });

        if (changed) state.version.update(v => v + 1);
    }

    /**
     * removes a record from view; existing (saved) records are soft-deleted so they appear in the report and can be
     * restored by undo, brand-new (unsaved) records simply disappear from the report entirely
     * @param datasetName the dataset to remove the record from
     * @param id the id of the record to remove
     */
    public removeItem(datasetName: string, id: string): void {
        const state = this.requireState(datasetName);
        const index = state.order().indexOf(id);
        if (index < 0) return;

        state.order.update(ids => ids.filter(existing => existing !== id));
        state.deletedIds.add(id);

        this.pushHistory({type: 'delete', datasetName, id, index});
        state.version.update(v => v + 1);
    }

    /**
     * groups every change made inside the callback into one undo/redo step, e.g. renumbering the sequence of all
     * records after a drag and drop
     * @param fn callback performing the changes to group
     */
    public batch(fn: () => void): void {
        this.currentBatchId = `batch-${++this.batchCounter}`;

        try {
            fn();
        } finally {
            this.currentBatchId = undefined;
        }
    }

    /**
     * reverts the most recent step on any dataset; a batch of grouped events is reverted as one step
     */
    public undo(): void {
        const events = this.history();
        let index = this.historyIndex();
        if (index < 0) return;

        const batchId = events[index].batchId;

        do {
            this.applyInverse(events[index]);
            index--;
        } while (batchId && index >= 0 && events[index].batchId === batchId);

        this.historyIndex.set(index);
    }

    /**
     * re-applies the most recently undone step; a batch of grouped events is reapplied as one step
     */
    public redo(): void {
        const events = this.history();
        let index = this.historyIndex() + 1;
        if (index >= events.length) return;

        const batchId = events[index].batchId;

        do {
            this.applyForward(events[index]);
            index++;
        } while (batchId && index < events.length && events[index].batchId === batchId);

        this.historyIndex.set(index - 1);
    }

    /**
     * discards every pending change by undoing step by step until the state matches the saved baseline again;
     * stops at the position right after the last commit (or at the beginning of history), and redo stays available
     */
    public revert(): void {
        while (this.changes().hasAnyChanges && this.canUndo()) this.undo();
    }

    /**
     * call after a successful save: the current state of every visible record becomes the new baseline and pending
     * deletions become part of the saved state. the undo/redo stack survives a commit - undoing past a save simply
     * re-surfaces the reverted step as a new pending change against the new baseline, like in any editor. deleted
     * records therefore stay in records/proxies so undo can still resurrect them; only their baseline entry goes away.
     * @param datasetName dataset to commit, or every registered dataset if omitted
     */
    public commit(datasetName?: string): void {
        const names = datasetName ? [datasetName] : Array.from(this.datasets.keys());

        names.forEach(name => {
            const state = this.requireState(name);

            state.order().forEach(id => state.baseline.set(id, this.deepClone(state.records.get(id)!)));
            state.deletedIds.forEach(id => state.baseline.delete(id));
            state.deletedIds.clear();
            state.dirtyIds.clear(); // every visible record is now its own baseline

            state.version.update(v => v + 1);
        });

        this.coalesceSuspended = true;
    }

    /**
     * wipes every tracked dataset and the entire undo/redo history
     */
    public reset(): void {
        this.datasets.clear();
        this.datasetKeys.set([]);
        this.history.set([]);
        this.historyIndex.set(-1);
    }

    /**
     * builds the empty scaffolding for a brand-new dataset, including its memoized data/report signals, then fills
     * it with its initial saved records. the signals are created exactly once per dataset name and never replaced.
     * @param datasetName the dataset's name
     * @param data the saved records to seed it with
     * @param idKey property that uniquely identifies a record
     */
    private createDatasetState<T extends object>(datasetName: string, data: T[], idKey: string): TrackerDatasetState<T> {
        const state: TrackerDatasetState<T> = {
            idKey,
            order: signal<string[]>([]),
            version: signal<number>(0),
            records: new Map<string, T>(),
            baseline: new Map<string, T>(),
            proxies: new Map<string, T>(),
            deletedIds: new Set<string>(),
            dirtyIds: new Set<string>(),
            data: undefined as any,
            report: undefined as any
        };

        state.data = computed(() => {
            state.version();
            return state.order().map(id => state.proxies.get(id) as T);
        });

        state.report = computed(() => {
            state.version();

            const added = state.order().filter(id => !state.baseline.has(id)).map(id => state.proxies.get(id) as T);

            const modified = Array.from(state.dirtyIds)
                .filter(id => state.baseline.has(id) && !state.deletedIds.has(id))
                .map(id => {
                    const original = state.baseline.get(id) as T;
                    const current = state.proxies.get(id) as T;
                    return {original, current, properties: this.diffProperties(original, current)};
                });

            const removed = Array.from(state.deletedIds).filter(id => state.baseline.has(id)).map(id => state.proxies.get(id) as T);

            return {dataset: datasetName, added, removed, modified, hasChanges: added.length > 0 || removed.length > 0 || modified.length > 0};
        });

        this.populateDatasetState(state, datasetName, data, idKey);

        return state;
    }

    /**
     * (re)fills a dataset's maps from a fresh saved-state array, in place - the state object and its data/report
     * signals keep their identity, so anything already holding onto them keeps receiving updates
     * @param state the dataset's internal state
     * @param datasetName the dataset's name
     * @param data the saved records to fill it with
     * @param idKey property that uniquely identifies a record
     */
    private populateDatasetState<T extends object>(state: TrackerDatasetState<T>, datasetName: string, data: T[], idKey: string): void {
        state.idKey = idKey;
        state.records.clear();
        state.baseline.clear();
        state.proxies.clear();
        state.deletedIds.clear();
        state.dirtyIds.clear();

        const ids: string[] = [];

        data.forEach(item => {
            const id = (item as any)[idKey];
            state.records.set(id, this.deepClone(item));
            state.baseline.set(id, this.deepClone(item));
            state.proxies.set(id, this.wrap(datasetName, id, state.records.get(id)));
            ids.push(id);
        });

        state.order.set(ids);
        state.version.update(v => v + 1);
    }

    /**
     * retrieves the internal state for a dataset, throwing if it was never registered via init()
     * @param datasetName the dataset's name
     */
    private requireState<T extends object>(datasetName: string): TrackerDatasetState<T> {
        const state = this.datasets.get(datasetName);
        if (!state) throw new Error(`ChangeTrackerService: dataset "${datasetName}" was not initialized via init()`);
        return state;
    }

    /**
     * wraps a raw record in a shallow proxy that reports top-level property writes/deletes back to this tracker.
     * there is no get trap, so reads run at native speed and return raw values; only assignments are intercepted.
     * @param datasetName the owning dataset's name
     * @param id the owning record's id
     * @param record the raw record to wrap
     */
    private wrap(datasetName: string, id: string, record: any): any {
        const cached = this.proxyCache.get(record);
        if (cached) return cached;

        const proxy = new Proxy(record, {
            set: (target, prop, newValue) => {
                if (typeof prop !== 'string') {
                    Reflect.set(target, prop, newValue);
                    return true;
                }
                if (this.isIdField(datasetName, prop)) return true; // the id keys every internal map and cannot change
                if (window._.isEqual(target[prop], newValue)) return true;

                const before = this.deepClone(target);
                // the record owns its data: a clone is stored so the caller mutating the assigned object afterwards
                // can never change tracked state behind the tracker's back. undefined deletes the key rather than
                // leaving a phantom undefined-valued property behind
                if (newValue === undefined) Reflect.deleteProperty(target, prop);
                else Reflect.set(target, prop, this.deepClone(newValue));

                this.recordUpdate(datasetName, id, prop, before);
                return true;
            },
            deleteProperty: (target, prop) => {
                if (typeof prop !== 'string' || !(prop in target)) return Reflect.deleteProperty(target, prop);
                if (this.isIdField(datasetName, prop)) return true;

                const before = this.deepClone(target);
                Reflect.deleteProperty(target, prop);

                this.recordUpdate(datasetName, id, prop, before);
                return true;
            }
        });

        this.proxyCache.set(record, proxy);
        return proxy;
    }

    /**
     * true when a property is the dataset's id field - writing it through the proxy is ignored, since every
     * internal map is keyed by it and changing it would silently desync the tracker
     * @param datasetName the owning dataset's name
     * @param prop the property being written or deleted
     */
    private isIdField(datasetName: string, prop: string): boolean {
        return prop === this.requireState(datasetName).idKey;
    }

    /**
     * called from a proxy trap once a record's top-level property has actually changed; pushes (or coalesces) the
     * corresponding undo/redo event holding the whole-record snapshot before and after the edit
     * @param datasetName the owning dataset's name
     * @param id the owning record's id
     * @param prop the changed property, used to scope coalescing
     * @param before a detached clone of the record as it was before this edit
     */
    private recordUpdate(datasetName: string, id: string, prop: string, before: any): void {
        const state = this.requireState(datasetName);

        if (!this.coalesceUpdate(datasetName, id, prop, state)) {
            this.pushHistory({type: 'update', datasetName, id, prop, before, after: this.deepClone(state.records.get(id)), timestamp: Date.now()});
        }

        this.refreshDirty(state, id);
        state.version.update(v => v + 1);
    }

    /**
     * recomputes whether a baselined record currently differs from its baseline and updates the dirty-id set; new
     * (non-baselined) records are reported as added, never diffed, so they are skipped
     * @param state the dataset's internal state
     * @param id the record's id
     */
    private refreshDirty(state: TrackerDatasetState<any>, id: string): void {
        if (!state.baseline.has(id)) return;

        if (window._.isEqual(state.records.get(id), state.baseline.get(id))) {
            state.dirtyIds.delete(id);
        } else {
            state.dirtyIds.add(id);
        }
    }

    /**
     * the top-level keys whose value differs between a record's baseline and its current state, from either side -
     * a key present only on one side (added/removed since baseline) counts as changed too
     * @param original the record's saved baseline
     * @param current the record's current (edited) state
     */
    private diffProperties(original: any, current: any): string[] {
        const keys = new Set([...Object.keys(original ?? {}), ...Object.keys(current ?? {})]);
        return Array.from(keys).filter(key => !window._.isEqual(original?.[key], current?.[key]));
    }

    /**
     * merges a rapid consecutive edit of the same property into the newest history event, so undo steps back over a
     * whole typed input instead of one keystroke at a time; when the merged edit lands back on the event's start
     * snapshot (typed and deleted again) the event is dropped entirely, leaving no empty undo step
     * @param datasetName the owning dataset's name
     * @param id the owning record's id
     * @param prop the changed property
     * @param state the dataset's internal state
     */
    private coalesceUpdate(datasetName: string, id: string, prop: string, state: TrackerDatasetState<any>): boolean {
        if (this.coalesceSuspended) { this.coalesceSuspended = false; return false; } // first edit after a commit starts fresh

        const index = this.historyIndex();
        const events = this.history();
        if (index < 0 || index !== events.length - 1) return false;

        const top = events[index];
        if (top.type !== 'update' || top.datasetName !== datasetName || top.id !== id || top.prop !== prop) return false;
        if (top.batchId !== this.currentBatchId) return false; // never merge across a batch boundary
        if (Date.now() - (top.timestamp ?? 0) > ChangeTrackerService.COALESCE_WINDOW_MS) return false;

        const after = this.deepClone(state.records.get(id));

        if (window._.isEqual(top.before, after)) {
            this.history.set(events.slice(0, -1));
            this.historyIndex.set(index - 1);
            return true;
        }

        this.history.set([...events.slice(0, -1), {...top, after, timestamp: Date.now()}]);
        return true;
    }

    /**
     * pushes a new event onto the history stack, discarding any redo-able future if the pointer isn't already at the end
     * @param event the event to record
     */
    private pushHistory(event: TrackerChangeEvent): void {
        const index = this.historyIndex();
        if (this.currentBatchId) event.batchId = this.currentBatchId;

        this.history.update(events => {
            const truncated = index + 1 < events.length ? events.slice(0, index + 1) : events;
            return [...truncated, event];
        });

        this.historyIndex.set(this.history().length - 1);
    }

    /**
     * drops every history event belonging to the given dataset while keeping the undo pointer consistent for the
     * events of other datasets; called by init() so undo can never replay events recorded against a record
     * generation that a reload has discarded
     * @param datasetName the dataset whose events are dropped
     */
    private purgeHistory(datasetName: string): void {
        const index = this.historyIndex();
        const events = this.history();
        if (!events.some(event => event.datasetName === datasetName)) return;

        const past = events.slice(0, index + 1).filter(event => event.datasetName !== datasetName);
        const future = events.slice(index + 1).filter(event => event.datasetName !== datasetName);

        this.history.set([...past, ...future]);
        this.historyIndex.set(past.length - 1);
    }

    /**
     * applies an event's effect going forward (redo)
     * @param event the event to (re)apply
     */
    private applyForward(event: TrackerChangeEvent): void {
        const state = this.requireState(event.datasetName);

        switch (event.type) {
            case 'update':
                this.restoreRecord(state, event.id, event.after);
                break;
            case 'add':
                state.deletedIds.delete(event.id); // undoing this add may have soft-deleted an already-saved record
                state.order.update(ids => this.insertAt(ids, event.id, event.index));
                break;
            case 'delete':
                state.order.update(ids => ids.filter(id => id !== event.id));
                state.deletedIds.add(event.id);
                break;
        }

        state.version.update(v => v + 1);
    }

    /**
     * reverts an event's effect (undo)
     * @param event the event to revert
     */
    private applyInverse(event: TrackerChangeEvent): void {
        const state = this.requireState(event.datasetName);

        switch (event.type) {
            case 'update':
                this.restoreRecord(state, event.id, event.before);
                break;
            case 'add':
                state.order.update(ids => ids.filter(id => id !== event.id));
                // an added record that a commit already saved must re-surface as a pending deletion, not just vanish
                if (state.baseline.has(event.id)) state.deletedIds.add(event.id);
                break;
            case 'delete':
                state.deletedIds.delete(event.id);
                state.order.update(ids => this.insertAt(ids, event.id, event.index));
                break;
        }

        state.version.update(v => v + 1);
    }

    /**
     * replaces a record's content with a snapshot in place, preserving the raw object's (and therefore its proxy's)
     * identity so anything bound to the record keeps its reference across undo/redo
     * @param state the dataset's internal state
     * @param id the record's id
     * @param snapshot the whole-record snapshot to restore
     */
    private restoreRecord(state: TrackerDatasetState<any>, id: string, snapshot: any): void {
        const target = state.records.get(id);
        Object.keys(target).forEach(key => delete target[key]);
        Object.assign(target, this.deepClone(snapshot));
        this.refreshDirty(state, id);
    }

    /**
     * proxy-safe deep clone for acyclic record data: recurses through plain objects and arrays and delegates any
     * other object type (dates etc.) to structuredClone. undefined-valued keys are dropped, since they represent
     * absent properties, not present-but-undefined ones.
     * @param value the value to clone
     */
    private deepClone<T>(value: T): T {
        if (value === null || typeof value !== 'object') return value;
        if (Array.isArray(value)) return value.map(entry => this.deepClone(entry)) as any;

        if (this.isPlainObject(value)) {
            const copy: any = {};
            Object.keys(value).forEach(key => {
                const entry = (value as any)[key];
                if (entry !== undefined) copy[key] = this.deepClone(entry);
            });
            return copy;
        }

        return structuredClone(value);
    }

    /**
     * true for plain `{}`-style objects; false for arrays, class instances, dates and other exotic objects
     * @param value the value to check
     */
    private isPlainObject(value: any): boolean {
        return value !== null && typeof value === 'object'
            && (Object.getPrototypeOf(value) === Object.prototype || Object.getPrototypeOf(value) === null);
    }

    /**
     * returns a copy of an id list with the given id moved (or inserted) at the given index
     * @param ids the current id order
     * @param id the id to place
     * @param index target position, clamped to the list bounds; defaults to the end
     */
    private insertAt(ids: string[], id: string, index?: number): string[] {
        const next = ids.filter(existing => existing !== id);
        const at = index === undefined ? next.length : Math.max(0, Math.min(index, next.length));
        next.splice(at, 0, id);
        return next;
    }
}
