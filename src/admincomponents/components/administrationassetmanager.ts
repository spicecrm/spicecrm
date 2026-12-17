/**
 * @module Admin Inspector Module
 */
import {Component, OnInit, Injector, ChangeDetectionStrategy} from '@angular/core';
import {backend} from '../../services/backend.service';
import {toast} from '../../services/toast.service';
import {modal} from '../../services/modal.service';
import {configurationService, RENAMED_STYLING_HOOKS} from '../../services/configuration.service';
import {SLDS_STYLESHEET_ASSET, SldsStylesheet} from '../../services/slds.service';
import {modelutilities} from '../../services/modelutilities.service';
import {CiImageRowI} from '../interfaces/admincomponents.interfaces';
import {ImageSurface} from '../../systemcomponents/interfaces/systemcomponents.interfaces';
import {inject} from '@angular/core';
import {language} from '../../services/language.service';


@Component({
    selector: 'administration-asset-manager',
    templateUrl: '../templates/administrationassetmanager.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})

export class AdministrationAssetManager implements OnInit{

    public assets: any = {
        favicon: null,
        loginimage: null,
        loginimagedark: null,
        headerimage: null,
        headerimagedark: null,
        qrcodeimage: null
    }

    public loadedassets: any;

    /**
     * the image rows rendered in the CI, the dark variant beside the light one it replaces
     */
    public imageRows: CiImageRowI[] = [
        {label: 'LBL_FAVICON', variants: [{assetKey: 'favicon'}]},
        {label: 'LBL_LOGINIMAGE', variants: [{assetKey: 'loginimage', label: 'LBL_LIGHT', surface: ImageSurface.light}, {assetKey: 'loginimagedark', label: 'LBL_DARK', surface: ImageSurface.dark}]},
        {label: 'LBL_HEADERIMAGE', variants: [{assetKey: 'headerimage', label: 'LBL_LIGHT', surface: ImageSurface.light}, {assetKey: 'headerimagedark', label: 'LBL_DARK', surface: ImageSurface.dark}]},
        {label: 'LBL_QRCODEIMAGE', variants: [{assetKey: 'qrcodeimage'}]}
    ];

    /**
     * the surfaces an image variant can be previewed on, for the template
     */
    public surfaces = ImageSurface;

    /**
     * the box style of each image, built once from the dimensions so the template does not rebuild it on every check
     */
    public assetBoxStyles: {[assetKey: string]: {width: string, height: string}} = {};

    /**
     * resolves the labels of the delete prompt
     */
    private language = inject(language);

    /**
     * the SLDS stylesheet the installation renders with
     */
    public sldsstylesheet: string = SldsStylesheet.slds1;

    /**
     * the stylesheets that can be selected
     */
    public sldsstylesheets: string[] = Object.values(SldsStylesheet);

    public cssvars: any = [
        {value: '', csstype: 'color', name: 'color-white'},
        {value: '', csstype: 'color', name: 'color-grey-3'},
        {value: '', csstype: 'color', name: 'color-grey-9'},
        {value: '', csstype: 'color', name: 'color-grey-13'},
        {value: '', csstype: 'color', name: 'brand-background-primary'},
        {value: '', csstype: 'color', name: 'brand-primary'},
        {value: '', csstype: 'color', name: 'brand-primary-active'},
        {value: '', csstype: 'color', name: 'brand-accessible'},
        {value: '', csstype: 'color', name: 'brand-accessible-active'},
        {value: '', csstype: 'color', name: 'brand-header-contrast-cool'},
        {value: '', csstype: 'color', name: 'brand-text-link'},
        {value: '', csstype: 'color', name: 'color-background-inverse'},
        {value: '', csstype: 'color', name: 'color-border-inverse'},
        {value: '', csstype: 'color', name: 'color-background-success'},
        {value: '', csstype: 'color', name: 'color-background-success-dark'},
        {value: '', csstype: 'color', name: 'color-text-link-active'},
        {value: '', csstype: 'color', name: 'color-progressbar_item-completed'},
        {value: '', csstype: 'color', name: 'brand-primary-transparent'},
        {value: '', csstype: 'color', name: 'color-background-alt-inverse'},
        {value: '', csstype: 'color', name: 'color-border-brand'},
        {value: '', csstype: 'color', name: 'slds-c-input-text-color'},
        {value: '', csstype: 'color', name: 'slds-c-input-text-color-focus'},
        {value: '', csstype: 'color', name: 'slds-c-input-color-border'},
        {value: '', csstype: 'color', name: 'slds-c-select-color-border'},
        {value: '', csstype: 'color', name: 'slds-c-button-brand-color-background'},
        {value: '', csstype: 'color', name: 'slds-c-button-neutral-color-background-hover'},
        {value: '', csstype: 'color', name: 'slds-c-button-brand-color-border-hover'},
        {value: '', csstype: 'color', name: 'slds-c-button-brand-color-background-active'},
        {value: '', csstype: 'color', name: 'slds-c-button-brand-color-border-active'},
        {value: '', csstype: 'color', name: 'slds-c-button-brand-color-background-hover'},
        {value: '', csstype: 'string', name: 'sds-c-input-shadow-focus'},
        {value: '', csstype: 'string', name: 'sds-c-textarea-shadow-focus'},
        {value: '', csstype: 'string', name: 'slds-c-select-shadow-focus'},
        {value: '', csstype: 'color', name: 'slds-c-button-text-color-hover'},
        {value: '', csstype: 'color', name: 'sds-c-icon-color-foreground'},
        {value: '', csstype: 'color', name: 'slds-c-slider-track-color-background'},
        {value: '', csstype: 'color', name: 'spice-alert-color-error'},
        {value: '', csstype: 'color', name: 'spice-alert-color-info'},
        {value: '', csstype: 'color', name: 'spice-alert-color-warning'},
        {value: '', csstype: 'color', name: 'spice-alert-color-success'},
        {value: '', csstype: 'color', name: 'spice-alert-color-custom'},
    ]

    /**
     * the chart colors, the palette the charts fall back to as long as none are saved
     */
    public chartcolors: {value: string, loadedvalue?: string, type: string, name: string}[] = [
        {value: '#CA1B1F', type: 'color', name: 'chart_color_1'},
        {value: '#FCB95B', type: 'color', name: 'chart_color_2'},
        {value: '#95AEC5', type: 'color', name: 'chart_color_3'},
        {value: '#7DC37D', type: 'color', name: 'chart_color_4'},
        {value: '#0079BC', type: 'color', name: 'chart_color_5'},
        {value: '#F88962', type: 'color', name: 'chart_color_6'},
        {value: '#34BECD', type: 'color', name: 'chart_color_7'},
        {value: '#6A4C93', type: 'color', name: 'chart_color_8'},
        {value: '#A8C256', type: 'color', name: 'chart_color_9'},
        {value: '#C9538F', type: 'color', name: 'chart_color_10'},
        {value: '#2E8B7A', type: 'color', name: 'chart_color_11'},
        {value: '#8C5E3C', type: 'color', name: 'chart_color_12'},
        {value: '#5B5BA6', type: 'color', name: 'chart_color_13'},
        {value: '#B39DDB', type: 'color', name: 'chart_color_14'},
        {value: '#4F5D75', type: 'color', name: 'chart_color_15'}
    ]

    public qrcodevars: any = [
        {value: '', type: 'color', name: 'background'},
        {value: '', type: 'color', name: 'dotscolor'},
        {value: '', type: 'dotstyle', name: 'dotstype'},
        {value: '', type: 'color', name: 'cornersdotscolor'},
        {value: '', type: 'dotstyle', name: 'cornersdotstype'},
        {value: '', type: 'color', name: 'cornerssquarecolor'},
        {value: '', type: 'dotstyle', name: 'cornerssquaretype'},
        {value: '', type: 'string', name: 'downloadsize'},
        {value: '', type: 'downloadtype', name: 'downloadtype'}
    ]

    private assetdimensions: any = {
        loginimage: {
            cropheight: 300,
            cropwidth: 300,
            croptype: 'square',
            cropresize: false
        },
        loginimagedark: {
            cropheight: 300,
            cropwidth: 300,
            croptype: 'square',
            cropresize: false
        },
        headerimage: {
            cropheight: 50,
            cropwidth: 300,
            croptype: 'square',
            cropresize: false
        },
        headerimagedark: {
            cropheight: 50,
            cropwidth: 300,
            croptype: 'square',
            cropresize: false
        },
        favicon: {
            cropheight: 32,
            cropwidth: 32,
            croptype: 'square',
            cropresize: false
        },
        qrcodeimage: {
            cropheight: 200,
            cropwidth: 200,
            croptype: 'square',
            cropresize: false
        }
    }

    constructor(
        public toast: toast,
        public modal: modal,
        public backend: backend,
        public configuration: configurationService,
        public modelutilities: modelutilities,
        public injector: Injector
    ) {
    }

    /**
     * get the current set colors
     */
    public ngOnInit() {
        for(let c of this.cssvars){
            c.value = getComputedStyle(document.documentElement).getPropertyValue('--'+c.name);
            c.originalvalue = getComputedStyle(document.documentElement).getPropertyValue('--'+c.name);
        }

        this.setAssetBoxStyles();
        this.loadSystemAssets();
    }

    get assetKeys(){
        return Object.keys(this.assets);
    }

    private loadSystemAssets(){
        this.backend.getRequest('system/spiceui/admin/assets').subscribe(assets => {
            this.loadedassets = assets;

            // take over every image that is stored
            for(let assetKey of this.assetKeys){
                let asset = assets.find(a => a.assetkey == assetKey);
                if(asset) this.assets[assetKey] = asset.assetvalue;
            }

            // see if we have a stylesheet set
            let sldsstylesheet = assets.find(a => a.assetkey == SLDS_STYLESHEET_ASSET);
            if(sldsstylesheet){
                this.sldsstylesheet = sldsstylesheet.assetvalue;
            }

            // get the css colors
            let colors = assets.find(a => a.assetkey == 'colors');
            if(colors){
                let c = JSON.parse(colors.assetvalue);
                for(let tc in c){
                    let cssvar = this.cssvars.find(csv => csv.name == tc || RENAMED_STYLING_HOOKS[csv.name] == tc);
                    if(cssvar){
                        cssvar.loadedvalue = c[tc];
                    }
                }
            }

            // get the chart colors
            let chartcolors = assets.find(a => a.assetkey == 'chartcolors');
            if(chartcolors){
                let c = JSON.parse(chartcolors.assetvalue);
                for(let tc in c){
                    let chartcolor = this.chartcolors.find(cc => cc.name == tc);
                    if(chartcolor){
                        chartcolor.value = c[tc];
                        chartcolor.loadedvalue = c[tc];
                    } else {
                        this.chartcolors.push({value: c[tc], loadedvalue: c[tc], type: 'color', name: tc});
                    }
                }
            }

            // get the qrcode vars
            let qrcodevars = assets.find(a => a.assetkey == 'qrcodevars');
            if(qrcodevars){
                let c = JSON.parse(qrcodevars.assetvalue);
                for(let tc in c){
                    let qrcodevar = this.qrcodevars.find(qv => qv.name == tc);
                    if(qrcodevar){
                        qrcodevar.value = c[tc];
                        qrcodevar.loadedvalue = c[tc];
                    }
                }
            }
        })
    }

    /**
     * adds another color to the chart colors, the charts start over at the first one when they render more values than colors are set
     */
    public addChartColor(): void {
        this.chartcolors.push({value: '', type: 'color', name: `chart_color_${this.chartcolors.length + 1}`});
    }

    /**
     * removes the last of the chart colors
     */
    public removeChartColor(): void {
        this.chartcolors.pop();
    }

    public addAsset(assetType, surface?: ImageSurface){
        this.modal.openModal('SystemUploadImage').subscribe(modalref =>{
            modalref.instance.cropheight = this.assetdimensions[assetType].cropheight;
            modalref.instance.cropwidth = this.assetdimensions[assetType].cropwidth;
            modalref.instance.croptype = this.assetdimensions[assetType].croptype;
            modalref.instance.cropresize = this.assetdimensions[assetType].cropresize;
            modalref.setInput('surface', surface);
            modalref.instance.imagedata.subscribe(imagedata => {
                this.assets[assetType] = imagedata;
            })
        })
    }

    public deleteAsset(assetType){
        this.assets[assetType] = undefined
    }

    /**
     * true while the row holds at least one image
     * @param row
     */
    public hasImage(row: CiImageRowI): boolean {
        return row.variants.some(variant => !!this.assets[variant.assetKey]);
    }

    /**
     * removes the image of the row, asking which variant to remove while both a light and a dark one are stored
     * @param row
     */
    public deleteImage(row: CiImageRowI): void {
        let stored = row.variants.filter(variant => !!this.assets[variant.assetKey]);

        if (stored.length < 2) {
            stored.forEach(variant => this.deleteAsset(variant.assetKey));
            return;
        }

        let options = row.variants.map(variant => ({value: variant.assetKey, display: this.language.getLabel(variant.label)}));
        options.push({value: 'all', display: this.language.getLabel('LBL_ALL')});

        this.modal.prompt('input', 'LBL_MAKE_SELECTION', 'LBL_DELETE', 'shade', null, options, 'button').subscribe(answer => {
            if (!answer) return;

            row.variants
                .filter(variant => answer == 'all' || answer == variant.assetKey)
                .forEach(variant => this.deleteAsset(variant.assetKey));
        });
    }

    /**
     * composes a color label fromt eh cvar name
     * @param colorname
     */
    public colorLabel(colorname){
        return 'LBL_TC_' + colorname.toUpperCase().replace(new RegExp('-', 'g'), '_');
    }

    /**
     * builds the box style of every image from the dimensions it is cropped to
     */
    private setAssetBoxStyles(): void {
        for(let assetKey in this.assetdimensions){
            this.assetBoxStyles[assetKey] = {
                width: this.assetdimensions[assetKey].cropwidth + 2 + 'px',
                height: this.assetdimensions[assetKey].cropheight + 2 + 'px'
            };
        }
    }

    public save(){
        // build the body
        let assets: any[] = [];


        for(let assetKey of this.assetKeys){
            let stored = this.loadedassets.find(a => a.assetkey == assetKey);
            assets.push({
                id: stored ? stored.id : this.modelutilities.generateGuid(),
                assetkey: assetKey,
                assetvalue: this.assets[assetKey]
            });
        }

        let ss = this.loadedassets.find(a => a.assetkey == SLDS_STYLESHEET_ASSET);
        assets.push({
            id: ss ? ss.id : this.modelutilities.generateGuid(),
            assetkey: SLDS_STYLESHEET_ASSET,
            assetvalue: this.sldsstylesheet
        });

        // build the css values
        let colors: any = {};
        for(let cssvar of this.cssvars){
            // cssvar.originalvalue ||
            if(cssvar.value != cssvar.loadedvalue){
                colors[cssvar.name] = cssvar.value;
                document.documentElement.style.setProperty('--' + cssvar.name, cssvar.value);
                // cssvar.originalvalue = cssvar.value;
            }
        }

        let lc = this.loadedassets.find(a => a.assetkey == 'colors');
        assets.push({
            id: lc ? lc.id : this.modelutilities.generateGuid(),
            assetkey: 'colors',
            assetvalue: JSON.stringify(colors)
        });

        // build the chartcolors values
        let chartcolors: any = {};
        for(let chartcolor of this.chartcolors){
            chartcolors[chartcolor.name] = chartcolor.value;
        }

        let cc = this.loadedassets.find(a => a.assetkey == 'chartcolors');
        assets.push({
            id: cc ? cc.id : this.modelutilities.generateGuid(),
            assetkey: 'chartcolors',
            assetvalue: JSON.stringify(chartcolors)
        });

        // build the qrcodevars values
        let qrcodevars: any = {};
        for(let qrcodevar of this.qrcodevars){
            qrcodevars[qrcodevar.name] = qrcodevar.value;
        }

        let qv = this.loadedassets.find(a => a.assetkey == 'qrcodevars');
        assets.push({
            id: qv ? qv.id : this.modelutilities.generateGuid(),
            assetkey: 'qrcodevars',
            assetvalue: JSON.stringify(qrcodevars)
        });

        this.backend.postRequest('system/spiceui/admin/assets', {}, assets).subscribe(res => {
            this.configuration.setAssets(res, true);
        })
    }
    public reset(){
        let assets: any[] = [];
        const colors = window._.object(this.cssvars.map(v => v.name), Array.from({length: this.cssvars.length}, () => ''));

        let dc = this.loadedassets.find(a => a.assetkey == 'colors');
        assets.push({
            id: dc ? dc.id : this.modelutilities.generateGuid(),
            assetkey: 'colors',
            assetvalue: JSON.stringify(colors)
        });

        let loginImage = this.loadedassets.find(a => a.assetkey == 'loginimage');
        assets.push({
            id: loginImage.id,
            assetkey: 'loginimage',
            assetvalue: ''
        });

        let headerImage = this.loadedassets.find(a => a.assetkey == 'headerimage');
        assets.push({
            id: headerImage.id,
            assetkey: 'headerimage',
            assetvalue: ''
        });

        let favicon = this.loadedassets.find(a => a.assetkey == 'favicon');
        assets.push({
            id: favicon.id,
            assetkey: 'favicon',
            assetvalue: ''
        });

        this.backend.postRequest('system/spiceui/admin/assets', {}, assets).subscribe(assets => {
            this.assets = assets;
            this.configuration.setAssets(assets, true);
        })
        for(let c of this.cssvars){
            c.value = c.originalvalue
        }
    }
}

