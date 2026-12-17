/**
 * @module ModuleGenerativeAIAssistant
 */
import {Component, computed, inject, input, output, signal} from '@angular/core';
import {language} from '../../../services/language.service';
import {GenerativeAIAssistantActionI, GenerativeAIAssistantDetailI} from '../interfaces/generativeaiassistant.interfaces';

/**
 * one planned change in a bordered box: a record save shows the module icon, the record name and its field values, any other change its description and arguments; a checkbox includes or excludes it
 */
@Component({
    selector: 'generative-ai-assistant-action',
    templateUrl: '../templates/generativeaiassistantaction.html',
    standalone: false
})
export class GenerativeAIAssistantActionComponent {

    /**
     * the planned change
     */
    public action = input.required<GenerativeAIAssistantActionI>();

    /**
     * emits when the user includes or excludes the change
     */
    public includedChange$ = output<boolean>();

    /**
     * the language service for field labels
     */
    private language = inject(language);

    /**
     * true while the details are expanded
     */
    public expanded = signal<boolean>(false);

    /**
     * true if the change saves a record
     */
    public isRecordSave = computed<boolean>(() => !!this.action().module);

    /**
     * the record name for a record save, otherwise the description of the change
     */
    public summaryText = computed<string>(() => {
        const fields = this.action().fields ?? {};
        const fullName = [fields['first_name'], fields['last_name']].filter(Boolean).join(' ');

        return (fields['name'] as string) || fullName || this.action().description;
    });

    /**
     * the field values of a record save with their translated labels
     */
    public fieldEntries = computed<{label: string, value: string}[]>(() => {
        const action = this.action();

        return Object.entries(action.fields ?? {}).map(([field, value]) => ({
            label: this.language.getFieldDisplayName(action.module, field),
            value: typeof value === 'object' ? JSON.stringify(value) : String(value ?? '')
        }));
    });

    /**
     * technical keys that mean nothing to the user and are left out of the details
     */
    private static readonly HIDDEN_KEYS = ['id', 'version', 'package', 'scope', 'deleted', 'status', 'sequence', 'purpose'];

    /**
     * keys whose value names an object best, in order of preference
     */
    private static readonly NAME_KEYS = ['name', 'field', 'component', 'module', 'enumvalue', 'label'];

    /**
     * format of a GUID, ids are left out of the details
     */
    private static readonly GUID_PATTERN = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

    /**
     * maximum nesting shown in the details
     */
    private static readonly MAX_DEPTH = 5;

    /**
     * the arguments of a tool call as readable nested lines, without ids and technical fields
     */
    public details = computed<GenerativeAIAssistantDetailI[]>(() => this.describeObject(this.action().arguments, 0));

    /**
     * describes the entries of an object, leaving out technical keys, ids and empty values
     * @param object
     * @param depth
     */
    private describeObject(object: Record<string, unknown>, depth: number): GenerativeAIAssistantDetailI[] {
        return Object.entries(object)
            .filter(([key]) => !GenerativeAIAssistantActionComponent.HIDDEN_KEYS.includes(key))
            .map(([key, value]) => this.describeValue(key, value, depth))
            .filter(detail => detail !== null);
    }

    /**
     * describes one value: a simple value as text, a JSON text, list or object as nested lines; null for ids and empty values
     * @param key
     * @param value
     * @param depth
     */
    private describeValue(key: string, value: unknown, depth: number): GenerativeAIAssistantDetailI | null {
        const isGuidKey = GenerativeAIAssistantActionComponent.GUID_PATTERN.test(key);
        const label = isGuidKey ? '' : key.replace(/_/g, ' ');

        if (value === null || value === undefined || value === '' || depth > GenerativeAIAssistantActionComponent.MAX_DEPTH) return null;

        if (typeof value === 'string') {
            if (GenerativeAIAssistantActionComponent.GUID_PATTERN.test(value)) return null;
            const parsed = this.parseJson(value);
            return parsed !== undefined ? this.describeValue(key, parsed, depth) : {label, value, children: []};
        }

        if (typeof value !== 'object') return {label, value: String(value), children: []};

        if (Array.isArray(value)) {
            const children = value.map((item, index) => this.describeValue(String(index + 1), item, depth + 1)).filter(detail => detail !== null)
                .map(detail => ({...detail, label: detail.children.length || !detail.value ? detail.label : ''}));
            return children.length ? {label, children} : null;
        }

        const object = value as Record<string, unknown>;

        // a translation reads as "language: text"
        if (typeof object['syslanguage'] === 'string') {
            return {label: object['syslanguage'], value: String(object['translation_default'] ?? ''), children: []};
        }

        const children = this.describeObject(object, depth + 1);
        const nameKey = GenerativeAIAssistantActionComponent.NAME_KEYS.find(candidate => typeof object[candidate] === 'string' && object[candidate] !== '');
        const name = nameKey ? String(object[nameKey]) : '';

        if (!children.length) return null;

        return {label: isGuidKey || /^\d+$/.test(key) ? name : (name ? `${label}: ${name}` : label), children};
    }

    /**
     * parses a text that holds a JSON object or list, undefined for any other text
     * @param text
     */
    private parseJson(text: string): unknown {
        const trimmed = text.trim();
        if (!trimmed.startsWith('{') && !trimmed.startsWith('[')) return undefined;

        try {
            return JSON.parse(trimmed);
        } catch (e) {
            return undefined;
        }
    }

    /**
     * expands or collapses the details
     */
    public toggleExpanded(): void {
        this.expanded.update(expanded => !expanded);
    }
}
