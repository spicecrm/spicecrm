/**
 * @module SpiceImporterModule
 */
import {Component, EventEmitter, Output, ChangeDetectionStrategy} from '@angular/core';
import {toast} from '../../../services/toast.service';
import {language} from '../../../services/language.service';
import {SpiceImporterService} from '../services/spiceimporter.service';
import {backend} from "../../../services/backend.service";
import {InputRadioOptionI} from "../../../systemcomponents/interfaces/systemcomponents.interfaces";
import {model} from "../../../services/model.service";

/**
 * Render a file selection and preview for the import
 */
@Component({
    selector: 'spice-importer-select',
    templateUrl: '../templates/spiceimporterselect.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class SpiceImporterSelect {
    /**
     * holds the template name change emitter
     */
    @Output() public templateNameSet = new EventEmitter<any>();
    /**
     * holds the import action change emitter
     */
    @Output() public importActionSet = new EventEmitter<any>();
    /**
     * true if the file preview is loading
     * @private
     */
    public isLoading: boolean = false;

    public selectedClassMethods: string[] = [];

    public selectedClass: {id: string, name: string};
    /**
     * holds enclosure options
     * @private
     */
    public enclosureOptions: InputRadioOptionI[] = [];


    /**
     * holds delimiter options
     * @private
     */
    public delimiterOptions: InputRadioOptionI[] = [];

    constructor(
        public spiceImport: SpiceImporterService,
        public toast: toast,
        public backend: backend,
        public language: language
    ) {
        this.delimiterOptions = this.language.getFieldDisplayOptions('SpiceImports', 'csv_delimiter', true, true).map(o => {
            return {
                value: o.value,
                label: o.display
            }
        });
        this.enclosureOptions = this.language.getFieldDisplayOptions('SpiceImports', 'csv_enclosure', true, true).map(o => {
            return {
                value: o.value,
                label: o.display
            }
        });
    }

    /**
     * @return template name
     */
    get templateName() {
        return this.spiceImport.templateName;
    }

    /**
     * set template name
     * @param name
     */
    set templateName(name) {
        this.spiceImport.templateName = name;
        this.templateNameSet.emit(name);
    }

    /**
     * @return import action
     */
    get importAction() {
        return this.spiceImport.importAction;
    }

    /**
     * set import action
     * @param action
     */
    set importAction(action) {
        this.spiceImport.importAction = action;
        this.importActionSet.emit(action);
        this.spiceImport.idField = '';
        this.templateName = undefined;
        this.resetOptions();
        this.spiceImport.resetSettings();
    }
    /**
     * @return import template action
     */
    get importTemplateAction() {
        return this.spiceImport.importTemplateAction;
    }

    /**
     * set import template action
     * @param action
     */
    set importTemplateAction(action) {
        this.spiceImport.importTemplateAction = action;

        if (action != 'choose') {
            this.spiceImport.resetSettings();
        }
    }

    set separator(s){
        this.spiceImport.separator = s;

        if(this.spiceImport.file) this.doLoadPreview()
    }

    get separator(){
        return this.spiceImport.separator;
    }

    set enclosure(e){
        this.spiceImport.enclosure = e;

        if(this.spiceImport.file) this.doLoadPreview()
    }

    get enclosure(){
        return this.spiceImport.enclosure;
    }

    /**
     * reset select options
     * @private
     */
    public resetOptions() {
        this.spiceImport.importDuplicateAction = 'ignore';
        this.spiceImport.importTemplateAction = 'none';
        this.spiceImport.idFieldAction = 'auto';
    }

    /**
     * set save import data
     * @param event
     * @private
     */
    public setSavedImport(event) {
        this.spiceImport.setSavedImport(event.target.value);
        if(this.spiceImport._selectedMethod){
            let classMethod = this.spiceImport._selectedMethod.split('->');
            this.getClassMethods(classMethod[0]);
            this.selectedClass = {id: this.spiceImport._selectedMethod , name: classMethod[0]};
        }
    }

    /**
     * clear file data
     * @private
     */
    public clearFile() {
        this.spiceImport.file = undefined;

        this.spiceImport.fileHeader = [];
        this.spiceImport.fileData = undefined;
        this.spiceImport.fileRows = '';
        this.spiceImport.fileTooBig = false;

        this.spiceImport.resetSettings();
    }

    /**
     * load file preview after upload
     * @param file
     * @private
     */
    public loadFilePreview(file: { file_name: string, file_mime_type: string, file_md5?: string, file_size?: string, remove: () => void }) {

        let fileType = file.file_name.toLowerCase();

        this.spiceImport.file = file;

        // if (!file.file_mime_type.toLowerCase().includes('excel')) { // commented out since issues with file_mime_type in multiple browsers
        if (!fileType.endsWith('.csv')) {
            this.toast.sendToast(this.language.getLabel('MSG_ONLY_CSV_ALLOWED'), 'error');
            return file.remove();
        }

        this.doLoadPreview();
    }

    private doLoadPreview(){
        this.isLoading = true;

        const params = {
            file_md5: this.spiceImport.file.file_md5,
            enclosure: this.spiceImport.enclosure,
            separator: this.spiceImport.separator
        };
        this.backend.getRequest('module/SpiceImports/filepreview', params).subscribe({
            next: (res) => {

                this.isLoading = false;

                this.spiceImport.fileHeader = res.fileHeader;
                this.spiceImport.fileData = res.fileData;
                this.spiceImport.fileRows = res.fileRows;
                this.spiceImport.fileTooBig = res.fileTooBig;

                if (res.fileTooBig) {
                    this.toast.sendToast(this.language.getLabel('MSG_FILE_ROWS_TOO_LARGE'), 'warning', '', false);
                }
            }, error: () => {
                this.isLoading = false;
                this.toast.sendToast(this.language.getLabel('ERR_CANT_READ_FILE_DATA'), 'error', '', false);
                this.spiceImport.file.remove();
            }
        });
    }

    /**
     * checks whether the class is valid and if public methods exist
     */
    public getClassMethods(className: string) {
        this.backend.getRequest('system/checkclass/' + btoa(className)).subscribe(res => {
            this.selectedClassMethods = res.methods;
        });
    }
}
