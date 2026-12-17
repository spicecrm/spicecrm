<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceUI\api\controllers\CoreController;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * one api extension registered in the system, the version it registers itself with and the config it publishes
 */
$apiExtensionSchema = [
    'type' => ValidationMiddleware::TYPE_OBJECT,
    'description' => 'one registered api extension, keyed by the name of that extension',
    'properties' => [
        'version' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the version the extension registers itself with',
            'example' => '2.0'
        ],
        'config' => [
            'type' => ValidationMiddleware::TYPE_OBJECT,
            'description' => 'the config values the extension publishes to the frontend, the keys depend on the extension and are empty when it publishes none',
            'additionalProperties' => true
        ]
    ]
];

/**
 * one language the system is installed with, as the frontend offers it for selection
 */
$systemLanguageSchema = [
    'type' => ValidationMiddleware::TYPE_OBJECT,
    'description' => 'one language installed in the system',
    'properties' => [
        'language_code' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the code of the language, the key the translations are stored under',
            'example' => 'de_DE'
        ],
        'language_name' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the name of the language as it is shown for selection',
            'example' => 'Deutsch'
        ],
        'system_language' => [
            'type' => ValidationMiddleware::TYPE_BOOL,
            'description' => 'whether the ui can be displayed in the language, only these are returned before a user is authenticated',
            'example' => '1'
        ],
        'communication_language' => [
            'type' => ValidationMiddleware::TYPE_BOOL,
            'description' => 'whether the language can be used to communicate with a customer, e.g. on an email template',
            'example' => '1'
        ]
    ]
];

/**
 * one translated label, in the three lengths a label is translated in
 */
$systemLanguageLabelSchema = [
    'type' => ValidationMiddleware::TYPE_OBJECT,
    'description' => 'the translations of one label, keyed by the name of that label',
    'properties' => [
        'default' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the translation used wherever no length is asked for',
            'example' => 'Account'
        ],
        'short' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the short translation, empty when the label is not translated in that length',
            'example' => 'Acc.'
        ],
        'long' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the long translation, empty when the label is not translated in that length',
            'example' => 'Account'
        ]
    ]
];

/**
 * one asset of the system, the branding values the frontend renders before a user is authenticated
 */
$systemAssetSchema = [
    'type' => ValidationMiddleware::TYPE_OBJECT,
    'description' => 'one system asset, an image or a color setting',
    'properties' => [
        'assetkey' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the name the asset is filed under',
            'example' => 'loginimage'
        ],
        'assetvalue' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the value of the asset, an image as a data url and a color as its css notation',
            'example' => '#00396b'
        ]
    ]
];

/**
 * one ui route of the system, the frontend path and the component rendering it
 */
$systemUiRouteSchema = [
    'type' => ValidationMiddleware::TYPE_OBJECT,
    'description' => 'one ui route as it is configured in the route management',
    'properties' => [
        'id' => [
            'type' => ValidationMiddleware::TYPE_GUID,
            'description' => 'id of the route',
            'example' => '335115fd-5e75-5d34-5b33-6a82b0b19daa'
        ],
        'path' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the frontend path the route is navigated with, the parameters of it prefixed with a colon',
            'example' => 'module/:module/:id'
        ],
        'component' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the name of the component rendered for the route',
            'example' => 'ObjectRecordDetails'
        ],
        'loginrequired' => [
            'type' => ValidationMiddleware::TYPE_BOOL,
            'description' => 'whether the route can only be navigated by an authenticated user, the routes returned as public routes are the ones where it is not set',
            'example' => '0'
        ]
    ],
    'additionalProperties' => true
];

/**
 * the routes reachable without a login, with the component and module definitions needed to render them
 */
