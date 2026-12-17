export interface ACLModule {
    id: string;
    module: string;
    scope: 'g'|'c';
    usagecount: number;
}
export interface ACLAction {
    id: string;
    sysmodule_id: string;
    scope: 'g'|'c';
    action?: string;
    description?: string;
    package?: string;
    version?: string;
    usagecount?: number;
}
export interface ACLField {
    id: string;
    sysmodule_id: string;
    scope: 'g'|'c';
    name?: string;
    package?: string;
    version?: string;
    usagecount?: number;
}

/**
 * a link of an acl module granting access to the records linked to the record the current user is represented by
 */
export interface ACLLinkedAccessType {
    id: string;
    sysmodule_id: string;
    scope: 'g'|'c';
    linkname: string;
    linkedaccesstype: string;
    rolefield?: string;
    rolevalues?: string;
    package?: string;
    version?: string;
    usagecount?: number;
}

/**
 * a field of a link table that can restrict the links granting access
 */
export interface ACLLinkRoleField {
    name: string;
    type: string;
    options?: string;
}

/**
 * a link of an acl module that points at a module a user can be represented by
 */
export interface ACLEligibleLink {
    linkname: string;
    module: string;
    rolefields: ACLLinkRoleField[];
}

/**
 * the selection of a linked access type in an acl object, on the record itself or, with a reference, on the referenced record
 */
export interface ACLObjectLinkedAccessType {
    spiceaclobject_id: string;
    spiceaclmodulelink_id: string;
    spiceaclmodulereference_id?: string;
}

/**
 * an acl reference of an acl module: a many-to-one link whose referenced record acl object conditions can be evaluated on
 */
export interface ACLModuleReference {
    id: string;
    sysmodule_id: string;
    scope: 'g'|'c';
    linkname: string;
    module?: string;
    sysmodule_reference_id?: string;
    fieldname?: string;
    package?: string;
    version?: string;
    usagecount?: number;
}

/**
 * a link of an acl module that qualifies as acl reference
 */
export interface ACLEligibleReference {
    linkname: string;
    module: string;
    sysmodule_reference_id: string;
    fieldname: string;
}

/**
 * the owner / creator / reportees / orgunit flags an acl object sets on a referenced record
 */
export interface ACLObjectReferenceI {
    spiceaclobject_id?: string;
    spiceaclmodulereference_id: string;
    spiceaclowner: boolean | number | string;
    spiceaclcreator: boolean | number | string;
    spiceaclreportees: boolean | number | string;
    spiceaclorgunit: boolean | number | string;
}

export interface ACLType {
    acltype: ACLModule,
    aclactions: ACLAction[],
    aclfields: ACLField[],
    acllinks?: ACLLinkedAccessType[],
    eligiblelinks?: ACLEligibleLink[],
    aclreferences?: ACLModuleReference[],
    eligiblereferences?: ACLEligibleReference[]
}
/**
 * the kind of field an acl object field value restricts, it decides which operators and value inputs are offered
 */
export type ACLFieldValueKindT = 'enum' | 'bool' | 'number' | 'id' | 'text';

/**
 * the input a field value renders for its value, depending on the operator and the kind of the field
 */
export type ACLFieldValueInputT = 'none' | 'text' | 'enum' | 'multienum' | 'bool' | 'userfield' | 'handler';

/**
 * a field value of an acl object as stored in spiceaclobjectvalues
 */
export interface ACLObjectFieldValueI {
    id?: string;
    spiceaclobject_id: string;
    spiceaclmodulefield_id: string;
    operator: string;
    value1: string;
    value2: string;
    spiceaclmodulereference_id?: string;
}

/**
 * an operator a field value can use, shown with a symbol or a label
 */
export interface ACLFieldValueOperatorI {
    value: string;
    symbol?: string;
    label?: string;
}

/**
 * a field of the acl type prepared for the field values editor
 */
export interface ACLFieldValueRowI {
    id: string;
    key: string;
    referenceId: string;
    module: string;
    name: string;
    displayName: string;
    kind: ACLFieldValueKindT;
    operators: ACLFieldValueOperatorI[];
    enumOptions: {value: string, display: string}[];
}

/**
 * a selectable option with its value and display text
 */
export interface ACLSelectOptionI {
    value: string;
    display: string;
}
