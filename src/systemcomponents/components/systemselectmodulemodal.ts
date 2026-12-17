import {Component, ComponentRef, computed, inject, model, OnDestroy, signal} from '@angular/core';
import {ModalComponentI} from "../../objectcomponents/interfaces/objectcomponents.interfaces";
import {Subject} from "rxjs";
import {language} from "../../services/language.service";
import {metadata} from "../../services/metadata.service";

/**
 * modal to pick one module from a list, sorted by display name, with a search; invisible modules are only listed on request
 */
@Component({
    selector: 'system-select-module-modal',
    templateUrl: '../templates/systemselectmodulemodal.html',
    standalone: false
})

export class SystemSelectModuleModal implements ModalComponentI, OnDestroy {
    /**
     * emit the selected module when
     */
    public module$ = new Subject<string>();
    /**
     * reference of this component to be destroyed
     */
    public self: ComponentRef<this>;
    /**
     * the search term filtering modules by their display name
     */
    public searchTerm = model<string>('');
    /**
     * whether modules that are set invisible in sysmodules are listed too
     */
    public showInvisible = signal<boolean>(false);

    /**
     * the modules to be selected
     */
    private availableModules = signal<string[]>([]);

    /**
     * resolves the display names of the modules
     */
    private language = inject(language);

    /**
     * the module definitions with their visible flag
     */
    private metadata = inject(metadata);

    /**
     * the modules to be selected
     * @param modules
     */
    public set modules(modules: string[]) {
        this.availableModules.set(modules ?? []);
    }

    /**
     * the modules to be selected
     */
    public get modules(): string[] {
        return this.availableModules();
    }

    /**
     * the modules matching the search term and the visibility filter, sorted by display name
     */
    public filteredModules = computed(() => {
        const term = this.searchTerm().trim().toLowerCase();
        const showInvisible = this.showInvisible();

        return this.availableModules()
            .filter(module => showInvisible || this.metadata.moduleDefs[module]?.visible)
            .filter(module => !term || module.toLowerCase().includes(term) || this.language.getModuleName(module).toLowerCase().includes(term))
            .sort((a, b) => this.language.getModuleName(a).localeCompare(this.language.getModuleName(b)));
    });

    /**
     * close the modal and emit false
     */
    public close() {
        this.module$.complete();
        this.self.destroy();
    }

    /**
     * emit the selected module and close the modal
     * @param module
     */
    public save(module) {
        this.module$.next(module);
        this.module$.complete();
        this.self.destroy();
    }

    /**
     * complete the selection stream
     */
    public ngOnDestroy() {
        this.module$.complete();
    }
}