$systemPublicRoutesSchema = [
    'type' => ValidationMiddleware::TYPE_OBJECT,
    'description' => 'the ui routes that can be navigated without a login, together with everything needed to render them before the metadata is loaded',
    'properties' => [
        'routes' => [
            'type' => ValidationMiddleware::TYPE_ARRAY,
            'description' => 'the routes that do not require a login',
            'items' => ['$ref' => '#/components/schemas/SystemUiRoute']
        ],
        'componentDefs' => [
            'type' => ValidationMiddleware::TYPE_OBJECT,
            'description' => 'the definition of every component one of the routes renders, keyed by the component name',
            'additionalProperties' => true
        ],
        'moduleDefs' => [
            'type' => ValidationMiddleware::TYPE_OBJECT,
            'description' => 'the definition of every module one of those components belongs to, keyed by the module name',
            'additionalProperties' => true
        ]
    ]
];

/**
 * one route of the api as the rest manager holds it in its route table
 */
$apiRouteSchema = [
    'type' => ValidationMiddleware::TYPE_OBJECT,
    'description' => 'one registered api route, the definition the extension registered it with enriched with where it came from',
    'properties' => [
        'method' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the http method the route is called with, in lower case',
            'example' => 'post'
        ],
        'route' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the path of the route, the path parameters of it in curly braces',
            'example' => '/module/{beanName}/{id}'
        ],
        'class' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the fully qualified name of the controller class handling the route',
            'example' => 'SpiceCRM\\includes\\SpiceUI\\api\\controllers\\CoreController'
        ],
        'function' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the method of that class handling the route',
            'example' => 'getSysinfo'
        ],
        'summary' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the short description of the route, absent when the route does not carry one',
            'example' => 'loads the specific language strings'
        ],
        'description' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'what the route does',
            'example' => 'get vital system information for the startup'
        ],
        'scope' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the oauth scope the route belongs to, absent when the route is not scoped',
            'example' => 'search'
        ],
        'extension' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the name of the api extension the route was registered by',
            'example' => 'core'
        ],
        'custom' => [
            'type' => ValidationMiddleware::TYPE_BOOL,
            'description' => 'whether the route was registered from the custom tree rather than from the core one',
            'example' => '0'
        ],
        'options' => [
            'type' => ValidationMiddleware::TYPE_OBJECT,
            'description' => 'the options the route is registered with, an option that is not set is absent',
            'properties' => [
                'noAuth' => [
                    'type' => ValidationMiddleware::TYPE_BOOL,
                    'description' => 'whether the route can be called without an authenticated user',
                    'example' => '0'
                ],
                'adminOnly' => [
                    'type' => ValidationMiddleware::TYPE_BOOL,
                    'description' => 'whether the route can only be called by an admin',
                    'example' => '0'
                ],
                'validate' => [
                    'type' => ValidationMiddleware::TYPE_BOOL,
                    'description' => 'whether the parameters of the route are run through the validation middleware',
                    'example' => '1'
                ],
                'excludeBodyValidation' => [
                    'type' => ValidationMiddleware::TYPE_BOOL,
                    'description' => 'whether the body is left out of that validation, for a route taking a body of a shape that cannot be declared',
                    'example' => '0'
                ]
            ],
            'additionalProperties' => true
        ],
        'parameters' => [
            'type' => ValidationMiddleware::TYPE_OBJECT,
            'description' => 'the parameters the route takes keyed by the parameter name, each one with its in, type, description and whether it is required',
            'additionalProperties' => true
        ],
        'responses' => [
            'type' => ValidationMiddleware::TYPE_OBJECT,
            'description' => 'the documented responses of the route keyed by the http status code, absent when the route documents none',
            'additionalProperties' => true
        ]
    ]
];

/**
 * one http error the frontend collected and hands over to be written to the log
 */
