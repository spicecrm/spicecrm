/**
 * @module SystemComponents
 */
import {computed, inject, Injectable, Signal, signal, WritableSignal} from '@angular/core';
import {HttpErrorResponse} from '@angular/common/http';
import {Observable} from 'rxjs';
import {backend} from '../../services/backend.service';
import {language} from '../../services/language.service';
import {configurationService} from '../../services/configuration.service';
import {
    PackageLoaderCountI,
    PackageLoaderErrorPackageI,
    PackageLoaderLanguageI,
    PackageLoaderPackageI,
    PackageLoaderPackageViewI,
    PackageLoaderRepositoryI,
    PackageLoaderRequirementI,
    PackageLoaderStateT
} from '../interfaces/systemcomponents.interfaces';

/**
 * holds the packages and languages of the package loader and derives the state, requirements and block reasons of every card; provided by the package loader page and modal
 */
@Injectable()
export class PackageLoaderService {

    /**
     * the backend service
     */
    private backend = inject(backend);

    /**
     * the language service, for the block reasons and the loaded languages
     */
    private language = inject(language);

    /**
     * the configuration service, for the capabilities a package requires
     */
    private configurationService = inject(configurationService);

    /**
     * true while the repositories or the packages are retrieved
     */
    public isLoading: WritableSignal<boolean> = signal<boolean>(true);

    /**
     * true when the backend refused the repositories because the session has no administration privileges
     */
    public isNotAdmin: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the repositories the packages can be loaded from
     */
    public repositories: WritableSignal<PackageLoaderRepositoryI[]> = signal<PackageLoaderRepositoryI[]>([]);

    /**
     * the repository the packages are shown for, null until one is chosen
     */
    public repository: WritableSignal<PackageLoaderRepositoryI | null> = signal<PackageLoaderRepositoryI | null>(null);

    /**
     * the packages of the repository
     */
    public packages: WritableSignal<PackageLoaderPackageI[]> = signal<PackageLoaderPackageI[]>([]);

    /**
     * the language packages of the repository
     */
    public languages: WritableSignal<PackageLoaderLanguageI[]> = signal<PackageLoaderLanguageI[]>([]);

    /**
     * the package keys found on the versioned configuration rows of this system
     */
    private loadedKeys: WritableSignal<string[]> = signal<string[]>([]);

    /**
     * the number of versioned configuration rows per package key
     */
    private loadedCounts: WritableSignal<Record<string, number>> = signal<Record<string, number>>({});

    /**
     * true when change requests are open, loading then overwrites their configuration
     */
    public hasOpenChangeRequests: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the number of package and language loads or removals running
     */
    private runningTasks: WritableSignal<number> = signal<number>(0);

    /**
     * true while a package or language is loaded or removed
     */
    public isBusy: Signal<boolean> = computed(() => this.runningTasks() > 0);

    /**
     * the key of a package another component asked to load, picked up by the card of that package
     */
    public loadRequest: WritableSignal<string | null> = signal<string | null>(null);

    /**
     * the code of the default language
     */
    public defaultLanguage: WritableSignal<string> = signal<string>('');

    /**
     * the url suffix selecting the repository in the package routes
     */
    public repositoryAddUrl: Signal<string> = computed(() => this.repository()?.id ? '/' + this.repository().id : '');

    /**
     * true while the notice of the packages missing in the repository is shown, toggled by the info button in the header
     */
    public isErrorNoticeOpen: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * the packages loaded on this system that the repository does not contain
     */
    public errorPackages: Signal<PackageLoaderErrorPackageI[]> = computed(() => {
        const repositoryKeys = new Set(this.packages().map(pkg => pkg.package));
        return this.loadedKeys()
            .filter(key => !repositoryKeys.has(key))
            .map(key => {
                const rowCount = this.loadedCounts()[key] ?? null;
                return {key, rowCount, rowCountLabel: rowCount === null ? null : this.language.getLabelFormatted('LBL_PACKAGE_CONFIG_ROWS', [rowCount])};
            });
    });

    /**
     * every package with its state, requirements and block reasons
     */
    public packageViews: Signal<PackageLoaderPackageViewI[]> = computed(() => {
        const packagesByKey = new Map(this.packages().map(pkg => [pkg.package, pkg]));
        return this.packages().map(pkg => this.buildView(pkg, packagesByKey));
    });

