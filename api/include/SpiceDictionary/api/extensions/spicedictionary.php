<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceDictionary\api\controllers\SpiceDictionaryController;
use SpiceCRM\includes\SpiceDictionary\api\controllers\SpiceDictionaryLookupController;
use SpiceCRM\includes\SpiceDictionary\api\controllers\SpiceDictionaryQueryController;
use SpiceCRM\includes\SpiceDictionary\api\controllers\SpiceDictionaryDefinitionsController;
use SpiceCRM\includes\SpiceDictionary\api\controllers\SpiceDictionaryErmController;
use SpiceCRM\includes\SpiceDictionary\api\controllers\SpiceDictionaryDomainDefinitionsController;
use SpiceCRM\includes\SpiceDictionary\api\controllers\SpiceDictionaryDomainFieldsController;
use SpiceCRM\includes\SpiceDictionary\api\controllers\SpiceDictionaryIndexesController;
use SpiceCRM\includes\SpiceDictionary\api\controllers\SpiceDictionaryItemsController;
use SpiceCRM\includes\SpiceDictionary\api\controllers\SpiceDictionaryRelationshipsController;
use SpiceCRM\includes\SpiceDictionary\api\controllers\SpiceDictionaryDomainValidationsController;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();
$openAPI = new OpenApiResponse();

/**
 * the status column shared by all dictionary and domain records
 */
$statusProperty = [
    'type' => ValidationMiddleware::TYPE_ENUM,
    'options' => ['d', 'a', 'i'],
    'description' => 'd = draft (use it for a new record, the activate tool then makes it effective and sets a), a = active, i = inactive',
    'example' => 'd',
];

/**
 * the scope switch shared by all dictionary and domain records, it is not a column but selects the table the record goes to
 */
$scopeProperty = [
    'type' => ValidationMiddleware::TYPE_ENUM,
    'options' => ['g', 'c'],
    'description' => 'g (default) writes the record to the global sys... table, c to the syscustom... table; keep the scope an existing record has',
    'example' => 'g',
];

/**
 * the version column every config record needs
 */
$versionProperty = [
    'type' => ValidationMiddleware::TYPE_STRING,
    'description' => 'the configuration version the record belongs to; always set it, a record without version is lost on the next reference reload',
    'example' => '2026.01.001',
];

/**
 * the package column every config record needs
 */
$packageProperty = [
    'type' => ValidationMiddleware::TYPE_STRING,
    'description' => 'the configuration package the record belongs to; always set it',
    'example' => 'core',
];

/**
 * the columns of a dictionary item (sysdictionaryitems), one field of a definition
 */
$itemProperties = [
    'id' => ['type' => ValidationMiddleware::TYPE_GUID, 'required' => true, 'description' => 'the id of the item, a new random GUID for a new item'],
    'sysdictionarydefinition_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'required' => true, 'description' => 'the id of the dictionary definition the item belongs to'],
    'name' => ['type' => ValidationMiddleware::TYPE_STRING, 'required' => true, 'description' => 'the field and column name, lowercase with underscores; for a template reference item a descriptive name such as default module', 'example' => 'serial_number'],
    'sysdomaindefinition_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the id of the domain that defines the field type and database column(s), e.g. a varchar, guid, date or enum domain; empty for a template reference item'],
    'sysdictionary_ref_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'only for a template reference item: the id of the template definition whose fields this item pulls in; empty otherwise'],
    'label' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the label name (not the text) shown for the field, e.g. LBL_SERIAL_NUMBER; the label must exist with en_us and de_DE translations', 'example' => 'LBL_SERIAL_NUMBER'],
    'labelinputhelper' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'optional label name of a help text shown when editing the field'],
    'required' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => '1 if the field must be filled (NOT NULL unless the domain overrides it), 0 otherwise', 'example' => '0'],
    'non_db' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => '1 for a field without a database column, 0 for a normal column', 'example' => '0'],
    'default_value' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'optional default value of the field'],
    'unified_search' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => '1 if the global search and the searchterm of the list search this field, 0 otherwise'],
    'exclude_from_audited' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => '1 to not audit changes of this field in an audited definition, 0 otherwise'],
    'duplicate_merge' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => '1 if the field is offered when merging duplicates, 0 otherwise'],
    'is_sensitive' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => '1 to store the value encrypted and mask it in the UI (passwords, secrets), 0 otherwise'],
    'internal_only' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => '1 for a technical field (e.g. a template reference item) not offered in the UI, 0 otherwise'],
    'sequence' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => 'the position of the field within the definition, starting at 0'],
    'description' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'a free text description'],
    'status' => $statusProperty,
    'scope' => $scopeProperty,
    'version' => $versionProperty,
    'package' => $packageProperty,
];

/**
 * the columns of a dictionary index (sysdictionaryindexes)
 */
$indexProperties = [
    'id' => ['type' => ValidationMiddleware::TYPE_GUID, 'required' => true, 'description' => 'the id of the index, the same GUID as the id in the path'],
    'sysdictionarydefinition_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'required' => true, 'description' => 'the id of the dictionary definition whose table gets the index'],
    'name' => ['type' => ValidationMiddleware::TYPE_STRING, 'required' => true, 'description' => 'the name of the index, e.g. idx_<table>_<column>'],
    'indextype' => ['type' => ValidationMiddleware::TYPE_ENUM, 'options' => ['primary', 'unique', 'index', 'foreign'], 'description' => 'primary for the primary key, unique for a unique index, index for a normal index'],
    'description' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'a free text description'],
    'status' => $statusProperty,
    'scope' => $scopeProperty,
    'version' => $versionProperty,
    'package' => $packageProperty,
];

/**
 * the columns of a dictionary index item (sysdictionaryindexitems), one column of an index
 */
$indexItemProperties = [
    'id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the id of the index item, a new random GUID for a new one'],
    'sysdictionaryindex_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the id of the index the item belongs to'],
    'sysdictionaryitem_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the id of the dictionary item (field) indexed, for the id field of a module using the default module template 49f943a4-cfc1-3d59-a6b7-fbb5bd086199'],
    'sysdictionaryforeigndefinition_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'only for a foreign key: the id of the referenced dictionary definition'],
    'sysdictionaryforeignitem_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'only for a foreign key: the id of the referenced dictionary item'],
    'sequence' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => 'the position of the column within the index, starting at 0'],
    'status' => $statusProperty,
    'scope' => $scopeProperty,
    'version' => $versionProperty,
    'package' => $packageProperty,
];

/**
 * turns a set of record columns into body parameters, so a body that is the record row itself is described column by column
 * @param array $properties
 * @return array
 */
$asBodyParameters = fn(array $properties): array => array_map(fn(array $property): array => $property + ['in' => 'body'], $properties);

/**
 * the path id parameter of a dictionary record
 * @param string $description
 * @return array
 */
$pathIdParameter = fn(string $description): array => [
    'in' => 'path',
    'description' => $description,
    'type' => ValidationMiddleware::TYPE_GUID,
    'example' => 'f678cb63-4d2a-22b4-cfa4-d5cbfd9c4ccc',
];

/**
 * routes
 */