$httpErrorReportSchema = [
    'type' => ValidationMiddleware::TYPE_OBJECT,
    'description' => 'one http error that occurred in the frontend',
    'properties' => [
        'clientTime' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the time the error occurred, taken from the clock of the client',
            'example' => '2026-01-31T14:22:05.123Z'
        ],
        'clientInfo' => [
            'type' => ValidationMiddleware::TYPE_OBJECT,
            'description' => 'who was logged in on the client when the error occurred',
            'properties' => [
                'sessionId' => [
                    'type' => ValidationMiddleware::TYPE_STRING,
                    'description' => 'the session the failed request was sent with',
                    'example' => '335115fd-5e75-5d34-5b33-6a82b0b19daa'
                ],
                'userId' => [
                    'type' => ValidationMiddleware::TYPE_GUID,
                    'description' => 'id of the user the session belongs to',
                    'example' => '1'
                ],
                'userName' => [
                    'type' => ValidationMiddleware::TYPE_STRING,
                    'description' => 'the user name of that user',
                    'example' => 'admin'
                ]
            ]
        ],
        'route' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the route that was called when the error occurred',
            'example' => 'module/Accounts'
        ],
        'method' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the http method the route was called with',
            'example' => 'GET'
        ],
        'getParams' => [
            'type' => ValidationMiddleware::TYPE_OBJECT,
            'description' => 'the query parameters the route was called with, null when there were none',
            'additionalProperties' => true
        ],
        'body' => [
            'type' => ValidationMiddleware::TYPE_OBJECT,
            'description' => 'the body the route was called with, null when there was none',
            'additionalProperties' => true
        ],
        'error' => [
            'type' => ValidationMiddleware::TYPE_COMPLEX,
            'description' => 'the error itself as the http client reported it'
        ]
    ]
];

/**
 * one ip client and whether the route grants it access
 */
$ipClientSchema = [
    'type' => ValidationMiddleware::TYPE_OBJECT,
    'description' => 'one ip client and the access it has on the route',
    'properties' => [
        'name' => [
            'type' => ValidationMiddleware::TYPE_STRING,
            'description' => 'the name of the ip client',
            'example' => 'callcenter'
        ],
        'access' => [
            'type' => ValidationMiddleware::TYPE_BOOL,
            'description' => 'whether the client may call the route',
            'example' => '1'
        ],
        'active' => [
            'type' => ValidationMiddleware::TYPE_BOOL,
            'description' => 'whether the ip client itself is switched on, absent for a client that no longer exists in the ip client administration',
            'example' => '1'
        ],
        'fixDefined' => [
            'type' => ValidationMiddleware::TYPE_BOOL,
            'description' => 'true for a client granted access in the route definition itself, absent for the configured ones - such an entry cannot be revoked here',
            'example' => '1'
        ],
        'notDefined' => [
            'type' => ValidationMiddleware::TYPE_BOOL,
            'description' => 'true when the route grants access to a client that no longer exists in the ip client administration, absent otherwise',
            'example' => '1'
        ]
    ]
];

