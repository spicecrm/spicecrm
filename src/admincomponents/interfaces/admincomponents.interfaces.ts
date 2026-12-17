import {ImageSurface} from '../../systemcomponents/interfaces/systemcomponents.interfaces';

/**
 * two factory authentication config object
 */
export interface AdminConfig2FAI {
    twoFactorAuthMethod: 'sms' | 'one_time_password' | 'email' | 'user_defined';
    trustDeviceDays: string;
    smsMailboxId: string;
    emailMailboxId: string;
    requireOn: 'always' | 'device_change' | '';
}

/**
 * key facts about the database server the backend is connected to
 */
export interface SystemStatsDatabaseDetailsI {
    engine: string;
    version: string;
    name: string;
    host: string;
    charset: string;
}

/**
 * the health of one storage layer as reported by its health check
 */
export interface SystemStatsHealthI {
    status: 'green' | 'yellow' | 'red';
    errors: string[];
    warnings: string[];
}

/**
 * key facts about the search engine cluster the backend is connected to
 */
export interface SystemStatsSearchEngineDetailsI {
    name: string;
    node: string;
    type: string;
    version: string;
    server: string;
    prefix: string;
    health: SystemStatsHealthI;
}

/**
 * key facts about the data stream the uploaded files are handled by
 */
export interface SystemStatsStreamDetailsI {
    name: string;
    class: string;
    path: string;
    health: SystemStatsHealthI;
}

/**
 * record count and size of one database table
 */
export interface SystemStatsTableI {
    name: string;
    records: number;
    size: number;
}

/**
 * document count and store size of one search engine index
 */
export interface SystemStatsElasticEntryI {
    docs: {count: number};
    store: {size_in_bytes: number};
}

/**
 * the search engine index statistics, aggregated over all indices and per index
 */
export interface SystemStatsElasticI {
    _prefix: string;
    _all: {[type in 'total'|'primaries']: SystemStatsElasticEntryI};
    indices: {[index: string]: {[type in 'total'|'primaries']: SystemStatsElasticEntryI}};
}

/**
 * the storage statistics of the system as returned by configuration/systemstats
 */
export interface SystemStatsI {
    database: SystemStatsTableI[];
    elastic: SystemStatsElasticI;
    uploadfiles: {count: number, size: number};
    databasedetails: SystemStatsDatabaseDetailsI;
    searchenginedetails: SystemStatsSearchEngineDetailsI;
    streamdetails: SystemStatsStreamDetailsI;
}

/**
 * the columns the system stats details table can be sorted by
 */
export type SystemStatsSortColumnI = 'name' | 'records' | 'size' | 'indexedrecords' | 'indexsize';

/**
 * which of the fts indexes are deleted, as confirmed in the delete indexes modal
 */
export interface FTSDeleteIndexesI {
    deletemoduleindexes: boolean;
    deleteattachmentsindex: boolean;
}

/**
 * the system-wide secrets vault break glass recovery key's authenticator metadata
 */
export interface BreakGlassMetadataI {
    name: string;
    icon_light: string;
    icon_dark: string;
}


/**
 * an admin component of the admin navigation, rendered in the content area of the administration
 */
export interface AdministrationNavigationComponentI {
    /** the id of the admin component, missing for the home screen */
    id?: string;
    /** the name of the angular component rendered */
    component: string;
    /** the decoded component config passed on to the rendered component */
    componentconfig: {[key: string]: unknown};
    /** the label key of the admin component */
    admin_label?: string;
    /** the markdown documentation of the admin component */
    readme?: string;
}

/**
 * one image of the corporate identity, as the CI manager renders it
 */
export interface CiImageVariantI {
    /** the key the image is stored under in the system assets */
    assetKey: string;
    /** the label of the variant, set only where a row holds more than one */
    label?: string;
    /** the surface the variant is shown on, so preview and cropper render on it, left out where a row holds only one variant */
    surface?: ImageSurface;
}

/**
 * a row of the image section of the CI manager, holding a light variant and, where an installation can set one, a dark variant beside it
 */
export interface CiImageRowI {
    /** the label key of the image */
    label: string;
    /** the variants rendered next to each other */
    variants: CiImageVariantI[];
}

/**
 * an entry of the schema list of the json schema manager
 */
export interface AdministrationJsonSchemaOptionI {
    /** the id of the schema */
    id: string;
    /** the name shown in the list */
    display: string;
}

/**
 * a json schema as the json schema manager lists and edits it, from the global or the custom json schemas table
 */
export interface AdministrationJsonSchemaI {
    /** the id of the schema */
    id: string;
    /** the name the schema is listed under */
    label: string;
    /** the schema itself as json string */
    schema_definition: string;
    /** the table the schema is stored in */
    table: 'sysjsonschemas' | 'syscustomjsonschemas';
    /** the package the schema is shipped with */
    package?: string;
    /** the version the schema is shipped with */
    version?: string;
    /** whether the schema is not saved yet */
    isNew?: boolean;
}

/**
 * the entries of the dialog creating a json schema
 */
export interface AdministrationJsonSchemaNewI {
    /** the name the schema is listed under */
    label: string;
    /** the table the schema is stored in */
    table: AdministrationJsonSchemaI['table'];
    /** the package the schema is shipped with */
    package: string;
    /** the version the schema is shipped with */
    version: string;
}
