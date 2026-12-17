/**
 * @module services
 */
import {inject, Injectable, signal, WritableSignal} from '@angular/core';
import {HttpClient} from "@angular/common/http";
import {Subject, Observable, of, throwError} from 'rxjs';
import {catchError, finalize, map, switchMap, take, tap} from 'rxjs/operators';

import {configurationService} from './configuration.service';
import {session} from './session.service';
import {language} from './language.service';
import {broadcast} from './broadcast.service';
import {StoreService} from "./store.service";
import {backend} from "./backend.service";
import {modal} from './modal.service';
import {toast} from './toast.service';

@Injectable({
    providedIn: 'root'
})
export class loader {
    public module: string = '';
    public id: string = '';
    public data: any = {};
    public loaderHandler: Subject<string> = new Subject<string>();
    public loadComplete: Subject<boolean>;
    public start: any = '';
    public counterCompleted = 0;
    /**
     * the load progress in percent, capped at 100
     */
    public progress: WritableSignal<number> = signal(0);
    /**
     * the display name of the currently active load task
     */
    public activeLoader: WritableSignal<string> = signal('');
    public loadPhase: string = 'system';

    public loadElements: any = {
        system: [
            {
                name: 'getSessionSysinfo',
                display: 'System',
                status: 'initial',
                sequence: 30,
                action: (loader) => {
                    loader.configuration.loadSessionSysinfo(loader.loaderHandler);
                }
            },
            {
                name: 'getLanguage',
                display: 'Language',
                status: 'initial',
                sequence: 35,
                action: (loader) => {
                    loader.language.getLanguage(loader.loaderHandler);
                }
            }
        ],
        primary: [],
        secondary: []
    };

    private storeDBName = 'loaddata';

    /**
     * broadcast message type that resets the server cache and reloads all load tasks, e.g. after the AI assistant changed configuration
     */
    public static readonly RESET_AND_RELOAD_MESSAGE = 'loader.resetandreload';

    /**
     * the modal service for the waiting and the reload modal
     */
    private modal = inject(modal);

    /**
     * the toast service for the outcome of a reload
     */
    private toast = inject(toast);

    constructor(
        public http: HttpClient,
        public broadcast: broadcast,
        public configuration: configurationService,
        public session: session,
        public language: language,
        public backend: backend,
        private storeService: StoreService
    ) {
        this.loaderHandler.subscribe(val => this.handleLoaderHandler());

        this.storeService.initializeStores(this.storeDBName, ['loadtaskdata', 'loadtasks'], 'id');

        // subscribe to the broadcast to catch the logout
        this.broadcast.message$.subscribe(message => {
            this.handleLogout(message);
            if (message.messagetype == 'configuration.reloadtaskdata') {
                this.loadTaskItemFromBackendByName(message.messagedata);
            } else if (message.messagetype == loader.RESET_AND_RELOAD_MESSAGE) {
                this.resetAndReload().subscribe();
            }
        });
    }

    /**
     * gets the set tasks from teh backend
     */
    public getLoadTasks(): Observable<boolean> {
        let retSubject = new Subject<boolean>();
        this.storeService.readStoreAll(this.storeDBName, 'loadtasks').then(records => {
            this.processLoadTasks(records, false);
            // resolve the subject to start the loader
            retSubject.next(true);
            retSubject.complete();
        }).catch(() => {
            this.getLoadTasksFromBackend(retSubject);
        })

        return retSubject.asObservable();
    }

    private getLoadTasksFromBackend(retSubject){
        this.http.get(
            this.configuration.getBackendUrl() + "/system/spiceui/core/loadtasks", {headers: this.session.getSessionHeader()}).subscribe(
            (loadtasks: any) => {

                this.processLoadTasks(loadtasks);

                // resolve the subject to start the loader
                retSubject.next(true);
                retSubject.complete();
            }
        );
    }

