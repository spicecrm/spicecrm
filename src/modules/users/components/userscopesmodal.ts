import {Component, ComponentRef, computed, inject, Injector, Signal, signal, WritableSignal} from '@angular/core';
import {Observable, of} from 'rxjs';
import {switchMap} from 'rxjs/operators';
import {backend} from '../../../services/backend.service';
import {modal} from '../../../services/modal.service';
import {configurationService} from '../../../services/configuration.service';
import {session} from '../../../services/session.service';
import {language} from '../../../services/language.service';
import {modelutilities} from '../../../services/modelutilities.service';
import {administrationAclActionI, administrationAdminActionI, administrationCheckStateI, backendRouteI, userScopeI} from '../interfaces/users.interfaces';
import {UserScopesService} from '../services/userscopes.service';
import {UserScopeRoutesModal} from './userscoperoutesmodal';

/**
 * manages granted scopes: check an extension for a wildcard grant, or check individual scopes collected from its routes; with a userId every checkbox toggle mutates the backend immediately, without one only the userScopes signal changes
 */
@Component({
    selector: 'user-scopes-modal',
    templateUrl: '../templates/userscopesmodal.html',
    standalone: false,
    providers: [
        UserScopesService
    ]
})
export class UserScopesModal {
    /**
     * the user the scopes belong to, set by the caller right after the modal opens; leave it empty to edit userScopes in memory only
     */
    public userId: string;
    /**
     * label of the modal header
     */
    public title: string = 'LBL_USER_SCOPES';
    /**
     * the granted scopes, passed by reference from the caller so both stay in sync; the single source of truth for every checkbox's state
     */
    public userScopes: WritableSignal<userScopeI[]> = signal([]);
    /**
     * reference to the modal itself
     */
    public self: ComponentRef<this>;
    /**
     * true while the route catalog is still loading; the picker is hidden behind a spinner until this clears
     */
    public isLoading: WritableSignal<boolean> = signal(true);

    /**
     * catalog entries the caller adds to the backend route catalog, e.g. the meta tools of the AI assistant; their extensions are listed too
     */
    public additionalRoutes: WritableSignal<backendRouteI[]> = signal<backendRouteI[]>([]);
    /**
     * all known extension names, checkbox-selectable on the left
     */
    public extensions: Signal<string[]> = computed<string[]>(() => {
        const additionalExtensions = this.additionalRoutes().map(route => route.extension).filter(extension => !!extension);
        return [...new Set([...Object.keys(this.config.data.backendextensions ?? {}), ...additionalExtensions])].sort();
    });
    /**
     * text typed into the extension filter input, narrows the left list
     */
    public extensionFilter: WritableSignal<string> = signal('');
    /**
     * hides extensions with no collected scopes from the left list unless they're currently granted; on by default
     */
    public hideEmptyExtensions: WritableSignal<boolean> = signal(true);
    /**
     * the extension currently shown on the right, selected by clicking or checking a row on the left
     */
    public activeExtension: WritableSignal<string> = signal(null);
    /**
     * extensions matching the current filter text (and, unless hideEmptyExtensions is off, having at least one collected scope or an existing grant), with any extension that has at least one granted scope pinned to the top (in both groups, alphabetical order is preserved from `extensions`)
     */
    public sortedExtensions: Signal<string[]> = computed(() => {
        const filter = this.extensionFilter().trim().toLowerCase();
        const hideEmpty = this.hideEmptyExtensions();

        const matches = this.extensions().filter(extension => {
            if (filter && !extension.toLowerCase().includes(filter)) return false;
            if (hideEmpty && !this.extensionHasScopes(extension) && this.extensionCheckState(extension) === 'unchecked') return false;
            return true;
        });

        const pinned = matches.filter(extension => this.extensionCheckState(extension) !== 'unchecked');
        const rest = matches.filter(extension => this.extensionCheckState(extension) === 'unchecked');
        return [...pinned, ...rest];
    });
    /**
     * the collected scopes for the currently active extension, or an empty list if it has none
     */
    public activeExtensionScopes: Signal<{ scope: string, routes: backendRouteI[] }[]> = computed(() => {
        const extension = this.activeExtension();
        return extension ? (this.scopesByExtension()[extension] || []) : [];
    });
    /**
     * true when a single "*.*" grant is present; the backend treats it as bypassing scope checking entirely, so every extension and scope (including ones with no collected scopes) shows fully checked and individual toggling is disabled
     */
    public grantAllScopes: Signal<boolean> = computed(() =>
        this.userScopes().some(granted => granted.user_scope === '*.*')
    );
    /**
     * count of granted rows that are a "extension.*" wildcard, shown in the footer - the total extension count while grantAllScopes() is active, since every extension is then granted
     */
    public extensionGrantCount: Signal<number> = computed(() => this.grantAllScopes() ? this.extensions().length :
        this.userScopes().filter(granted => this.userScopesService.splitScope(granted.user_scope)[1] === '*').length
    );
    /**
     * count of granted rows that are a single "extension.scope" grant, shown in the footer - "*" while grantAllScopes() is active, since the single "*.*" row isn't a meaningful count on its own
     */
    public scopeGrantCount: Signal<number | string> = computed(() => this.grantAllScopes() ? '*' :
        this.userScopes().filter(granted => {
            const property = this.userScopesService.splitScope(granted.user_scope)[1];
            return property !== null && property !== '*';
        }).length
    );

