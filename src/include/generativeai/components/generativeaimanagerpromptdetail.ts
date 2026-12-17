import {ChangeDetectionStrategy, Component, computed, inject, Injector, signal} from '@angular/core';
import {CdkDragDrop} from '@angular/cdk/drag-drop';
import {GenerativeAIService} from "../services/generativeai.service";
import {GenerativeAIManagerLinkPromptsModal} from "./generativeaimanagerlinkpromptsmodal";
import {AI_PROMPT_TYPES, AIPrompt, AIPromptDetailTabI, AIPromptLinkI, AIPromptMetaToolI, AIPromptMethods, AIToolScopeGrantI} from "../interfaces/generativeai.interfaces";
import {language} from "../../../services/language.service";
import {modal} from "../../../services/modal.service";

/**
 * edits the selected prompt: its settings, tool scopes, linked prompts and input methods
 */
@Component({
    selector: 'generative-ai-manager-prompt-detail',
    templateUrl: '../templates/generativeaimanagerpromptdetail.html',
    standalone: false,
    changeDetection: ChangeDetectionStrategy.OnPush
})
export class GenerativeAIManagerPromptDetail {

    /**
     * the GenAI manager service
     */
    public aIService = inject(GenerativeAIService);

    /**
     * the modal service
     */
    public modal = inject(modal);

    /**
     * the language service
     */
    public language = inject(language);

    /**
     * the injector passed to the scopes modal
     */
    private injector = inject(Injector);

    /** Reference to the currently selected prompt, sourced directly from the service signal. */
    public prompt = this.aIService.currentPrompt;

    /** Reference to the input methods belonging to the current prompt, sourced from the service signal. */
    public methods = this.aIService.currentMethods;

    /**
     * id of the input method whose params are being edited
     */
    public editingMethodID = signal<string | null>(null);

    /**
     * the selectable prompt types with their translated names
     */
    public readonly typeOptions = this.aIService.typeOptions;

    /**
     * the prompts linked to the selected prompt
     */
    public links = this.aIService.currentLinks;

    /**
     * the subagent and skill prompts that can still be linked
     */
    public linkablePrompts = this.aIService.linkablePrompts;

    /**
     * true if the selected prompt is an agent or subagent and can use linked prompts and tools
     */
    public isAgent = computed<boolean>(() => {
        const type = this.prompt()?.type;
        return type === AI_PROMPT_TYPES.AGENT || type === AI_PROMPT_TYPES.SUBAGENT;
    });

    /**
     * the linked prompts with their display name and type label
     */
    public linkRows = this.aIService.currentLinkRows;

    /**
     * the tab the user selected
     */
    public activeTab = signal<AIPromptDetailTabI>('details');

    /**
     * the tab shown: the selected one, or the details when the selected tab is only available for agents and the prompt is none
     */
    public currentTab = computed<AIPromptDetailTabI>(() => {
        const tab = this.activeTab();
        return !this.isAgent() && (tab === 'links' || tab === 'metatools') ? 'details' : tab;
    });

    /**
     * the meta tools of the selected prompt
     */
    public metaTools = this.aIService.currentMetaTools;

    /**
     * the meta tools available in the system with the short class name and the tool name for the selection
     */
    public metaToolOptions = computed<{value: string, display: string}[]>(() => this.aIService.availableMetaTools().map(metaTool => ({
        value: metaTool.className,
        display: metaTool.className.split('\\').pop() + (metaTool.name ? ` (${metaTool.name})` : '')
    })));

    /**
     * the tool scopes of the selected prompt as a list
     */
    public toolScopes = computed<string[]>(() => (this.prompt()?.tool_scopes ?? '').split(',').map(scope => scope.trim()).filter(Boolean));

    /**
     * opens the modal to link subagent and skill prompts by drag and drop
     */
    public openLinkPromptsModal(): void {
        this.modal.openStaticModal(GenerativeAIManagerLinkPromptsModal, true, this.injector).subscribe();
    }

    /**
     * moves a dropped linked prompt to its new position
     * @param event
     */
    public dropLink(event: CdkDragDrop<AIPromptLinkI[]>): void {
        this.aIService.moveLink(event.previousIndex, event.currentIndex);
    }

    /**
     * opens the scopes modal for the tool scopes and writes the selection back to the prompt when the modal closes
     */
    public editToolScopes(): void {
        const prompt = this.prompt();
        if (!prompt) return;

        const originalScopes = this.toolScopes().join(',');
        const grants = signal<AIToolScopeGrantI[]>(this.toolScopes().map(scope => ({id: scope, user_id: '', user_scope: scope})));

        this.modal.openModal('UserScopesModal', true, this.injector).subscribe(modalRef => {
            modalRef.instance.title = 'LBL_TOOL_SCOPES';
            modalRef.instance.userScopes = grants;
            modalRef.onDestroy(() => {
                const toolScopes = grants().map(grant => grant.user_scope).join(',');
                if (toolScopes !== originalScopes) prompt.tool_scopes = toolScopes;
            });
        });
    }

    /**
     * adds an entry to the list of the open tab: opens the link modal for linked prompts, adds an empty meta tool or input method otherwise
     */
    public addToCurrentTab(): void {
        switch (this.currentTab()) {
            case 'links':
                this.openLinkPromptsModal();
                break;
            case 'metatools':
                this.addMetaTool();
                break;
            case 'methods':
                this.addMethod();
                break;
        }
    }

    /**
     * adds an empty meta tool to the selected prompt
     */
    public addMetaTool(): void {
        this.aIService.addMetaTool();
    }

    /**
     * removes a meta tool from the selected prompt
     * @param metaTool
     */
    public removeMetaTool(metaTool: AIPromptMetaToolI): void {
        this.aIService.removeMetaTool(metaTool);
    }

    /**
     * removes a link from the selected prompt
     * @param link
     */
    public removeLink(link: AIPromptLinkI): void {
        this.aIService.removeLink(link);
    }

    /**
     * Returns whether the given method is currently open for inline editing.
     *
     * @param methodID - The ID of the method to check.
     * @returns `true` if this method's row is in edit mode.
     */
    public isEditing(methodID: string): boolean {
        return this.editingMethodID() === methodID;
    }

    /**
     * Adds a new blank input method to the current prompt.
     * The new method is tracked as unsaved until the next successful save.
     */
    public addMethod(): void {
        this.aIService.addMethod();
    }

    /**
     * Prompts the user for confirmation, then delegates removal to the AI service.
     *
     * @param method
     */
    public deleteMethod(method: AIPromptMethods): void {
        this.modal.confirmDeleteRecord().subscribe((confirmed: boolean) => {
            if (!confirmed) return;
            this.aIService.removeMethod(method);
        });
    }
}