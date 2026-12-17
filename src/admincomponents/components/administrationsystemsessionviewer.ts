/**
 * @module AdminComponentsModule
 */
import {Component, ChangeDetectionStrategy} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {modal} from '../../services/modal.service';
import {backend} from '../../services/backend.service';
import {toast} from '../../services/toast.service';
import {helper} from "../../services/helper.service";

@Component({
    selector: 'administration-system-session-viewer',
    templateUrl: '../templates/administrationsystemsessionviewer.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class AdministrationSystemSessionViewer {

    /**
     * defines if the sessions have been loaded
     *
     * otherwise a spinner is rendered for the user
     */
    public loaded: boolean = false;

    /**
     * holds the active sessions
     */
    public sessions: any = [];

    /**
     * holds an error message if loading the sessions failed, e.g. because no custom session
     * handler is configured
     */
    public errorMessage: string = '';

    constructor(
        public metadata: metadata,
        public language: language,
        public backend: backend,
        public modal: modal,
        public toast: toast,
        public helper: helper
    ) {
        this.loadSessions();
    }

    /**
     * format a number in human readable size
     *
     * @param size the size to be formatted
     */
    public humanReadableSize(size) {
        return this.helper.humanFileSize(size);
    }

    get totalsize() {
        let totalsize = 0;
        this.sessions.forEach(s => totalsize += s.size);
        return totalsize;
    }

    /**
     * loads the active sessions from the backend
     */
    public loadSessions() {
        this.loaded = false;
        this.errorMessage = '';
        this.backend.getRequest('admin/spicesession/sessions').subscribe({
            next: (sessions) => {
                this.sessions = sessions;
                this.loaded = true;
            },
            error: (err) => {
                this.errorMessage = err.error?.error?.message || 'Error loading sessions.';
                this.loaded = true;
            }
        });
    }

    /**
     * reloads
     */
    public refresh() {
        this.loadSessions();
    }

    public getSession(id) {
        let session = this.sessions.find(s => s.id == id);
        let loadingModal = this.modal.await('LBL_LOADING');
        this.backend.getRequest(`admin/spicesession/session/${id}`).subscribe({
            next: (res) => {
                loadingModal.emit(true);
                this.modal.openModal('AdministrationSystemSessionViewerDetails').subscribe({
                    next: (modalRef) => {
                        modalRef.instance.sessionHash = id;
                        modalRef.instance.sessionData = res.content;
                        modalRef.instance.isCurrent = !!session?.isCurrent;
                        modalRef.instance.deleteitem.subscribe({
                            next: (del) => {
                                if (del) this.deleteSession(id);
                            }
                        })
                    },
                    error: () => {
                        loadingModal.emit(true);
                    }
                })
            },
            error: (err) => {
                loadingModal.emit(true);
                this.toast.sendToast(err.error?.error?.message || 'Error loading session.', 'error');
            }
        })
    }

    public deleteSession(id) {
        // guards against deleting the session the current request/user is logged in with; the
        // delete button is disabled for this case already, so this only catches the details modal path
        if (this.sessions.find(s => s.id == id)?.isCurrent) {
            this.toast.sendToast(this.language.getLabel('LBL_CANNOT_DELETE_CURRENT_SESSION'), 'error');
            return;
        }

        this.modal.confirm('MSG_DELETE_RECORD', 'MSG_DELETE_RECORD').subscribe({
            next: (res) => {
                if (res) {
                    this.backend.deleteRequest(`admin/spicesession/session/${id}`).subscribe({
                        next: (res) => {
                            let i = this.sessions.findIndex(s => s.id == id);
                            if (i >= 0) this.sessions.splice(i, 1);
                        },
                        error: (err) => {
                            this.toast.sendToast(err.error?.error?.message || 'Error deleting session.', 'error');
                        }
                    })
                }
            }
        })
    }
}
