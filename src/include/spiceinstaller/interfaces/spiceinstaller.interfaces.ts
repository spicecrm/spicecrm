/**
 * @module SpiceInstallerModule
 */

/**
 * the response of creating the initial administrator, which also loads the english language package
 */
export interface SpiceInstallerAdminUserResultI {
    /**
     * true when the english language package was loaded
     */
    languageLoaded: boolean;
    /**
     * why the language package could not be loaded, only when languageLoaded is false
     */
    languageError?: string;
}