    /**
     * the backend service
     */
    private backend = inject(backend);
    /**
     * the modal service
     */
    private modal = inject(modal);
    /**
     * the injector of the modal, passed to nested modals
     */
    private injector = inject(Injector);
    /**
     * the configuration service holding the backend extensions
     */
    private config = inject(configurationService);
    /**
     * groups the route catalog into scopes
     */
    private userScopesService = inject(UserScopesService);
    /**
     * generates the ids of grants kept in memory
     */
    private modelUtilities = inject(modelutilities);

    /**
     * true if the current user is an administrator, only then administration scopes can be granted
     */
    public readonly isAdmin: boolean = inject(session).isAdmin;
    /**
     * true while the administration scopes (ACL actions of the module Administration and their admin components) are listed instead of the extensions
     */
    public showAdministration: WritableSignal<boolean> = signal<boolean>(false);
    /**
     * the ACL actions of the module Administration with their admin components
     */
    public administrationScopes: WritableSignal<administrationAclActionI[]> = signal<administrationAclActionI[]>([]);
    /**
     * the ACL action whose admin components are shown
     */
    public activeAclAction: WritableSignal<string> = signal<string>(null);
    /**
     * text typed into the admin component filter, narrows the components of the active ACL action by label and name
     */
    public adminActionFilter: WritableSignal<string> = signal<string>('');
    /**
     * the language service, translates the component labels for sorting and filtering
     */
    private language = inject(language);
    /**
     * the admin component whose operations are shown
     */
    public activeAdminAction: WritableSignal<string> = signal<string>(null);
    /**
     * the granted administration scopes
     */
    private administrationGrants: Signal<Set<string>> = computed<Set<string>>(() =>
        new Set(this.userScopes().map(granted => granted.user_scope).filter(scope => this.userScopesService.isAdministrationScope(scope)))
    );
    /**
     * true when every admin component is granted by "Administration:*"; "*.*" does not cover administration scopes
     */
    public grantAllAdministration: Signal<boolean> = computed<boolean>(() => this.administrationGrants().has(UserScopesService.ADMINISTRATION_PREFIX + '*'));
    /**
     * number of admin components granted at least one operation by the administration scopes, shown in the footer
     */
    public administrationGrantCount: Signal<number> = computed<number>(() => this.administrationScopes().reduce((count, aclAction) =>
        count + aclAction.adminActions.filter(adminAction => this.isAclActionCovered(aclAction.name) || this.getAdminActionState(aclAction.name, adminAction.name) !== 'unchecked').length, 0)
    );
    /**
     * the ACL actions matching the filter (and, unless hideEmptyExtensions is off, having admin components or a grant) with their check state
     */
    public aclActionRows: Signal<(administrationAclActionI & {state: administrationCheckStateI})[]> = computed(() => {
        const filter = this.extensionFilter().trim().toLowerCase();
        const hideEmpty = this.hideEmptyExtensions();

        return this.administrationScopes()
            .map(aclAction => ({...aclAction, state: this.getAclActionState(aclAction.name)}))
            .filter(aclAction => !filter || aclAction.name.includes(filter) || aclAction.adminActions.some(adminAction => adminAction.name.includes(filter)))
            .filter(aclAction => !hideEmpty || aclAction.adminActions.length > 0 || aclAction.state !== 'unchecked');
    });
    /**
     * the admin components of the active ACL action matching the filter, sorted by their translated label, with their check state and whether a broader grant covers them
     */
    public adminActionRows: Signal<(administrationAdminActionI & {displayLabel: string, state: administrationCheckStateI, isLocked: boolean})[]> = computed(() => {
        const aclAction = this.activeAclAction();
        const filter = this.adminActionFilter().trim().toLowerCase();
        const adminActions = this.administrationScopes().find(candidate => candidate.name === aclAction)?.adminActions ?? [];
        const isLocked = this.isAclActionCovered(aclAction);

        return adminActions
            .map(adminAction => ({...adminAction, displayLabel: this.language.getLabel(adminAction.label) || adminAction.name}))
            .filter(adminAction => !filter || adminAction.displayLabel.toLowerCase().includes(filter) || adminAction.name.includes(filter))
            .sort((first, second) => first.displayLabel.localeCompare(second.displayLabel, undefined, {sensitivity: 'base'}))
            .map(adminAction => ({...adminAction, state: isLocked ? 'checked' : this.getAdminActionState(aclAction, adminAction.name), isLocked}));
    });
    /**
     * the operations of the active admin component with their check state and whether a broader grant covers them
     */
    public operationRows: Signal<{operation: string, label: string, isChecked: boolean, isLocked: boolean}[]> = computed(() => {
        const aclAction = this.activeAclAction();
        const adminAction = this.activeAdminAction();
        if (!aclAction || !adminAction) return [];

        const grants = this.administrationGrants();
        const isLocked = this.isAclActionCovered(aclAction) || grants.has(this.adminActionScope(aclAction, adminAction));

        return UserScopesService.ADMINISTRATION_OPERATIONS.map(operation => ({
            operation,
            label: UserScopesModal.OPERATION_LABELS[operation],
            isChecked: isLocked || grants.has(this.operationScope(aclAction, adminAction, operation)),
            isLocked
        }));
    });
    /**
     * the label keys of the administration operations
     */
    private static readonly OPERATION_LABELS: Record<string, string> = {read: 'LBL_READ', edit: 'LBL_EDIT', delete: 'LBL_DELETE'};

