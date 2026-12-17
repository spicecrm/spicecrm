import {computed, inject, Injectable, signal} from "@angular/core";
import {backend} from "../../../services/backend.service";
import {AI_PROMPT_TYPES, AIPrompt, AIPromptLinkI, AIPromptLinkRowI, AIMetaToolClassI, AIPromptMetaToolI, AIPromptMethods} from "../interfaces/generativeai.interfaces";
import {forkJoin} from "rxjs";
import {finalize} from "rxjs/operators";
import {modelutilities} from "../../../services/modelutilities.service";
import {ChangeTrackerService} from "../../../workbench/services/changetracker.service";
import {toast} from "../../../services/toast.service";
import {EnumDisplayOptionArray, EnumDisplayOptionObject, language} from "../../../services/language.service";

@Injectable()
export class GenerativeAIService {

    private backend = inject(backend);
    private utils = inject(modelutilities);
    private tracker = inject(ChangeTrackerService);
    private toast = inject(toast);

    /**
     * translates the prompt types
     */
    private language = inject(language);

    /**
     * the domain validation of the prompt types
     */
    private static readonly TYPE_DOMAIN = 'sysaiprompt_type';

    /**
     * the selectable prompt types with their translated names
     */
    public readonly typeOptions: EnumDisplayOptionArray = this.language.getDisplayOptions(GenerativeAIService.TYPE_DOMAIN, true);

    /**
     * the translated name per prompt type
     */
    public readonly typeNames: EnumDisplayOptionObject = this.language.getDisplayOptions(GenerativeAIService.TYPE_DOMAIN);

    public isLoading = signal(false);

    /**
     * true while the prompts are loaded
     */
    public isLoadingPrompts = signal<boolean>(false);

    /** System-level handlers list. */
    public handlers = signal<{ id: string, name: string; }[]>([]);

    /** Currently selected prompt id, or null if none is selected. */
    public selectedPromptID = signal<string | null>(null);

    /** Global-scope prompts, derived live from the tracked 'prompts' dataset. */
    public globalPrompts = computed(() => this.tracker.data<AIPrompt>('prompts')().filter(p => p.scope === 'g'));

    /** Custom-scope prompts, derived live from the tracked 'prompts' dataset. */
    public customPrompts = computed(() => this.tracker.data<AIPrompt>('prompts')().filter(p => p.scope === 'c'));

    /** Global-scope input methods, derived live from the tracked 'methods' dataset. */
    public globalMethods = computed(() => this.tracker.data<AIPromptMethods>('methods')().filter(m => m.scope === 'g'));

    /** Custom-scope input methods, derived live from the tracked 'methods' dataset. */
    public customMethods = computed(() => this.tracker.data<AIPromptMethods>('methods')().filter(m => m.scope === 'c'));
    /**
     * The selected prompt as a live trackable record - editing any of its properties (including nested ones)
     * is tracked automatically, ready for two-way binding in the detail form.
     * uses `equal: () => false` because the tracker deliberately keeps a record's object identity stable across
     * edits (including undo/redo) - without it, an edit made outside this computed's own consumer (e.g. clicking
     * Undo in a sibling component) would recompute this find() to the exact same reference, and Angular would
     * treat the output as unchanged and skip re-rendering anything bound to it.
     */
    public currentPrompt = computed(() => {
        const id = this.selectedPromptID();
        if (!id) return null;
        return this.tracker.data<AIPrompt>('prompts')().find(p => p.id === id) ?? null;
    }, {equal: () => false});

    /** Live trackable input methods belonging to the currently selected prompt. */
    public currentMethods = computed(() => {
        const prompt = this.currentPrompt();
        if (!prompt) return [];
        return this.tracker.data<AIPromptMethods>('methods')().filter(m => m.prompt_id === prompt.id);
    });

    /**
     * the prompts linked to the selected prompt, ordered by sequence
     */
    public currentLinks = computed<AIPromptLinkI[]>(() => {
        const prompt = this.currentPrompt();
        if (!prompt) return [];
        return this.tracker.data<AIPromptLinkI>('links')()
            .filter(link => link.parent_id === prompt.id)
            .sort((a, b) => Number(a.sequence) - Number(b.sequence));
    });

    /**
     * the meta tools available in the system, offered when a meta tool is added to a prompt
     */
    public availableMetaTools = signal<AIMetaToolClassI[]>([]);

    /**
     * the meta tools of the selected prompt, ordered by sequence
     */
    public currentMetaTools = computed<AIPromptMetaToolI[]>(() => {
        const prompt = this.currentPrompt();
        if (!prompt) return [];
        return this.tracker.data<AIPromptMetaToolI>('metatools')()
            .filter(metaTool => metaTool.prompt_id === prompt.id)
            .sort((a, b) => Number(a.sequence) - Number(b.sequence));
    });

