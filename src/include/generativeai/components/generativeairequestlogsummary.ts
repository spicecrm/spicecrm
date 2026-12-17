import {Component, computed, inject, input} from '@angular/core';
import {language} from '../../../services/language.service';
import {SpiceChartColumnI} from '../../../systemcomponents/interfaces/systemcomponents.interfaces';
import {AIRequestLogAgentI, AIRequestLogCountersI, AIRequestLogDayI, AIRequestLogShareI, AIRequestLogSummaryI, AIRequestLogUserI} from '../interfaces/generativeai.interfaces';

/**
 * the summary of the AI request log for a period: totals of requests and tokens, tokens and requests per day and the tokens per agent and per user, absolute and as share, as charts
 */
@Component({
    selector: 'generative-ai-request-log-summary',
    templateUrl: '../templates/generativeairequestlogsummary.html',
    standalone: false
})
export class GenerativeAIRequestLogSummary {
    /**
     * the summary to show, undefined until it is loaded
     */
    public summary = input<AIRequestLogSummaryI>();

    /**
     * true while the summary is loaded, the charts show placeholders
     */
    public isLoading = input<boolean>(false);

    /**
     * the language service for the series labels of the charts
     */
    private language = inject(language);

    /**
     * the series of the token charts: input and output tokens
     */
    public tokenCols = computed<SpiceChartColumnI[]>(() => [
        {id: 'input', label: this.language.getLabel('LBL_INPUT_TOKENS')},
        {id: 'output', label: this.language.getLabel('LBL_OUTPUT_TOKENS')}
    ]);

    /**
     * the series of the requests chart
     */
    public requestCols = computed<SpiceChartColumnI[]>(() => [
        {id: 'requests', label: this.language.getLabel('LBL_AI_REQUESTS')}
    ]);

    /**
     * the counters per day of the period
     */
    public days = computed<AIRequestLogDayI[]>(() => this.summary()?.days ?? []);

    /**
     * the agents with the most tokens, the chart only shows these
     */
    public topAgents = computed<AIRequestLogAgentI[]>(() => (this.summary()?.agents ?? []).slice(0, 10));

    /**
     * the users with the most tokens, the chart only shows these, a request without a user is shown under its user id
     */
    public topUsers = computed<AIRequestLogUserI[]>(() => (this.summary()?.users ?? []).slice(0, 10).map(user => ({...user, user_name: user.user_name || user.user_id || '-'})));

    /**
     * the share of each agent in all tokens, the agents beyond the largest ones combined as other
     */
    public agentShares = computed<AIRequestLogShareI[]>(() => this.toShares((this.summary()?.agents ?? []).map(agent => ({label: agent.agent, counters: agent}))));

    /**
     * the share of each user in all tokens, the users beyond the largest ones combined as other
     */
    public userShares = computed<AIRequestLogShareI[]>(() => this.toShares((this.summary()?.users ?? []).map(user => ({label: user.user_name || user.user_id || '-', counters: user}))));

    /**
     * the token shares of groups sorted by tokens, the groups beyond the ninth combined into one named other
     * @param groups
     */
    private toShares(groups: {label: string, counters: AIRequestLogCountersI}[]): AIRequestLogShareI[] {
        const tokens = (counters: AIRequestLogCountersI): number => counters.input_tokens + counters.output_tokens;
        const total = groups.reduce((sum, group) => sum + tokens(group.counters), 0);
        if (total === 0) return [];

        const shares = groups.slice(0, 9).map(group => ({label: group.label, percent: tokens(group.counters) / total * 100}));
        const otherTokens = groups.slice(9).reduce((sum, group) => sum + tokens(group.counters), 0);
        if (otherTokens > 0) shares.push({label: this.language.getLabel('LBL_OTHER'), percent: otherTokens / total * 100});

        return shares;
    }
}