    /**
     * the full backend route catalog
     */
    private routes: WritableSignal<backendRouteI[]> = signal([]);
    /**
     * routes grouped by extension then by scope property
     */
    private scopesByExtension: Signal<{ [extension: string]: { scope: string, routes: backendRouteI[] }[] }> = computed(() =>
        this.userScopesService.groupScopesByExtension([...this.routes(), ...this.additionalRoutes()])
    );
    /**
     * granted rows grouped by extension, each with its row id and the "*" or scope-name property it grants
     */
    private grantsByExtension: Signal<{ [extension: string]: { id: string, property: string }[] }> = computed(() => {
        const result: { [extension: string]: { id: string, property: string }[] } = {};
        this.userScopes().forEach(granted => {
            const [extension, property] = this.userScopesService.splitScope(granted.user_scope);
            if (!extension || !property) return;
            (result[extension] ||= []).push({id: granted.id, property});
        });
        return result;
    });

    constructor() {
        if (this.isAdmin) {
            this.userScopesService.getAdministrationScopes().subscribe(scopes => this.administrationScopes.set(scopes ?? []));
        }
        this.userScopesService.getRoutes().subscribe(routes => {
            this.routes.set(routes);
            this.isLoading.set(false);
        });
    }

    /**
     * close the modal
     */
    public close() {
        this.self.destroy();
    }