    private processLoadTasks(loadtasks: any, store: boolean = true){
        // reset the primary tasks
        this.loadElements.primary = [];
        this.loadElements.secondary = [];

        // add the loadtasks to the elements defined as fixed
        for (let loadtask of loadtasks) {
            loadtask.status = 'initial';
            this.loadElements[loadtask.phase].push(loadtask);

            // write to the store
            if(store) this.storeService.writeStore(this.storeDBName, 'loadtasks', {id: loadtask.id, data: loadtask});
        }

        // sort the loader arrays
        this.loadElements.primary.sort((a, b) => {
            return parseInt(a.sequence, 10) > parseInt(b.sequence, 10) ? 1 : -1;
        });

        // sort the loader arrays
        this.loadElements.secondary.sort((a, b) => {
            return parseInt(a.sequence, 10) > parseInt(b.sequence, 10) ? 1 : -1;
        });
    }

    /**
     * clears the db
     *
     * @private
     */
    public clearDB(){
        this.storeService.clearDB(this.storeDBName, ["loadtaskdata", "loadtasks"]);
    }


    /**
     * handle the message broadcast and if messagetype is logout reset the data
     *
     * @param message the message received
     */
    public handleLogout(message) {
        if (message.messagetype == 'logout') {
            this.clearDB();
        }
    }


    /**
     * loads the condfiguration
     *
     * @param refresh - forces a refresh of the config resetting locally stored data
     */
    public load(refresh: boolean = true): Observable<boolean> {
        // set active loadtask to Loadtasks
        this.activeLoader.set('Loadtasks');

        // clean the DBs for the config and also for the languages and config
        if(refresh){
            this.clearDB();
            this.language.clearDB();
            this.configuration.clearDB();
        }

        this.loadComplete = new Subject<boolean>();
        this.getLoadTasks().subscribe(loaded => {
            this.resetLoader();
            this.start = performance.now();
            this.handleLoaderHandler();
        });
        return this.loadComplete.asObservable();
    }

    /**
     * resets the server cache and reloads all load tasks behind the reload modal, toasting the outcome; emits true if the reload succeeded
     */
    public resetAndReload(): Observable<boolean> {
        const loadingModal = this.modal.await('LBL_LOADING');

        return this.backend.deleteRequest('system/cache').pipe(
            tap(() => loadingModal.emit(true)),
            switchMap(isReset => isReset ? this.modal.openModal('GlobalHeaderReloadModal', false) : throwError(() => new Error('cache reset failed'))),
            switchMap(modalRef => this.load().pipe(
                take(1),
                finalize(() => modalRef.instance.self.destroy())
            )),
            map(isLoaded => {
                isLoaded ? this.toast.sendToast('LBL_DATA_RELOADED') : this.toast.sendToast('LBL_ERROR', 'error');
                return !!isLoaded;
            }),
            catchError(() => {
                loadingModal.emit(true);
                this.toast.sendToast('LBL_ERROR', 'error');
                return of(false);
            })
        );
    }

    public reloadPrimary() {
        this.loadComplete = new Subject<boolean>();

        // set the laodphase to primary
        this.loadPhase = 'primary';

        // reset the progress
        this.progress.set(0);
        this.counterCompleted = 0;

        // reset the primary load elements
        for (let loaditem of this.loadElements.primary) {
            loaditem.status = 'initial';
        }

        // start the handler
        this.start = performance.now();
        this.handleLoaderHandler();

        // return the observable
        return this.loadComplete.asObservable();
    }

    public resetLoader() {
        // reset the progress
        this.counterCompleted = 0;
        this.progress.set(0);

        this.loadPhase = 'system';

        for (let loaditem of this.loadElements.system) {
            loaditem.status = 'initial';
        }

        for (let loaditem of this.loadElements.primary) {
            loaditem.status = 'initial';
        }

        for (let loaditem of this.loadElements.secondary) {
            loaditem.status = 'initial';
        }
    }

