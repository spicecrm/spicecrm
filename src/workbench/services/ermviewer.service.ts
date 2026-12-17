/**
 * @module WorkbenchModule
 */
import {computed, inject, Injectable, signal} from '@angular/core';
import {dictionarymanager} from './dictionarymanager.service';
import {language} from '../../services/language.service';
import {metadata} from '../../services/metadata.service';
import {
    ErmEdgeI,
    ErmEdgeKindI,
    ErmEdgeViewI,
    ErmEndTypeI,
    ErmEntityI,
    ErmEntityTypeI,
    ErmFieldI,
    ErmFieldSelectionI,
    ErmFieldValidationI,
    ErmModeI,
    ErmNodeI,
    ErmNodeRowI,
    ErmRelationshipGroupI,
    ErmRelationshipI,
    ErmRelationshipRowI,
    ErmSubFieldI,
    ErmValidationValueI
} from '../interfaces/workbench.interfaces';
import {DomainValidationValue} from '../interfaces/domainmanager.interfaces';

/**
 * the most entities the focus view shows with two levels, more fall back to one level
 */
const ERM_MAX_TWO_LEVEL_ENTITIES = 200;

/**
 * relationship types drawn as N:M through a join table
 */
const NM_TYPES = new Set<string>(['many-to-many', 'many-to-many-self', 'many-to-many-bean', 'many-to-many-prospectlists', 'email-address']);

/**
 * relationship types that are system relationships
 */
const SYSTEM_TYPES = new Set<string>(['user', 'orgunit', 'email-address']);

/**
 * the height of an entity box header
 */
export const ERM_HEADER_HEIGHT = 30;

/**
 * the height of a field row
 */
export const ERM_ROW_HEIGHT = 20;

/**
 * the horizontal gap between columns
 */
const GAP_X = 130;

/**
 * the vertical gap between boxes
 */
const GAP_Y = 34;

/**
 * the font of a box header
 */
const FONT_HEADER = '600 13px -apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif';

/**
 * the font of the domain column
 */
const FONT_SMALL = '11px -apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif';

/**
 * the font of a field name
 */
const FONT_BODY = '12px -apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif';

/**
 * the color of each definition type
 */
export const ERM_TYPE_COLORS: Record<ErmEntityTypeI, string> = {module: '#0176d3', metadata: '#706e6b', relationship: '#9050e9', system: '#3e3e3c', template: '#06a59a'};

/**
 * the label of each definition type
 */
export const ERM_TYPE_LABELS: Record<ErmEntityTypeI, string> = {module: 'LBL_MODULE', metadata: 'LBL_METADATA', relationship: 'LBL_RELATIONSHIP', system: 'LBL_SYSTEM', template: 'LBL_TEMPLATE'};

/**
 * the label of each content type
 */
const CONTENT_TYPE_LABELS: Record<string, string> = {masterdata: 'LBL_MASTERDATA', transactionaldata: 'LBL_TRANSACTIONAL_DATA', config: 'LBL_CONFIGURATION', custom_config: 'LBL_CUSTOM_CONFIG', local_config: 'LBL_LOCAL_CONFIG', logs: 'LBL_LOGS'};

/**
 * the header color of each definition type
 */
const HEADER_COLORS: Record<string, string> = {module: '#f6b3a4', metadata: '#d6dce5', relationship: '#dccbf5', system: '#cfcfcf'};

/**
 * builds an entity relationship model from the dictionary and holds the state of the ERM viewer
 */
@Injectable()
export class ErmViewerService {
    /**
     * the entities, all active dictionary definitions including templates
     */
    public entities = signal<ErmEntityI[]>([]);
    /**
     * the active relationships
     */
    public relationships = signal<ErmRelationshipI[]>([]);
    /**
     * the translated label of each relationship type
     */
    public relationshipTypeLabels = signal<Record<string, string>>({});
    /**
     * the view mode
     */
    public mode = signal<ErmModeI>('overview');
    /**
     * how many levels the focus view shows around the focused entity
     */
    public depth = signal<number>(1);
    /**
     * the entity in the center of the focus view
     */
    public focusId = signal<string>(null);
    /**
     * the selected entity
     */
    public selectedId = signal<string>(null);
    /**
     * the selected edge
     */
    public selectedEdge = signal<ErmEdgeI>(null);
    /**
     * the selected field of an entity box
     */
    public selectedField = signal<ErmFieldSelectionI>(null);
    /**
     * the entities focused before the current one
     */
    public history = signal<string[]>([]);
    /**
     * the search term of the entity list
     */
    public search = signal<string>('');
    /**
     * the definition types shown
     */
    public types = signal<ErmEntityTypeI[]>(['module']);
    /**
     * whether the list of definitions is shown
     */
    public isListOpen = signal<boolean>(true);
    /**
     * whether the focus view shows fields
     */
    public showFields = signal<boolean>(true);
    /**
     * whether the focus view shows relationships between neighbours of the same level
     */
    public showCross = signal<boolean>(false);
    /**
     * whether edges are labelled
     */
    public showLabels = signal<boolean>(false);
    /**
     * whether polymorphic relationships are shown
     */
    public showPolymorph = signal<boolean>(true);
    /**
     * whether system relationships are shown
     */
    public showSystem = signal<boolean>(false);
    /**
     * whether join tables are shown as entities of their own
     */
    public showJoin = signal<boolean>(false);
    /**
     * whether the overview hides entities without relationships
     */
    public connectedOnly = signal<boolean>(true);
    /**
     * the entities whose boxes show all fields
     */
    public expanded = signal<string[]>([]);
    /**
     * the fields whose composite domain columns are shown, as entity id and field name
     */
    public expandedDomains = signal<string[]>([]);
    /**
     * the entity under the mouse
     */
    public hoverId = signal<string>(null);
    /**
     * the entities placed on the canvas
     */
    public nodes = signal<ErmNodeI[]>([]);
    /**
     * the edges drawn between the placed entities
     */
    public edges = signal<ErmEdgeI[]>([]);
    /**
     * a hint shown next to the breadcrumb
     */
    public note = signal<string>('');
    /**
     * how many entities the focus view would show with two levels
     */
    public twoLevelEntityCount = signal<number>(0);
    /**
     * whether two levels would show too many entities, which disables the second level
     */
    public isTwoLevelsTooMany = computed<boolean>(() => this.twoLevelEntityCount() > ERM_MAX_TWO_LEVEL_ENTITIES);
    /**
     * counts up whenever the canvas has to fit the diagram into the view
     */
    public fitRequest = signal<number>(0);
    /**
     * the entity the canvas has to center in the view
     */
    public centerRequest = signal<string>(null);
    /**
     * the dictionary manager holding the loaded dictionary
     */
    private dictionarymanager = inject(dictionarymanager);
    /**
     * the language service
     */
    private language = inject(language);
    /**
     * the metadata service
     */
    private metadata = inject(metadata);
    /**
     * the entities by id
     */
    private entityMap = new Map<string, ErmEntityI>();
    /**
     * the templates each entity uses, directly and through other templates
     */
    private templateClosure = new Map<string, Set<string>>();
    /**
     * the entities using each template
     */
    private templateUsers = new Map<string, string[]>();
    /**
     * every edge the relationships yield before filtering
     */
    private baseEdges: ErmEdgeI[] = [];
    /**
     * the number of business relationships of each entity
     */
    private relationshipCounts = new Map<string, number>();
    /**
     * the placed nodes by id
     */
    private nodeMap = new Map<string, ErmNodeI>();
    /**
     * the context used to measure text widths
     */
    private measureContext = document.createElement('canvas').getContext('2d');
    /**
     * the fields of each entity including the inherited ones
     */
    private fieldCache = new Map<string, ErmFieldI[]>();

    /**
     * builds the model from the dictionary loaded in the dictionary manager and draws the overview
     */
    public initialize(): void {
        this.buildEntities();
        this.buildRelationships();
        this.buildTemplateClosure();
        this.buildBaseEdges();
        this.rebuild(true);
    }

