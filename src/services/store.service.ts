import {Injectable} from '@angular/core';
import {Observable, Subject, throwError} from "rxjs";

@Injectable({
    providedIn: 'root'
})
export class StoreService {

    /**
     * holds the open databases instances
     * @private
     */
    private databases: { [key: string]: IDBDatabase } = {};

    /**
     * open a new indexed db, create the missing object stores and return the opened instance as a promise
     * @param dbName
     * @param storeNames
     * @param primaryKey
     */
    private openDB(dbName: string, storeNames: string[], primaryKey: string): Promise<IDBDatabase> {
        return new Promise((resolve, reject) => {

            if (!indexedDB) return reject('IndexedDB not available');

            const request = indexedDB.open(dbName, 2);

            // the stores can only be created while the versionchange transaction is open
            request.onupgradeneeded = () => {
                storeNames
                    .filter(storeName => !request.result.objectStoreNames.contains(storeName))
                    .forEach(storeName => request.result.createObjectStore(storeName, {keyPath: primaryKey}));
            }

            // fires only after a pending versionchange transaction has completed, so the db is safe to read from here
            request.onsuccess = () => {
                this.databases[dbName] = request.result;
                resolve(request.result);
            }

            request.onerror = () => {
                reject(`IndexedDB error: ${request.error}`)
            };
        });
    }

    /**
     * open or get the saved db connection and then initialize the given stores, resolving false if the db could not be opened
     * @param dbName
     * @param storeNames
     * @param primaryKey
     */
    public initializeStores(dbName: string, storeNames: string[], primaryKey: string): Promise<boolean> {

        if (this.databases[dbName]) return Promise.resolve(true);

        return this.openDB(dbName, storeNames, primaryKey)
            .then(() => true)
            .catch(() => false);
    }

    /**
     * read the data of the store object and emit it as observable
     * @param dbName
     * @param storeName
     * @param id
     */
    public readStore(dbName, storeName, id?): Observable<any> {

        if (!this.databases[dbName]) {
            const error = !indexedDB ? 'no indexedDB Support' : 'Database with the given name does not exist';
            return throwError(() => new Error(error));
        }

        const retSubject = new Subject<any>();
        const transaction = this.databases[dbName].transaction([storeName], "readwrite");
        const objectStore = transaction.objectStore(storeName);
        const request = objectStore.get(id);

        request.onerror = () => retSubject.error(false);

        request.onsuccess = (event) => {
            const data = (event.target as IDBRequest).result?.data;
            if (data) {
                retSubject.next(data);
                retSubject.complete();
            } else {
                retSubject.error(false);
            }
        };

        return retSubject.asObservable();
    }

    /**
     * read store object and emit it as observable
     * @param dbName
     * @param storeName
     */
    public readStoreAll(dbName: string, storeName: string): Promise<any> {
        return new Promise((resolve, reject) => {

            if (!this.databases[dbName]) {
                return reject('no indexedDB Support');
            }

            const transaction = this.databases[dbName].transaction([storeName], "readwrite");
            const objectStore = transaction.objectStore(storeName);
            const request = objectStore.getAll();

            request.onerror = () => reject();

            request.onsuccess = (event) => {
                const records: any[] = (event.target as IDBRequest).result;

                if (records?.length > 0) {
                    resolve(records);
                } else {
                    reject();
                }
            };
        });
    }

    /**
     * writes a data object to the indexed db
     * @param dbName
     * @param storeName
     * @param data
     */
    public writeStore(dbName: string, storeName: string, data) {

        if (!this.databases[dbName]) return;

        this.databases[dbName].transaction([storeName], "readwrite")
            .objectStore(storeName)
            .put(data);
    }

    /**
     * clear the db data
     * @param dbName
     * @param storeNames
     */
    public clearDB(dbName: string, storeNames: string[]) {

        if (!this.databases[dbName]) return;

        const transaction = this.databases[dbName].transaction(storeNames, "readwrite");

        storeNames.forEach(storeName => {
            transaction.objectStore(storeName).clear();
        })
    }

    public clearAllDBs() {
        Object.keys(this.databases).forEach(db => {
            indexedDB.deleteDatabase(db);
        });
    }
}