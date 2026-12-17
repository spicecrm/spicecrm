import {Component, Injector, OnInit, ChangeDetectionStrategy} from '@angular/core';
import {backend} from "../../services/backend.service";
import {toast} from "../../services/toast.service";
import {modal} from "../../services/modal.service";
import {GitPullFromRepositoryLoginModal} from "./gitpullfromrepositoryloginmodal";
import {GitLogModal} from "./gitlogmodal";


@Component({
    selector: 'git-pull-from-repository',
    templateUrl: '../templates/gitpullfromrepository.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class GitPullFromRepository implements OnInit {

    /**
     * log output of the last git pull
     */
    public data: any;

    /**
     * whether git is installed on the server
     */
    public gitInstalled: boolean = true;

    /**
     * whether the backend directory is a git repository
     */
    public isRepository: boolean = true;

    /**
     * the remote url of the repository, rendered as subtitle
     */
    public remote: string = '';

    /**
     * the current branch of the repository, rendered as subtitle
     */
    public branch: string = '';

    constructor(public backend: backend, public toast: toast, public modal: modal, public injector: Injector) {
    }

    public ngOnInit() {
        let loadingModal = this.modal.await('LBL_LOADING');
        this.backend.postRequest(`admin/git/info`, null).subscribe({
            next: (res: any) => {
                this.gitInstalled = res.gitInstalled;
                this.isRepository = res.isRepository;
                this.remote = res.remote;
                this.branch = res.branch;
                loadingModal.emit(true);
            },
            error: (err) => {
                loadingModal.emit(true);
                this.toast.sendToast('LBL_ERROR', 'error', err.error?.error?.message);
            }
        });
    }

    /**
     * opens the login modal, prompting for username/password or a token,
     * then executes the git pull with the credentials returned from the modal
     */
    public openPullModal() {
        this.modal.openStaticModal(GitPullFromRepositoryLoginModal, true, this.injector).subscribe((modalRef) => {
            modalRef.instance.credentials$.subscribe((credentials) => {
                this.pullFromRepository(credentials);
            });
        });
    }

    /**
     * opens a static modal listing the last git log entries
     */
    public openLogModal() {
        this.modal.openStaticModal(GitLogModal, true, this.injector);
    }

    /**
     * runs a git status on the backend directory
     */
    public gitStatus() {
        let loadingModal = this.modal.await('LBL_LOADING');
        this.backend.postRequest(`admin/git/status`, null).subscribe({
            next: (res: any) => {
                this.data = res.output;
                loadingModal.emit(true);
            },
            error: (err) => {
                loadingModal.emit(true);
                this.toast.sendToast('LBL_ERROR', 'error', err.error?.error?.message);
            }
        });
    }

    /**
     * pull from repository
     * @param credentials
     */
    private pullFromRepository(credentials: {username?: string, password?: string, token?: string}) {
        let loadingModal = this.modal.await('LBL_ATTEMPTING_GIT_PULL');
        this.backend.postRequest(`admin/git/pull`, null, credentials).subscribe({
            next: (res: any) => {
                this.data = res.output;
                loadingModal.emit(true);
                this.toast.sendToast('LBL_PULLED_FROM_REPOSITORY', 'success');
            },
            error: (err) => {
                loadingModal.emit(true);
                this.toast.sendToast('LBL_ERROR', 'error', err.error?.error?.message);
            }
        });
    }
}