    /**
     * selects which extension's scopes are shown on the right
     * @param extension
     */
    public selectExtension(extension: string) {
        this.activeExtension.set(extension);
    }

    /**
     * switches between the extension scopes and the administration scopes
     */
    public toggleAdministration(): void {
        if (!this.isAdmin) return;
        this.showAdministration.update(isShown => !isShown);
    }

    /**
     * selects which ACL action's admin components are shown
     * @param aclAction
     */
    public selectAclAction(aclAction: string): void {
        this.activeAclAction.set(aclAction);
        this.activeAdminAction.set(null);
    }

    /**
     * selects which admin component's operations are shown
     * @param adminAction
     */
    public selectAdminAction(adminAction: string): void {
        this.activeAdminAction.set(adminAction);
    }

    /**
     * checking grants every admin component with "Administration:*", replacing all other administration grants; unchecking revokes it
     * @param checked
     */
    public toggleGrantAllAdministration(checked: boolean): void {
        const allScope = UserScopesService.ADMINISTRATION_PREFIX + '*';
        if (checked) {
            this.replaceGrants(this.getGrantIds(UserScopesService.ADMINISTRATION_PREFIX), [allScope]);
        } else {
            this.replaceGrants(this.getGrantIds(allScope, true), []);
        }
    }

    /**
     * checking grants every admin component of the ACL action, replacing its finer grants; unchecking revokes all its grants
     * @param aclAction
     * @param checked
     */
    public toggleAclAction(aclAction: string, checked: boolean): void {
        if (this.grantAllAdministration()) return;

        const prefix = `${UserScopesService.ADMINISTRATION_PREFIX}${aclAction}:`;
        this.replaceGrants(this.getGrantIds(prefix), checked ? [prefix + '*'] : []);
    }

    /**
     * checking grants every operation on the admin component, replacing its single operation grants; unchecking revokes all its grants
     * @param adminAction
     * @param checked
     */
    public toggleAdminAction(adminAction: string, checked: boolean): void {
        const aclAction = this.activeAclAction();
        if (this.isAclActionCovered(aclAction)) return;

        this.replaceGrants(this.getAdminActionGrantIds(aclAction, adminAction), checked ? [this.adminActionScope(aclAction, adminAction)] : []);
    }

    /**
     * checking grants the operation on the active admin component - all three operations collapse into "adminaction:*"; unchecking revokes it
     * @param operation
     * @param checked
     */
    public toggleOperation(operation: string, checked: boolean): void {
        const aclAction = this.activeAclAction();
        const adminAction = this.activeAdminAction();
        const scope = this.operationScope(aclAction, adminAction, operation);

        if (!checked) {
            this.replaceGrants(this.getGrantIds(scope, true), []);
            return;
        }

        const grants = this.administrationGrants();
        const completesAll = UserScopesService.ADMINISTRATION_OPERATIONS.every(candidate => candidate === operation || grants.has(this.operationScope(aclAction, adminAction, candidate)));

        if (completesAll) {
            this.replaceGrants(this.getAdminActionGrantIds(aclAction, adminAction), [this.adminActionScope(aclAction, adminAction)]);
        } else {
            this.replaceGrants([], [scope]);
        }
    }

    /**
     * true if every admin component of the ACL action is granted by a broader grant
     * @param aclAction
     */
    private isAclActionCovered(aclAction: string): boolean {
        return this.grantAllAdministration() || this.administrationGrants().has(`${UserScopesService.ADMINISTRATION_PREFIX}${aclAction}:*`);
    }