    /**
     * returns an entity by its id
     * @param id
     */
    public getEntity(id: string): ErmEntityI {
        return this.entityMap.get(id);
    }

    /**
     * returns the number of business relationships of an entity
     * @param id
     */
    public getRelationshipCount(id: string): number {
        return this.relationshipCounts.get(id) || 0;
    }

    /**
     * returns the translated label of a definition type
     * @param type
     */
    public getTypeLabel(type: ErmEntityTypeI): string {
        return this.language.getLabel(ERM_TYPE_LABELS[type] ?? type);
    }

    /**
     * returns the translated label of a content type
     * @param contentType
     */
    public getContentTypeLabel(contentType: string): string {
        return CONTENT_TYPE_LABELS[contentType] ? this.language.getLabel(CONTENT_TYPE_LABELS[contentType]) : contentType;
    }

    /**
     * returns the templates an entity uses, directly and through other templates
     * @param id
     */
    public getTemplates(id: string): ErmEntityI[] {
        return [...(this.templateClosure.get(id) ?? [])].map(templateId => this.entityMap.get(templateId)).filter(template => !!template);
    }

    /**
     * returns the fields of an entity, its own first and then the ones inherited from its templates
     * @param id
     */
    public getAllFields(id: string): ErmFieldI[] {
        if (!this.fieldCache.has(id)) {
            const entity = this.entityMap.get(id);
            const names = new Set<string>(entity.fields.map(field => field.name));
            const inherited: ErmFieldI[] = [];
            this.getTemplates(id).forEach(template => template.fields.forEach(field => {
                if (names.has(field.name)) return;
                names.add(field.name);
                inherited.push({...field, source: template.name});
            }));
            this.fieldCache.set(id, entity.fields.concat(inherited));
        }
        return this.fieldCache.get(id);
    }

    /**
     * returns the key role of the fields of an entity, taken from the relationships of all edges or of the given ones
     * @param id
     * @param edges
     */
    public getKeyInfo(id: string, edges: ErmEdgeI[] = this.baseEdges): Map<string, 'pk' | 'fk'> {
        const keys = new Map<string, 'pk' | 'fk'>();
        edges.forEach(edge => {
            const relationship = edge.relationship;
            if (edge.viaJoin) {
                if (edge.toId === id) keys.set(edge.viaJoin === 'l' ? relationship.joinLhsKey : relationship.joinRhsKey, 'fk');
                const key = edge.viaJoin === 'l' ? relationship.lhsKey : relationship.rhsKey;
                if (edge.fromId === id && key) keys.set(key, key === 'id' ? 'pk' : 'fk');
                return;
            }
            if (edge.fromId === id && relationship.lhsKey) keys.set(relationship.lhsKey, relationship.lhsKey === 'id' ? 'pk' : (keys.get(relationship.lhsKey) || 'fk'));
            if (edge.toId === id && relationship.rhsKey) keys.set(relationship.rhsKey, relationship.rhsKey === 'id' ? 'pk' : 'fk');
            if (edge.isPolymorph && edge.toId === id) keys.set('parent_id', 'fk');
        });
        return keys;
    }

    /**
     * returns the relationships of an entity grouped into references, dependents, N:M, polymorphic and system relationships
     * @param id
     */
    public getRelationshipGroups(id: string): ErmRelationshipGroupI[] {
        const groups: Record<string, ErmRelationshipRowI[]> = {ref: [], dep: [], nm: [], poly: [], sys: []};
        this.baseEdges.forEach(edge => {
            if (edge.fromId !== id && edge.toId !== id) return;
            groups[this.getGroupKey(edge, id)].push(this.buildRelationshipRow(edge, id));
        });
        const labels: Record<string, string> = {ref: 'LBL_ERM_REFERENCES', dep: 'LBL_ERM_DEPENDENTS', nm: 'LBL_N_TO_M', poly: 'LBL_ERM_POLYMORPH', sys: 'LBL_SYSTEM'};
        return Object.keys(groups).filter(key => groups[key].length > 0).map(key => ({
            label: labels[key],
            rows: groups[key].sort((a, b) => a.other.name.localeCompare(b.other.name))
        }));
    }

    /**
     * returns the stroke color of an edge
     * @param edge
     */
    public getEdgeColor(edge: ErmEdgeI): string {
        if (edge.isSystem) return '#b9b9b9';
        if (edge.isPolymorph) return '#06a59a';
        return edge.kind === 'nm' ? '#7f4fc9' : '#555';
    }

    /**
     * returns the header color of an entity box
     * @param entity
     */
    public getHeaderColor(entity: ErmEntityI): string {
        return HEADER_COLORS[entity.type] || '#d6dce5';
    }

    /**
     * shows the overview of all entities of the selected types
     */
    public showOverview(): void {
        this.mode.set('overview');
        this.nodeMap = new Map();
        this.rebuild(true);
    }

    /**
     * puts an entity into the center of the focus view, remembering the previous one for the breadcrumb unless told otherwise
     * @param id
     * @param keepHistory
     */
    public focusOn(id: string, keepHistory: boolean = false): void {
        if (!id) return;
        if (this.mode() === 'focus' && this.focusId() && this.focusId() !== id && !keepHistory) this.history.update(history => [...history, this.focusId()]);
        if (this.mode() !== 'focus') this.history.set([]);
        this.mode.set('focus');
        this.focusId.set(id);
        this.selectedId.set(id);
        this.selectedEdge.set(null);
        this.selectedField.set(null);
        this.nodeMap = new Map();
        this.rebuild(true);
    }

    /**
     * goes back to an entity of the breadcrumb, dropping the ones focused after it
     * @param index
     */
    public focusHistory(index: number): void {
        const id = this.history()[index];
        this.history.update(history => history.slice(0, index));
        this.focusOn(id, true);
    }

    /**
     * selects an entity and shows its details
     * @param id
     */
    public select(id: string): void {
        this.selectedId.set(id);
        this.selectedEdge.set(null);
        this.selectedField.set(null);
    }

    /**
     * selects a field of an entity and shows it with the relationships using it as key
     * @param entityId
     * @param fieldName
     */
    public selectField(entityId: string, fieldName: string): void {
        this.selectedId.set(entityId);
        this.selectedEdge.set(null);
        this.selectedField.set({entityId, fieldName});
    }

    /**
     * returns the validations a field is checked against with their values, the field's own column first
     *
     * Read from the validations the application loaded rather than from the dictionary: the
     * dictionary holds the id of a validation but not the values behind it, while the whole value
     * list reaches the browser with the rest of the configuration at login. So a field costs no
     * request of its own, and what is shown here is what the field is actually checked against.
     * @param field
     */
    public getFieldValidations(field: ErmFieldI): ErmFieldValidationI[] {
        const columns = [{column: '', validationId: field.validationId},
            ...field.subFields.map(subField => ({column: subField.name, validationId: subField.validationId}))];
        const seen = new Set<string>();

        return columns
            .filter(column => {
                if (!column.validationId || seen.has(column.validationId)) return false;
                seen.add(column.validationId);
                return true;
            })
            .map(column => this.resolveValidation(column.column, column.validationId))
            .filter(validation => !!validation);
    }

    /**
     * returns one validation with its values, null where the application does not hold it
     * @param column the column the validation belongs to, empty for the field's own column
     * @param validationId
     */
    private resolveValidation(column: string, validationId: string): ErmFieldValidationI {
        const validation = this.metadata.getDomainValidationById(validationId);

        if (!validation) return null;

        return {
            column,
            name: validation.name ?? '',
            type: validation.validation_type ?? '',
            values: Object.values(validation.validationvalues ?? {})
                .sort((a, b) => +(a.sequence ?? 0) - +(b.sequence ?? 0))
                .map(value => this.resolveValidationValue(value))
        };
    }

    /**
     * returns one value of a validation as the details panel shows it
     * @param value
     */
    private resolveValidationValue(value: DomainValidationValue): ErmValidationValueI {
        return {
            value: value.enumvalue,
            label: value.label ? this.language.getLabel(value.label) : '',
            color: value.color ?? '',
            icon: value.icon ?? '',
            isActive: value.status === 'a'
        };
    }

