import {inject, Injectable} from '@angular/core';
import {Observable, shareReplay} from 'rxjs';
import {backend} from '../../../services/backend.service';
import {administrationAclActionI, backendRouteI} from '../interfaces/users.interfaces';

/**
 * loads the backend route catalog and derives which scopes it exposes per extension, backing the "manage user scopes" UI
 */
@Injectable()
export class UserScopesService {
    private backend = inject(backend);

    /**
     * caches the backend route catalog for the lifetime of the service instance
     */
    private routes$: Observable<backendRouteI[]>;

    /**
     * prefix of an administration scope
     */
    public static readonly ADMINISTRATION_PREFIX = 'Administration:';

    /**
     * the operations an administration scope grants on an admin component
     */
    public static readonly ADMINISTRATION_OPERATIONS = ['read', 'edit', 'delete'];

    /**
     * loads the full backend route catalog (method/route/extension/scope per route), cached after the first call
     */
    public getRoutes(): Observable<backendRouteI[]> {
        if (!this.routes$) {
            this.routes$ = this.backend.getRequest('admin/routes').pipe(shareReplay(1));
        }
        return this.routes$;
    }

    /**
     * loads the administration scopes: the ACL actions of the module Administration with their admin components
     */
    public getAdministrationScopes(): Observable<administrationAclActionI[]> {
        return this.backend.getRequest('authentication/administration/scopes');
    }

    /**
     * true if the route is an administration route (declaring its dictionaries, or admin only), which only administration scopes grant
     * @param route
     */
    public isAdministrationRoute(route: backendRouteI): boolean {
        return !!route.dictionaries?.length || !!route.options?.adminOnly;
    }

    /**
     * true if the scope is an administration scope
     * @param scope
     */
    public isAdministrationScope(scope: string): boolean {
        return scope?.startsWith(UserScopesService.ADMINISTRATION_PREFIX) ?? false;
    }

    /**
     * groups routes that declare a scope by extension, then by scope property, for rendering the add-scope picker; administration routes are left out, administration scopes grant them
     * @param routes
     */
    public groupScopesByExtension(routes: backendRouteI[]): { [extension: string]: { scope: string, routes: backendRouteI[] }[] } {
        const byExtension: { [extension: string]: { [scope: string]: backendRouteI[] } } = {};

        routes.forEach(route => {
            if (!route.extension || !route.scope || this.isAdministrationRoute(route)) return;
            byExtension[route.extension] = byExtension[route.extension] || {};
            byExtension[route.extension][route.scope] = byExtension[route.extension][route.scope] || [];
            byExtension[route.extension][route.scope].push(route);
        });

        const result: { [extension: string]: { scope: string, routes: backendRouteI[] }[] } = {};
        Object.keys(byExtension).forEach(extension => {
            result[extension] = Object.keys(byExtension[extension]).map(scope => ({scope, routes: byExtension[extension][scope]}));
        });

        return result;
    }

    /**
     * resolves the routes matched by a granted "extension.property" or "extension.*" scope string; administration routes are never matched
     * @param userScope
     * @param routes
     */
    public getRoutesForScope(userScope: string, routes: backendRouteI[]): backendRouteI[] {
        const [extension, property] = this.splitScope(userScope);
        if (!extension || !property) return [];

        return routes.filter(route => route.extension === extension && (property === '*' || route.scope === property) && !this.isAdministrationRoute(route));
    }

    /**
     * splits a "extension.property" scope string into its two parts, or [null, null] if malformed
     * @param scope
     */
    public splitScope(scope: string): [string, string] | [null, null] {
        if (this.isAdministrationScope(scope)) return [null, null];
        const dotIndex = scope?.indexOf('.') ?? -1;
        if (dotIndex <= 0 || dotIndex === scope.length - 1) return [null, null];
        return [scope.substring(0, dotIndex), scope.substring(dotIndex + 1)];
    }
}