    /**
     * the check state of an ACL action: checked when it is granted entirely, indeterminate when some of its admin components are
     * @param aclAction
     */
    private getAclActionState(aclAction: string): administrationCheckStateI {
        if (this.isAclActionCovered(aclAction)) return 'checked';
        const prefix = `${UserScopesService.ADMINISTRATION_PREFIX}${aclAction}:`;

        return [...this.administrationGrants()].some(scope => scope.startsWith(prefix)) ? 'indeterminate' : 'unchecked';
    }

    /**
     * the check state of an admin component: checked when all its operations are granted, indeterminate when some are
     * @param aclAction
     * @param adminAction
     */
    private getAdminActionState(aclAction: string, adminAction: string): administrationCheckStateI {
        const grants = this.administrationGrants();
        if (grants.has(this.adminActionScope(aclAction, adminAction))) return 'checked';

        return UserScopesService.ADMINISTRATION_OPERATIONS.some(operation => grants.has(this.operationScope(aclAction, adminAction, operation))) ? 'indeterminate' : 'unchecked';
    }

    /**
     * the scope granting every operation on an admin component
     * @param aclAction
     * @param adminAction
     */
    private adminActionScope(aclAction: string, adminAction: string): string {
        return `${UserScopesService.ADMINISTRATION_PREFIX}${aclAction}:${adminAction}:*`;
    }

    /**
     * the scope granting one operation on an admin component
     * @param aclAction
     * @param adminAction
     * @param operation
     */
    private operationScope(aclAction: string, adminAction: string, operation: string): string {
        return `${UserScopesService.ADMINISTRATION_PREFIX}${aclAction}:${adminAction}.${operation}`;
    }

    /**
     * the ids of the grants of an admin component, its wildcard and its single operations
     * @param aclAction
     * @param adminAction
     */
    private getAdminActionGrantIds(aclAction: string, adminAction: string): string[] {
        const base = `${UserScopesService.ADMINISTRATION_PREFIX}${aclAction}:${adminAction}`;
        return this.userScopes().filter(granted => granted.user_scope.startsWith(base + ':') || granted.user_scope.startsWith(base + '.')).map(granted => granted.id);
    }

    /**
     * the ids of the grants starting with a prefix, or equal to it
     * @param scope
     * @param isExact true to match the scope exactly
     */
    private getGrantIds(scope: string, isExact: boolean = false): string[] {
        return this.userScopes().filter(granted => isExact ? granted.user_scope === scope : granted.user_scope.startsWith(scope)).map(granted => granted.id);
    }

    /**
     * toggles whether extensions with no collected scopes (and no existing grant) are hidden from the left list
     */
    public toggleHideEmptyExtensions() {
        this.hideEmptyExtensions.set(!this.hideEmptyExtensions());
    }

    /**
     * whether an extension has at least one collected scope; an extension with none has nothing to grant yet, so its checkbox is disabled
     * @param extension
     */
    public extensionHasScopes(extension: string): boolean {
        return this.extensionScopeNames(extension).length > 0;
    }

    /**
     * whether a scope under an extension is checked - true if granted individually, or if the extension holds a "*" grant
     * @param extension
     * @param scope
     */
    public isScopeChecked(extension: string, scope: string): boolean {
        if (this.grantAllScopes()) return true;
        return (this.grantsByExtension()[extension] || []).some(grant => grant.property === '*' || grant.property === scope);
    }