    /**
     * returns the relationships using a field of an entity as key, foreign key or join table column
     * @param entityId
     * @param fieldName
     */
    public getFieldRelationships(entityId: string, fieldName: string): ErmRelationshipRowI[] {
        const rows: ErmRelationshipRowI[] = [];
        this.baseEdges.forEach(edge => {
            const relationship = edge.relationship;
            if (relationship.joinId === entityId && (relationship.joinLhsKey === fieldName || relationship.joinRhsKey === fieldName)) {
                rows.push({...this.buildRelationshipRow(edge, entityId), other: this.entityMap.get(relationship.joinLhsKey === fieldName ? edge.fromId : edge.toId)});
                return;
            }
            const isLhsKey = edge.fromId === entityId && (relationship.lhsKey || 'id') === fieldName;
            const isRhsKey = edge.toId === entityId && (relationship.rhsKey === fieldName || (edge.kind === 'nm' && !relationship.rhsKey && fieldName === 'id') || (edge.isPolymorph && ['parent_id', 'parent_type'].includes(fieldName)));
            if (isLhsKey || isRhsKey) rows.push(this.buildRelationshipRow(edge, entityId));
        });
        return rows.sort((a, b) => a.other.name.localeCompare(b.other.name));
    }

    /**
     * selects an edge and shows the details of its relationship
     * @param edge
     */
    public selectEdge(edge: ErmEdgeI): void {
        this.selectedEdge.set(edge);
    }

    /**
     * selects a relationship by its id and shows its details
     * @param relationshipId
     */
    public selectRelationship(relationshipId: string): void {
        this.selectedEdge.set(this.baseEdges.find(edge => edge.relationship.id === relationshipId) ?? null);
    }

    /**
     * clears the selected entity and edge
     */
    public clearSelection(): void {
        this.selectedId.set(null);
        this.selectedEdge.set(null);
        this.selectedField.set(null);
    }

    /**
     * changes how many levels the focus view shows and lays it out again
     * @param depth
     */
    public setDepth(depth: number): void {
        this.depth.set(depth);
        this.nodeMap = new Map();
        this.rebuild(true);
    }

    /**
     * shows or hides a definition type, the overview is laid out again
     * @param type
     */
    public toggleType(type: ErmEntityTypeI): void {
        this.types.update(types => types.includes(type) ? types.filter(t => t !== type) : [...types, type]);
        if (this.mode() === 'overview') this.showOverview();
    }

    /**
     * changes a display option, everything but the labels lays the diagram out again
     * @param option
     * @param value
     */
    public setOption(option: 'showFields' | 'showCross' | 'showLabels' | 'showPolymorph' | 'showSystem' | 'showJoin' | 'connectedOnly', value: boolean): void {
        this[option].set(value);
        if (option === 'showLabels') return;
        this.nodeMap = new Map();
        this.rebuild(true);
    }

    /**
     * shows all fields of an entity box or collapses it again
     * @param id
     */
    public toggleExpanded(id: string): void {
        this.expanded.update(expanded => expanded.includes(id) ? expanded.filter(e => e !== id) : [...expanded, id]);
        this.rebuild(true, false);
    }

    /**
     * shows the columns of the composite domain of a field in its box or hides them again
     * @param id
     * @param fieldName
     */
    public toggleDomain(id: string, fieldName: string): void {
        const key = id + '|' + fieldName;
        this.expandedDomains.update(expanded => expanded.includes(key) ? expanded.filter(e => e !== key) : [...expanded, key]);
        this.rebuild(true, false);
    }

    /**
     * moves an entity box to a new position, it keeps it on the next build
     * @param id
     * @param x
     * @param y
     */
    public moveNode(id: string, x: number, y: number): void {
        const node = this.nodeMap.get(id);
        if (!node) return;
        node.x = x;
        node.y = y;
        node.isPlaced = true;
        this.nodes.set([...this.nodes()]);
    }

    /**
     * lays the current diagram out from scratch
     */
    public relayout(): void {
        this.nodeMap = new Map();
        this.rebuild(true);
    }

    /**
     * returns the placed node of an entity
     * @param id
     */
    public getNode(id: string): ErmNodeI {
        return this.nodeMap.get(id);
    }

    /**
     * returns whether an entity is placed on the canvas
     * @param id
     */
    public isPlaced(id: string): boolean {
        return this.nodeMap.has(id);
    }

    /**
     * builds the drawable edges for the current nodes, dimming the ones not touching the highlighted entity
     */
    public buildEdgeViews(): ErmEdgeViewI[] {
        const offsets = this.getChannelOffsets();
        const highlightId = this.getHighlightId();
        const selected = this.selectedEdge();
        const field = this.selectedField();
        const fieldRelationshipIds = field ? new Set<string>(this.getFieldRelationships(field.entityId, field.fieldName).map(row => row.edge.relationship.id)) : null;
        return this.edges().map(edge => {
            const route = this.route(edge, offsets.get(edge.id) || 0);
            const isDimmed = fieldRelationshipIds ? !fieldRelationshipIds.has(edge.relationship.id) : !!highlightId && edge.fromId !== highlightId && edge.toId !== highlightId;
            const isSelected = selected ? selected.relationship.id === edge.relationship.id : !!fieldRelationshipIds?.has(edge.relationship.id);
            const text = this.showLabels() && !isDimmed ? this.getEdgeLabel(edge) : '';
            return {
                id: edge.id,
                path: route.path,
                decoration: route.decoration,
                circles: route.circles,
                color: isSelected ? '#0176d3' : this.getEdgeColor(edge),
                width: isSelected ? 2.6 : (edge.isSystem ? 1 : 1.3),
                isDashed: edge.isPolymorph,
                opacity: isDimmed ? 0.1 : 1,
                label: text ? {x: route.labelX, y: route.labelY, text, width: this.measure(text, '10px sans-serif') + 8} : null
            };
        });
    }

    /**
     * returns the entities around the highlighted one, null when nothing is highlighted
     */
    public getHighlightedIds(): Set<string> | null {
        const id = this.getHighlightId();
        if (!id) return null;
        const ids = new Set<string>([id]);
        this.edges().forEach(edge => {
            if (edge.fromId === id) ids.add(edge.toId);
            if (edge.toId === id) ids.add(edge.fromId);
        });
        return ids;
    }

    /**
     * collects the entities from the dictionary definitions
     */
    private buildEntities(): void {
        const modulesByDefinition = new Map<string, string>();
        const modulesByBean = new Map<string, string>();
        Object.values(this.metadata.moduleDefs as Record<string, {module: string, bean?: string, sysdictionarydefinition_id?: string}>).forEach(moduleDef => {
            if (moduleDef.sysdictionarydefinition_id) modulesByDefinition.set(moduleDef.sysdictionarydefinition_id, moduleDef.module);
            if (moduleDef.bean) modulesByBean.set(moduleDef.bean, moduleDef.module);
        });
        this.entityMap = new Map();
        this.fieldCache = new Map();
        this.dictionarymanager.dictionarydefinitions.filter(definition => definition.status === 'a').forEach(definition => {
            const module = modulesByDefinition.get(definition.id) ?? (definition.sysdictionary_type === 'module' ? modulesByBean.get(definition.name) : null);
            this.entityMap.set(definition.id, {
                id: definition.id,
                name: definition.name,
                table: definition.tablename,
                type: definition.sysdictionary_type as ErmEntityTypeI,
                contentType: definition.sysdictionary_contenttype ?? '',
                packageName: definition.package,
                version: definition.version,
                description: definition.description,
                module: module ?? null,
                fields: [],
                templateIds: []
            });
        });
        this.addFields();
        this.entities.set([...this.entityMap.values()]);
    }

