export interface apiKeyI {
    id: string;
    expire_on: string;
    valid_for_months?: string;
    created_by_id: string;
    created_by_name: string;
    date_entered: string;
    user_id: string;
    is_active: 1 | 0;
    enforce_impersonation: 1 | 0;
}

export interface passkeyI {
    /**
     * the passkey registration's own id
     */
    id: string;
    /**
     * user-chosen label for this passkey
     */
    name: string;
    /**
     * the authenticator's own name and icons, resolved server-side from its AAGUID
     */
    metadata: {name: string, icon_light: string, icon_dark: string};
}

export interface personalTokenI {
    /**
     * the personal token's own id
     */
    id: string;
    /**
     * user-chosen label to recognize the token by
     */
    name: string;
    /**
     * formatted date the token was created
     */
    date_entered: string;
    /**
     * formatted date the token expires, empty if it never expires
     */
    expire_on: string;
    /**
     * id of the user that created the token
     */
    created_by_id: string;
    /**
     * clear text token value, only part of the response that creates the token
     */
    value?: string;
}

export interface userScopeI {
    id: string;
    user_id: string;
    user_scope: string;
}

export interface backendRouteI {
    method: string;
    route: string;
    description?: string;
    extension?: string;
    scope?: string;
    /**
     * the dictionaries an administration route touches, such a route is only granted by administration scopes
     */
    dictionaries?: string[];
    /**
     * route options, an admin only route is only granted by administration scopes
     */
    options?: {adminOnly?: boolean};
}

/**
 * an admin component of an ACL action of the module Administration, an administration scope grants operations on it
 */
export interface administrationAdminActionI {
    /**
     * the normalized admin action, e.g. domain_manager
     */
    name: string;
    /**
     * label key of the admin component
     */
    label: string;
    /**
     * the frontend component of the admin component
     */
    component: string;
    /**
     * the dictionaries the admin component edits
     */
    dictionaries: string[];
}

/**
 * an ACL action of the module Administration with its admin components
 */
export interface administrationAclActionI {
    /**
     * the normalized ACL action, e.g. configurationbasic
     */
    name: string;
    /**
     * the ACL action as defined
     */
    label: string;
    /**
     * the admin components of the ACL action
     */
    adminActions: administrationAdminActionI[];
}

/**
 * check state of an administration scope row
 */
export type administrationCheckStateI = 'checked' | 'unchecked' | 'indeterminate';