    /**
     * an extension with no collected scopes is a plain checkbox; one with collected scopes derives its state from how many of its scopes are granted - all (or a "*" grant) is "checked", none is "unchecked", some is "indeterminate"
     * @param extension
     */
    public extensionCheckState(extension: string): 'checked' | 'unchecked' | 'indeterminate' {
        if (this.grantAllScopes()) return 'checked';

        const grants = this.grantsByExtension()[extension] || [];
        if (!grants.length) return 'unchecked';
        if (grants.some(grant => grant.property === '*')) return 'checked';

        const scopeNames = this.extensionScopeNames(extension);
        if (!scopeNames.length) return 'checked'; // granted individually but no longer resolvable to known scopes

        const checkedCount = scopeNames.filter(scope => grants.some(grant => grant.property === scope)).length;
        return checkedCount >= scopeNames.length ? 'checked' : 'indeterminate';
    }

    /**
     * bound to the extension checkbox's model - only true when fully checked, so clicking while indeterminate resolves to "check all"
     * @param extension
     */
    public isExtensionChecked(extension: string): boolean {
        return this.extensionCheckState(extension) === 'checked';
    }

    /**
     * bound to the extension checkbox's indeterminate display
     * @param extension
     */
    public isExtensionIndeterminate(extension: string): boolean {
        return this.extensionCheckState(extension) === 'indeterminate';
    }

    /**
     * "checked/total" scope count for an extension (e.g. "2/3"), or an empty string for an extension with no collected scopes
     * @param extension
     */
    public scopeCountLabel(extension: string): string {
        if (this.grantAllScopes()) return '*';

        const scopeNames = this.extensionScopeNames(extension);
        if (!scopeNames.length) return '0';

        const grants = this.grantsByExtension()[extension] || [];
        const checkedCount = grants.some(grant => grant.property === '*')
            ? scopeNames.length
            : scopeNames.filter(scope => grants.some(grant => grant.property === scope)).length;

        return `${checkedCount}/${scopeNames.length}`;
    }

    /**
     * checking replaces every granted extension scope with a single "*.*" record that allows every non-administration route in RESTManager, administration scopes stay; unchecking just revokes that record
     * @param checked
     */
    public toggleGrantAllScopes(checked: boolean) {
        if (checked) {
            this.collapseToGrantAll();
            return;
        }

        const grantAllRow = this.userScopes().find(granted => granted.user_scope === '*.*');
        if (grantAllRow) this.deleteGrants([{id: grantAllRow.id, property: '*'}]);
    }

    /**
     * checking grants a "*" wildcard for the whole extension, replacing any individually granted scopes it already had; unchecking revokes every scope currently granted under it
     * @param extension
     * @param checked
     */
    public toggleExtension(extension: string, checked: boolean) {
        if (this.grantAllScopes()) return;

        if (checked) {
            const existingGrants = this.grantsByExtension()[extension] || [];
            this.collapseToWildcard(extension, existingGrants.map(grant => grant.id));
            return;
        }

        this.deleteGrants(this.grantsByExtension()[extension] || []);
    }

    /**
     * checking grants that one scope - unless it's the last one needed to cover every collected scope, in which case the individual grants are replaced by a single "*" wildcard; unchecking revokes it - or, if the extension currently holds a "*" grant instead of an individual row, replaces the wildcard with individual grants for every other scope
     * @param extension
     * @param scope
     * @param checked
     */
    public toggleScope(extension: string, scope: string, checked: boolean) {
        if (this.grantAllScopes()) return;

        if (checked) {
            const scopeNames = this.extensionScopeNames(extension);
            const grants = this.grantsByExtension()[extension] || [];
            const completesAll = scopeNames.length > 0
                && scopeNames.every(name => name === scope || grants.some(grant => grant.property === name));

            if (completesAll) {
                this.collapseToWildcard(extension, grants.map(grant => grant.id));
                return;
            }

            this.addScope(`${extension}.${scope}`);
            return;
        }

        const grants = this.grantsByExtension()[extension] || [];
        const wildcardGrant = grants.find(grant => grant.property === '*');

        if (wildcardGrant) {
            this.explodeWildcard(extension, wildcardGrant.id, scope);
            return;
        }

        const grant = grants.find(grant => grant.property === scope);
        if (grant) this.deleteGrants([grant]);
    }