    /**
     * the linked prompts of the selected prompt with the name and translated type of the linked prompt, ordered by sequence
     */
    public currentLinkRows = computed<AIPromptLinkRowI[]>(() => {
        const prompts = this.tracker.data<AIPrompt>('prompts')();

        return this.currentLinks().map(link => {
            const child = prompts.find(candidate => candidate.id === link.child_id);
            return {link, name: child?.name ?? link.child_id, typeName: child ? this.typeNames[child.type] ?? child.type : ''};
        });
    });

    /**
     * the subagent and skill prompts that can still be linked to the selected prompt
     */
    public linkablePrompts = computed<AIPrompt[]>(() => {
        const prompt = this.currentPrompt();
        if (!prompt) return [];
        const linkedIds = this.currentLinks().map(link => link.child_id);
        return this.tracker.data<AIPrompt>('prompts')()
            .filter(candidate => candidate.id !== prompt.id && !linkedIds.includes(candidate.id))
            .filter(candidate => candidate.type === AI_PROMPT_TYPES.SUBAGENT || candidate.type === AI_PROMPT_TYPES.SKILL)
            .sort((a, b) => a.name.localeCompare(b.name, undefined, {sensitivity: 'base'}));
    });

    /** True if any of prompts, methods have unsaved changes. */
    public hasChanges = computed(() => this.tracker.changes().hasAnyChanges);

    constructor() {
        this.tracker.init('prompts', []);
        this.tracker.init('methods', []);
        this.tracker.init('links', []);
        this.tracker.init('metatools', []);
    }

    /**
     * loads handlers, prompts and input methods from the backend
     */
    public loadAll(): void {
        this.loadHandlers();
        this.loadPrompts();
        this.loadMethods();
        this.loadLinks();
        this.loadMetaTools();
        this.loadAvailableMetaTools();
    }

    /**
     * loads the meta tools available in the system
     */
    public loadAvailableMetaTools(): void {
        this.backend.getRequest('common/ai/metatools').subscribe({
            next: (metaTools: AIMetaToolClassI[]) => this.availableMetaTools.set(metaTools ?? [])
        });
    }

    /**
     * fetches the global and custom meta tools of the prompts and registers them as one tracked dataset tagged with their scope
     */
    public loadMetaTools(): void {
        this.isLoading.set(true);
        forkJoin({
            global: this.backend.getRequest('configuration/configurator/entries/sysaipromptmetatools'),
            custom: this.backend.getRequest('configuration/configurator/entries/syscustomaipromptmetatools')
        }).subscribe({
            next: ({global, custom}) => {
                this.tracker.init('metatools', [
                    ...(global || []).map(metaTool => ({...metaTool, scope: 'g'})),
                    ...(custom || []).map(metaTool => ({...metaTool, scope: 'c'}))
                ]);
            },
            complete: () => this.isLoading.set(false)
        });
    }

    /**
     * adds an empty meta tool to the end of the meta tools of the selected prompt, in the scope of the prompt
     */
    public addMetaTool(): void {
        const prompt = this.currentPrompt();
        if (!prompt) return;

        this.tracker.addItem<AIPromptMetaToolI>('metatools', {
            id: this.generateGuid(),
            prompt_id: prompt.id,
            class_name: '',
            sequence: this.currentMetaTools().length,
            scope: prompt.scope,
            version: prompt.version,
            package: prompt.package
        });
    }

    /**
     * removes a meta tool; an unsaved one disappears outright, a saved one is removed on the next save
     * @param metaTool
     */
    public removeMetaTool(metaTool: AIPromptMetaToolI): void {
        this.tracker.removeItem('metatools', metaTool.id);
    }

    /**
     * fetches the global and custom prompt links and registers them as one tracked dataset tagged with their scope
     */
    public loadLinks(): void {
        this.isLoading.set(true);
        forkJoin({
            global: this.backend.getRequest('configuration/configurator/entries/sysaiprompts_links'),
            custom: this.backend.getRequest('configuration/configurator/entries/syscustomaiprompts_links')
        }).subscribe({
            next: ({global, custom}) => {
                this.tracker.init('links', [
                    ...(global || []).map(link => ({...link, scope: 'g'})),
                    ...(custom || []).map(link => ({...link, scope: 'c'}))
                ]);
            },
            complete: () => this.isLoading.set(false)
        });
    }