    /**
     * the number of loaded packages
     */
    public loadedPackageCount: Signal<number> = computed(() => this.packages().filter(pkg => pkg.installed).length);

    /**
     * the number of loaded languages
     */
    public loadedLanguageCount: Signal<number> = computed(() => this.languages().filter(lang => lang.installed).length);

    /**
     * loaded and all packages per package type, plus the languages under the key languages
     */
    public tabCounts: Signal<Record<string, PackageLoaderCountI>> = computed(() => {
        const counts: Record<string, PackageLoaderCountI> = {};
        for (const pkg of this.packages()) {
            counts[pkg.type] ??= {loaded: 0, total: 0};
            counts[pkg.type].total++;
            if (pkg.installed) counts[pkg.type].loaded++;
        }
        counts.languages = {loaded: this.loadedLanguageCount(), total: this.languages().length};
        return counts;
    });

    /**
     * retrieves the repositories and, when there is at most one, the packages right away
     */
    public loadRepositories(): void {
        this.isLoading.set(true);
        this.isNotAdmin.set(false);
        this.backend.getRequest('configuration/packages/repositories').subscribe({
            next: (repositories: PackageLoaderRepositoryI[]) => {
                this.repositories.set(repositories ?? []);
                if (this.repositories().length > 1) {
                    this.isLoading.set(false);
                    return;
                }
                this.selectRepository(this.repositories()[0] ?? {});
            },
            error: (err: HttpErrorResponse) => {
                this.isNotAdmin.set(err?.status == 403 && err.error?.error?.errorCode == 'notAdmin');
                this.isLoading.set(false);
            }
        });
    }

    /**
     * switches to the given repository and retrieves its packages
     * @param repository
     */
    public selectRepository(repository: PackageLoaderRepositoryI): void {
        this.repository.set(repository);
        this.loadPackages();
    }

    /**
     * retrieves the packages and languages of the current repository and what is loaded on this system
     */
    public loadPackages(): void {
        this.isLoading.set(true);
        this.backend.getRequest('configuration/packages' + this.repositoryAddUrl()).subscribe({
            next: res => {
                const loadedKeys: string[] = res.loaded?.packages ?? [];
                const loadedLanguages = this.language.getAvialableLanguages(true).map(lang => lang.language);

                this.loadedKeys.set(loadedKeys);
                this.loadedCounts.set(res.loaded?.packagecounts ?? {});
                this.packages.set((res.packages ?? []).map(pkg => ({...pkg, installed: loadedKeys.includes(pkg.package)})).sort((a, b) => this.comparePackages(a, b)));
                this.languages.set((res.languages ?? []).map(lang => ({...lang, installed: loadedLanguages.includes(lang.language_code)})).sort((a, b) => a.language_name.localeCompare(b.language_name)));
                this.hasOpenChangeRequests.set(!!res.opencrs);
                this.defaultLanguage.set(this.language.getDefaultLanguage());
                this.isLoading.set(false);
            },
            error: () => this.isLoading.set(false)
        });
    }

    /**
     * loads one package from the current repository
     * @param key
     */
    public loadPackage(key: string): Observable<unknown> {
        return this.backend.getRequest('configuration/packages/package/' + key + this.repositoryAddUrl());
    }

    /**
     * counts a load or removal as running or as done
     * @param isRunning
     */
    public setTaskRunning(isRunning: boolean): void {
        this.runningTasks.update(count => Math.max(0, count + (isRunning ? 1 : -1)));
    }

    /**
     * asks the card of a package to load it, so the load shows its progress on the card
     * @param key
     */
    public requestLoad(key: string): void {
        this.loadRequest.set(key);
    }

    /**
     * removes one package from this system
     * @param key
     */
    public removePackage(key: string): Observable<unknown> {
        return this.backend.deleteRequest('configuration/packages/package/' + key);
    }

    /**
     * marks a package as loaded or not, which moves its card to the matching group
     * @param key
     * @param isInstalled
     */
    public setPackageInstalled(key: string, isInstalled: boolean): void {
        this.packages.update(packages => packages.map(pkg => pkg.package == key ? {...pkg, installed: isInstalled} : pkg));
    }

    /**
     * marks a language as loaded or not, which moves its card to the matching group
     * @param code
     * @param isInstalled
     */
    public setLanguageInstalled(code: string, isInstalled: boolean): void {
        this.languages.update(languages => languages.map(lang => lang.language_code == code ? {...lang, installed: isInstalled} : lang));
    }