$routes = [
    [
        'method' => 'post',
        'route' => '/dictionary/erm/pdf',
        'class' => SpiceDictionaryErmController::class,
        'function' => 'getErmPdf',
        'scope' => 'read',
        'dictionaries' => [
            'sysdictionarydefinitions', 'syscustomdictionarydefinitions',
            'sysdictionaryitems', 'syscustomdictionaryitems',
            'sysdictionaryindexes', 'syscustomdictionaryindexes',
            'sysdictionaryindexitems', 'syscustomdictionaryindexitems',
            'sysdomaindefinitions', 'syscustomdomaindefinitions',
            'sysdomainfields', 'syscustomdomainfields',
            'sysdomainfieldvalidations', 'syscustomdomainfieldvalidations',
            'sysdomainfieldvalidationvalues', 'syscustomdomainfieldvalidationvalues',
        ],
        'description' => 'generates the PDF documentation of a part of the data model with the PDF handler configured for the output templates: the given ERM diagram, then each given dictionary definition with its properties, templates, fields (templates resolved) and indexes, then the domains these fields use with their columns, and last the validations of these domains with their values. Labels are translated into the language of the current user. Requires an admin user.',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'definitionIds' => [
                'in' => 'body',
                'description' => 'the ids of the dictionary definitions to document, in the order they appear in the PDF, the focused definition first',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_GUID,
                'example' => ['4b2e8a3c-1f6d-4e3a-9c27-5d1a6f0b8e41'],
                'required' => true
            ],
            'svg' => [
                'in' => 'body',
                'description' => 'the ERM diagram as svg document, printed on the first page; scripts and event handlers are removed',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 600">...</svg>',
                'required' => false
            ]
        ],
        'responses' => [
            '200' => [
                'description' => 'the PDF file; 400 when no definition is given or none of the given definitions exists, 503 when the PDF service is not available',
                'content' => [
                    'application/pdf' => [
                        'schema' => [
                            'type' => 'string',
                            'format' => 'binary'
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/dictionary/lookup/definitions',
        'class' => SpiceDictionaryLookupController::class,
        'function' => 'findDefinitions',
        'scope' => 'read',
        'dictionaries' => ['sysdictionarydefinitions', 'syscustomdictionarydefinitions'],
        'mcpToolName' => 'find_dictionary_definitions',
        'description' => 'finds dictionary definitions whose name or table name contains the search term (case insensitive, at most 30), global and custom. Use it to check whether a module or table already exists and to get its id. Returns [{id, name, tablename, sysdictionary_type (module, template, relationship, metadata, system), sysdictionary_contenttype, status (d draft, a active, i inactive), scope (g|c)}].',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'search' => [
                'in' => 'query',
                'description' => 'part of the definition name or table name, e.g. "project"',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'project',
                'required' => true,
            ],
        ],
    ],
    [
        'method' => 'get',
        'route' => '/dictionary/lookup/definition/{nameOrId}',
        'class' => SpiceDictionaryLookupController::class,
        'function' => 'getDefinition',
        'scope' => 'read',
        'dictionaries' => ['sysdictionarydefinitions', 'syscustomdictionarydefinitions', 'sysdictionaryitems', 'syscustomdictionaryitems', 'sysdictionaryindexes', 'syscustomdictionaryindexes', 'sysdictionaryindexitems', 'syscustomdictionaryindexitems', 'sysdictionaryrelationships', 'syscustomdictionaryrelationships'],
        'mcpToolName' => 'get_dictionary_definition',
        'description' => 'reads ONE dictionary definition by its id, name (e.g. Project) or table name (e.g. projects) with everything needed to extend or reference it: the definition row, its items ordered by sequence (id, name, domain name and sysdomaindefinition_id, label, required, default_value, status, scope, version, package; an item that pulls in a template has sysdictionary_ref_id, the template name and templatefields, the names of the fields the template adds, e.g. the default module template adds id, deleted, created_by, modified_user_id, date_entered, date_modified, date_indexed, tags, summary_text), its indexes with their column names and the relationships in which it is the lhs or rhs side. Use it for a template too (e.g. "default module") to see its fields. Returns 404 if no definition matches.',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'nameOrId' => [
                'in' => 'path',
                'description' => 'id, name or table name of the definition',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'Project',
                'required' => true,
            ],
        ],
    ],
    [
        'method' => 'get',
        'route' => '/dictionary/lookup/domains',
        'class' => SpiceDictionaryLookupController::class,
        'function' => 'findDomains',
        'scope' => 'read',
        'dictionaries' => ['sysdomaindefinitions', 'syscustomdomaindefinitions', 'sysdomainfields', 'syscustomdomainfields', 'sysdomainfieldvalidations', 'syscustomdomainfieldvalidations', 'sysdomainfieldvalidationvalues', 'syscustomdomainfieldvalidationvalues'],
        'mcpToolName' => 'find_domains',
        'description' => 'finds domains whose name contains the search term (case insensitive, at most 30), global and custom, each with its domain fields (the columns it produces: dbtype, len, fieldtype, required) and for an enum its validation and values (enumvalue, label, sequence). Use it to find the domain id for a field type (e.g. search "varchar255", "guid", "date", "currency", "email", "url", "bool") and to check whether an enum domain already exists before creating one. Returns [{id, name, fieldtype, status, scope, version, package, fields: [{..., validation, validationvalues}]}].',
        'options' => ['noAuth' => false, 'adminOnly' => true, 'validate' => true],
        'parameters' => [
            'search' => [
                'in' => 'query',
                'description' => 'part of the domain name, e.g. "status" or "varchar"',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'varchar255',
                'required' => true,
            ],
        ],
    ],
    [
        'method' => 'put',
        'route' => '/dictionary/repair',
        'class' => SpiceDictionaryController::class,
        'function' => 'repair',
        'description' => 'does a general repair',
        'options' => ['adminOnly' => true, 'executesDDL' => true],
    ],
    [
        'method' => 'get',
        'route' => '/dictionary/repair',
        'class' => SpiceDictionaryController::class,
        'function' => 'getRepairDefinitions',
        'mcpToolName' => 'get_repairable_definitions',
        'description' => 'lists everything that builds a database table and can therefore be repaired: {"SpiceDictionaryDefinitions": [the active dictionary definitions that are not templates, modules only when they have a sysmodules entry; each with id, name, tablename, sysdictionary_type, sysdictionary_contenttype, audited, status, scope, version, package], "VardefDictionaryDefinitions": [{"dictionaryname", "table"} for legacy vardef tables no dictionary definition builds]}. Requires an admin user.',
        'options' => ['adminOnly' => true],
    ],
    [
        'method' => 'get',
        'route' => '/dictionary/analysis/database',
        'class' => SpiceDictionaryController::class,
        'function' => 'getDatabaseAnalysis',
        'description' => 'analyzes the whole database against the dictionary in one run: every table with the definition building it, the tables no definition builds at all together with how many records they still hold, the audit tables that do not match the audited flag of their definition and, for every table that has a definition, the columns no field of that definition covers together with how many records hold a value in each of them',
        'options' => ['adminOnly' => true],
        'responses' => $openAPI->json('every table of the database with its findings, sorted by table name, followed by the audit tables an audited definition expects but the database does not have')->object(
            $openAPI->propertyArrayOfObjects('tables',
                $openAPI->property('table', ValidationMiddleware::TYPE_STRING, 'accounts', ['description' => 'the name of the database table']),
                $openAPI->property('exists', ValidationMiddleware::TYPE_BOOL, 'true', ['description' => 'false for an audit table the database does not have although its definition is audited']),
                $openAPI->property('inDictionary', ValidationMiddleware::TYPE_BOOL, 'true', ['description' => 'false if no dictionary definition and no vardef definition builds this table']),
                $openAPI->property('source', ValidationMiddleware::TYPE_STRING, 'dictionary', ['description' => 'what builds the table: dictionary, vardef, audit or empty if nothing does']),
                $openAPI->property('definitionName', ValidationMiddleware::TYPE_STRING, 'Account', ['description' => 'the name of the definition building the table, empty if no definition does']),
                $openAPI->property('definitionId', ValidationMiddleware::TYPE_STRING, '6588d3f8-2321-8a94-d72c-6286678f44db', ['description' => 'the id of the dictionary definition building the table, empty for a vardef definition or a table no definition builds']),
                $openAPI->property('finding', ValidationMiddleware::TYPE_STRING, 'tableNotInDictionary', ['description' => 'what is wrong with the table itself: tableNotInDictionary, auditTableNotAudited, auditTableMissing or empty when nothing is']),
                $openAPI->property('records', ValidationMiddleware::TYPE_NUMERIC, '1280', ['description' => 'how many records the table holds, only counted for a table no definition builds, null otherwise and when the count failed']),
                $openAPI->property('error', ValidationMiddleware::TYPE_STRING, '', ['description' => 'why the columns of this table could not be compared, empty when they were']),
                $openAPI->propertyArrayOfObjects('orphanedColumns',
                    $openAPI->property('name', ValidationMiddleware::TYPE_STRING, 'legacy_code', ['description' => 'the name of the column no field of the definition covers']),
                    $openAPI->property('type', ValidationMiddleware::TYPE_STRING, 'varchar', ['description' => 'the database type of the column']),
                    $openAPI->property('len', ValidationMiddleware::TYPE_STRING, '255', ['description' => 'the length of the column, empty for a type that carries none']),
                    $openAPI->property('records', ValidationMiddleware::TYPE_NUMERIC, '17', ['description' => 'how many records of the table hold a value in this column, null when the count failed'])
                )
            )
        ),
    ],
    [
        'method' => 'delete',
        'route' => '/dictionary/analysis/tables',
        'class' => SpiceDictionaryController::class,
        'function' => 'dropDatabaseAnalysisTables',
        'description' => 'drops the given database tables, as far as no dictionary definition builds them and they are not the audit table of an audited definition. the analysis is run again for every table before it goes, so a table the dictionary has meanwhile gained a definition for is refused and reported among the failed ones while the others still go',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'tables' => [
                'in' => 'query',
                'description' => 'JSON-encoded array of the names of the database tables to drop',
                'example' => '["legacy_accounts","legacy_contacts"]',
                'type' => ValidationMiddleware::TYPE_ARRAY
            ]
        ],
        'responses' => $openAPI->json('what happened to each of the given tables')->object(
            $openAPI->propertyArrayOf('dropped', ValidationMiddleware::TYPE_STRING, ['description' => 'the names of the tables that have been dropped']),
            $openAPI->propertyArrayOfObjects('failed',
                $openAPI->property('table', ValidationMiddleware::TYPE_STRING, 'accounts', ['description' => 'the name of the table that has not been dropped']),
                $openAPI->property('message', ValidationMiddleware::TYPE_STRING, 'table accounts is built by the dictionary and must not be dropped', ['description' => 'why the table has not been dropped'])
            )
        ),
    ],
    [
        'method' => 'put',
        'route' => '/dictionary/repair/reset',
        'class' => SpiceDictionaryController::class,
        'function' => 'reset',
        'description' => 'does a resetr',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'fullreset' => [
                'in' => 'query',
                'description' => 'indicates that all cached table shoudl be truncated',
                'type' => ValidationMiddleware::TYPE_BOOL
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/dictionary/repair/sqls/{hash}',
        'class' => SpiceDictionaryController::class,
        'function' => 'executeSQL',
        'description' => 'executes a hased and cached SQL',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'hash' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_STRING
            ]
        ]
    ],
    [
        'method' => 'put',
        'route' => '/dictionary/repair/definition/{id}',
        'class' => SpiceDictionaryController::class,
        'function' => 'repair',
        'scope' => 'edit',
        'dictionaries' => ['sysdictionarydefinitions', 'syscustomdictionarydefinitions', 'sysdictionaryitems', 'syscustomdictionaryitems', 'sysdictionaryindexes', 'syscustomdictionaryindexes', 'sysdictionaryindexitems', 'syscustomdictionaryindexitems', 'sysdictionaryrelationships', 'syscustomdictionaryrelationships'],
        'mcpToolName' => 'preview_dictionary_repair',
        'description' => 'previews the repair of ONE dictionary definition: compares the definition (its active items, indexes and, if audited, the audit table) with its database table and returns the SQL that would bring the table in line, without changing anything. Returns {"sql": "<the CREATE/ALTER statements, empty if the table already matches>", "sqlerror": null}. Check the SQL before applying it with repair_dictionary_definition, especially statements that shrink a column or change its type on a table holding data. Leave execute unset. Templates are never repaired. Requires an admin user.',
        'options' => ['adminOnly' => true, 'validate' => true, 'executesDDL' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'the id of the dictionary definition whose table is checked',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => 'f678cb63-4d2a-22b4-cfa4-d5cbfd9c4ccc'
            ],
            'execute' => [
                'in' => 'query',
                'description' => 'leave unset for a preview; true also executes the SQL (used by the workbench), use repair_dictionary_definition for that instead',
                'type' => ValidationMiddleware::TYPE_BOOL
            ]
        ]
    ],
    [
        'method' => 'put',
        'route' => '/dictionary/repair/vardef/{name}',
        'class' => SpiceDictionaryController::class,
        'function' => 'repairVardef',
        'description' => 'does a general repair for one vardef definition',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'name' => [
                'in' => 'path',
                'description' => 'the name of the vardef entry',
                'type' => ValidationMiddleware::TYPE_STRING
            ],
            'execute' => [
                'in' => 'query',
                'description' => 'set to true of the query shoudl be executed also immediately',
                'type' => ValidationMiddleware::TYPE_BOOL
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/dictionary/domains',
        'class' => SpiceDictionaryController::class,
        'function' => 'getDomains',
        'mcpToolName' => 'get_dictionary_domains',
        'description' => 'reads all domains, global and custom. A domain defines the type and database column(s) of the dictionary items that use it. Returns {"domaindefinitions": [{id, name, fieldtype, handlerclass, description, status, scope (g|c), version, package}], "domainfields": [{id, sysdomaindefinition_id, name, dbtype, len, fieldtype, required, sysdomainfieldvalidation_id, exclude_from_index, label, sequence, status, scope, version, package}] (the columns a domain produces), "domainfieldvalidations": [{id, name, validation_type, validation_parameters, order_by, sort_flag, status, scope, version, package}] (e.g. the value list of an enum), "domainfieldvalidationvalues": [{id, sysdomainfieldvalidation_id, enumvalue, valuetype, label, sequence, status, scope, ...}] (the enum values)}. Look here for an existing domain to reuse before creating a new one.',
        'options' => ['noAuth' => false, 'adminOnly' => false],
    ],
    [
        'method' => 'get',
        'route' => '/dictionary/domains/appliststrings',
        'class' => SpiceDictionaryController::class,
        'function' => 'getAppListStrings',
        'description' => 'get AppListStrings',
        'options' => ['noAuth' => false, 'adminOnly' => true],
    ],
    [
        'method' => 'get',
        'route' => '/dictionary/definitions',
        'class' => SpiceDictionaryController::class,
        'function' => 'getDefinitions',
        'mcpToolName' => 'get_dictionary_definitions',
        'description' => 'reads the complete data model metadata (a large result), global and custom records alike, each record carrying its scope (g|c), status (d draft, a active, i inactive), version and package. Returns {"dictionarydefinitions": [{id, name, tablename, sysdictionary_type (module, template, relationship, metadata, system), sysdictionary_contenttype, audited, aclaction, description}] (templates included), "dictionaryitems": [{id, sysdictionarydefinition_id, name, sysdomaindefinition_id, sysdictionary_ref_id (set on an item that pulls in a template), label, required, non_db, default_value, sequence, ...}] (the fields of all definitions), "dictionaryindexes": [{id, sysdictionarydefinition_id, name, indextype}], "dictionaryindexitems": [{id, sysdictionaryindex_id, sysdictionaryitem_id, sequence}], "dictionaryrelationships": [{id, relationship_name, relationship_type, lhs_/rhs_ definition, item, link and label columns, join_ columns}], "dictionaryrelationshippolymorphs": [...], "dictionaryrelationshipfields": [...], "dictionaryrelationshiptypes": [...], "domaindefinitions": [...], "domainfields": [...], "dictionarydefinitionsprotected": [tables that must not be queried], "settings": {...}, "vardefFields": {legacy vardef definitions}}. Use it to look up ids and existing records before creating or changing one.',
        'options' => ['noAuth' => false, 'adminOnly' => false],
    ],
    [
        'method' => 'get',
        'route' => '/dictionary/fields',
        'class' => SpiceDictionaryController::class,
        'function' => 'getDictionaryFields',
        'mcpToolName' => 'get_dictionary_built_fields',
        'description' => 'returns every dictionary and legacy vardef definition with its fully built field definitions, i.e. with templates and domains resolved into the actual fields (a large result). Returns [{"sysdictionaryname": "Account", "sysdictionarydefinition_id": "<id>", "sysdictionarytablename": "accounts", "sysdictionarytableaudited": ..., "sysdictionarytablecontenttype": ..., "fields": {"<field name>": {name, type, dbtype, len, vname (label), required, ...}}}]. Requires an admin user.',
        'options' => ['adminOnly' => true],
    ],
    [
        'method' => 'get',
        'route' => '/dictionary/columns/{dictionaryname}',
        'class' => SpiceDictionaryController::class,
        'function' => 'getDBColumns',
        'scope' => 'read',
        'dictionaries' => ['sysdictionarydefinitions', 'syscustomdictionarydefinitions'],
        'mcpToolName' => 'get_table_columns',
        'description' => 'reads the columns a database table really has, as the database reports them, e.g. to compare a table with its dictionary definition. Returns [{"name", "type", "len", "required", "default", ...}] with one entry per column, empty if the table does not exist. Requires an admin user.',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'dictionaryname' => [
                'in' => 'path',
                'description' => 'the name of the database table (the tablename of a dictionary definition), e.g. accounts',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'accounts'
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/dictionary/{defId}/item/{itemId}/build',
        'class' => SpiceDictionaryController::class,
        'function' => 'getDictionaryItemBuild',
        'mcpToolName' => 'get_dictionary_item_build',
        'description' => 'returns the field definition a dictionary item builds within a definition, with its domain resolved: {name, type, dbtype, len, vname (label), required, options (the enum domain), ...}; null if the item is not part of the definition. Requires an admin user.',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'defId' => [
                'in' => 'path',
                'description' => 'the id of the dictionary definition',
                'type' => ValidationMiddleware::TYPE_GUID
            ],
            'itemId' => [
                'in' => 'path',
                'description' => 'the id of the dictionary item',
                'type' => ValidationMiddleware::TYPE_GUID
            ],
        ]
    ],
    [
        'method' => 'post',
        'route' => '/dictionary/{defId}/query',
        'class' => SpiceDictionaryQueryController::class,
        'function' => 'queryDictionaryDefinition',
        'description' => 'runs a count(*) query against the dictionary definition table filtered by a user supplied where clause',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'defId' => [
                'in' => 'path',
                'description' => 'id of the dictionary definition',
                'type' => ValidationMiddleware::TYPE_GUID
            ],
            'where' => [
                'in' => 'body',
                'description' => 'where clause used to filter the count query',
                'type' => ValidationMiddleware::TYPE_STRING
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/dictionary/{defId}/query/records',
        'class' => SpiceDictionaryQueryController::class,
        'function' => 'queryDictionaryDefinitionRecords',
        'description' => 'returns the full records for the dictionary definition table matching a previously encrypted where clause',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'defId' => [
                'in' => 'path',
                'description' => 'id of the dictionary definition',
                'type' => ValidationMiddleware::TYPE_GUID
            ],
            'where' => [
                'in' => 'body',
                'description' => 'encrypted where clause, as returned by the query count endpoint',
                'type' => ValidationMiddleware::TYPE_STRING
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/dictionary/columns/{dictionaryname}',
        'class' => SpiceDictionaryController::class,
        'function' => 'deleteDBColumns',
        'description' => 'deletes columns from the database',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'dictionaryname' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_STRING
            ],
            'fields' => [
                'in' => 'query',
                'description' => 'JSON-encoded array of field names to delete',
                'type' => ValidationMiddleware::TYPE_ARRAY
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/dictionary/vardefs/{dictionaryname}',
        'class' => SpiceDictionaryController::class,
        'function' => 'getDictionaryVardefs',
        'mcpToolName' => 'get_legacy_vardefs',
        'description' => 'reads a legacy vardef definition (a table defined in PHP vardef files instead of the dictionary) by its name. Returns {"<name>": {table, fields: {...}, indices: [...], relationships: {...}}}, an empty result if there is no vardef definition with this name. Requires an admin user.',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'dictionaryname' => [
                'in' => 'path',
                'description' => 'the name of the vardef definition, e.g. Account',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'Account'
            ]
        ]
    ],
    // for the domains
    [
        'method' => 'post',
        'route' => '/dictionary/domaindefinition/{id}',
        'class' => SpiceDictionaryDomainDefinitionsController::class,
        'function' => 'postDictionaryDomainDefinition',
        'scope' => 'edit',
        'dictionaries' => ['sysdomaindefinitions', 'syscustomdomaindefinitions'],
        'mcpToolName' => 'save_domain_definition',
        'description' => 'creates or updates a domain definition (insert if no domain with this id exists, otherwise update). A domain defines the type of the fields that use it; its columns are domain fields (save_domain_field) and an enum domain also needs a domain validation with values. The id is a client-generated GUID: a new random GUID for a new domain, the existing id to update one; the same id goes in the path and in the body. The body is the domain row itself: id, name, fieldtype, handlerclass, description, status (d for a new domain), scope (g|c), version, package; on an update send the complete row as read from get_dictionary_domains. Activate a new domain with activate_domain_definition. Requires an admin user. Returns the saved domain.',
        'options' => ['adminOnly' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters' => array_merge(
            ['id' => $pathIdParameter('the id of the domain definition, the same GUID as the id in the body')],
            $asBodyParameters([
                'id' => ['type' => ValidationMiddleware::TYPE_GUID, 'required' => true, 'description' => 'the id of the domain, the same GUID as the id in the path'],
                'name' => ['type' => ValidationMiddleware::TYPE_STRING, 'required' => true, 'description' => 'the unique name of the domain, for an enum <field>_dom', 'example' => 'contract_status_dom'],
                'fieldtype' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the UI field type of fields using the domain, e.g. varchar, text, int, date, datetime, bool, enum, multienum, currency, email', 'example' => 'enum'],
                'handlerclass' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'optional PHP class building the fields of a complex domain, empty for normal domains'],
                'description' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'a free text description'],
                'status' => $statusProperty,
                'scope' => $scopeProperty,
                'version' => $versionProperty,
                'package' => $packageProperty,
            ])
        )
    ], [
        'method' => 'delete',
        'route' => '/dictionary/domaindefinition/{id}',
        'class' => SpiceDictionaryDomainDefinitionsController::class,
        'function' => 'deleteDictionaryDomainDefinition',
        'description' => 'delets a dictionary Domain Definition',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/dictionary/domainfields/sequence',
        'class' => SpiceDictionaryDomainFieldsController::class,
        'function' => 'postDomainFieldsSequence',
        'scope' => 'edit',
        'dictionaries' => ['sysdomainfields', 'syscustomdomainfields'],
        'mcpToolName' => 'save_domain_fields_sequence',
        'description' => 'sets the order of the fields (columns) of a domain: the domain field ids are given in the new order and get the sequence 0, 1, 2, ... Requires an admin user. Returns {"success": true}.',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'fields' => [
                'in' => 'body',
                'description' => 'the ids of the domain fields in their new order',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_GUID,
                'required' => true
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/dictionary/domaindefinition/{id}/activate',
        'class' => SpiceDictionaryDomainDefinitionsController::class,
        'function' => 'activateDictionaryDomainDefinition',
        'scope' => 'edit',
        'dictionaries' => ['sysdomaindefinitions', 'syscustomdomaindefinitions', 'sysdomainfields', 'syscustomdomainfields'],
        'mcpToolName' => 'activate_domain_definition',
        'description' => 'activates a domain definition: sets it and all its domain fields to status a, so dictionary items can use it. Changes nothing in the database tables. Requires an admin user. Returns true.',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'id' => $pathIdParameter('the id of the domain definition to activate')
        ]
    ], [
        'method' => 'delete',
        'route' => '/dictionary/domaindefinition/{id}/activate',
        'class' => SpiceDictionaryDomainDefinitionsController::class,
        'function' => 'deactivateDictionaryDomainDefinition',
        'description' => 'deactivates a dictionary Definition',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/dictionary/domaindefinition/{id}/repairrelated',
        'class' => SpiceDictionaryDomainDefinitionsController::class,
        'function' => 'repairDomainDefinitionRelatedDictionaryItems',
        'description' => 'repair domain definition related dictionary items',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
    // for the domainfieldss
    [
        'method' => 'post',
        'route' => '/dictionary/domainfield/{id}',
        'class' => SpiceDictionaryDomainFieldsController::class,
        'function' => 'postDictionaryDomainField',
        'scope' => 'edit',
        'dictionaries' => ['sysdomainfields', 'syscustomdomainfields'],
        'mcpToolName' => 'save_domain_field',
        'description' => 'creates or updates a domain field, one database column a domain produces for every dictionary item using it (insert if no domain field with this id exists, otherwise update). A single column domain has exactly one domain field named {sysdictionaryitems.name}. The id is a client-generated GUID: a new random GUID for a new field, the existing id to update one; the same id goes in the path and in the body. The body is the domain field row itself: id, sysdomaindefinition_id, name, dbtype, len, fieldtype, required, sysdomainfieldvalidation_id (the enum value list), exclude_from_index, label, sequence, description, status (d for a new field), scope (g|c), version, package; on an update send the complete row as read from get_dictionary_domains. A change to an existing domain only reaches the tables when the definitions using it are repaired. Requires an admin user. Returns the saved domain field.',
        'options' => ['adminOnly' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters' => array_merge(
            ['id' => $pathIdParameter('the id of the domain field, the same GUID as the id in the body')],
            $asBodyParameters([
                'id' => ['type' => ValidationMiddleware::TYPE_GUID, 'required' => true, 'description' => 'the id of the domain field, the same GUID as the id in the path'],
                'sysdomaindefinition_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'required' => true, 'description' => 'the id of the domain the field belongs to'],
                'name' => ['type' => ValidationMiddleware::TYPE_STRING, 'required' => true, 'description' => 'the column name; {sysdictionaryitems.name} is replaced by the name of the dictionary item using the domain (the usual value for a single column domain)', 'example' => '{sysdictionaryitems.name}'],
                'dbtype' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the database type, e.g. varchar, char, text, int, double, date, datetime, bool', 'example' => 'varchar'],
                'len' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the column length, e.g. 255 for a varchar or 36 for a guid; empty for types without a length', 'example' => '100'],
                'fieldtype' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the UI field type, e.g. varchar, enum, multienum, date', 'example' => 'enum'],
                'required' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => '1 forces NOT NULL, 2 forces nullable, 0 lets the dictionary item decide', 'example' => '0'],
                'sysdomainfieldvalidation_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the id of the domain validation providing the allowed values (enum/multienum), empty otherwise'],
                'exclude_from_index' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => '1 to exclude the column from the full text index, 0 otherwise', 'example' => '0'],
                'label' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'optional label name of the column for multi column domains'],
                'sequence' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => 'the position of the column within the domain, starting at 0', 'example' => '0'],
                'description' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'a free text description'],
                'status' => $statusProperty,
                'scope' => $scopeProperty,
                'version' => $versionProperty,
                'package' => $packageProperty,
            ])
        )
    ], [
        'method' => 'delete',
        'route' => '/dictionary/domainfield/{id}',
        'class' => SpiceDictionaryDomainFieldsController::class,
        'function' => 'deleteDictionaryDomainField',
        'description' => 'delets a dictionary Domain Definition',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/dictionary/domainfield/{id}/activate',
        'class' => SpiceDictionaryDomainFieldsController::class,
        'function' => 'activateDictionaryDomainField',
        'scope' => 'edit',
        'dictionaries' => ['sysdomainfields', 'syscustomdomainfields'],
        'mcpToolName' => 'activate_domain_field',
        'description' => 'activates a single domain field (sets status a). Changes nothing in the database tables. Requires an admin user. Returns true.',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'id' => $pathIdParameter('the id of the domain field to activate')
        ]
    ], [
        'method' => 'delete',
        'route' => '/dictionary/domainfield/{id}/activate',
        'class' => SpiceDictionaryDomainFieldsController::class,
        'function' => 'deactivateDictionaryDomainField',
        'description' => 'deactivates a dictionary DoaminField',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
    // for the domainvalidations
    [
        'method' => 'post',
        'route' => '/dictionary/domainvalidation/{id}',
        'class' => SpiceDictionaryDomainValidationsController::class,
        'function' => 'postDictionaryDomainValidation',
        'scope' => 'edit',
        'dictionaries' => ['sysdomainfieldvalidations', 'syscustomdomainfieldvalidations'],
        'mcpToolName' => 'save_domain_validation',
        'description' => 'creates or updates a domain validation, e.g. the value list of an enum or multienum domain (insert if no validation with this id exists, otherwise update); a domain field references it in sysdomainfieldvalidation_id. The id is a client-generated GUID: a new random GUID for a new validation, the existing id to update one; the same id goes in the path and in the body. The body is the validation row itself: id, name (for an enum the domain name), validation_type (enum), validation_parameters, order_by, sort_flag, description, status (a), scope (g|c), version, package. The write is recorded in the currently active change request. Requires an admin user. Returns the saved validation.',
        'options' => ['adminOnly' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters' => array_merge(
            ['id' => $pathIdParameter('the id of the domain validation, the same GUID as the id in the body')],
            $asBodyParameters([
                'id' => ['type' => ValidationMiddleware::TYPE_GUID, 'required' => true, 'description' => 'the id of the validation, the same GUID as the id in the path'],
                'name' => ['type' => ValidationMiddleware::TYPE_STRING, 'required' => true, 'description' => 'the unique name of the validation, for an enum the same as its domain name', 'example' => 'contract_status_dom'],
                'validation_type' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the kind of validation, enum for a value list', 'example' => 'enum'],
                'validation_parameters' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'optional parameters of the validation type, empty for enum'],
                'order_by' => ['type' => ValidationMiddleware::TYPE_ENUM, 'options' => ['sequence', 'enumvalue', 'label'], 'description' => 'how the values are sorted'],
                'sort_flag' => ['type' => ValidationMiddleware::TYPE_ENUM, 'options' => ['asc', 'desc'], 'description' => 'the sort direction of the values'],
                'description' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'a free text description'],
                'status' => $statusProperty,
                'scope' => $scopeProperty,
                'version' => $versionProperty,
                'package' => $packageProperty,
            ])
        )
    ], [
        'method' => 'post',
        'route' => '/dictionary/domainvalidation/{id}/values',
        'class' => SpiceDictionaryDomainValidationsController::class,
        'function' => 'postDictionaryDomainValidationValues',
        'scope' => 'edit',
        'dictionaries' => ['sysdomainfieldvalidationvalues', 'syscustomdomainfieldvalidationvalues'],
        'mcpToolName' => 'save_domain_validation_values',
        'description' => 'replaces the complete value list of a domain validation (enum values): the body is a JSON array of value rows [{"id": "<GUID>", "sysdomainfieldvalidation_id": "<the validation id>", "enumvalue": "in_progress", "valuetype": "string", "label": "LBL_IN_PROGRESS", "sequence": 0, "status": "a", "deleted": 0, "scope": "g"|"c", "version": "...", "package": "..."}]. Values are inserted or updated by id and every existing value of the validation missing from the array is deleted. The writes are recorded in the currently active change request. Requires an admin user. Returns an empty response.',
        'options' => ['adminOnly' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters' => [
            'id' => $pathIdParameter('the id of the domain validation whose values are replaced')
        ]
    ], [
        'method' => 'delete',
        'route' => '/dictionary/domainvalidation/{id}',
        'class' => SpiceDictionaryDomainValidationsController::class,
        'function' => 'deleteDictionaryDomainValidation',
        'description' => 'delets a dictionary Domain Validation',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ],
        'responses' => $openAPI->empty('Successfully deleted the dictionary Domain Validation')
    ],
    // ---
    [
        'method' => 'get',
        'route' => '/dictionary/spicewords',
        'class' => SpiceDictionaryController::class,
        'function' => 'getSpiceWords',
        'scope' => 'read',
        'dictionaries' => ['sysreservedwords'],
        'mcpToolName' => 'get_reserved_words',
        'description' => 'returns the database keywords and reserved words of the supported databases, which must not be used as table or column names. Requires an admin user.',
        'options' => ['noAuth' => false, 'adminOnly' => true],
    ],
    [
        'method' => 'get',
        'route' => '/dictionary/spicewords/reservedwords',
        'class' => SpiceDictionaryController::class,
        'function' => 'checkSpiceWordsInVardefs',
        'description' => 'will check on current column names that are reserved word. USed only in MySQL. ONly for dev purpose. Will be removed.',
        'options' => ['noAuth' => false, 'adminOnly' => true],
    ],
    // for the definitions
    [
        'method' => 'post',
        'route' => '/dictionary/definition/{id}',
        'class' => SpiceDictionaryDefinitionsController::class,
        'function' => 'postDictionaryDefinition',
        'scope' => 'edit',
        'dictionaries' => ['sysdictionarydefinitions', 'syscustomdictionarydefinitions'],
        'mcpToolName' => 'save_dictionary_definition',
        'description' => 'creates or updates a dictionary definition, the metadata of one database table (insert if no definition with this id exists, otherwise update). It does not touch the table itself: a new definition (status d) is created in the database with activate_dictionary_definition, changes to an active one with repair_dictionary_definition. The id is a client-generated GUID: a new random GUID for a new definition, the existing id to update one; the same id goes in the path and in the body. The body is the definition row itself: id, name, tablename, sysdictionary_type, sysdictionary_contenttype, audited, aclaction, description, status, scope (g|c), version, package; on an update send the complete row as read from get_dictionary_definitions. The fields are added separately with save_dictionary_item; a module table normally gets one item referencing the default module template. Requires an admin user. Returns the saved definition.',
        'options' => ['adminOnly' => true],
        'parameters' => array_merge(
            ['id' => $pathIdParameter('the id of the dictionary definition, the same GUID as the id in the body')],
            $asBodyParameters([
                'id' => ['type' => ValidationMiddleware::TYPE_GUID, 'required' => true, 'description' => 'the id of the definition, the same GUID as the id in the path'],
                'name' => ['type' => ValidationMiddleware::TYPE_STRING, 'required' => true, 'description' => 'the unique name of the definition, for a module the singular camelCase object name', 'example' => 'CompanyCodeAsset'],
                'tablename' => ['type' => ValidationMiddleware::TYPE_STRING, 'required' => true, 'description' => 'the database table the definition builds, lowercase', 'example' => 'companycodeassets'],
                'sysdictionary_type' => ['type' => ValidationMiddleware::TYPE_ENUM, 'options' => ['module', 'metadata', 'template', 'relationship', 'system'], 'description' => 'module for the table of a business module, template for a reusable set of fields that other definitions reference, relationship for a join table, metadata/system for technical tables'],
                'sysdictionary_contenttype' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the kind of data the table holds: masterdata, transactionaldata, config, custom_config, local_config or logs', 'example' => 'masterdata'],
                'audited' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => '1 to record field changes in an audit table <tablename>_audit, 0 otherwise', 'example' => '0'],
                'aclaction' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'optional Administration ACL action that grants access to a config table besides admin rights'],
                'description' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'a free text description'],
                'status' => $statusProperty,
                'scope' => $scopeProperty,
                'version' => $versionProperty,
                'package' => $packageProperty,
            ])
        )
    ], [
        'method' => 'delete',
        'route' => '/dictionary/definition/{id}',
        'class' => SpiceDictionaryDefinitionsController::class,
        'function' => 'deleteDictionaryDefinition',
        'description' => 'delets a dictionary Definition',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/dictionary/definition/{id}/activate',
        'class' => SpiceDictionaryDefinitionsController::class,
        'function' => 'activateDictionaryDefinition',
        'scope' => 'edit',
        'dictionaries' => ['sysdictionarydefinitions', 'syscustomdictionarydefinitions', 'sysdictionaryitems', 'syscustomdictionaryitems', 'sysdictionaryindexes', 'syscustomdictionaryindexes', 'sysdictionaryindexitems', 'syscustomdictionaryindexitems', 'sysdictionaryrelationships', 'syscustomdictionaryrelationships'],
        'mcpToolName' => 'activate_dictionary_definition',
        'description' => 'activates a dictionary definition and builds its database table: activates all its draft and inactive items, creates or alters the table with their columns, creates its draft and inactive indexes, activates its relationships and sets the definition to status a. Use it after creating a new definition with its items and indexes. Requires an admin user. Returns null on success, an error otherwise.',
        'options' => ['adminOnly' => true, 'executesDDL' => true],
        'parameters' => [
            'id' => $pathIdParameter('the id of the dictionary definition to activate')
        ]
    ], [
        'method' => 'delete',
        'route' => '/dictionary/definition/{id}/activate',
        'class' => SpiceDictionaryDefinitionsController::class,
        'function' => 'deactivateDictionaryDefinition',
        'description' => 'deactivates a dictionary Definition',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ], [
        'method' => 'put',
        'route' => '/dictionary/definition/{id}/repair',
        'class' => SpiceDictionaryDefinitionsController::class,
        'function' => 'repairDictionaryDefinition',
        'scope' => 'edit',
        'dictionaries' => ['sysdictionarydefinitions', 'syscustomdictionarydefinitions', 'sysdictionaryitems', 'syscustomdictionaryitems', 'sysdictionaryindexes', 'syscustomdictionaryindexes', 'sysdictionaryindexitems', 'syscustomdictionaryindexitems', 'sysdictionaryrelationships', 'syscustomdictionaryrelationships'],
        'mcpToolName' => 'repair_dictionary_definition',
        'description' => 'repairs the database table of ONE dictionary definition immediately: creates the table or adds and alters its columns and indexes so they match the active items and indexes of the definition (columns are never dropped), creates the audit table of an audited definition and reorders the columns where the database supports it. Run preview_dictionary_repair first and check the SQL. Templates are never repaired. Requires an admin user. Returns {"success": true, "sql": "<the statements executed>"}.',
        'options' => ['adminOnly' => true, 'executesDDL' => true],
        'parameters' => [
            'id' => $pathIdParameter('the id of the dictionary definition whose table is repaired')
        ]
    ],[
        'method' => 'put',
        'route' => '/dictionary/template/{id}/repairrelated',
        'class' => SpiceDictionaryDefinitionsController::class,
        'function' => 'repairTemplateRelatedDictionaries',
        'description' => 'repairs a template related dictionaries',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ], [
        'method' => 'get',
        'route' => '/dictionary/definition/{id}/reshuffle',
        'class' => SpiceDictionaryDefinitionsController::class,
        'function' => 'getDictionaryDefinitionReshuffleInfo',
        'description' => 'returns the record count of the dictionary table and whether the database can reorder its columns in place, so the caller can warn before a rebuild',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'id of the dictionary definition to be reshuffled',
                'type' => ValidationMiddleware::TYPE_GUID,
                'example' => 'f678cb63-4d2a-22b4-cfa4-d5cbfd9c4ccc'
            ]
        ]
    ], [
        'method' => 'put',
        'route' => '/dictionary/definition/{id}/reshuffle',
        'class' => SpiceDictionaryDefinitionsController::class,
        'function' => 'reshuffleDictionaryDefinition',
        'description' => 'reshuffles a dictionary Definition',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
    // for the items
    [
        'method' => 'post',
        'route' => '/dictionary/item/{id}',
        'class' => SpiceDictionaryItemsController::class,
        'function' => 'postDictionaryItem',
        'scope' => 'edit',
        'dictionaries' => ['sysdictionaryitems', 'syscustomdictionaryitems'],
        'mcpToolName' => 'save_dictionary_item',
        'description' => 'creates or updates ONE dictionary item, a field of a dictionary definition (insert if no item with this id exists, otherwise update). It does not touch the table: a new item (status d) gets its column with activate_dictionary_item, a change to an active item reaches the table with repair_dictionary_definition. The id is a client-generated GUID: a new random GUID for a new item, the existing id to update one; the same id goes in the path and in the body. The body is the item row itself: id, sysdictionarydefinition_id, name, sysdomaindefinition_id (the field type, e.g. the varchar255, guid, date or an enum domain) or sysdictionary_ref_id (to pull in all fields of a template instead), label, required, non_db, default_value, sequence, status, scope (g|c), version, package and the other flags; on an update send the complete row as read from get_dictionary_definitions. The write is recorded in the currently active change request. Requires an admin user. Returns {"success": true}.',
        'options' => ['adminOnly' => true],
        'parameters' => array_merge(
            ['id' => $pathIdParameter('the id of the dictionary item, the same GUID as the id in the body')],
            $asBodyParameters($itemProperties)
        )
    ],
    [
        'method' => 'post',
        'route' => '/dictionary/items',
        'class' => SpiceDictionaryItemsController::class,
        'function' => 'postDictionaryItems',
        'scope' => 'edit',
        'dictionaries' => ['sysdictionaryitems', 'syscustomdictionaryitems'],
        'mcpToolName' => 'save_dictionary_items',
        'description' => 'creates or updates several dictionary items (fields) in one call, each inserted if no item with its id exists, otherwise updated; same rules and row shape as save_dictionary_item. The body is {"items": [<item row>, ...]}, each row with a client-generated GUID as id. The writes are recorded in the currently active change request. Requires an admin user. Returns {"success": true}.',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'items' => [
                'in' => 'body',
                'description' => 'the dictionary item rows to save',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'items' => ['type' => ValidationMiddleware::TYPE_OBJECT, 'properties' => $itemProperties],
                'required' => true
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/dictionary/items/sequence',
        'class' => SpiceDictionaryItemsController::class,
        'function' => 'postDictionaryItemsSequence',
        'scope' => 'edit',
        'dictionaries' => ['sysdictionaryitems', 'syscustomdictionaryitems'],
        'mcpToolName' => 'save_dictionary_items_sequence',
        'description' => 'sets the order of the items (fields) of a dictionary definition: the item ids are given in the new order and get the sequence 0, 1, 2, ... It does not reorder the table columns. Requires an admin user. Returns {"success": true}.',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'items' => [
                'in' => 'body',
                'description' => 'the ids of the dictionary items in their new order',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_GUID,
                'required' => true
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/dictionary/item/{id}',
        'class' => SpiceDictionaryItemsController::class,
        'function' => 'deleteDictionaryItem',
        'description' => 'posts a dictionary Index',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/dictionary/item/{id}/activate',
        'class' => SpiceDictionaryItemsController::class,
        'function' => 'activateDictionaryItem',
        'scope' => 'edit',
        'dictionaries' => ['sysdictionaryitems', 'syscustomdictionaryitems', 'sysdictionaryindexes', 'syscustomdictionaryindexes', 'sysdictionaryindexitems', 'syscustomdictionaryindexitems'],
        'mcpToolName' => 'activate_dictionary_item',
        'description' => 'activates a dictionary item and adds it to the database table of an active definition: sets the item to status a and creates or alters its column(s) as its domain defines them; for an item referencing a template it adds all template fields and the template indexes. Use it after adding an item to an existing, active definition. Requires an admin user. Returns {"success": [the field definitions built]}.',
        'options' => ['adminOnly' => true, 'executesDDL' => true],
        'parameters' => [
            'id' => $pathIdParameter('the id of the dictionary item to activate')
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/dictionary/item/{id}/activate',
        'class' => SpiceDictionaryItemsController::class,
        'function' => 'deactivateDictionaryItem',
        'description' => 'posts a dictionary Index',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
    // for the indexes
    [
        'method' => 'post',
        'route' => '/dictionary/index/{id}',
        'class' => SpiceDictionaryIndexesController::class,
        'function' => 'postDictionaryIndex',
        'scope' => 'edit',
        'dictionaries' => ['sysdictionaryindexes', 'syscustomdictionaryindexes', 'sysdictionaryindexitems', 'syscustomdictionaryindexitems'],
        'mcpToolName' => 'save_dictionary_index',
        'description' => 'creates or updates a dictionary index of a definition together with its columns (insert if no index with this id exists, otherwise update). It does not touch the table: create the database index with activate_dictionary_index. The id is a client-generated GUID: a new random GUID for a new index, the existing id to update one; the same id goes in the path and in index.id. The body is {"index": {id, sysdictionarydefinition_id, name, indextype (primary|unique|index), description, status (d for a new index), scope (g|c), version, package}, "items": [{id, sysdictionaryindex_id, sysdictionaryitem_id, sequence, status, scope, version, package}, ...]}; items is the complete list of the index columns, existing index items missing from it are deleted. The writes are recorded in the currently active change request. Requires an admin user. Returns the index as built for the database.',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => $pathIdParameter('the id of the dictionary index, the same GUID as index.id in the body'),
            'index' => [
                'in' => 'body',
                'description' => 'the index row',
                'type' => ValidationMiddleware::TYPE_OBJECT,
                'properties' => $indexProperties,
                'required' => true
            ],
            'items' => [
                'in' => 'body',
                'description' => 'the complete list of the index columns, each a dictionary item of the definition in its position',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'items' => ['type' => ValidationMiddleware::TYPE_OBJECT, 'properties' => $indexItemProperties],
                'required' => true
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/dictionary/index/{id}',
        'class' => SpiceDictionaryIndexesController::class,
        'function' => 'deleteDictionaryIndex',
        'description' => 'deletes a dictionary Index and its items',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/dictionary/index/{id}/activate',
        'class' => SpiceDictionaryIndexesController::class,
        'function' => 'activateDictionaryIndex',
        'scope' => 'edit',
        'dictionaries' => ['sysdictionaryindexes', 'syscustomdictionaryindexes', 'sysdictionaryindexitems', 'syscustomdictionaryindexitems'],
        'mcpToolName' => 'activate_dictionary_index',
        'description' => 'activates a dictionary index: creates the index on the database table if it does not exist yet (not for templates) and sets it to status a. Requires an admin user. Returns {"success": true}.',
        'options' => ['adminOnly' => true, 'executesDDL' => true],
        'parameters' => [
            'id' => $pathIdParameter('the id of the dictionary index to activate')
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/dictionary/index/{id}/activate',
        'class' => SpiceDictionaryIndexesController::class,
        'function' => 'dropDictionaryIndex',
        'description' => 'drops a dictionary Index',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
    // for the relationships
    [
        'method' => 'post',
        'route' => '/dictionary/relationship/{id}',
        'class' => SpiceDictionaryRelationshipsController::class,
        'function' => 'postDictionaryRelationship',
        'scope' => 'edit',
        'dictionaries' => ['sysdictionaryrelationships', 'syscustomdictionaryrelationships', 'sysdictionaryrelationshippolymorphs', 'syscustomdictionaryrelationshippolymorphs', 'sysdictionaryrelationshipfields', 'syscustomdictionaryrelationshipfields'],
        'mcpToolName' => 'save_dictionary_relationship',
        'description' => 'creates or updates a relationship between two dictionary definitions, which gives both modules their link (and relate) fields (insert if no relationship with this id exists, otherwise update). The id is a client-generated GUID: a new random GUID for a new relationship, the existing id to update one; the same id goes in the path and in relationship.id. The body is {"relationship": {the relationship row}, "relationshippolymorphs": [...], "relationshipFields": [...]}. one-to-many: lhs is the one side, rhs the many side and rhs_sysdictionaryitem_id its foreign key item (create that guid item first). many-to-many: additionally the join table definition and its two key items in the join_ columns, lhs/rhs_sysdictionaryitem_id are the id items of both sides. one-to-many-polymorph: lhs columns empty, rhs_sysdictionaryitem_id the parent_id item, relationship_role_column the parent_type item, and one relationshippolymorphs entry per module that can be the parent (for an existing relationship the list replaces the current one). many-to-many-polymorph: lhs is the module the links start from, rhs columns empty, the join table definition with join_lhs (the lhs key), join_rhs (the parent_id item) and relationship_role_column (the parent_type item), and one relationshippolymorphs entry per module that can be linked (its id item as lhs_sysdictionaryitem_id, rhs_link_name the link back); the lhs module gets the link <lhs_linkname>_<table of the module> per entry. relationshipFields expose join table fields on a module. The writes are recorded in the currently active change request. Requires an admin user. Returns {"success": true}.',
        'options' => ['adminOnly' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters' => [
            'id' => $pathIdParameter('the id of the relationship, the same GUID as relationship.id in the body'),
            'relationship' => [
                'in' => 'body',
                'description' => 'the relationship row',
                'type' => ValidationMiddleware::TYPE_OBJECT,
                'properties' => [
                    'id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the id of the relationship, the same GUID as the id in the path'],
                    'name' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the name of the relationship, usually the same as relationship_name'],
                    'relationship_name' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the unique name of the relationship, e.g. accounts_opportunities'],
                    'relationship_type' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'one-to-many / many-to-one (lhs is the one side, rhs the many side holding the foreign key), many-to-many (with a join table), many-to-many-self, many-to-many-bean, one-to-many-polymorph (rhs has parent_id/parent_type, lhs is empty) or many-to-many-polymorph (join table with parent_id/parent_type, rhs is empty)'],
                    'lhs_sysdictionarydefinition_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the dictionary definition of the left (one) side, empty for a polymorph relationship'],
                    'lhs_sysdictionaryitem_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the key item of the left side, usually its id item (49f943a4-cfc1-3d59-a6b7-fbb5bd086199 for modules using the default module template)'],
                    'lhs_linkname' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the name of the link on the left side pointing to the right side records, e.g. opportunities'],
                    'lhs_linklabel' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the label name of the left side link'],
                    'lhs_linkdefault' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => '1 if this is the default link of the left side to the right module, 0 otherwise'],
                    'rhs_sysdictionarydefinition_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the dictionary definition of the right (many) side'],
                    'rhs_sysdictionaryitem_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'one-to-many: the foreign key item on the right side (e.g. account_id); many-to-many: the id item of the right side; polymorph: the parent_id item'],
                    'rhs_linkname' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the name of the link on the right side pointing back to the left side record, e.g. accounts'],
                    'rhs_linklabel' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the label name of the right side link'],
                    'rhs_relatename' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the name of the relate field on the right side showing the left side record\'s name, e.g. account_name'],
                    'rhs_relatelabel' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the label name of the right side relate field'],
                    'rhs_linkdefault' => ['type' => ValidationMiddleware::TYPE_NUMERIC, 'description' => '1 if this is the default link of the right side to the left module, 0 otherwise'],
                    'join_sysdictionarydefinition_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'many-to-many only: the dictionary definition of the join table'],
                    'join_lhs_sysdictionaryitem_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'many-to-many only: the join table item holding the left side id'],
                    'join_rhs_sysdictionaryitem_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'many-to-many only: the join table item holding the right side id'],
                    'relationship_role_column' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'polymorph: the id of the parent_type item; otherwise an optional discriminator column'],
                    'relationship_role_column_value' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'optional value the role column must have for this relationship'],
                    'description' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'a free text description'],
                    'status' => $statusProperty,
                    'scope' => $scopeProperty,
                    'version' => $versionProperty,
                    'package' => $packageProperty,
                ],
                'required' => true
            ],
            'relationshippolymorphs' => [
                'in' => 'body',
                'description' => 'one-to-many-polymorph and many-to-many-polymorph only: one entry per module that can be the parent or be linked',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'items' => ['type' => ValidationMiddleware::TYPE_OBJECT, 'properties' => [
                    'id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the id of the polymorph entry, a new random GUID for a new one'],
                    'relationship_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the id of the polymorph relationship'],
                    'relationship_name' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'a unique name for this parent, e.g. <parentplural>_<manyplural>_parent'],
                    'lhs_sysdictionarydefinition_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the dictionary definition of the module that can be a parent'],
                    'lhs_sysdictionaryitem_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the id item of that parent module'],
                    'rhs_link_name' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the name of the link from the child back to this parent'],
                    'rhs_link_label' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the label name of that link'],
                    'status' => $statusProperty,
                    'scope' => $scopeProperty,
                    'version' => $versionProperty,
                    'package' => $packageProperty,
                ]]
            ],
            'relationshipFields' => [
                'in' => 'body',
                'description' => 'optional join table fields exposed on one of the modules',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'items' => ['type' => ValidationMiddleware::TYPE_OBJECT, 'properties' => [
                    'id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the id of the relationship field, a new random GUID for a new one'],
                    'sysdictionaryrelationship_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the id of the relationship'],
                    'sysdictionarydefinition_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the dictionary definition (side) the field is exposed on'],
                    'sysdictionaryitem_id' => ['type' => ValidationMiddleware::TYPE_GUID, 'description' => 'the join table item holding the value'],
                    'map_to_fieldname' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'the name of the field the value is exposed as on the module'],
                    'description' => ['type' => ValidationMiddleware::TYPE_STRING, 'description' => 'a free text description'],
                    'status' => $statusProperty,
                    'scope' => $scopeProperty,
                    'version' => $versionProperty,
                    'package' => $packageProperty,
                ]]
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/dictionary/relationship/{id}',
        'class' => SpiceDictionaryRelationshipsController::class,
        'function' => 'deleteDictionaryRelationship',
        'description' => 'deletes a Relationship',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/dictionary/relationship/{id}/activate',
        'class' => SpiceDictionaryRelationshipsController::class,
        'function' => 'activate',
        'scope' => 'edit',
        'dictionaries' => ['sysdictionaryrelationships', 'syscustomdictionaryrelationships'],
        'mcpToolName' => 'activate_dictionary_relationship',
        'description' => 'activates a relationship (sets status a) so its link fields are built for both modules. Changes nothing in the database tables. Requires an admin user. Returns {"success": {...}}.',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => $pathIdParameter('the id of the relationship to activate')
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/dictionary/relationship/{id}/activate',
        'class' => SpiceDictionaryRelationshipsController::class,
        'function' => 'deactivate',
        'description' => 'deactivates  relationshipü',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/dictionary/dbcolumns/mismatch/{dictionaryName}',
        'class' => SpiceDictionaryController::class,
        'function' => 'getDBColumnsMismatch',
        'description' => 'get required db columns with null rows and rows with truncate values',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'dictionaryName' => [
                'in' => 'path',
                'description' => 'name of the dictionary definition',
                'type' => ValidationMiddleware::TYPE_STRING
            ]
        ]
    ],
    [
        'method' => 'put',
        'route' => '/dictionary/dbcolumn/mismatch/length/{dictionaryName}',
        'class' => SpiceDictionaryController::class,
        'function' => 'truncateDBColumn',
        'description' => 'update null db rows with null values',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'dictionaryName' => [
                'in' => 'path',
                'description' => 'name of the dictionary definition',
                'type' => ValidationMiddleware::TYPE_STRING
            ],
            'column' => [
                'in' => 'body',
                'description' => 'column to fix',
                'type' => ValidationMiddleware::TYPE_STRING
            ]
        ]
    ],
    [
        'method' => 'put',
        'route' => '/dictionary/dbcolumn/mismatch/notnull/{dictionaryName}',
        'class' => SpiceDictionaryController::class,
        'function' => 'setDBColumnNullRows',
        'description' => 'update null db rows with null values',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'dictionaryName' => [
                'in' => 'path',
                'description' => 'name of the dictionary definition',
                'type' => ValidationMiddleware::TYPE_STRING
            ],
            'column' => [
                'in' => 'body',
                'description' => 'column to fix',
                'type' => ValidationMiddleware::TYPE_STRING
            ],
            'value' => [
                'in' => 'body',
                'description' => 'value to be set for the null rows',
                'type' => ValidationMiddleware::TYPE_COMPLEX
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/dictionary/dbcolumn/{column}/mismatch/notnull/{dictionaryName}',
        'class' => SpiceDictionaryController::class,
        'function' => 'deleteDBColumnNullRows',
        'description' => 'delete null db rows',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'dictionaryName' => [
                'in' => 'path',
                'description' => 'name of the dictionary definition',
                'type' => ValidationMiddleware::TYPE_STRING
            ],
            'column' => [
                'in' => 'path',
                'description' => 'column to fix',
                'type' => ValidationMiddleware::TYPE_STRING
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/dictionary/definition/{id}/export/json',
        'class' => SpiceDictionaryController::class,
        'function' => 'exportDictionaryDefinitionJson',
        'description' => 'Export a dictionary definition as JSON',
        'options' => ['adminOnly' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => 'id of the dictionary definition',
                'type' => ValidationMiddleware::TYPE_GUID
            ]
        ]
    ],
];

/**
 * register the Extension
 */
$RESTManager->registerExtension('dictionary', '1.0', [], $routes);