    /**
     * links a subagent or skill prompt to the selected prompt at the given position and renumbers the sequence, as one undo step; the link is global only if both prompts are global
     * @param childId
     * @param index position in the linked prompts, defaults to the end
     */
    public addLink(childId: string, index: number = this.currentLinks().length): void {
        const prompt = this.currentPrompt();
        const child = this.tracker.data<AIPrompt>('prompts')().find(candidate => candidate.id === childId);
        if (!prompt || !child) return;

        const links = [...this.currentLinks()];

        this.tracker.batch(() => {
            const link = this.tracker.addItem<AIPromptLinkI>('links', {
                id: this.generateGuid(),
                parent_id: prompt.id,
                child_id: child.id,
                sequence: index,
                scope: prompt.scope === 'g' && child.scope === 'g' ? 'g' : 'c',
                version: prompt.version,
                package: prompt.package
            });
            links.splice(index, 0, link);
            this.resequenceLinks(links);
        });
    }

    /**
     * moves a linked prompt of the selected prompt to another position and renumbers the sequence
     * @param previousIndex
     * @param currentIndex
     */
    public moveLink(previousIndex: number, currentIndex: number): void {
        if (previousIndex === currentIndex) return;

        const links = [...this.currentLinks()];
        links.splice(currentIndex, 0, ...links.splice(previousIndex, 1));
        this.tracker.batch(() => this.resequenceLinks(links));
    }

    /**
     * sets the sequence of each link to its position, only links whose sequence changed are modified
     * @param links
     */
    private resequenceLinks(links: AIPromptLinkI[]): void {
        links.forEach((link, position) => {
            if (Number(link.sequence) !== position) link.sequence = position;
        });
    }

    /**
     * removes a prompt link; an unsaved link disappears outright, a saved one is removed on the next save
     * @param link
     */
    public removeLink(link: AIPromptLinkI): void {
        this.tracker.removeItem('links', link.id);
    }

    /**
     * loads the generative AI handlers list
     */
    public loadHandlers(): void {
        this.isLoading.set(true);
        this.backend.getRequest('configuration/configurator/entries/sysaihandlers').subscribe({
            next: (handlers) => {
                this.handlers.set(handlers);
            },
            complete: () => this.isLoading.set(false)
        });
    }

    /**
     * fetches global and custom prompts from the backend in parallel and registers them as a single tracked dataset,
     * each tagged with a `scope` property ('g' or 'c')
     */
    public loadPrompts(): void {
        this.isLoading.set(true);
        this.isLoadingPrompts.set(true);
        forkJoin({
            global: this.backend.getRequest('configuration/configurator/entries/sysaiprompts'),
            custom: this.backend.getRequest('configuration/configurator/entries/syscustomaiprompts')
        }).pipe(
            finalize(() => this.isLoadingPrompts.set(false))
        ).subscribe({
            next: ({global, custom}) => {
                this.tracker.init('prompts', [
                    ...(global || []).map(p => ({...p, scope: 'g'})),
                    ...(custom || []).map(p => ({...p, scope: 'c'}))
                ]);
            },
            complete: () => this.isLoading.set(false)
        });
    }

    /**
     * fetches global and custom input methods from the backend in parallel and registers them as a single tracked
     * dataset, each tagged with a `scope` property ('g' or 'c')
     */
    public loadMethods(): void {
        this.isLoading.set(true);
        forkJoin({
            global: this.backend.getRequest('configuration/configurator/entries/sysaipromptinputmethods'),
            custom: this.backend.getRequest('configuration/configurator/entries/syscustomaipromptinputmethods')
        }).subscribe({
            next: ({global, custom}) => {
                this.tracker.init('methods', [
                    ...(global || []).map(m => ({...m, scope: 'g'})),
                    ...(custom || []).map(m => ({...m, scope: 'c'}))
                ]);
            },
            complete: () => this.isLoading.set(false)
        });
    }

    /**
     * creates a new in-memory prompt under the given scope and immediately selects it
     * @param scope
     */
    public createPrompt(scope: 'g' | 'c'): void {
        const prompt: AIPrompt = {
            id: this.generateGuid(),
            name: 'New Prompt',
            prompt_text: '',
            prompt_params: '',
            type: AI_PROMPT_TYPES.PROMPT,
            scope
        };

        this.tracker.addItem('prompts', prompt);
        this.selectedPromptID.set(prompt.id);
    }

    /**
     * adds a new blank input method to the currently selected prompt
     */
    public addMethod(): void {
        const prompt = this.currentPrompt();
        if (!prompt) return;

        this.tracker.addItem<AIPromptMethods>('methods', {
            id: this.generateGuid(),
            prompt_id: prompt.id,
            prompt_method: '',
            method_params: '',
            scope: prompt.scope
        });
    }

    /**
     * removes an input method; unsaved methods disappear outright, saved ones are removed on the next save
     * @param method
     */
    public removeMethod(method: AIPromptMethods): void {
        this.tracker.removeItem('methods', method.id);
    }

