import {Component, ChangeDetectionStrategy, inject, Injector} from '@angular/core';
import {SystemRichTextSourceModal} from "../../systemcomponents/components/systemrichtextsourcemodal";
import {modal} from "../../services/modal.service";

@Component({
    selector: 'workbench-config-option-json',
    templateUrl: '../templates/workbenchconfigoptionjson.html',
    changeDetection: ChangeDetectionStrategy.OnPush,
    standalone: false
})
export class WorkbenchConfigOptionJson {
    /**
     * the config values passed from parent
     */
    public configValues: any = [];
    /**
     * the option passed from parent
     */
    public option: any = {};
    /**
     * reference to the injector service
     * @private
     */
    private injector = inject(Injector);
    /**
     * reference to the modal service
     * @private
     */
    private modal = inject(modal);

    /**
     * open source code edit modal
     */
    public openSourceCodeEditModal() {
        this.modal.openStaticModal(SystemRichTextSourceModal, true, this.injector)
            .subscribe(componentRef => {
                componentRef.instance.sourceCode = this.configValues[this.option.option];
                componentRef.instance.codeLanguage = 'json';
                componentRef.instance.showPreview = false;
                componentRef.instance.sourceCode$.subscribe(sourceCode => {
                    this.configValues[this.option.option] = sourceCode;
                });
            });
    }
}