    /**
     * makes a loaded language the default language of the system
     * @param code
     */
    public setDefaultLanguage(code: string): void {
        this.language.setDefaultLanguage(code);
        this.defaultLanguage.set(code);
    }

    /**
     * sort order of the packages: core first, then alphabetically by name
     * @param a
     * @param b
     */
    private comparePackages(a: PackageLoaderPackageI, b: PackageLoaderPackageI): number {
        if (a.package == 'core' || b.package == 'core') return a.package == 'core' ? (b.package == 'core' ? 0 : -1) : 1;
        return a.name.localeCompare(b.name);
    }

    /**
     * the comma separated keys of a package field as a list
     * @param keys
     */
    private splitKeys(keys: string | undefined): string[] {
        return (keys ?? '').split(',').map(key => key.trim()).filter(key => key.length > 0);
    }

    /**
     * builds the card data of one package
     * @param pkg
     * @param packagesByKey
     */
    private buildView(pkg: PackageLoaderPackageI, packagesByKey: Map<string, PackageLoaderPackageI>): PackageLoaderPackageViewI {
        const requirements = this.buildRequirements(pkg, packagesByKey);
        const usedBy = pkg.installed ? this.packages().filter(other => other.installed && this.splitKeys(other.packages).includes(pkg.package)).map(other => other.name) : [];
        const blocker = pkg.installed ? null : this.findBlocker(pkg, packagesByKey, new Set<string>());
        const missingPackages = requirements.filter(requirement => requirement.kind == 'package' && !requirement.isMet).map(requirement => requirement.label);

        let state: PackageLoaderStateT = 'available';
        if (pkg.installed) state = 'loaded';
        else if (blocker) state = 'blocked';

        let loadBlockedReason: string | null = blocker;
        if (state == 'available' && missingPackages.length > 0) {
            loadBlockedReason = this.language.getLabelFormatted('LBL_PACKAGE_REASON_LOAD_FIRST', [missingPackages.join(', ')]);
        }

        const removeBlockedReason = usedBy.length > 0 ? this.language.getLabelFormatted('LBL_PACKAGE_REASON_REQUIRED_BY', [usedBy.join(', ')]) : null;

        return {package: pkg, state, requirements, usedBy, loadBlockedReason, removeBlockedReason};
    }

    /**
     * the packages and capabilities a package requires, with whether each is met
     * @param pkg
     * @param packagesByKey
     */
    private buildRequirements(pkg: PackageLoaderPackageI, packagesByKey: Map<string, PackageLoaderPackageI>): PackageLoaderRequirementI[] {
        const packageRequirements: PackageLoaderRequirementI[] = this.splitKeys(pkg.packages).map(key => ({
            kind: 'package',
            key,
            label: packagesByKey.get(key)?.name ?? key,
            isMet: !!packagesByKey.get(key)?.installed
        }));
        const extensionRequirements: PackageLoaderRequirementI[] = this.splitKeys(pkg.extensions).map(key => {
            const isMet = !!this.configurationService.checkCapability(key);
            return {
                kind: 'extension',
                key,
                label: this.language.getLabelFormatted(isMet ? 'LBL_PACKAGE_EXTENSION' : 'LBL_PACKAGE_EXTENSION_INACTIVE', [key]),
                isMet
            };
        });
        return [...packageRequirements, ...extensionRequirements];
    }

    /**
     * why a package that is not loaded cannot be loaded at all, following the packages it requires; null when nothing blocks it
     * @param pkg
     * @param packagesByKey
     * @param visited
     */
    private findBlocker(pkg: PackageLoaderPackageI, packagesByKey: Map<string, PackageLoaderPackageI>, visited: Set<string>): string | null {
        visited.add(pkg.package);

        const inactiveExtension = this.splitKeys(pkg.extensions).find(key => !this.configurationService.checkCapability(key));
        if (inactiveExtension) return this.language.getLabelFormatted('LBL_PACKAGE_REASON_EXTENSION', [inactiveExtension]);

        for (const key of this.splitKeys(pkg.packages)) {
            const requiredPackage = packagesByKey.get(key);
            if (!requiredPackage) return this.language.getLabelFormatted('LBL_PACKAGE_REASON_MISSING', [key]);
            if (requiredPackage.installed || visited.has(key)) continue;

            const blocker = this.findBlocker(requiredPackage, packagesByKey, visited);
            if (blocker) return blocker;
        }

        return null;
    }
}