    /**
     * removes a prompt; an unsaved prompt disappears outright, a saved one is removed on the next save
     * @param prompt
     */
    public deletePrompt(prompt: AIPrompt): void {

        this.tracker.removeItem('prompts', prompt.id);

        if (this.selectedPromptID() === prompt.id) {
            this.selectedPromptID.set(null);
        }
    }

    /**
     * persists every pending change across prompts, methods, links and meta tools to the backend
     */
    public save(): Promise<void> {
        const requests = [];
        const changes = this.tracker.changes();

        if (changes.prompts.hasChanges) {
            const {custom, global} = this.splitByScope([...changes.prompts.added, ...changes.prompts.modified.map(m => m.current)]);
            if (custom.length) requests.push(this.backend.postRequest('configuration/configurator/syscustomaiprompts', null, {config: custom}));
            if (global.length) requests.push(this.backend.postRequest('configuration/configurator/sysaiprompts', null, {config: global}));

            changes.prompts.removed.forEach(p => {
                const table = p.scope === 'c' ? 'syscustomaiprompts' : 'sysaiprompts';
                requests.push(this.backend.deleteRequest(`configuration/configurator/${table}/${p.id}`));
            });
        }

        if (changes.methods.hasChanges) {
            const {custom, global} = this.splitByScope([...changes.methods.added, ...changes.methods.modified.map(m => m.current)]);
            if (custom.length) requests.push(this.backend.postRequest('configuration/configurator/syscustomaipromptinputmethods', null, {config: custom}));
            if (global.length) requests.push(this.backend.postRequest('configuration/configurator/sysaipromptinputmethods', null, {config: global}));

            changes.methods.removed.forEach(m => {
                const table = m.scope === 'c' ? 'syscustomaipromptinputmethods' : 'sysaipromptinputmethods';
                requests.push(this.backend.deleteRequest(`configuration/configurator/${table}/${m.id}`));
            });
        }

        if (changes.links?.hasChanges) {
            const {custom, global} = this.splitByScope([...changes.links.added, ...changes.links.modified.map(m => m.current)]);
            if (custom.length) requests.push(this.backend.postRequest('configuration/configurator/syscustomaiprompts_links', null, {config: custom}));
            if (global.length) requests.push(this.backend.postRequest('configuration/configurator/sysaiprompts_links', null, {config: global}));

            changes.links.removed.forEach(link => {
                const table = link.scope === 'c' ? 'syscustomaiprompts_links' : 'sysaiprompts_links';
                requests.push(this.backend.deleteRequest(`configuration/configurator/${table}/${link.id}`));
            });
        }

        if (changes.metatools?.hasChanges) {
            const {custom, global} = this.splitByScope([...changes.metatools.added, ...changes.metatools.modified.map(m => m.current)]);
            if (custom.length) requests.push(this.backend.postRequest('configuration/configurator/syscustomaipromptmetatools', null, {config: custom}));
            if (global.length) requests.push(this.backend.postRequest('configuration/configurator/sysaipromptmetatools', null, {config: global}));

            changes.metatools.removed.forEach(metaTool => {
                const table = metaTool.scope === 'c' ? 'syscustomaipromptmetatools' : 'sysaipromptmetatools';
                requests.push(this.backend.deleteRequest(`configuration/configurator/${table}/${metaTool.id}`));
            });
        }

        if (!requests.length) return Promise.resolve();

        return new Promise((resolve, reject) => {
            forkJoin(requests).subscribe({
                next: () => {
                    this.tracker.commit();
                    this.toast.sendToast('LBL_DATA_SAVED', 'success');
                    resolve();
                },
                error: (err) => {
                    this.toast.sendToast('LBL_ERROR', 'error');
                    reject(err);
                }
            });
        });
    }

    /**
     * strips internal-only fields from change records before they're sent to the backend, then splits them by scope
     * @param changes the raw modified/added records to prepare for posting
     */
    private splitByScope(changes: any[]): { custom: any[], global: any[] } {
        const strip = ({scope, deleted, ...rest}: any) => rest;
        return {
            custom: changes.filter(c => c.scope === 'c').map(strip),
            global: changes.filter(c => c.scope === 'g').map(strip)
        };
    }

    /**
     * generates a new GUID string
     */
    public generateGuid(): string {
        return this.utils.generateGuid();
    }

    /**
     * reverts the most recent change across prompts, methods
     */
    public undo(): void {
        this.tracker.undo();
    }

    /**
     * re-applies the most recently undone change
     */
    public redo(): void {
        this.tracker.redo();
    }

    /** True if there is a change that can be undone. A computed signal (not a getter) so it re-renders correctly
     * even when the undo/redo state changes from a different component than the one displaying the buttons. */
    public canUndo = computed(() => this.tracker.canUndo());

    /** True if there is a previously undone change that can be redone. See `canUndo` for why this is a computed. */
    public canRedo = computed(() => this.tracker.canRedo());
}