    /**
     * adds the active dictionary items to their entities, as fields or as template references
     */
    private addFields(): void {
        const domains = new Map(this.dictionarymanager.domaindefinitions.map(domain => [domain.id, domain]));
        const databaseTypes = new Map<string, ErmSubFieldI>();
        const domainFields = new Map<string, ErmSubFieldI[]>();
        [...this.dictionarymanager.domainfields].filter(domainField => domainField.status === 'a').sort((a, b) => +a.sequence - +b.sequence).forEach(domainField => {
            const column: ErmSubFieldI = {name: domainField.name, dbType: domainField.dbtype, length: domainField.len ? String(domainField.len) : '', validationId: domainField.sysdomainfieldvalidation_id ?? ''};
            if (!databaseTypes.has(domainField.sysdomaindefinition_id)) databaseTypes.set(domainField.sysdomaindefinition_id, column);
            if (!domainFields.has(domainField.sysdomaindefinition_id)) domainFields.set(domainField.sysdomaindefinition_id, []);
            domainFields.get(domainField.sysdomaindefinition_id).push(column);
        });
        [...this.dictionarymanager.dictionaryitems].filter(item => item.status === 'a').sort((a, b) => +a.sequence - +b.sequence).forEach(item => {
            const entity = this.entityMap.get(item.sysdictionarydefinition_id);
            if (!entity) return;
            if (item.sysdictionary_ref_id) {
                entity.templateIds.push(item.sysdictionary_ref_id);
                return;
            }
            const domain = domains.get(item.sysdomaindefinition_id);
            const databaseType = databaseTypes.get(item.sysdomaindefinition_id);
            entity.fields.push({
                id: item.id,
                name: item.name,
                domain: domain?.name ?? '',
                domainId: item.sysdomaindefinition_id ?? '',
                fieldType: domain?.fieldtype ?? '',
                domainDescription: domain?.description ?? '',
                validationId: databaseType?.validationId ?? '',
                dbType: databaseType?.dbType ?? '',
                length: databaseType?.length ?? '',
                label: item.label ? this.language.getLabel(item.label) : '',
                isRequired: String(item.required) === '1',
                isNonDb: String(item.non_db) === '1',
                description: item.description ?? '',
                source: '',
                subFields: this.resolveSubFields(item.name, domainFields.get(item.sysdomaindefinition_id) ?? [])
            });
        });
    }

    /**
     * returns the columns a composite domain adds for a field, the domain field names with the field name filled in, the field itself left out
     * @param fieldName
     * @param columns
     */
    private resolveSubFields(fieldName: string, columns: ErmSubFieldI[]): ErmSubFieldI[] {
        if (columns.length < 2) return [];
        return columns
            .map(column => ({...column, name: (column.name || '').replace(/\{sysdictionaryitems\.name\}/g, fieldName)}))
            .filter(column => column.name && column.name !== fieldName);
    }

    /**
     * collects the active relationships with their key field names and polymorphic left sides
     */
    private buildRelationships(): void {
        const itemNames = new Map(this.dictionarymanager.dictionaryitems.map(item => [item.id, item.name]));
        const itemName = (id: string): string => id ? itemNames.get(id) ?? '' : '';
        const polymorphs = new Map<string, {lhsId: string, linkName: string}[]>();
        this.dictionarymanager.dictionaryrelationshippolymorphs.forEach(polymorph => {
            if (!polymorphs.has(polymorph.relationship_id)) polymorphs.set(polymorph.relationship_id, []);
            polymorphs.get(polymorph.relationship_id).push({lhsId: polymorph.lhs_sysdictionarydefinition_id, linkName: polymorph.rhs_link_name});
        });
        this.relationships.set(this.dictionarymanager.dictionaryrelationships.filter(relationship => relationship.status === 'a' && String(relationship.deleted) !== '1').map(relationship => ({
            id: relationship.id,
            name: relationship.name || relationship.relationship_name,
            type: relationship.relationship_type,
            lhsId: relationship.lhs_sysdictionarydefinition_id,
            rhsId: relationship.rhs_sysdictionarydefinition_id,
            lhsKey: itemName(relationship.lhs_sysdictionaryitem_id),
            rhsKey: itemName(relationship.rhs_sysdictionaryitem_id),
            lhsLink: relationship.lhs_linkname,
            rhsLink: relationship.rhs_linkname,
            rhsRelate: relationship.rhs_relatename,
            joinId: relationship.join_sysdictionarydefinition_id,
            joinLhsKey: itemName(relationship.join_lhs_sysdictionaryitem_id),
            joinRhsKey: itemName(relationship.join_rhs_sysdictionaryitem_id),
            roleColumn: relationship.relationship_role_column,
            roleValue: relationship.relationship_role_column_value,
            packageName: relationship.package,
            version: relationship.version,
            description: relationship.description,
            polymorphs: polymorphs.get(relationship.id) ?? []
        })));
        const typeLabels: Record<string, string> = {};
        this.dictionarymanager.dictionaryrelationshiptypes.forEach(type => typeLabels[type.name] = type.label ? this.language.getLabel(type.label) : type.name);
        this.relationshipTypeLabels.set(typeLabels);
    }

    /**
     * resolves for every entity the templates it uses directly and through other templates, and for every template its users
     */
    private buildTemplateClosure(): void {
        const collect = (entity: ErmEntityI, seen: Set<string>): Set<string> => {
            entity.templateIds.forEach(templateId => {
                if (seen.has(templateId)) return;
                seen.add(templateId);
                const template = this.entityMap.get(templateId);
                if (template) collect(template, seen);
            });
            return seen;
        };
        this.templateClosure = new Map();
        this.templateUsers = new Map();
        this.entityMap.forEach(entity => this.templateClosure.set(entity.id, collect(entity, new Set())));
        this.entityMap.forEach(entity => {
            if (entity.type === 'template') return;
            this.templateClosure.get(entity.id).forEach(templateId => {
                if (!this.templateUsers.has(templateId)) this.templateUsers.set(templateId, []);
                this.templateUsers.get(templateId).push(entity.id);
            });
        });
    }

    /**
     * turns the relationships into edges, polymorphic ones into one edge per left side and template sides into one edge per entity using the template
     */
    private buildBaseEdges(): void {
        const edges: ErmEdgeI[] = [];
        this.relationships().forEach(relationship => {
            const isSystem = SYSTEM_TYPES.has(relationship.type);
            if (relationship.type === 'one-to-many-polymorph') {
                relationship.polymorphs.forEach(polymorph => {
                    if (this.entityMap.has(polymorph.lhsId) && this.entityMap.has(relationship.rhsId)) edges.push({id: '', relationship, fromId: polymorph.lhsId, toId: relationship.rhsId, kind: '1n', isSystem, isPolymorph: true});
                });
                return;
            }
            const lhsIds = this.expandTemplate(relationship.lhsId);
            const rhsIds = this.expandTemplate(relationship.rhsId);
            if (lhsIds.length > 1 && rhsIds.length > 1) return;
            lhsIds.forEach(fromId => rhsIds.forEach(toId => edges.push({id: '', relationship, fromId, toId, kind: this.getKind(relationship.type), isSystem, isPolymorph: false})));
        });
        edges.forEach((edge, index) => edge.id = 'e' + index);
        this.baseEdges = edges;
        this.relationshipCounts = new Map();
        edges.filter(edge => !edge.isSystem).forEach(edge => [edge.fromId, edge.toId].forEach(id => this.relationshipCounts.set(id, (this.relationshipCounts.get(id) || 0) + 1)));
    }

    /**
     * returns the entity itself, or for a template all entities using it
     * @param id
     */
    private expandTemplate(id: string): string[] {
        const entity = this.entityMap.get(id);
        if (!entity) return [];
        return entity.type === 'template' ? (this.templateUsers.get(id) ?? []) : [id];
    }

    /**
     * returns the cardinality of a relationship type
     * @param type
     */
    private getKind(type: string): ErmEdgeKindI {
        if (NM_TYPES.has(type)) return 'nm';
        return type === 'one-to-one' ? '11' : '1n';
    }

    /**
     * returns the group an edge belongs to in the details of an entity
     * @param edge
     * @param id
     */
    private getGroupKey(edge: ErmEdgeI, id: string): string {
        if (edge.isSystem) return 'sys';
        if (edge.isPolymorph) return 'poly';
        if (edge.kind === 'nm') return 'nm';
        return edge.fromId === id ? 'dep' : 'ref';
    }

