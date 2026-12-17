/**
 * @module ModuleGenerativeAIAssistant
 */
import {afterNextRender, Component, computed, inject, Injector, input, output, signal, viewChild} from '@angular/core';
import {GenerativeAIAssistantHistoryGroupI, GenerativeAIAssistantSessionListItemI} from '../interfaces/generativeaiassistant.interfaces';

/**
 * the previous sessions of the user, pinned first, then latest first; a session can be selected, pinned, renamed inline and deleted
 */
@Component({
    selector: 'generative-ai-assistant-history',
    host: {
        'class': 'slds-show slds-scrollable_y'
    },
    templateUrl: '../templates/generativeaiassistanthistory.html',
    standalone: false
})
export class GenerativeAIAssistantHistory {

    /**
     * the sessions of the user
     */
    public sessions = input.required<GenerativeAIAssistantSessionListItemI[]>();

    /**
     * id of the session shown in the assistant
     */
    public activeSessionId = input<string | null>(null);

    /**
     * true while the sessions are loaded for the first time, shows placeholder rows
     */
    public loading = input<boolean>(false);

    /**
     * true while a request runs and no session can be selected or deleted
     */
    public disabled = input<boolean>(false);

    /**
     * emits the id of the selected session
     */
    public select$ = output<string>();

    /**
     * emits a session to pin or unpin
     */
    public pin$ = output<{id: string, pinned: boolean}>();

    /**
     * emits a session with its new name
     */
    public rename$ = output<{id: string, name: string}>();

    /**
     * emits the id of a session to delete
     */
    public delete$ = output<string>();

    /**
     * the injector for focusing the name input after it is rendered
     */
    private injector = inject(Injector);

    /**
     * the name input of the session being renamed
     */
    private renameInput = viewChild<{focus: () => void}>('renameinput');

    /**
     * the placeholder rows shown while the sessions load
     */
    public readonly stencilRows: number[] = [1, 2, 3, 4, 5];

    /**
     * id of the session being renamed
     */
    public editingId = signal<string | null>(null);

    /**
     * the name typed for the session being renamed
     */
    public editName = signal<string>('');

    /**
     * the sessions grouped into pinned and the others; empty groups are left out
     */
    public groups = computed<GenerativeAIAssistantHistoryGroupI[]>(() => {
        const rows = this.sessions();

        return [
            {label: 'LBL_PINNED', rows: rows.filter(row => row.pinned)},
            {label: 'LBL_HISTORY', rows: rows.filter(row => !row.pinned)}
        ].filter(group => group.rows.length);
    });

    /**
     * selects a session unless a request runs
     * @param sessionId
     */
    public select(sessionId: string): void {
        if (!this.disabled()) this.select$.emit(sessionId);
    }

    /**
     * shows the name input for a session with its current title
     * @param row
     */
    public startRename(row: GenerativeAIAssistantSessionListItemI): void {
        this.editName.set(row.title);
        this.editingId.set(row.id);
        afterNextRender(() => this.renameInput()?.focus(), {injector: this.injector});
    }

    /**
     * emits the new name of the session being renamed if it changed and closes the input
     * @param row
     */
    public saveRename(row: GenerativeAIAssistantSessionListItemI): void {
        if (this.editingId() !== row.id) return;

        const name = this.editName().trim();
        this.editingId.set(null);
        if (name !== row.title) this.rename$.emit({id: row.id, name});
    }

    /**
     * closes the name input without renaming
     */
    public cancelRename(): void {
        this.editingId.set(null);
    }
}
