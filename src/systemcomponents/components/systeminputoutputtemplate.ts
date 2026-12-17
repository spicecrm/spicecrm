/**
 * @module SystemComponents
 */
import {Component, effect, inject, input, signal, WritableSignal} from '@angular/core';
import {backend} from '../../services/backend.service';
import {ngModelProvider, SystemInputGeneric} from './systeminputgeneric';

/**
 * ngModel two way binding component - picks one of the output templates of a module
 *
 * The value is the template's name rather than its id, because what holds it is usually a piece
 * of configuration that travels between installations: the same template carries a different id
 * in each of them and the same name in all of them. Something holding a template per record uses
 * a relate field instead; this is for configuration.
 */
@Component({
    selector: 'system-input-output-template',
    templateUrl: '../templates/systeminputoutputtemplate.html',
    providers: [ngModelProvider(SystemInputOutputTemplate)],
    standalone: false
})
export class SystemInputOutputTemplate extends SystemInputGeneric<string> {

    /**
     * the module whose templates are offered
     */
    public module = input<string>('');

    /**
     * the templates of that module, empty until they have been read
     */
    public templates: WritableSignal<{ id: string, name: string }[]> =
        signal<{ id: string, name: string }[]>([]);

    /**
     * reads the templates of the module
     */
    private backend = inject(backend);

    /**
     * the module the templates were last read for, so the same one is not read twice
     */
    private readFor: string = null;

    /**
     * reads the templates again whenever another module is named
     */
    private readOnModule = effect(() => {
        const module = this.module();

        if (module == this.readFor) return;

        this.readFor = module;
        this.templates.set([]);

        if (module) this.read(module);
    });

    /**
     * reads the templates of one module
     * @param module
     */
    private read(module: string): void {
        this.backend.getRequest(`module/OutputTemplates/formodule/${module}`).subscribe({
            next: (templates: { id: string, name: string }[]) =>
                this.templates.set(Array.isArray(templates) ? templates : []),
            error: () => this.templates.set([])
        });
    }
}