    /**
     * builds the row of an edge in the details of an entity
     * @param edge
     * @param id
     */
    private buildRelationshipRow(edge: ErmEdgeI, id: string): ErmRelationshipRowI {
        const relationship = edge.relationship;
        const from = this.entityMap.get(edge.fromId);
        const to = this.entityMap.get(edge.toId);
        let cardinality: string;
        let keys: string;
        if (edge.kind === 'nm') {
            const join = this.entityMap.get(relationship.joinId);
            cardinality = 'N : M';
            keys = join ? `${this.language.getLabel('LBL_ERM_VIA')} ${join.name} (${relationship.joinLhsKey || '?'} / ${relationship.joinRhsKey || '?'})` : '';
        } else if (edge.kind === '11') {
            cardinality = '1 : 1';
            keys = `${to.name}.${relationship.rhsKey || '?'} → ${from.name}.${relationship.lhsKey || 'id'}`;
        } else {
            cardinality = edge.fromId === id ? '1 : N' : 'N : 1';
            keys = edge.isPolymorph ? `${to.name}.parent_type / parent_id` : `${to.name}.${relationship.rhsKey || '?'} → ${from.name}.${relationship.lhsKey || 'id'}`;
        }
        const otherId = edge.fromId === id ? edge.toId : edge.fromId;
        if (otherId === id) cardinality += ' ↺';
        return {edge, other: this.entityMap.get(otherId), cardinality, keys, color: this.getEdgeColor(edge)};
    }

    /**
     * returns the edges of the current display options, an N:M edge becomes two edges to its join table when join tables are shown
     */
    private getActiveEdges(): ErmEdgeI[] {
        const edges: ErmEdgeI[] = [];
        this.baseEdges.forEach(edge => {
            if (edge.isSystem && !this.showSystem()) return;
            if (edge.isPolymorph && !this.showPolymorph()) return;
            const joinId = edge.relationship.joinId;
            if (this.showJoin() && edge.kind === 'nm' && joinId && this.entityMap.has(joinId) && !edge.isSystem) {
                edges.push({...edge, id: edge.id + 'a', toId: joinId, kind: '1n', viaJoin: 'l'});
                edges.push({...edge, id: edge.id + 'b', fromId: edge.toId, toId: joinId, kind: '1n', viaJoin: 'r'});
                return;
            }
            edges.push(edge);
        });
        return edges;
    }

    /**
     * collects the entities and edges to draw and lays them out, keeping the positions of boxes placed before unless told to lay out again
     * @param relayout
     * @param fit whether the canvas fits the diagram into the view afterwards
     */
    private rebuild(relayout: boolean, fit: boolean = relayout): void {
        const activeEdges = this.getActiveEdges();
        this.note.set('');
        const depths = new Map<string, number>();
        let ids = this.mode() === 'overview' ? this.collectOverviewIds(activeEdges) : this.collectFocusIds(activeEdges, depths);
        let edges = activeEdges.filter(edge => ids.has(edge.fromId) && ids.has(edge.toId));
        if (this.mode() === 'focus' && !this.showCross()) edges = edges.filter(edge => edge.fromId === this.focusId() || edge.toId === this.focusId() || depths.get(edge.fromId) !== depths.get(edge.toId));
        if (this.mode() === 'overview' && this.connectedOnly()) {
            const connected = new Set<string>();
            edges.forEach(edge => connected.add(edge.fromId).add(edge.toId));
            ids = new Set([...ids].filter(id => connected.has(id)));
        }
        const previous = this.nodeMap;
        const nodes = [...ids].map(id => {
            const node = this.sizeNode(id, depths.get(id) || 0, edges);
            const old = previous.get(id);
            if (old?.isPlaced) {
                node.x = old.x;
                node.y = old.y;
                node.isPlaced = true;
            }
            return node;
        });
        this.nodeMap = new Map(nodes.map(node => [node.id, node]));
        this.edges.set(edges);
        this.layout(nodes, edges, relayout);
        nodes.forEach(node => node.isPlaced = true);
        this.nodes.set(nodes);
        if (fit) this.fitRequest.update(count => count + 1);
    }

    /**
     * returns the entities of the selected types for the overview, with the join tables of the shown N:M edges
     * @param activeEdges
     */
    private collectOverviewIds(activeEdges: ErmEdgeI[]): Set<string> {
        const ids = new Set<string>();
        const types = this.types();
        this.entityMap.forEach(entity => {
            if (entity.type !== 'template' && types.includes(entity.type)) ids.add(entity.id);
        });
        if (this.showJoin()) activeEdges.forEach(edge => {
            if (edge.viaJoin && ids.has(edge.fromId)) ids.add(edge.toId);
        });
        return ids;
    }

    /**
     * returns the focused entity and its neighbours up to the selected depth, falling back to one level when two would be too many; remembers how many entities two levels have
     * @param activeEdges
     * @param depths
     */
    private collectFocusIds(activeEdges: ErmEdgeI[], depths: Map<string, number>): Set<string> {
        const focusId = this.focusId();
        const ids = new Set<string>([focusId]);
        depths.set(focusId, 0);
        let frontier = [focusId];
        for (let level = 1; level <= 2; level++) {
            const next: string[] = [];
            frontier.forEach(id => activeEdges.forEach(edge => {
                const other = edge.fromId === id ? edge.toId : (edge.toId === id ? edge.fromId : null);
                if (!other || ids.has(other)) return;
                ids.add(other);
                depths.set(other, level);
                next.push(other);
            }));
            frontier = next;
        }
        this.twoLevelEntityCount.set(ids.size);
        if (this.depth() === 2 && ids.size > ERM_MAX_TWO_LEVEL_ENTITIES) this.note.set(this.language.getLabelFormatted('MSG_ERM_LEVEL_LIMITED', [ids.size]));
        if (this.depth() === 1 || ids.size > ERM_MAX_TWO_LEVEL_ENTITIES) {
            frontier.forEach(id => {
                ids.delete(id);
                depths.delete(id);
            });
        }
        return ids;
    }

    /**
     * creates the node of an entity with its rows and size: the header only in the overview, the key fields and some more in the focus view
     * @param id
     * @param depth
     * @param edges
     */
    private sizeNode(id: string, depth: number, edges: ErmEdgeI[]): ErmNodeI {
        const entity = this.entityMap.get(id);
        const node: ErmNodeI = {id, entity, depth, x: 0, y: 0, w: 0, h: ERM_HEADER_HEIGHT, rows: [], rowIndex: new Map(), isPlaced: false};
        if (this.mode() === 'overview') {
            node.w = Math.max(130, Math.ceil(this.measure(entity.name, FONT_HEADER)) + 28);
            return node;
        }
        node.rows = this.buildRows(node, edges);
        const rowWidth = Math.max(0, ...node.rows.map(row => (row.isSubField ? 40 : 28) + this.measure(row.name, row.isSubField ? FONT_SMALL : FONT_BODY) + (row.domain ? this.measure(row.domain, FONT_SMALL) + 20 : 0) + 10));
        node.w = Math.max(190, Math.ceil(Math.max(this.measure(entity.name, FONT_HEADER) + 28, rowWidth)));
        node.h = ERM_HEADER_HEIGHT + node.rows.length * ERM_ROW_HEIGHT;
        return node;
    }

