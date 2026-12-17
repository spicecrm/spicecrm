/**
 * @module SpiceInstallerModule
 */

import { Component, Input, ChangeDetectionStrategy } from '@angular/core';
import {toast} from '../../../services/toast.service';
import { spiceinstaller, stepObject } from "../services/spiceinstaller.service";

/**
 * default ports per database type keyed by the driver extension
 */
const DEFAULT_DB_PORTS: {[extension: string]: string} = {
    mysql: '3306',
    mysqli: '3306',
    pgsql: '5432',
    oci8: '1521'
};

/**
 * db types the installer offers, so a driver the backend happens to report is not offered by accident
 */
const SUPPORTED_DB_TYPES: string[] = ['mysql', 'mysqli', 'pgsql', 'oci8'];

@Component({
    selector: 'spice-installer-database',
    templateUrl: '../templates/spiceinstallerdatabase.html',
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SpiceInstallerDatabase {

    @Input() public selfStep: stepObject;

    /**
     * condition booleans
     */
    public hostNameCondition: boolean = true;
    public userNameCondition: boolean = true;
    public dbNameCondition: boolean = true;

    public charset: string = '';

    /**
     * the db types offered in the select, filtered to the ones the installer supports
     */
    public dbdrivers: {extension: string, name: string}[] = [];

    /**
     * optional db types that cannot be offered, with which half of the requirement is missing
     */
    public unavailableDrivers: {type: string, reason: string}[] = [];

    constructor(
        public toast: toast,
        public spiceinstaller: spiceinstaller
    ) {
        this.dbdrivers = (spiceinstaller.dbdrivers ?? []).filter(driver => SUPPORTED_DB_TYPES.indexOf(driver.extension) > -1);
        this.unavailableDrivers = this.collectUnavailableDrivers();

        // if we only have one ... set the extension by default
        if(this.dbdrivers.length == 1){
            spiceinstaller.db_type = this.dbdrivers[0].extension;
        }
        this.setDefaultPort();
        this.spiceinstaller.jumpSubject.subscribe( fromTo => {
            if ( fromTo.from === this.selfStep ) {
                if ( this.selfStep.completed || fromTo.to?.pos < this.selfStep.pos ) this.spiceinstaller.jump( fromTo.to );
                else this.submit();
            }
        });
    }

    /**
     * lists the optional db types that are not usable and why: the driver ships in extensions/, which is not
     * part of every deployment, so a loaded php extension on its own is not enough to offer the type
     */
    private collectUnavailableDrivers(): {type: string, reason: string}[] {
        const availability = this.spiceinstaller.dbdriveravailability ?? {};

        return Object.keys(availability)
            .filter(type => SUPPORTED_DB_TYPES.indexOf(type) > -1)
            .filter(type => !availability[type].extension || !availability[type].driver)
            .map(type => ({
                type,
                reason: !availability[type].driver
                    ? 'the driver is not deployed in this installation'
                    : 'the PHP extension is not loaded'
            }));
    }

    /**
     * sets the database type and applies the default port for it
     * @param dbType
     */
    public setDbType(dbType: string): void {
        this.spiceinstaller.db_type = dbType;
        this.setDefaultPort();
    }

    /**
     * sets the default port for the selected database type, keeping a port the user has entered manually
     */
    public setDefaultPort(): void {
        const defaultPort = DEFAULT_DB_PORTS[this.spiceinstaller.db_type];
        if (!defaultPort) return;

        const isDefaultPort = Object.values(DEFAULT_DB_PORTS).indexOf(this.spiceinstaller.db_port) > -1;
        if (!this.spiceinstaller.db_port || isDefaultPort) this.spiceinstaller.db_port = defaultPort;
    }

    /**
     * database is the last step of the reduced installer wizard: it stages the entered configuration and runs the
     * actual installation, which itself checks the database (creating it if missing, erroring if it exists and is not empty) before continuing
     */
    public submit() {
        switch (this.spiceinstaller.db_type) {
            case 'mysql': // backward compatibility
            case 'mysqli':
                this.spiceinstaller.db_host_instance = 'SQLEXPRESS';
                this.spiceinstaller.db_manager = 'MysqliManager';
                break;
            case 'pgsql' :
                this.spiceinstaller.db_manager = 'PostgreSQLManager';
                break;
            case 'oci8':
                this.spiceinstaller.db_host_instance = 'SQLEXPRESS';
                this.spiceinstaller.db_manager = 'OCI8Manager';
                break;
        }

        this.hostNameCondition = this.spiceinstaller.db_host_name.length > 0;
        this.userNameCondition = this.spiceinstaller.db_user_name.length > 0;
        this.dbNameCondition = this.spiceinstaller.db_name.length > 0;

        if (this.hostNameCondition && this.userNameCondition && this.dbNameCondition) {
            this.spiceinstaller.configObject.database = {
                db_host_name: this.spiceinstaller.db_host_name,
                db_host_instance: this.spiceinstaller.db_host_instance,
                db_user_name: this.spiceinstaller.db_user_name,
                db_password: this.spiceinstaller.db_password,
                db_name: this.spiceinstaller.db_name,
                db_type: this.spiceinstaller.db_type,
                db_port: this.spiceinstaller.db_port,
                db_manager: this.spiceinstaller.db_manager,
                db_schema: this.spiceinstaller.db_schema,
                lc_collate: this.spiceinstaller.lc_collate,
                lc_ctype: this.spiceinstaller.lc_ctype
            };
            this.spiceinstaller.configObject.dboptions = {
                persistance: this.spiceinstaller.persistent,
                autofree: this.spiceinstaller.autofree,
                debug: this.spiceinstaller.debug,
                ssl: this.spiceinstaller.ssl,
                charset: this.charset
            };
            this.selfStep.completed = true;
            this.spiceinstaller.install();
        }
    }
}
