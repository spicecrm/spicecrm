export interface RoleModuleI {
    id: string;
    sysuirole_id: string;
    module: string;
    sequence: number;
    version: string;
    package: string;
    scope: 'custom' | 'global';
}

export interface RoleI {
    id: string;
    identifier: string;
    name: string;
    label: string;
    icon: string;
    systemdefault: boolean;
    portaldefault: boolean;
    showsearch: boolean;
    showfavorites: boolean;
    description: string;
    default_dashboard: string;
    default_dashboardset: string;
    version: string;
    package: string;
    scope: 'custom' | 'global';
    rolescope: 'a'|'i'|'e';
    scope_icon: string;
    systemTreeDefs: object;
}

export interface AdminGroupI {
    id: string;
    name: string;
    label: string;
    sequence?: number;
    version: string;
    package: string;
    scope: string;
    scope_icon: string;
}

export interface AdminComponentI {
    id: string;
    admingroup?: string;
    adminaction: string;
    aclaction?: string;
    admin_label: string;
    component: string;
    componentconfig: string;
    /**
     * the markdown documentation of the admin component
     */
    readme?: string;
    sequence?: number;
    icon: string;
    version: string;
    package: string;
    /**
     * 1 when the admin component exists only in the root tenant and is hidden in a customer tenant, the row holds it as "0" / "1"
     */
    disable_in_tenant?: number | string;
    scope: string;
    scope_icon: string;
}

export interface LogicHookI {
    id: string;
    module: string;
    event: 'before_relationship_add' | 'after_relationship_add' | 'before_relationship_delete' | 'after_relationship_delete' | 'before_save' | 'after_save' | 'before_retrieve' | 'after_retrieve' | 'before_delete' | 'after_delete' | 'before_restore' | 'after_restore' | 'after_save_completed' | 'before_logout' | 'attachment_added';
    hook_index: number;
    hook_include: string;
    hook_class: string;
    hook_method: string;
    hook_active: 1 | 0;
    description: string;
    version: string;
    package: string;
    type: 'custom' | 'global';
}

export interface WebHookI {
    id: string;
    module: string;
    event: 'create' | 'update' |'delete';
    url: string;
    active: 1 | 0;
    send_data: boolean;
    modulefilter_id: string;
    fieldset_id: string;
    ssl_verifypeer: boolean;
    ssl_verifyhost:boolean;
    custom_headers: string
}

export interface FieldsetI {
    id: string;
    name: string;
    scope: 'global' | 'custom';
    module: string;
    version: string;
    package: string;
}

export interface FieldsetItemI {
    id: string;
    fieldset_id: string; // the parent fieldset
    fieldset?: string; // a nested child fieldset id
    sequence: number;
    field?: string;
    fieldconfig: any;
    version: string;
    package: string;
    scope: 'global' | 'custom'
}

export interface FieldsetDisplayItemI {
    level: number;
    type: 'fieldset' | 'field';
    fieldset?: string // a nested child fieldset id
    id: string;
    name: string;
    data: FieldsetItemI;
    fieldsetData: FieldsetI;
    // true when this is a 'fieldset' type item whose data.fieldset no longer resolves to a fieldset record (the
    // sub-fieldset it pointed to was deleted elsewhere) - fieldsetData is undefined in this case
    isMissingFieldset?: boolean;
    parentScope?: 'custom' | 'global';
    customModeGlobalField: boolean;
    items?: FieldsetDisplayItemI[];
}