    /**
     * open a read only modal listing the routes covered by one collected scope
     * @param item
     */
    public showScopeInfo(item: { scope: string, routes: backendRouteI[] }) {
        this.modal.openStaticModal(UserScopeRoutesModal, true, this.injector).subscribe(modalRef => {
            modalRef.instance.routes = item.routes;
        });
    }

    /**
     * the collected scope name strings for an extension, or an empty list if it has none
     * @param extension
     */
    private extensionScopeNames(extension: string): string[] {
        return (this.scopesByExtension()[extension] || []).map(item => item.scope);
    }

    /**
     * grants a single scope
     * @param userScope
     */
    private addScope(userScope: string): void {
        this.replaceGrants([], [userScope]);
    }

    /**
     * revokes every given granted row in a single call
     * @param grants
     */
    private deleteGrants(grants: { id: string, property: string }[]): void {
        if (!grants.length) return;
        this.replaceGrants(grants.map(grant => grant.id), [], 'LBL_DELETING');
    }

    /**
     * replaces every currently granted extension scope with a single "*.*" record; administration scopes stay, "*.*" does not cover them
     */
    private collapseToGrantAll(): void {
        this.replaceGrants(this.userScopes().filter(granted => !this.userScopesService.isAdministrationScope(granted.user_scope)).map(granted => granted.id), ['*.*']);
    }

    /**
     * replaces an extension's individually granted scopes (if any) with a single "*" wildcard grant
     * @param extension
     * @param existingGrantIds
     */
    private collapseToWildcard(extension: string, existingGrantIds: string[]): void {
        this.replaceGrants(existingGrantIds, [`${extension}.*`]);
    }

    /**
     * replaces an extension's "*" wildcard grant with individual grants for every one of its scopes except the one just unchecked
     * @param extension
     * @param wildcardId
     * @param excludedScope
     */
    private explodeWildcard(extension: string, wildcardId: string, excludedScope: string): void {
        const remainingScopes = this.extensionScopeNames(extension).filter(scope => scope !== excludedScope);
        this.replaceGrants([wildcardId], remainingScopes.map(scope => `${extension}.${scope}`));
    }

    /**
     * revokes the given granted rows and grants the given scopes, then updates userScopes; with a user the change is saved immediately behind a waiting spinner
     * @param removeIds
     * @param addScopes
     * @param awaitLabel
     */
    private replaceGrants(removeIds: string[], addScopes: string[], awaitLabel: string = 'LBL_PROCESSING'): void {
        const idsToRemove = new Set(removeIds);
        const isLoading = this.userId ? this.modal.await(awaitLabel) : null;
        const stopLoading = () => {
            isLoading?.next(true);
            isLoading?.complete();
        };

        this.persistGrants(removeIds, addScopes).subscribe({
            next: (created: userScopeI[]) => {
                stopLoading();
                this.userScopes.set([...this.userScopes().filter(granted => !idsToRemove.has(granted.id)), ...created]);
            },
            error: () => {
                stopLoading();
                this.modal.toast.sendToast('ERR_FAILED_TO_EXECUTE', 'error');
            }
        });
    }

    /**
     * deletes and creates the grants of the user in the backend; without a user the new grants are only created in memory
     * @param removeIds
     * @param addScopes
     */
    private persistGrants(removeIds: string[], addScopes: string[]): Observable<userScopeI[]> {
        if (!this.userId) {
            return of(addScopes.map(userScope => ({id: this.modelUtilities.generateGuid(), user_id: '', user_scope: userScope})));
        }

        const url = `authentication/scopes/${this.userId}`;
        const deleteStep = removeIds.length ? this.backend.deleteRequest(url, {ids: removeIds}) : of(null);

        return deleteStep.pipe(
            switchMap(() => addScopes.length ? this.backend.postRequest(url, {}, {user_scopes: addScopes}) : of([]))
        );
    }
}