$routes = [
    [
        'method'      => 'get',
        'route'       => '/',
        'class'       => CoreController::class,
        'function'    => 'getExtensions',
        'description' => 'get the loaded Extensions',
        'options'     => ['noAuth' => true],
        'schemas'     => [
            'ApiExtension' => $apiExtensionSchema,
        ],
        'responses'   => [
            '200' => [
                'description' => 'the version of the api and the extensions registered in it. The extensions tell a client which features the backend offers and carry the config each of them publishes. An unauthenticated request only gets the extensions the login needs, an authenticated one gets every extension.',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_OBJECT,
                            'properties' => [
                                'version' => [
                                    'type' => ValidationMiddleware::TYPE_STRING,
                                    'description' => 'the version of the api itself',
                                    'example' => '2.0'
                                ],
                                'extensions' => [
                                    'type' => ValidationMiddleware::TYPE_OBJECT,
                                    'description' => 'the registered extensions keyed by the extension name',
                                    'additionalProperties' => ['$ref' => '#/components/schemas/ApiExtension']
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/sysinfo',
        'class'       => CoreController::class,
        'function'    => 'getSysinfo',
        'description' => 'get the system information the login screen needs, the first call of the application lifecycle',
        'options'     => ['noAuth' => true],
        'schemas'     => [
            'ApiExtension' => $apiExtensionSchema,
            'SystemLanguage' => $systemLanguageSchema,
            'SystemLanguageLabel' => $systemLanguageLabelSchema,
            'SystemAsset' => $systemAssetSchema,
            'SystemUiRoute' => $systemUiRouteSchema,
            'SystemPublicRoutes' => $systemPublicRoutesSchema,
        ],
        'responses'   => [
            '200' => [
                'description' => 'everything the frontend needs before a user is authenticated - the branding, the languages the login can be shown in, the labels the login screen uses, the routes reachable without a login and the extensions the login offers. It answers anonymous requests, so it carries no system version, no system settings and no other extension - all of that is returned by /sysinfo/session.',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_OBJECT,
                            'properties' => [
                                'startup_mode' => [
                                    'type' => ValidationMiddleware::TYPE_STRING,
                                    'description' => 'the mode the system was started in, "recovery" or "maintenance" while one of them is switched on, null in normal operation',
                                    'example' => 'maintenance'
                                ],
                                'name' => [
                                    'type' => ValidationMiddleware::TYPE_STRING,
                                    'description' => 'the name of the system, shown as the title of the browser tab',
                                    'example' => 'SpiceCRM'
                                ],
                                'extensions' => [
                                    'type' => ValidationMiddleware::TYPE_OBJECT,
                                    'description' => 'only the api extensions the login needs (login, userpassword, oauth2, theme, google_oauth, msgraphconfig), keyed by the extension name',
                                    'additionalProperties' => ['$ref' => '#/components/schemas/ApiExtension']
                                ],
                                'languages' => [
                                    'type' => ValidationMiddleware::TYPE_OBJECT,
                                    'description' => 'the languages the login screen can be shown in, plus the labels it needs to render before the language load has run',
                                    'properties' => [
                                        'available' => [
                                            'type' => ValidationMiddleware::TYPE_ARRAY,
                                            'description' => 'the installed system languages, in the sort sequence they are configured with',
                                            'items' => ['$ref' => '#/components/schemas/SystemLanguage']
                                        ],
                                        'default' => [
                                            'type' => ValidationMiddleware::TYPE_STRING,
                                            'description' => 'the code of the default language, empty when none is flagged as the default',
                                            'example' => 'en_us'
                                        ],
                                        'required_labels' => [
                                            'type' => ValidationMiddleware::TYPE_OBJECT,
                                            'description' => 'the labels the login, the password change and the two factor authentication need, translated into the system default language and keyed by the label name',
                                            'additionalProperties' => ['$ref' => '#/components/schemas/SystemLanguageLabel']
                                        ]
                                    ]
                                ],
                                'assets' => [
                                    'type' => ValidationMiddleware::TYPE_ARRAY,
                                    'description' => 'the branding assets of the system, the same ones the sysassets route returns',
                                    'items' => ['$ref' => '#/components/schemas/SystemAsset']
                                ],
                                'publicRoutes' => [
                                    '$ref' => '#/components/schemas/SystemPublicRoutes'
                                ],
                                'loginSidebarUrl' => [
                                    'type' => ValidationMiddleware::TYPE_ONE_OF,
                                    'description' => 'the page shown in the sidebar of the login screen',
                                    'oneOfSchemas' => [
                                        [
                                            'type' => ValidationMiddleware::TYPE_STRING,
                                            'description' => 'the url of the page to show in the login sidebar',
                                            'example' => 'https://www.spicecrm.com/'
                                        ],
                                        [
                                            'type' => ValidationMiddleware::TYPE_BOOL,
                                            'description' => 'false when no url is configured'
                                        ]
                                    ]
                                ],
                                'displayloginsidebar' => [
                                    'type' => ValidationMiddleware::TYPE_BOOL,
                                    'description' => 'whether the login screen shows the sidebar at all, false when the setting is not configured',
                                    'example' => '1'
                                ],
                                'allowForgotPass' => [
                                    'type' => ValidationMiddleware::TYPE_BOOL,
                                    'description' => 'whether the login screen offers to reset a forgotten password',
                                    'example' => '1'
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/sysinfo/session',
        'class'       => CoreController::class,
        'function'    => 'getSessionSysInfo',
        'description' => 'get the system information an authenticated session needs, loaded right after the login',
        'options'     => ['noAuth' => false],
        'schemas'     => [
            'ApiExtension' => $apiExtensionSchema,
        ],
        'responses'   => [
            '200' => [
                'description' => 'the system information that is only handed to an authenticated session - the system version, the system settings the frontend has to know upfront, every registered api extension, the socket server and the session lifetime. The frontend loads it as the first system load task after the login, before the metadata and the language.',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_OBJECT,
                            'properties' => [
                                'version' => [
                                    'type' => ValidationMiddleware::TYPE_STRING,
                                    'description' => 'the version of the installed system',
                                    'example' => '2026.01.001'
                                ],
                                'systemsettings' => [
                                    'type' => ValidationMiddleware::TYPE_OBJECT,
                                    'description' => 'the system settings the frontend has to know upfront',
                                    'properties' => [
                                        'upload_maxsize' => [
                                            'type' => ValidationMiddleware::TYPE_NUMERIC,
                                            'description' => 'the largest file size accepted for an upload, in bytes',
                                            'example' => '30000000'
                                        ],
                                        'stack_trace_errors' => [
                                            'type' => ValidationMiddleware::TYPE_BOOL,
                                            'description' => 'whether the backend adds a stack trace to an error response',
                                            'example' => '0'
                                        ],
                                        'international_email_addresses' => [
                                            'type' => ValidationMiddleware::TYPE_BOOL,
                                            'description' => 'whether email addresses with international characters are accepted, 0 when the setting is not configured',
                                            'example' => '0'
                                        ],
                                        'translatable_fields' => [
                                            'type' => ValidationMiddleware::TYPE_BOOL,
                                            'description' => 'whether field values can be maintained in several languages, 0 when the setting is not configured',
                                            'example' => '0'
                                        ]
                                    ]
                                ],
                                'extensions' => [
                                    'type' => ValidationMiddleware::TYPE_OBJECT,
                                    'description' => 'every registered api extension keyed by the extension name, the same ones the root route returns to an authenticated session',
                                    'additionalProperties' => ['$ref' => '#/components/schemas/ApiExtension']
                                ],
                                'socket_frontend' => [
                                    'type' => ValidationMiddleware::TYPE_STRING,
                                    'description' => 'the url of the socket server the frontend connects to, null when no socket is configured',
                                    'example' => 'https://socket.example.com'
                                ],
                                'ChangeRequestRequired' => [
                                    'type' => ValidationMiddleware::TYPE_BOOL,
                                    'description' => 'whether a change request has to be entered before a configuration change can be saved',
                                    'example' => '0'
                                ],
                                'sessionMaxLifetime' => [
                                    'type' => ValidationMiddleware::TYPE_NUMERIC,
                                    'description' => 'the time a session survives without a request, in seconds, as the php session garbage collection is configured with it',
                                    'example' => '1440'
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/sysassets',
        'class'       => CoreController::class,
        'function'    => 'getSysAssets',
        'description' => 'gets the system assets (images and color settings)',
        'options'     => ['noAuth' => true],
        'schemas'     => [
            'SystemAsset' => $systemAssetSchema,
        ],
        'responses'   => [
            '200' => [
                'description' => 'every branding asset stored in the system, images as data urls and color settings as css values. The startup does not need this route, the sysinfo response already carries the same assets.',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_ARRAY,
                            'description' => 'the assets, empty when none are maintained',
                            'items' => ['$ref' => '#/components/schemas/SystemAsset']
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/system/language',
        'class'       => CoreController::class,
        'function'    => 'getLanguage',
        'summary'     => 'loads the specific language strings',
        'description' => 'loads the specific language strings',
        'options'     => ['noAuth' => true, 'validate' => true],
        'parameters'  => [],
        'schemas'     => [
            'SystemLanguage' => $systemLanguageSchema,
            'SystemLanguageLabel' => $systemLanguageLabelSchema,
        ],
        'responses'   => [
            '200' => [
                'description' => 'all translations of one language. Without a language in the path the language is taken from the preference of the authenticated user and falls back to the system default, so an unauthenticated call always answers in the default language.',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_OBJECT,
                            'properties' => [
                                'language' => [
                                    'type' => ValidationMiddleware::TYPE_STRING,
                                    'description' => 'the code of the language the labels are returned in',
                                    'example' => 'de_DE'
                                ],
                                'languages' => [
                                    'type' => ValidationMiddleware::TYPE_OBJECT,
                                    'description' => 'the languages installed in the system, the communication languages among them',
                                    'properties' => [
                                        'available' => [
                                            'type' => ValidationMiddleware::TYPE_ARRAY,
                                            'description' => 'the installed languages, in the sort sequence they are configured with',
                                            'items' => ['$ref' => '#/components/schemas/SystemLanguage']
                                        ],
                                        'default' => [
                                            'type' => ValidationMiddleware::TYPE_STRING,
                                            'description' => 'the code of the default language, empty when none is flagged as the default',
                                            'example' => 'en_us'
                                        ]
                                    ]
                                ],
                                'applang' => [
                                    'type' => ValidationMiddleware::TYPE_OBJECT,
                                    'description' => 'every translated label of the language keyed by the label name, a custom translation overriding the default one of the same label',
                                    'additionalProperties' => ['$ref' => '#/components/schemas/SystemLanguageLabel']
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method'      => 'get',
        'route'       => '/system/language/{language}',
        'class'       => CoreController::class,
        'function'    => 'getLanguage',
        'summary'     => 'loads the specific language strings',
        'description' => 'loads the specific language strings',
        'options'     => ['noAuth' => true, 'validate' => true],
        'parameters' => [
            'language' => [
                'in' => 'path',
                'description' => 'the code of the language to load the labels of, one of the language codes the system is installed with',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true,
                'example' => 'de_DE'
            ]
        ],
        'schemas'     => [
            'SystemLanguage' => $systemLanguageSchema,
            'SystemLanguageLabel' => $systemLanguageLabelSchema,
        ],
        'responses'   => [
            '200' => [
                'description' => 'all translations of the requested language. A language that is not installed is answered with the languages of the system and an empty set of labels rather than with an error.',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_OBJECT,
                            'properties' => [
                                'language' => [
                                    'type' => ValidationMiddleware::TYPE_STRING,
                                    'description' => 'the code of the language the labels are returned in, echoed from the path',
                                    'example' => 'de_DE'
                                ],
                                'languages' => [
                                    'type' => ValidationMiddleware::TYPE_OBJECT,
                                    'description' => 'the languages installed in the system, the communication languages among them',
                                    'properties' => [
                                        'available' => [
                                            'type' => ValidationMiddleware::TYPE_ARRAY,
                                            'description' => 'the installed languages, in the sort sequence they are configured with',
                                            'items' => ['$ref' => '#/components/schemas/SystemLanguage']
                                        ],
                                        'default' => [
                                            'type' => ValidationMiddleware::TYPE_STRING,
                                            'description' => 'the code of the default language, empty when none is flagged as the default',
                                            'example' => 'en_us'
                                        ]
                                    ]
                                ],
                                'applang' => [
                                    'type' => ValidationMiddleware::TYPE_OBJECT,
                                    'description' => 'every translated label of the language keyed by the label name, a custom translation overriding the default one of the same label',
                                    'additionalProperties' => ['$ref' => '#/components/schemas/SystemLanguageLabel']
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ],

    [
        'method'      => 'post',
        'route'       => '/system/httperrors',
        'class'       => CoreController::class,
        'function'    => 'postHttpErrors',
        'description' => 'Logs HTTP errors got from the frontend.',
        'options'     => ['validate' => true, 'excludeBodyValidation' => true],
        'parameters'  => [
            'errors' => [
                'in'          => 'body',
                'description' => 'the http errors the frontend collected since it reported the last time, written to the log in the order they are passed in',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype' => ValidationMiddleware::TYPE_COMPLEX,
                'items' => ['$ref' => '#/components/schemas/HttpErrorReport'],
                'example' => [['clientTime' => '2026-01-31T14:22:05.123Z', 'route' => 'module/Accounts', 'method' => 'GET', 'error' => 'Http failure response: 500 Internal Server Error']],
                'required' => true
            ],
        ],
        'schemas'     => [
            'HttpErrorReport' => $httpErrorReportSchema,
        ],
        'responses'   => [
            '200' => [
                'description' => 'whether the errors were written. The frontend retries the report when this fails, so a failed write is reported back rather than raised as an error.',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_OBJECT,
                            'properties' => [
                                'success' => [
                                    'type' => ValidationMiddleware::TYPE_BOOL,
                                    'description' => 'whether the errors were appended to the log file',
                                    'example' => '1'
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ],

    [
        'method'      => 'get',
        'route'       => '/admin/routes',
        'class'       => CoreController::class,
        'function'    => 'getRoutes',
        'description' => 'get the routes from the restmanager',
        'options'     => ['validate' => true],
        'parameters'  => [],
        'schemas'     => [
            'ApiRoute' => $apiRouteSchema,
        ],
        'responses'   => [
            '200' => [
                'description' => 'every route registered in the running system, the definition of each one as its extension registered it. This is what the api inspector builds its route tree from, so it holds the parameters and the documented responses of a route as well.',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_ARRAY,
                            'description' => 'the registered routes, a route registered twice appearing once with the definition that won',
                            'items' => ['$ref' => '#/components/schemas/ApiRoute']
                        ]
                    ]
                ]
            ]
        ]
    ],
    [
        'method'      => 'post',
        'route'       => '/common/swagger',
        'class'       => CoreController::class,
        'function'    => 'getSwagger',
        'description' => 'Returns all swagger definitions of the API',
        'options'     => ['validate' => true],
        'parameters'  => [
            'selectedRoute' => [
                'in' => 'body',
                'description' => 'the api route to generate the swagger definition for, generates it for every route of the system when omitted',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '/module',
                'required' => false,
            ],
            'includeSubroutes' => [
                'in' => 'body',
                'description' => 'whether the routes below the selected one are generated as well, only the selected route itself when it is not set',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'example' => '1',
                'required' => false,
            ],
            'modules'    => [
                'in'          => 'body',
                'description' => 'The modules names for which the generic routes will be instantiated.',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype'     => ValidationMiddleware::TYPE_MODULE,
                'example'     => ['Accounts', 'Contacts'],
                'required'    => false,
            ],
            'extensions' => [
                'in'          => 'body',
                'description' => 'The extension names for which the swagger file will be generated.',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'subtype'     => ValidationMiddleware::TYPE_EXTENSION,
                'example'     => ['core'],
                'required'    => false,
            ],
            'node' => [
                'in'          => 'body',
                'description' => 'A (partial) API path. All routes including the node at the beginning of its path will be included in the generated swagger file.',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example'     => '/example',
                'required'    => false,
            ],
        ],
        'responses'   => [
            '200' => [
                'description' => 'the swagger definition of the selected routes as an OpenAPI 3.0 yaml document. Passing modules generates the bean schemas of those modules and instantiates the generic module routes for them, so a definition of the generic routes without a module carries no bean schema.',
                'content' => [
                    'text/yaml' => [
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
        'method'      => 'get',
        'route'       => '/admin/ipclients',
        'class'       => CoreController::class,
        'function'    => 'getIpClients',
        'description' => 'Get the IP Clients',
        'options'     => ['noAuth' => false, 'validate' => true],
        'parameters'  => [
            'routePattern' => [
                'in' => 'query',
                'description' => 'the path of the api route to load the ip clients of, the path parameters of it in curly braces',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '/module/{beanName}',
                'required' => true,
            ],
            'routeMethod' => [
                'in' => 'query',
                'description' => 'the http method of that route, in lower case as the route is registered with it',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'get',
                'required' => true,
            ]
        ],
        'schemas'     => [
            'IpClient' => $ipClientSchema,
        ],
        'responses'   => [
            '200' => [
                'description' => 'every ip client known to the system with the access it has on the route. The clients granted access in the route definition itself are appended to the configured ones and cannot be revoked here, and a client the route grants access to that no longer exists in the administration is returned as well so it can be cleaned up.',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_OBJECT,
                            'properties' => [
                                'clients' => [
                                    'type' => ValidationMiddleware::TYPE_ARRAY,
                                    'description' => 'the ip clients, the ones defined in the route definition last',
                                    'items' => ['$ref' => '#/components/schemas/IpClient']
                                ],
                                'numberOfFixDefined' => [
                                    'type' => ValidationMiddleware::TYPE_NUMERIC,
                                    'description' => 'how many of the returned clients are defined in the route definition, they are the last entries of the list',
                                    'example' => '2'
                                ],
                                'adminComponent' => [
                                    'type' => ValidationMiddleware::TYPE_OBJECT,
                                    'description' => 'the admin component maintaining the ip clients, so it can be opened from here, false when it is not installed',
                                    'properties' => [
                                        'id' => [
                                            'type' => ValidationMiddleware::TYPE_GUID,
                                            'description' => 'id of the admin component',
                                            'example' => '335115fd-5e75-5d34-5b33-6a82b0b19daa'
                                        ],
                                        'componentconfig' => [
                                            'type' => ValidationMiddleware::TYPE_JSON,
                                            'description' => 'the config of that component as a json string',
                                            'example' => '{"reloadTaskItems":["routes"]}'
                                        ]
                                    ]
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ], [
        'method'      => 'post',
        'route'       => '/admin/ipclients',
        'class'       => CoreController::class,
        'function'    => 'setIpClientAccess',
        'description' => 'Save the IP Clients access',
        'options'     => ['noAuth' => false, 'validate' => true ],
        'parameters'  => [
            'routePattern' => [
                'in' => 'body',
                'description' => 'the path of the api route to set the ip client access on, the path parameters of it in curly braces',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => '/module/{beanName}',
                'required' => true,
            ],
            'routeMethod' => [
                'in' => 'body',
                'description' => 'the http method of that route, in lower case as the route is registered with it',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'get',
                'required' => true,
            ],
            'clients' => [
                'in' => 'body',
                'description' => 'the ip clients with the access they are to have on the route, passed back as they were loaded - only the entries whose access changed are written',
                'type' => ValidationMiddleware::TYPE_ARRAY,
                'items' => ['$ref' => '#/components/schemas/IpClient'],
                'example' => [['name' => 'callcenter', 'access' => true]],
                'required' => true,
            ]
        ],
        'schemas'     => [
            'IpClient' => $ipClientSchema,
        ],
        'responses'   => [
            '200' => [
                'description' => 'the ip clients of the route as they stand after the change, in the same shape the get returns them. Granting access to a client that no longer exists in the ip client administration is rejected as a bad request and nothing is written at all.',
                'content' => [
                    'application/json' => [
                        'schema' => [
                            'type' => ValidationMiddleware::TYPE_OBJECT,
                            'properties' => [
                                'success' => [
                                    'type' => ValidationMiddleware::TYPE_BOOL,
                                    'description' => 'always true, the failing cases are raised as an error',
                                    'example' => '1'
                                ],
                                'clients' => [
                                    'type' => ValidationMiddleware::TYPE_ARRAY,
                                    'description' => 'the ip clients as they stand after the change, the ones defined in the route definition last',
                                    'items' => ['$ref' => '#/components/schemas/IpClient']
                                ],
                                'numberOfFixDefined' => [
                                    'type' => ValidationMiddleware::TYPE_NUMERIC,
                                    'description' => 'how many of the returned clients are defined in the route definition, they are the last entries of the list',
                                    'example' => '2'
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ]
    ],
];

/**
 * register the extension
 */

RESTManager::getInstance()->registerExtension(
    'core',
    '2.0',
    ['edit_mode' => SpiceConfig::getInstance()->config['system']['edit_mode'] ?: 'custom'],
    $routes
);
