import {Component, ComponentRef, OnInit, ChangeDetectionStrategy} from '@angular/core';
import {backend} from "../../services/backend.service";
import {modal} from "../../services/modal.service";
import {ModalComponentI} from "../../objectcomponents/interfaces/objectcomponents.interfaces";

@Component({
    selector: 'git-log-modal',
    templateUrl: '../templates/gitlogmodal.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class GitLogModal implements ModalComponentI, OnInit {

    /**
     * reference of the modal wrapper, set by the modal service when opened
     */
    public self: ComponentRef<GitLogModal>;

    /**
     * the last git log entries
     */
    public log: {request_date: string, user_name: string, git_command: string}[] = [];

    /**
     * true while the log is being loaded, hides the modal so it is not shown empty behind the loading modal
     */
    public loading: boolean = true;

    constructor(public backend: backend, public modal: modal) {
    }

    public ngOnInit() {
        let loadingModal = this.modal.await('LBL_LOADING');
        this.backend.postRequest(`admin/git/log`, null).subscribe({
            next: (res: any) => {
                this.log = res.log;
                this.loading = false;
                loadingModal.emit(true);
            },
            error: () => {
                this.loading = false;
                loadingModal.emit(true);
            }
        });
    }

    /**
     * close the modal
     */
    public close() {
        this.self.destroy();
    }
}