    /**
     * builds the rows of an entity box: the primary key, the keys of the drawn edges, then further fields up to a limit and the row expanding the box
     * @param node
     * @param edges
     */
    private buildRows(node: ErmNodeI, edges: ErmEdgeI[]): ErmNodeRowI[] {
        const keys = this.getKeyInfo(node.id, edges);
        const fields = this.getAllFields(node.id);
        const rows: ErmNodeRowI[] = [];
        const expandedDomains = this.expandedDomains();
        const add = (name: string, role: ErmNodeRowI['role']): void => {
            if (node.rowIndex.has(name)) return;
            const field = fields.find(f => f.name === name);
            const isExpandable = !!field?.subFields.length;
            const isExpanded = isExpandable && expandedDomains.includes(node.id + '|' + name);
            node.rowIndex.set(name, rows.length);
            rows.push({name, role, domain: field?.domain ?? '', isRequired: !!field?.isRequired, isExpandable, isExpanded});
            if (!isExpanded) return;
            field.subFields.forEach(subField => {
                if (!node.rowIndex.has(subField.name)) node.rowIndex.set(subField.name, rows.length);
                rows.push({name: subField.name, role: '', domain: subField.dbType + (subField.length ? '(' + subField.length + ')' : ''), isRequired: false, isSubField: true});
            });
        };
        if (fields.some(field => field.name === 'id') || keys.has('id')) add('id', 'pk');
        keys.forEach((role, name) => {
            if (name && name !== 'id') add(name, role);
        });
        const isExpanded = this.expanded().includes(node.id);
        if (this.showFields() || isExpanded) {
            const limit = isExpanded ? Infinity : (node.depth === 0 ? 14 : 8);
            fields.filter(field => !node.rowIndex.has(field.name) && (isExpanded || !field.source)).slice(0, limit).forEach(field => add(field.name, ''));
        }
        const more = fields.length - rows.filter(row => !row.isSubField).length;
        if (isExpanded) {
            rows.push({name: '− ' + this.language.getLabel('LBL_ERM_FEWER_FIELDS'), role: 'less', domain: '', isRequired: false});
        } else if (more > 0) {
            rows.push({name: `+ ${more} ${this.language.getLabel('LBL_ERM_MORE_FIELDS')}`, role: 'more', domain: '', isRequired: false});
        }
        return rows;
    }

    /**
     * measures the width of a text in the given font
     * @param text
     * @param font
     */
    private measure(text: string, font: string): number {
        this.measureContext.font = font;
        return this.measureContext.measureText(text).width;
    }

    /**
     * places the nodes, the connected groups of the overview side by side, the focus view around the focused entity
     * @param nodes
     * @param edges
     * @param force
     */
    private layout(nodes: ErmNodeI[], edges: ErmEdgeI[], force: boolean): void {
        if (!nodes.length) return;
        if (!force && nodes.every(node => node.isPlaced)) return;
        if (this.mode() === 'overview') {
            this.layoutOverview(nodes, edges);
        } else {
            this.layoutFocus(nodes, edges);
        }
    }

    /**
     * lays out every connected group of the overview in columns and arranges the groups in rows, the largest first
     * @param nodes
     * @param edges
     */
    private layoutOverview(nodes: ErmNodeI[], edges: ErmEdgeI[]): void {
        const groups = this.getConnectedGroups(nodes, edges);
        const boxes = groups.map(group => {
            const ids = new Set(group.map(node => node.id));
            const groupEdges = edges.filter(edge => ids.has(edge.fromId));
            this.placeColumns(group, groupEdges, this.getRanks(group, groupEdges), Math.max(700, Math.sqrt(group.length) * 170));
            return this.getBounds(group);
        });
        const area = boxes.reduce((sum, box) => sum + (box.w + 80) * (box.h + 80), 0);
        const maxWidth = Math.max(boxes[0].w, Math.sqrt(area) * 1.6);
        let x = 0;
        let y = 0;
        let rowHeight = 0;
        groups.forEach((group, index) => {
            const box = boxes[index];
            if (x > 0 && x + box.w > maxWidth) {
                x = 0;
                y += rowHeight + 90;
                rowHeight = 0;
            }
            group.forEach(node => {
                node.x += x - box.x0;
                node.y += y - box.y0;
            });
            x += box.w + GAP_X;
            rowHeight = Math.max(rowHeight, box.h);
        });
    }

    /**
     * splits the nodes into connected groups, the largest first
     * @param nodes
     * @param edges
     */
    private getConnectedGroups(nodes: ErmNodeI[], edges: ErmEdgeI[]): ErmNodeI[][] {
        const adjacency = this.getAdjacency(nodes, edges);
        const seen = new Set<string>();
        const groups: ErmNodeI[][] = [];
        nodes.forEach(node => {
            if (seen.has(node.id)) return;
            const group: ErmNodeI[] = [];
            const stack = [node.id];
            seen.add(node.id);
            while (stack.length) {
                const id = stack.pop();
                group.push(this.nodeMap.get(id));
                adjacency.get(id).forEach(other => {
                    if (seen.has(other)) return;
                    seen.add(other);
                    stack.push(other);
                });
            }
            groups.push(group);
        });
        return groups.sort((a, b) => b.length - a.length || a[0].entity.name.localeCompare(b[0].entity.name));
    }

    /**
     * returns the neighbours of every node
     * @param nodes
     * @param edges
     */
    private getAdjacency(nodes: ErmNodeI[], edges: ErmEdgeI[]): Map<string, string[]> {
        const adjacency = new Map<string, string[]>(nodes.map(node => [node.id, []]));
        edges.forEach(edge => {
            if (edge.fromId === edge.toId || !adjacency.has(edge.fromId) || !adjacency.has(edge.toId)) return;
            adjacency.get(edge.fromId).push(edge.toId);
            adjacency.get(edge.toId).push(edge.fromId);
        });
        return adjacency;
    }

    /**
     * places the focused entity in the middle, the entities it references left, its dependents right and N:M or polymorphic partners on the shorter side
     * @param nodes
     * @param edges
     */
    private layoutFocus(nodes: ErmNodeI[], edges: ErmEdgeI[]): void {
        const focusId = this.focusId();
        const columns = new Map<string, number>([[focusId, 0]]);
        const sides = new Map<string, 'left' | 'right' | 'flex'>();
        edges.forEach(edge => {
            const other = edge.fromId === focusId ? edge.toId : (edge.toId === focusId ? edge.fromId : null);
            if (!other || other === focusId) return;
            const side = (edge.kind === 'nm' || edge.isPolymorph || edge.viaJoin) ? 'flex' : (edge.toId === focusId ? 'left' : 'right');
            if (!sides.has(other) || side !== 'flex') sides.set(other, side);
        });
        const height = (id: string): number => this.nodeMap.get(id).h + GAP_Y;
        let leftHeight = 0;
        let rightHeight = 0;
        const flexible: string[] = [];
        sides.forEach((side, id) => {
            if (side === 'left') {
                columns.set(id, -1);
                leftHeight += height(id);
            } else if (side === 'right') {
                columns.set(id, 1);
                rightHeight += height(id);
            } else {
                flexible.push(id);
            }
        });
        flexible.sort((a, b) => height(b) - height(a)).forEach(id => {
            columns.set(id, leftHeight <= rightHeight ? -1 : 1);
            if (leftHeight <= rightHeight) leftHeight += height(id); else rightHeight += height(id);
        });
        this.placeOuterLevels(edges, columns, focusId);
        const area = nodes.reduce((sum, node) => sum + (node.w + GAP_X) * (node.h + GAP_Y), 0);
        this.placeColumns(nodes, edges, columns, Math.max(1100, Math.sqrt(area) * 0.9));
        const focus = this.nodeMap.get(focusId);
        const offsetX = focus.x;
        const offsetY = focus.y;
        nodes.forEach(node => {
            node.x -= offsetX;
            node.y -= offsetY;
        });
    }

    /**
     * puts the entities of the second level one column further out than the neighbour they hang on
     * @param edges
     * @param columns
     * @param focusId
     */
    private placeOuterLevels(edges: ErmEdgeI[], columns: Map<string, number>, focusId: string): void {
        const queue = [...columns.keys()].filter(id => id !== focusId);
        while (queue.length) {
            const id = queue.shift();
            const column = columns.get(id);
            edges.forEach(edge => {
                const other = edge.fromId === id ? edge.toId : (edge.toId === id ? edge.fromId : null);
                if (!other || columns.has(other)) return;
                columns.set(other, column + Math.sign(column));
                queue.push(other);
            });
        }
    }

