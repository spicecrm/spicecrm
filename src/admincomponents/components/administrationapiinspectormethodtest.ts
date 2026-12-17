import {AfterViewInit, Component, ViewChild, ViewContainerRef, ChangeDetectionStrategy} from '@angular/core';
import {backend} from '../../services/backend.service';
import {libloader} from '../../services/libloader.service';
import {administrationapiinspectorService} from "../services/administrationapiinspector.service";

declare var js_beautify: any;

@Component({
    selector: 'administration-api-inspector-method-test',
    templateUrl: '../templates/administrationapiinspectormethodtest.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class AdministrationApiInspectorMethodTest implements AfterViewInit {

    /**
     * reference to the modal content
     *
     * @private
     */
    @ViewChild('modalcontent', {read: ViewContainerRef, static: true}) public modalcontent: ViewContainerRef;

    /**
     * reference to the table to calculate the height
     *
     * @private
     */
    @ViewChild('tabcontent', {read: ViewContainerRef, static: true}) public tabcontent: ViewContainerRef;

    /**
     * reference to the modal itself
     *
     * @private
     */
    public self: any;

    /**
     * the api endpoint as passed in fromt he test button
     */
    public apiMethod: any;

    /**
     * the active selected tab
     *
     * @private
     */
    public activetab: 'parameters' | 'request' | 'response' = 'parameters';

    /**
     * set to true when we are executing a test
     *
     * @private
     */
    public executing: boolean = false;

    /**
     * content for the tab to ensure proper scrolling
     * @private
     */
    public tabHeigth: number;

    /**
     * the response from the call
     *
     * @private
     */
    public response: any;

    /**
     * the parameter Collector passed to the paramaters component
     *
     * @private
     */
    public parameterCollector: any = {};

    /**
     * set to true to use the raw body
     */
    public _useRawBody: boolean = false;

    /**
     * the body
     */
    public body: string = '';

    constructor(
        public backend: backend,
        public libloader: libloader,
        public apiInspector: administrationapiinspectorService
    ) {
        this.libloader.loadLib('jsonbeautify');
    }

    /**
     * calculate the proper height for the table
     */
    public ngAfterViewInit() {
        let modalrect = this.modalcontent.element.nativeElement.getBoundingClientRect();
        let tabrect = this.tabcontent.element.nativeElement.getBoundingClientRect();
        this.tabHeigth = modalrect.height - tabrect.top + modalrect.top;
    }

    /**
     * returns the tab style for the proper height
     */
    get tabStyle() {
        return {
            height: this.tabHeigth + 'px'
        };
    }

    /**
     * executethe test with the defined parameters
     *
     * @private
     */
    public test() {
        this.executing = true;
        this.response = undefined;
        this.activetab = 'response';
        switch (this.apiMethod.method) {
            case 'get':
                this.backend.getRequest(this.buildRoute(), this.buildParams()).subscribe({
                    next: (res) => {
                        this.response = js_beautify(JSON.stringify(res));
                        this.executing = false;
                    },
                    error: (err) => {
                        this.response = js_beautify(JSON.stringify(err));
                    }
                });
                break;
            case 'post':
                this.backend.postRequest(this.buildRoute(), this.buildParams(), this.useRawBody ? JSON.parse(this.body) : this.buildBody()).subscribe({
                    next: (res) => {
                        this.response = js_beautify(JSON.stringify(res));
                        this.executing = false;
                    },
                    error: (err) => {
                        this.response = js_beautify(JSON.stringify(err));
                    }
                });
                break;
            case 'put':
                this.backend.putRequest(this.buildRoute(), this.buildParams(), this.useRawBody ? JSON.parse(this.body) : this.buildBody()).subscribe({
                    next: (res) => {
                        this.response = js_beautify(JSON.stringify(res));
                        this.executing = false;
                    },
                    error: (err) => {
                        this.response = js_beautify(JSON.stringify(err));
                    }
                });
                break;
            case 'delete':
                this.backend.deleteRequest(this.buildRoute(), this.buildParams()).subscribe({
                    next: (res) => {
                        this.response = js_beautify(JSON.stringify(res));
                        this.executing = false;
                    },
                    error: (err) => {
                        this.response = js_beautify(JSON.stringify(err));
                    }
                });
                break;
        }
    }

    /**
     * ToDo: check that all path parameters and all otherwise required paramaters are in teh collector set
     *
     * @private
     */
    public checkParameters() {
        return true;
    }

    /**
     * parses the route and replaces all path parameters
     *
     * @private
     */
    public buildRoute() {
        let parsedRoute = this.apiMethod.route.substring(1);
        let pathParameters = this.apiInspector.getMethodParameters(this.apiMethod.route, this.apiMethod.method, 'path');
        for (let pathParameter of pathParameters) {
            parsedRoute = parsedRoute.replace(`{${pathParameter.name}}`, this.parameterCollector[pathParameter.name]);
        }
        return parsedRoute;
    }

    /**
     * buidls the body from teh parameters
     *
     * @private
     */
    public buildParams() {
        let params: any = {};
        let requestParameters = this.apiInspector.getMethodParameters(this.apiMethod.route, this.apiMethod.method, 'query');
        for (let requestParameter of requestParameters) {
            params[requestParameter.name] = this.parameterCollector[requestParameter.name];
        }
        return params;
    }


    get useRawBody(){
        return this._useRawBody;
    }

    set useRawBody(value){
        this._useRawBody = value;
        if(value){
            this.body = JSON.stringify(this.buildBody());
        }
    }

    /**
     * buidls the body from teh parameters
     *
     * @private
     */
    public buildBody() {
        let body: any = {};
        let bodyParameters = this.apiInspector.getMethodParameters(this.apiMethod.route, this.apiMethod.method, 'body');
        for (let bodyParameter of bodyParameters) {
            let bodyParamValue = this.parameterCollector[bodyParameter.name];
            // json decode to match array or object
            if (bodyParameter.type && (bodyParameter.type == 'array' || bodyParameter.type == 'object')) {
                try {
                    let inputData = JSON.parse(this.parameterCollector[bodyParameter.name]);
                    if (inputData) {
                        bodyParamValue = inputData;
                    }
                } catch (e) {
                    // do nothing
                }
            }
            body[bodyParameter.name] = bodyParamValue;
        }
        return body;
    }

    public close() {
        this.self.destroy();
    }
}
