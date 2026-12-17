/**
 * @module ModuleACL
 */
import {Component, inject, OnInit, ChangeDetectionStrategy} from "@angular/core";
import {language} from "../../../services/language.service";
import {backend} from "../../../services/backend.service";
import {toast} from "../../../services/toast.service";
import {metadata} from "../../../services/metadata.service";
import {modal} from "../../../services/modal.service";
import {model} from "../../../services/model.service";
import {session} from "../../../services/session.service";
import {relatedmodels} from "../../../services/relatedmodels.service";

/**
 * @ignore
 */
declare var _: any;

/**
 * rendered as part of the user profile to display the profiles assigned to the user
 */
@Component({
    selector: 'acl-user-profiles',
    templateUrl: "../templates/acluserprofiles.html",
    providers: [relatedmodels],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ACLUserProfiles implements OnInit{

    /**
     * the array with the profiles for the user
     */
    public userProfiles: any[] = [];

    /**
     * the id of the currently selected profile
     */
    public selectedProfileId: string = '';

    /**
     * the objects for the selected profile
     */
    public profileObjects: any[] = []

    /**
     * enable adding new profiles
     */
    public enableAdd: boolean = false;

    /**
     * true when the panel is rendered at all, requires view access on the profiles
     */
    public canView: boolean = false;

    /**
     * true when profiles may be added, requires the enableAdd flag plus edit access on the displayed user and list access on the profiles
     */
    public canAdd: boolean = false;

    /**
     * true when assigned profiles may be unlinked, requires the enableAdd flag plus edit access on the displayed user
     */
    public canUnlink: boolean = false;

    public backend = inject(backend);
    public toast = inject(toast);
    public modal = inject(modal);
    public model = inject(model);
    public session = inject(session);
    public language = inject(language);
    public relatedmodels = inject(relatedmodels);
    public metadata = inject(metadata);

    public ngOnInit() {
        this.canView = this.metadata.checkModuleAcl('SpiceACLProfiles', 'view');

        // adding a profile writes on the displayed user, so it also requires the profiles to be accessible
        this.canAdd = this.enableAdd && this.model.checkAccess('edit') && this.metadata.checkModuleAcl('SpiceACLProfiles', 'list');

        this.canUnlink = this.enableAdd && this.model.checkAccess('edit');

        if (!this.canView) return;

        // set the basic params
        this.relatedmodels.module = this.model.module;
        this.relatedmodels.id = this.model.id;

        // pass in the model
        this.relatedmodels.model = this.model;

        // set the related model
        this.relatedmodels.relatedModule = 'SpiceACLProfiles'

        // get the profiles
        this.getUserProfiles();
    }

    public getUserProfiles(){
        // load the profiles for the user
        this.backend.getRequest("module/Users/" + this.model.id + "/related/spiceaclprofiles").subscribe(res => {
            this.userProfiles = res;
        });
    }

    public selectProfile(profileid) {
        if (this.selectedProfileId != profileid) {
            this.selectedProfileId = profileid;
            this.profileObjects = [];
            this.backend.getRequest("module/SpiceACLProfiles/" + profileid + "/related/spiceaclobjects").subscribe(res => {
                this.profileObjects = res;
            });
        }
    }

    /**
     * render a modal to select profiles
     */
    public selectNewProfiles(){
        this.modal.openModal('ObjectModalModuleLookup').subscribe(selectModal => {
            selectModal.instance.module = 'SpiceACLProfiles';
            selectModal.instance.multiselect = true;

            selectModal.instance.selectedItems.subscribe(items => {
                this.addProfiles(items);
            });
        });
    }

    /**
     * add profiles
     *
     * @param items
     */
    public addProfiles(items){
        this.relatedmodels.addItems(items).subscribe({
            next: () => {
                this.getUserProfiles();
            }
        });
    }

    /**
     * delete the profiles
     *
     * @param id
     */
    public deleteProfile(id){
        this.modal.prompt('confirm', 'MSG_DELETE_CONFIRM', 'LBL_DELETE_RECORD').subscribe({
            next: (a) => {
                if(a){
                    this.relatedmodels.deleteItem(id);
                    let index = this.userProfiles.findIndex(p => p.id == id);
                    this.userProfiles.splice(index, 1);

                    if(this.selectedProfileId == id) {
                        this.selectedProfileId = undefined;
                        this.profileObjects = [];
                    }
                }
            }
        })
    }

}
