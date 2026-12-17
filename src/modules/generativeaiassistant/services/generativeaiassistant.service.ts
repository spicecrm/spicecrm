/**
 * @module ModuleGenerativeAIAssistant
 */
import {inject, Injectable} from '@angular/core';
import {from, Observable} from 'rxjs';
import {backend} from '../../../services/backend.service';
import {metadata} from '../../../services/metadata.service';
import {language} from '../../../services/language.service';
import {
    GenerativeAIAssistantActionI,
    GenerativeAIAssistantAnalyzeRequestI,
    GenerativeAIAssistantExecuteResultI,
    GenerativeAIAssistantExecutionI,
    GenerativeAIAssistantPublicAnalyzeRequestI,
    GenerativeAIAssistantRecordRefI,
    GenerativeAIAssistantResponseI,
    GenerativeAIAssistantSessionI,
    GenerativeAIAssistantSessionListItemI,
    GenerativeAIAssistantSessionUsageI,
    GenerativeAIAssistantStreamEventI,
    GenerativeAIAssistantTokenUsageI,
    GenerativeAIAssistantPublicConversationI,
    GenerativeAIAssistantVisitorTokenI,
    GenerativeAIAssistantErrorResponseI,
    GenerativeAIAssistantDocumentImageI,
    GenerativeAIAssistantAnswerBlockI,
    GenerativeAIAssistantChartI
} from '../interfaces/generativeaiassistant.interfaces';
import {configurationService} from '../../../services/configuration.service';
import {ProofOfWorkChallengeI} from '../../../services/interfaces.service';
import {ProofOfWorkService} from '../../../services/proofofwork.service';
import {switchMap} from 'rxjs/operators';

/**
 * backend calls of the AI assistant sessions
 */
@Injectable({
    providedIn: 'root'
})
export class GenerativeAIAssistantService {

    /**
     * the module the session records are stored in
     */
    private static readonly SESSION_MODULE = 'GenerativeAIAssistantSessions';

