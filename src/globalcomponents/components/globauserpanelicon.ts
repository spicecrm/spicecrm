/**
 * @module GlobalComponents
 */
import {Component, ChangeDetectionStrategy} from "@angular/core";
import {session} from "../../services/session.service";
import {backend} from "../../services/backend.service";
import {modal} from "../../services/modal.service";
import {navigation} from "../../services/navigation.service";

/**
 * displays the gluoab user panel icon that also allows editing of the image by the user
 */
@Component({
    selector: "global-user-panel-icon",
    templateUrl: "../templates/globaluserpanelicon.html",
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class GlobaUserPanelIcon {

    /**
     * transition if the edit icon is shown
     */
   public showEdit: boolean = false;

    constructor(
       public session: session,
       public modalservice: modal,
       public backend: backend,
       public navgiation: navigation
    ) {

    }

    /**
     * renders the upload modal to allow the user to change the image
     */
   public changeImage() {
        this.modalservice.openModal("SystemUploadImage").subscribe(componentref => {
            componentref.instance.cropheight = 300;
            componentref.instance.cropwidth = 300;
            componentref.instance.croptype = 'square';
            componentref.instance.imagedata.subscribe(image => {
                if (image !== false) {
                    // make a backup of the image, set it to emtpy and if case call fails set back the saved image
                    let imagebackup = this.session.authData.user.user_image;
                    this.session.authData.user.user_image = '';
                    this.backend.postRequest('module/Users/' + this.session.authData.userId + '/image', {}, {imagedata: image}).subscribe(
                        response => {
                            this.session.authData.user.user_image = image;

                            // check if we have a parent
                            if(this.session.authData.parent){
                                this.session.authData.parent.image = image;

                                // check if we have the model regitsered
                                let models = this.navgiation.modelregister.filter(m => m.model.module == this.session.authData.parent_type && m.model.id == this.session.authData.parent_id && !m.model.isEditing);
                                for (let model of models) {
                                    model.model.setField('image', image);
                                    model.model.data$.next(model.model.data);
                                }
                            }

                        },
                        error => {
                            this.session.authData.user.user_image = imagebackup;
                        });
                }
            });
        });
    }

    /**
     * returns the style with the opacity for the layover
     */
    get editstyle() {
        return {
            opacity: this.showEdit ? 1 : 0
        };
    }

    /**
     * returns the userimage from the session if the user has one maintained
     */
    get userimage() {
        return this.session.authData.parent?.image ?? this.session.authData.user.user_image;
    }

    /**
     * registers the mouse enter and sets the edit show to true
     */
   public onMouseEnter() {
        this.showEdit = true;
    }

    /**
     * registers the mouse leave and sets the edit show to false
     */
   public onMouseLeave() {
        this.showEdit = false;
    }
}