    public reset() {
        this.counterCompleted = 0;
        this.progress.set(0);

        for (let loaditem of this.loadElements.system) {
            loaditem.status = 'initial';
        }

        for (let loaditem of this.loadElements.primary) {
            loaditem.status = 'initial';
        }

        for (let loaditem of this.loadElements.secondary) {
            loaditem.status = 'initial';
        }
    }


    public setComplete() {
        let t1 = performance.now();
        if (t1 - this.start > 500) {
            this.complete();
        } else {
            setTimeout(() => this.complete(), 500);
        }
    }

    public complete() {
        // emit true
        this.loadComplete.next(true);
        this.loadComplete.complete();
    }

    public handleLoaderHandler() {
        let loadActive = false;

        for (let loadElement of this.loadElements[this.loadPhase]) {
            if (loadElement.status === 'active') {
                loadElement.status = 'completed';
                let p = ++this.counterCompleted / (this.loadElements.primary.length + this.loadElements.system.length) * 100
                this.progress.set(Math.min(p, 100));
            } else if (loadElement.status === 'initial') {
                loadElement.status = 'active';
                if (loadElement.action) {
                    loadElement.action(this);
                } else {
                    this.handleRouteElement(loadElement);
                }
                loadActive = true;
                this.activeLoader.set(loadElement.display);
                break;
            }
        }

        if (loadActive === false && this.loadPhase == 'system') {
            this.loadPhase = 'primary';
            this.handleLoaderHandler();
        } else if (loadActive === false && this.loadPhase == 'primary') {
            // set complete
            this.setComplete();
            // switch to secondary phase
            this.loadPhase = 'secondary';

            // emit that the primary loader completed
            // allowing basic UI initialization if required in any area of the app
            this.broadcast.broadcastMessage('loader.primarycompleted');

            this.handleLoaderHandler();
        }

    }

    public handleRouteElement(loadElement) {
        this.storeService.readStore(this.storeDBName, 'loadtaskdata', loadElement.id).subscribe({
            next: (data) => {
                this.processLoadElementData(loadElement.id, data);
                this.broadcast.broadcastMessage('loader.completed', loadElement.name);
                this.loaderHandler.next(loadElement.name);
            },
            error: () => {
                this.loadRouteElementFromBackend(loadElement);
            }
        });
    }

    /**
     * loads the element from the backend
     *
     * @param loadElement
     * @private
     */
    private loadRouteElementFromBackend(loadElement) {
        let loadroute = loadElement.route ? loadElement.route : '/system/spiceui/core/loadtasks/' + loadElement.id;
        this.http.get(
            this.configuration.getBackendUrl() + loadroute,
            {headers: this.session.getSessionHeader()}
        ).subscribe({
            next: (loadElementResults: any) => {
                // write to the database
                this.storeService.writeStore(this.storeDBName, 'loadtaskdata', {id: loadElement.id, data: loadElementResults});

                // process the load Element Results
                this.processLoadElementData(loadElement.id, loadElementResults);

                this.broadcast.broadcastMessage('loader.completed', loadElement.name);

                this.loaderHandler.next(loadElement.name);
            },
            error: () => {
                this.broadcast.broadcastMessage('loader.completed', loadElement.name);
                this.loaderHandler.next(loadElement.name);
            },
        });
    }

    /**
     * processes the loaded Data
     *
     * @param taskId
     * @param loadElementResults
     * @private
     */
    private processLoadElementData(taskId: string, loadElementResults) {
        for (let loadElementResultKey in loadElementResults) {
            this.configuration.setDataFromStore(taskId, loadElementResultKey, loadElementResults[loadElementResultKey]);
        }
    }

    /**
     * load task item from backend by key and pass it to the configuration service
     * @param key
     */
    public loadTaskItemFromBackendByName(key: string) {

        this.backend.getRequest(`system/spiceui/core/loadtaskitem/${key}`)
            .subscribe({
            next: (data: any) => {
                this.configuration.setData(key, data[key]);
            }
        });
    }
}
