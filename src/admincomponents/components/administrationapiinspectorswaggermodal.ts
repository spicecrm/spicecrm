/**
 * @module AdminComponentsModule
 */
import {ChangeDetectionStrategy, Component, ComponentRef, computed, Signal, signal, WritableSignal} from '@angular/core';

/**
 * modal that displays the generated swagger definition of an api route and offers it for download
 */
@Component({
    selector: 'administration-api-inspector-swagger-modal',
    templateUrl: '../templates/administrationapiinspectorswaggermodal.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class AdministrationAPIInspectorSwaggerModal {

    /**
     * the generated swagger definition in yaml notation
     */
    public swagger: WritableSignal<string> = signal('');

    /**
     * the api route the swagger definition was generated for
     */
    public route: WritableSignal<string> = signal('');

    /**
     * whether the definition is shown as source or rendered as browsable documentation
     */
    public view: WritableSignal<'source' | 'preview'> = signal('source');

    /**
     * the name the swagger definition is downloaded under
     */
    public filename: Signal<string> = computed(() => `swagger_${this.route().replace(/\//g, '_')}.yaml`);

    /**
     * reference to the modal itself
     */
    public self: ComponentRef<this>;

    /**
     * switches between the source and the rendered documentation
     * @param view
     */
    public setView(view: 'source' | 'preview'): void {
        this.view.set(view);
    }

    /**
     * closes the modal
     */
    public close(): void {
        this.self.destroy();
    }

    /**
     * downloads the displayed swagger definition as a yaml file, built in the browser without another backend call
     */
    public download(): void {
        const blob = new Blob([this.swagger()], {type: 'text/yaml'});
        const url = window.URL.createObjectURL(blob);

        const a = document.createElement('a');
        document.body.appendChild(a);
        a.href = url;
        a.download = this.filename();
        a.click();
        a.remove();

        window.URL.revokeObjectURL(url);
    }
}
