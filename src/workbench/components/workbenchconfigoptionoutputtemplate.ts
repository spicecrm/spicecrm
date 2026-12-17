/**
 * @module WorkbenchModule
 */
import {ChangeDetectionStrategy, Component, inject} from '@angular/core';
import {view} from '../../services/view.service';

/**
 * workbench config option that picks one of a module's output templates instead of typing its name
 *
 * Which module's templates to offer is the option's own schema, because the editor around this
 * knows no module: a journey step is configured away from any record, and the component being
 * configured is the only thing that knows what it renders.
 */
@Component({
    selector: 'workbench-config-option-outputtemplate',
    templateUrl: '../templates/workbenchconfigoptionoutputtemplate.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class WorkbenchConfigOptionOutputtemplate {

    /**
     * the option being edited, whose schema names the module whose templates are offered
     */
    public option: { option: string, description: string, schema?: string } =
        {option: '', description: ''};

    /**
     * the configuration being edited, which this writes straight into
     */
    public configValues: Record<string, string> = {};

    /**
     * whether the editor around this is in edit mode
     */
    public view = inject(view);
}