    /**
     * ranks the nodes of a group like a classic ERD, the one side left of the many side, cycles broken by a depth first search
     * @param nodes
     * @param edges
     */
    private getRanks(nodes: ErmNodeI[], edges: ErmEdgeI[]): Map<string, number> {
        const outgoing = new Map<string, string[]>(nodes.map(node => [node.id, []]));
        edges.forEach(edge => {
            if (edge.fromId === edge.toId || edge.kind === 'nm' || !outgoing.has(edge.fromId) || !outgoing.has(edge.toId)) return;
            outgoing.get(edge.fromId).push(edge.toId);
        });
        const backEdges = this.findBackEdges(nodes, outgoing);
        const children = new Map<string, string[]>(nodes.map(node => [node.id, []]));
        const parents = new Map<string, string[]>(nodes.map(node => [node.id, []]));
        const inDegree = new Map<string, number>(nodes.map(node => [node.id, 0]));
        outgoing.forEach((targets, id) => targets.forEach(target => {
            if (backEdges.has(id + '>' + target) || children.get(id).includes(target)) return;
            children.get(id).push(target);
            parents.get(target).push(id);
            inDegree.set(target, inDegree.get(target) + 1);
        }));
        const ranks = this.rankTopologically(nodes, children, parents, inDegree);
        this.rankManyToMany(edges, ranks, children, parents);
        return ranks;
    }

    /**
     * finds the edges closing a cycle, starting the search at the nodes with the most outgoing edges
     * @param nodes
     * @param outgoing
     */
    private findBackEdges(nodes: ErmNodeI[], outgoing: Map<string, string[]>): Set<string> {
        const state = new Map<string, number>();
        const backEdges = new Set<string>();
        const visit = (id: string): void => {
            state.set(id, 1);
            outgoing.get(id).forEach(target => {
                if (state.get(target) === 1) backEdges.add(id + '>' + target);
                else if (!state.has(target)) visit(target);
            });
            state.set(id, 2);
        };
        [...nodes].sort((a, b) => outgoing.get(b.id).length - outgoing.get(a.id).length).forEach(node => {
            if (!state.has(node.id)) visit(node.id);
        });
        return backEdges;
    }

    /**
     * ranks the acyclic graph by its longest path, roots pulled next to their first child
     * @param nodes
     * @param children
     * @param parents
     * @param inDegree
     */
    private rankTopologically(nodes: ErmNodeI[], children: Map<string, string[]>, parents: Map<string, string[]>, inDegree: Map<string, number>): Map<string, number> {
        const ranks = new Map<string, number>();
        const queue = nodes.filter(node => !inDegree.get(node.id)).map(node => node.id);
        queue.forEach(id => ranks.set(id, 0));
        const order: string[] = [];
        while (queue.length) {
            const id = queue.shift();
            order.push(id);
            children.get(id).forEach(child => {
                ranks.set(child, Math.max(ranks.get(child) || 0, ranks.get(id) + 1));
                inDegree.set(child, inDegree.get(child) - 1);
                if (!inDegree.get(child)) queue.push(child);
            });
        }
        [...order].reverse().forEach(id => {
            const childIds = children.get(id);
            if (childIds.length && !parents.get(id).length) ranks.set(id, Math.min(...childIds.map(child => ranks.get(child))) - 1);
        });
        nodes.forEach(node => {
            if (!ranks.has(node.id)) ranks.set(node.id, 0);
        });
        return ranks;
    }

    /**
     * moves an entity only connected through N:M edges into the column next to its partner
     * @param edges
     * @param ranks
     * @param children
     * @param parents
     */
    private rankManyToMany(edges: ErmEdgeI[], ranks: Map<string, number>, children: Map<string, string[]>, parents: Map<string, string[]>): void {
        edges.forEach(edge => {
            if (edge.kind !== 'nm' || edge.fromId === edge.toId || !ranks.has(edge.fromId) || !ranks.has(edge.toId)) return;
            const fromLinks = children.get(edge.fromId).length + parents.get(edge.fromId).length;
            const toLinks = children.get(edge.toId).length + parents.get(edge.toId).length;
            if (!toLinks && fromLinks) ranks.set(edge.toId, ranks.get(edge.fromId) + 1);
            else if (!fromLinks && toLinks) ranks.set(edge.fromId, ranks.get(edge.toId) - 1);
        });
    }

    /**
     * places the nodes column by column, orders each column by the position of the neighbours and wraps columns higher than the limit
     * @param nodes
     * @param edges
     * @param columnOf
     * @param maxHeight
     */
    private placeColumns(nodes: ErmNodeI[], edges: ErmEdgeI[], columnOf: Map<string, number>, maxHeight: number): void {
        const columns = new Map<number, ErmNodeI[]>();
        nodes.forEach(node => {
            const column = columnOf.get(node.id) || 0;
            if (!columns.has(column)) columns.set(column, []);
            columns.get(column).push(node);
        });
        const keys = [...columns.keys()].sort((a, b) => a - b);
        this.orderColumns(columns, keys, this.getAdjacency(nodes, edges), columnOf);
        let x = 0;
        keys.forEach(key => {
            const column = columns.get(key);
            const total = column.reduce((sum, node) => sum + node.h + GAP_Y, 0);
            const parts = Math.max(1, Math.ceil(total / maxHeight));
            for (let part = 0; part < parts; part++) {
                const partNodes = column.filter((node, index) => index % parts === part);
                if (!partNodes.length) continue;
                const width = Math.max(...partNodes.map(node => node.w));
                const height = partNodes.reduce((sum, node) => sum + node.h, 0) + GAP_Y * (partNodes.length - 1);
                let y = -height / 2 + (parts > 1 && part % 2 ? GAP_Y : 0);
                partNodes.forEach(node => {
                    node.x = x + width / 2;
                    node.y = y + node.h / 2;
                    y += node.h + GAP_Y;
                });
                x += width + GAP_X;
            }
        });
    }

    /**
     * sorts every column by the average position of the neighbours in other columns, sweeping left and right a few times
     * @param columns
     * @param keys
     * @param adjacency
     * @param columnOf
     */
    private orderColumns(columns: Map<number, ErmNodeI[]>, keys: number[], adjacency: Map<string, string[]>, columnOf: Map<string, number>): void {
        const positions = new Map<string, number>();
        const setPositions = (column: ErmNodeI[]): void => column.forEach((node, index) => positions.set(node.id, (index + 0.5) / column.length));
        keys.forEach(key => {
            columns.get(key).sort((a, b) => adjacency.get(b.id).length - adjacency.get(a.id).length || a.entity.name.localeCompare(b.entity.name));
            setPositions(columns.get(key));
        });
        for (let iteration = 0; iteration < 8; iteration++) {
            (iteration % 2 ? [...keys].reverse() : keys).forEach(key => {
                const column = columns.get(key);
                const barycenters = new Map<string, number>();
                column.forEach(node => {
                    const neighbours = adjacency.get(node.id).filter(id => (columnOf.get(id) || 0) !== key);
                    barycenters.set(node.id, neighbours.length ? neighbours.reduce((sum, id) => sum + positions.get(id), 0) / neighbours.length : positions.get(node.id));
                });
                column.sort((a, b) => barycenters.get(a.id) - barycenters.get(b.id));
                setPositions(column);
            });
        }
    }

    /**
     * returns the bounding box of the nodes
     * @param nodes
     */
    private getBounds(nodes: ErmNodeI[]): {x0: number, y0: number, w: number, h: number} {
        const x0 = Math.min(...nodes.map(node => node.x - node.w / 2));
        const y0 = Math.min(...nodes.map(node => node.y - node.h / 2));
        const x1 = Math.max(...nodes.map(node => node.x + node.w / 2));
        const y1 = Math.max(...nodes.map(node => node.y + node.h / 2));
        return {x0, y0, w: x1 - x0, h: y1 - y0};
    }