    /**
     * markdown link to an existing record the agents write into their answers: [label](record:<Module>/<id>)
     */
    public static readonly RECORD_LINK_PATTERN = /\[([^\]]+)\]\(record:([A-Za-z0-9_]+)\/([A-Za-z0-9-]+)\)/g;

    /**
     * markdown image of a documentation page screenshot the agents write into their answers: ![caption](docs:<id>/image/<number>)
     */
    public static readonly DOCUMENT_IMAGE_PATTERN = /!\[([^\]]*)\]\(docs:([A-Za-z0-9-]+)\/image\/(\d+)\)/g;

    /**
     * the backend service for the REST calls
     */
    private backend = inject(backend);

    /**
     * the metadata service, tells which modules the user may view
     */
    private metadata = inject(metadata);

    /**
     * the language service for the token usage texts
     */
    private language = inject(language);

    /**
     * solves the bot protection challenge of the public assistant
     */
    private proofOfWork = inject(ProofOfWorkService);

    /**
     * the configuration service, gives the address of the backend the documentation images are loaded from
     */
    private configuration = inject(configurationService);


    /**
     * formats token counts in short form, e.g. 48K
     */
    private tokenFormat = new Intl.NumberFormat(undefined, {notation: 'compact', maximumFractionDigits: 1});

    /**
     * sends a user message to the agent of the session, which answers, asks a question or proposes a plan; the session is created on the backend on first use
     * @param sessionId
     * @param request the message, the prompt and the record the assistant is opened on
     */
    public analyze(sessionId: string, request: GenerativeAIAssistantAnalyzeRequestI): Observable<GenerativeAIAssistantResponseI> {
        return this.backend.postRequest(`module/GenerativeAIAssistantSessions/${sessionId}/analyze`, null, request);
    }

    /**
     * like analyze, but streams the steps of the agents while they work and ends with the response as result
     * @param sessionId
     * @param request the message, the prompt and the record the assistant is opened on
     */
    public analyzeStream(sessionId: string, request: GenerativeAIAssistantAnalyzeRequestI): Observable<GenerativeAIAssistantStreamEventI<GenerativeAIAssistantResponseI>> {
        return this.backend.postStreamRequest(`module/GenerativeAIAssistantSessions/${sessionId}/analyze`, {}, {...request, stream: true}) as Observable<GenerativeAIAssistantStreamEventI<GenerativeAIAssistantResponseI>>;
    }

    /**
     * like execute, but streams one step per executed change and ends with the results and the changes still pending after a failure
     * @param sessionId
     * @param actionIds
     */
    public executeStream(sessionId: string, actionIds: string[]): Observable<GenerativeAIAssistantStreamEventI<GenerativeAIAssistantExecutionI>> {
        return this.backend.postStreamRequest('common/ai/assistant/execute', {}, {sessionId, actionIds, stream: true}) as Observable<GenerativeAIAssistantStreamEventI<GenerativeAIAssistantExecutionI>>;
    }

    /**
     * executes the selected changes of the pending plan, an empty selection discards the plan
     * @param sessionId
     * @param actionIds
     */
    public execute(sessionId: string, actionIds: string[]): Observable<{ results: GenerativeAIAssistantExecuteResultI[] }> {
        return this.backend.postRequest('common/ai/assistant/execute', null, {sessionId, actionIds});
    }

    /**
     * lists the sessions of the current user for the assistant, latest first
     * @param promptName name of the entry agent prompt of the assistant
     */
    public getMySessions(promptName: string): Observable<GenerativeAIAssistantSessionListItemI[]> {
        return this.backend.getRequest('module/GenerativeAIAssistantSessions/my/sessions', {promptName});
    }

    /**
     * stops the agents working on a message; the backend discards the turn and records the message with a stopped note
     * @param sessionId
     * @param messageId id of the pending assistant message the analyze request was sent with
     * @param message the user message of the stopped turn
     */
    public stop(sessionId: string, messageId: string, message: string): Observable<unknown> {
        return this.backend.postRequest('common/ai/assistant/stop', null, {sessionId, messageId, message});
    }

    /**
     * renames a session, an empty name shows its first user message in the history
     * @param sessionId
     * @param name
     */
    public renameSession(sessionId: string, name: string): Observable<unknown> {
        return this.backend.save(GenerativeAIAssistantService.SESSION_MODULE, sessionId, {name});
    }

    /**
     * pins a session to the top of the history or unpins it
     * @param sessionId
     * @param pinned
     */
    public pinSession(sessionId: string, pinned: boolean): Observable<unknown> {
        return this.backend.save(GenerativeAIAssistantService.SESSION_MODULE, sessionId, {pinned: pinned ? 1 : 0});
    }

    /**
     * deletes a session
     * @param sessionId
     */
    public deleteSession(sessionId: string): Observable<unknown> {
        return this.backend.deleteRequest(`module/${GenerativeAIAssistantService.SESSION_MODULE}/${sessionId}`);
    }

    /**
     * returns a session of the current user with the actions of its plan waiting for approval
     * @param sessionId
     */
    public getMySession(sessionId: string): Observable<GenerativeAIAssistantSessionI> {
        return this.backend.getRequest(`module/GenerativeAIAssistantSessions/my/sessions/${sessionId}`);
    }

    /**
     * true if records of the module can be linked: a module of the user with view or detail access
     * @param module
     */
    public isLinkableModule(module: string): boolean {
        return !!this.metadata.checkModuleAcl(module, 'detail') || !!this.metadata.checkModuleAcl(module, 'view');
    }

    /**
     * the address of a screenshot of a documentation page
     * @param documentId
     * @param number the number of the image in the page, starting at 1
     */
    public getDocumentImageUrl(documentId: string, number: number | string): string {
        return `${this.configuration.getBackendUrl()}/module/KnowledgeDocuments/${documentId}/public/images/${number}`;
    }

    /**
     * splits the markdown of an answer into its blocks: text, fenced code, mermaid diagrams, charts and documentation screenshots; a fence that is not closed yet, e.g. while the answer streams, is a code block, a chart fence is no block until it is closed
     * @param text
     * @param charts the charts of the answer by their id
     */
    public parseAnswer(text: string | null | undefined, charts: Record<string, GenerativeAIAssistantChartI> = {}): GenerativeAIAssistantAnswerBlockI[] {
        const blocks: GenerativeAIAssistantAnswerBlockI[] = [];
        let textLines: string[] = [];
        let fence: {language: string, indent: string, lines: string[]} | null = null;

        const flushText = (): void => {
            if (textLines.some(line => line.trim())) blocks.push({type: 'text', markdown: textLines.join('\n')});
            textLines = [];
        };

        for (const line of (text ?? '').split('\n')) {
            const fenceLine = line.match(/^(\s*)```\s*([\w-]*)/);

            if (fence) {
                if (fenceLine) {
                    blocks.push(this.toFencedBlock(fence.language, fence.lines, true, charts));
                    fence = null;
                } else {
                    // a fence indented under a list item indents its code by the same amount
                    fence.lines.push(line.startsWith(fence.indent) ? line.substring(fence.indent.length) : line);
                }
            } else if (fenceLine) {
                flushText();
                fence = {language: fenceLine[2].toLowerCase(), indent: fenceLine[1], lines: []};
            } else if (!this.getDocumentImages(line).length) {
                textLines.push(line);
            } else {
                // the text before a screenshot stays above it, a numbered list after it goes on with the number its next item has
                const rest = line.replace(GenerativeAIAssistantService.DOCUMENT_IMAGE_PATTERN, '').trim();
                // a screenshot written as a list item of its own leaves no empty item behind
                if (rest && !/^([-*]|\d+[.)])$/.test(rest)) textLines.push(rest);
                flushText();
                blocks.push(...this.getDocumentImages(line).map(image => ({type: 'image' as const, image})));
            }
        }

        flushText();
        if (fence && fence.language !== 'chart') blocks.push(this.toFencedBlock(fence.language, fence.lines, false, charts));

        return blocks;
    }

    /**
     * the block of a fenced block: a diagram for a closed mermaid fence, the chart of its id for a chart fence, a code block otherwise
     * @param language the language after the opening fence
     * @param lines the lines between the fences
     * @param isClosed false while the closing fence is still missing
     * @param charts the charts of the answer by their id
     */
    private toFencedBlock(language: string, lines: string[], isClosed: boolean, charts: Record<string, GenerativeAIAssistantChartI>): GenerativeAIAssistantAnswerBlockI {
        const content = lines.join('\n');

        if (language === 'chart') return {type: 'chart', chart: charts[content.trim()] ?? null};

        return isClosed && language === 'mermaid' ? {type: 'diagram', language: 'mermaid', source: content} : {type: 'code', language, code: content};
    }

    /**
     * the screenshots of documentation pages in the text of an answer, in their order
     * @param text
     */
    public getDocumentImages(text: string | null | undefined): GenerativeAIAssistantDocumentImageI[] {
        return [...(text ?? '').matchAll(GenerativeAIAssistantService.DOCUMENT_IMAGE_PATTERN)].map(([, caption, documentId, number]) => ({
            documentId,
            number: Number(number),
            caption,
            url: this.getDocumentImageUrl(documentId, number)
        }));
    }

    /**
     * true if an answer may link to the web address: its host is one of the link hosts of the agent
     * @param url
     * @param linkHosts the hosts from the prompt_params linkHosts of the agent, lower case
     */
    public isLinkableUrl(url: string, linkHosts: string[]): boolean {
        const host = url.match(/^https?:\/\/([^\/?#:]+)/i)?.[1]?.toLowerCase();

        return !!host && linkHosts.includes(host);
    }

    /**
     * returns the linkable records the record links of an answer refer to, each record once
     * @param text the answer of the agent
     */
    public getRecordLinks(text: string | null | undefined): GenerativeAIAssistantRecordRefI[] {
        const records = new Map<string, GenerativeAIAssistantRecordRefI>();

        for (const [, label, module, id] of (text ?? '').matchAll(GenerativeAIAssistantService.RECORD_LINK_PATTERN)) {
            if (this.isLinkableModule(module)) records.set(`${module}/${id}`, {module, id, label});
        }

        return [...records.values()];
    }

    /**
     * the tokens of a session without the input read from the cache, in short form, e.g. "4K Tokens", empty while nothing was used
     * @param usage
     */
    public getUsageText(usage: GenerativeAIAssistantSessionUsageI | null): string {
        const tokens = usage ? usage.input - usage.cacheRead + usage.output : 0;
        if (tokens <= 0) return '';

        return `${this.formatTokens(tokens)} ${this.language.getLabel('LBL_TOKENS')}`;
    }

    /**
     * the tooltip of the token usage: the session and the latest answer split into input, output and cached tokens, and the size of the conversation
     * @param usage the usage of the session
     * @param lastAnswerUsage the usage of the latest answer
     */
    public getUsageTitle(usage: GenerativeAIAssistantSessionUsageI | null, lastAnswerUsage: GenerativeAIAssistantTokenUsageI | null): string {
        if (!usage) return '';

        const lines = [`${this.language.getLabel('LBL_AI_ASSISTANT_USAGE_SESSION')}: ${this.describeUsage(usage)}`];
        if (lastAnswerUsage) lines.push(`${this.language.getLabel('LBL_AI_ASSISTANT_USAGE_LAST_ANSWER')}: ${this.describeUsage(lastAnswerUsage)}`);
        lines.push(`${this.language.getLabel('LBL_AI_ASSISTANT_USAGE_CONVERSATION')}: ${this.formatTokens(usage.conversation)} ${this.language.getLabel('LBL_TOKENS')}`);

        return lines.join('\n');
    }

    /**
     * describes a token usage split into input, cached input and output
     * @param usage
     */
    private describeUsage(usage: GenerativeAIAssistantTokenUsageI): string {
        return `${this.language.getLabel('LBL_AI_ASSISTANT_USAGE_INPUT')} ${this.formatTokens(usage.input)} (${this.formatTokens(usage.cacheRead)} ${this.language.getLabel('LBL_AI_ASSISTANT_USAGE_CACHED')}), ${this.language.getLabel('LBL_AI_ASSISTANT_USAGE_OUTPUT')} ${this.formatTokens(usage.output)}`;
    }

    /**
     * formats a token count in short form, e.g. 48K
     * @param tokens
     */
    private formatTokens(tokens: number): string {
        return this.tokenFormat.format(tokens);
    }

    /**
     * verifies an anonymous visitor: solves a proof of work challenge of the backend in the browser and returns the visitor token, takes about a second
     */
    public verifyPublicVisitor(): Observable<GenerativeAIAssistantVisitorTokenI> {
        return (this.backend.getRequest('common/ai/assistant/public/challenge') as Observable<ProofOfWorkChallengeI>).pipe(
            switchMap(challenge => from(this.proofOfWork.solve(challenge)).pipe(
                switchMap(nonce => this.backend.postRequest('common/ai/assistant/public/visitor', null, {challenge, nonce}) as Observable<GenerativeAIAssistantVisitorTokenI>)
            ))
        );
    }

    /**
     * loads the latest session of an anonymous visitor with a public assistant and its conversation, e.g. after the page was reloaded
     * @param promptName name of the public entry agent prompt
     * @param visitorToken
     */
    public loadPublicSession(promptName: string, visitorToken: string): Observable<GenerativeAIAssistantPublicConversationI> {
        return this.backend.postRequest('common/ai/assistant/public/session', null, {promptName, visitorToken}) as Observable<GenerativeAIAssistantPublicConversationI>;
    }

    /**
     * sends a message of an anonymous visitor to a public agent and streams the steps of the agents, ending with the response as result
     * @param sessionId client generated id of the session of the visitor
     * @param request
     */
    public analyzePublicStream(sessionId: string, request: GenerativeAIAssistantPublicAnalyzeRequestI): Observable<GenerativeAIAssistantStreamEventI<GenerativeAIAssistantResponseI>> {
        return this.backend.postStreamRequest(`common/ai/assistant/public/sessions/${sessionId}/analyze`, {}, {...request, stream: true}) as Observable<GenerativeAIAssistantStreamEventI<GenerativeAIAssistantResponseI>>;
    }

    /**
     * stops the agents working on a message of an anonymous visitor
     * @param sessionId
     * @param visitorToken
     * @param messageId id of the pending assistant message the analyze request was sent with
     * @param message the message of the stopped turn
     */
    public stopPublic(sessionId: string, visitorToken: string, messageId: string, message: string): Observable<unknown> {
        return this.backend.postRequest('common/ai/assistant/public/stop', null, {sessionId, visitorToken, messageId, message});
    }

    /**
     * reads the message of a failed request, e.g. "You have no edit permission for the AI assistant sessions."
     * @param error the http error of the request, its body may be the JSON text of a stream request
     */
    public readErrorMessage(error: unknown): string | undefined {
        return this.readErrorResponse(error)?.error?.message ?? this.readErrorResponse(error)?.message;
    }

    /**
     * reads the error code of a failed request, e.g. invalidVisitorToken
     * @param error the http error of the request, its body may be the JSON text of a stream request
     */
    public readErrorCode(error: unknown): string | undefined {
        return this.readErrorResponse(error)?.error?.errorCode;
    }

    /**
     * the decoded error body of a failed request
     * @param error
     */
    private readErrorResponse(error: unknown): GenerativeAIAssistantErrorResponseI | undefined {
        let body: unknown = (error as {error?: unknown})?.error;

        if (typeof body === 'string') {
            try {
                body = JSON.parse(body);
            } catch (e) {
                return undefined;
            }
        }

        return body as GenerativeAIAssistantErrorResponseI | undefined;
    }
}