    /**
     * spreads the vertical runs of edges leading into the same side of a box so they do not overlap
     */
    private getChannelOffsets(): Map<string, number> {
        const groups = new Map<string, ErmEdgeI[]>();
        this.edges().forEach(edge => {
            const from = this.nodeMap.get(edge.fromId);
            const to = this.nodeMap.get(edge.toId);
            const key = edge.toId + (to.x > from.x ? 'l' : 'r');
            if (!groups.has(key)) groups.set(key, []);
            groups.get(key).push(edge);
        });
        const offsets = new Map<string, number>();
        groups.forEach(group => {
            group.sort((a, b) => this.nodeMap.get(a.fromId).y - this.nodeMap.get(b.fromId).y);
            group.forEach((edge, index) => offsets.set(edge.id, (index - (group.length - 1) / 2) * 9));
        });
        return offsets;
    }

    /**
     * returns the entity whose neighbours are highlighted: the hovered one, in the overview also the selected one
     */
    private getHighlightId(): string {
        const id = this.hoverId() || (this.mode() === 'overview' ? this.selectedId() : null);
        return id && this.nodeMap.has(id) ? id : null;
    }

    /**
     * returns the label of an edge
     * @param edge
     */
    private getEdgeLabel(edge: ErmEdgeI): string {
        if (edge.viaJoin) return '';
        return edge.isPolymorph ? `${edge.relationship.name} (${this.language.getLabel('LBL_ERM_POLYMORPH')})` : edge.relationship.name;
    }

    /**
     * returns the vertical position an edge docks at: the row of its key field, the middle of the box otherwise
     * @param node
     * @param field
     * @param offset
     */
    private getAttachY(node: ErmNodeI, field: string, offset: number): number {
        if (node.rows.length && field && node.rowIndex.has(field)) return node.y - node.h / 2 + ERM_HEADER_HEIGHT + node.rowIndex.get(field) * ERM_ROW_HEIGHT + ERM_ROW_HEIGHT / 2;
        return node.y + offset;
    }

    /**
     * returns the key fields an edge docks at on its two ends
     * @param edge
     */
    private getEndFields(edge: ErmEdgeI): [string, string] {
        const relationship = edge.relationship;
        if (edge.viaJoin) return edge.viaJoin === 'l' ? [relationship.lhsKey || 'id', relationship.joinLhsKey] : [relationship.rhsKey || 'id', relationship.joinRhsKey];
        if (edge.isPolymorph) return [relationship.lhsKey || 'id', 'parent_id'];
        return [relationship.lhsKey || 'id', relationship.rhsKey];
    }

    /**
     * returns the notation of the two ends of an edge, exactly one when the foreign key is required
     * @param edge
     */
    private getEndTypes(edge: ErmEdgeI): [ErmEndTypeI, ErmEndTypeI] {
        if (edge.viaJoin) return ['one', 'zm'];
        if (edge.kind === 'nm') return ['zm', 'zm'];
        const rhsKey = edge.relationship.rhsKey;
        const isRequired = !!rhsKey && !edge.isPolymorph && !!this.getAllFields(edge.toId).find(field => field.name === rhsKey)?.isRequired;
        if (edge.kind === '11') return [isRequired ? 'one' : 'zone', 'zone'];
        return [isRequired ? 'one' : 'zone', 'zm'];
    }

    /**
     * routes an edge orthogonally between the facing sides of its boxes, or around the right side when they overlap
     * @param edge
     * @param offset
     */
    private route(edge: ErmEdgeI, offset: number): {path: string, decoration: string, circles: {x: number, y: number}[], labelX: number, labelY: number} {
        const from = this.nodeMap.get(edge.fromId);
        const to = this.nodeMap.get(edge.toId);
        const [fromField, toField] = this.getEndFields(edge);
        const isSelf = from === to;
        const fromLeft = from.x - from.w / 2, fromRight = from.x + from.w / 2, toLeft = to.x - to.w / 2, toRight = to.x + to.w / 2;
        const fromY = this.getAttachY(from, fromField, isSelf ? -7 : 0);
        let toY = this.getAttachY(to, toField, isSelf ? 7 : 0);
        if (isSelf && fromY === toY) toY += ERM_ROW_HEIGHT;
        let points: number[][];
        let fromDirection: number[];
        let toDirection: number[];
        let channelX: number;
        if (!isSelf && toLeft > fromRight + 30) {
            const gap = toLeft - fromRight;
            channelX = (gap < GAP_X * 1.5 ? (fromRight + toLeft) / 2 : toLeft - GAP_X / 2) + Math.max(-gap / 2 + 14, Math.min(gap / 2 - 14, offset));
            points = [[fromRight, fromY], [channelX, fromY], [channelX, toY], [toLeft, toY]];
            fromDirection = [1, 0];
            toDirection = [-1, 0];
        } else if (!isSelf && fromLeft > toRight + 30) {
            const gap = fromLeft - toRight;
            channelX = (gap < GAP_X * 1.5 ? (fromLeft + toRight) / 2 : toRight + GAP_X / 2) + Math.max(-gap / 2 + 14, Math.min(gap / 2 - 14, offset));
            points = [[fromLeft, fromY], [channelX, fromY], [channelX, toY], [toRight, toY]];
            fromDirection = [-1, 0];
            toDirection = [1, 0];
        } else {
            channelX = Math.max(fromRight, toRight) + 30 + Math.abs(offset);
            points = [[fromRight, fromY], [channelX, fromY], [channelX, toY], [toRight, toY]];
            fromDirection = [1, 0];
            toDirection = [1, 0];
        }
        const [fromType, toType] = this.getEndTypes(edge);
        const decoration = {path: '', circles: [] as {x: number, y: number}[]};
        this.addEndNotation(points[0], fromDirection, fromType, decoration);
        this.addEndNotation(points[points.length - 1], toDirection, toType, decoration);
        return {path: this.roundPath(points), decoration: decoration.path, circles: decoration.circles, labelX: channelX, labelY: (fromY + toY) / 2};
    }

    /**
     * adds the crow's foot notation at an end point, the direction pointing away from the box
     * @param point
     * @param direction
     * @param type
     * @param decoration
     */
    private addEndNotation(point: number[], direction: number[], type: ErmEndTypeI, decoration: {path: string, circles: {x: number, y: number}[]}): void {
        const [x, y] = point;
        const px = -direction[1];
        const py = direction[0];
        const at = (distance: number): number[] => [x + direction[0] * distance, y + direction[1] * distance];
        const bar = (distance: number): void => {
            const [bx, by] = at(distance);
            decoration.path += `M${bx + px * 7},${by + py * 7}L${bx - px * 7},${by - py * 7}`;
        };
        const circle = (distance: number): void => {
            const [cx, cy] = at(distance);
            decoration.circles.push({x: cx, y: cy});
        };
        if (type === 'one') {
            bar(8);
            bar(14);
        } else if (type === 'zone') {
            bar(8);
            circle(18);
        } else {
            const [ax, ay] = at(14);
            decoration.path += `M${ax},${ay}L${x + px * 7},${y + py * 7}M${ax},${ay}L${x - px * 7},${y - py * 7}M${ax},${ay}L${x},${y}`;
            circle(19);
        }
    }

    /**
     * builds an svg path through the points with rounded corners
     * @param points
     */
    private roundPath(points: number[][]): string {
        const unit = (a: number[], b: number[]): number[] => {
            const length = Math.hypot(b[0] - a[0], b[1] - a[1]) || 1;
            return [(b[0] - a[0]) / length, (b[1] - a[1]) / length];
        };
        let path = `M${points[0][0]},${points[0][1]}`;
        for (let i = 1; i < points.length - 1; i++) {
            const [a, b, c] = [points[i - 1], points[i], points[i + 1]];
            const radius = Math.min(7, Math.hypot(b[0] - a[0], b[1] - a[1]) / 2, Math.hypot(c[0] - b[0], c[1] - b[1]) / 2);
            if (radius < 0.5) {
                path += `L${b[0]},${b[1]}`;
                continue;
            }
            const u1 = unit(a, b);
            const u2 = unit(b, c);
            path += `L${b[0] - u1[0] * radius},${b[1] - u1[1] * radius}Q${b[0]},${b[1]} ${b[0] + u2[0] * radius},${b[1] + u2[1] * radius}`;
        }
        const last = points[points.length - 1];
        return path + `L${last[0]},${last[1]}`;
    }
}
