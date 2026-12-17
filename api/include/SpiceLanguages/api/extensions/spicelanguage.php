<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceUI\api\controllers\ConfServerController;
use SpiceCRM\includes\SpiceLanguages\api\controllers\SpiceLanguageController;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();

$routes = [
    [
        'method' => 'post',
        'route' => '/configuration/syslanguages/labels',
        'class' => SpiceLanguageController::class,
        'function' => 'LanguageSaveLabel',
        'scope' => 'edit',
        'dictionaries' => ['syslanguagelabels', 'syslanguagecustomlabels', 'syslanguagetranslations', 'syslanguagecustomtranslations'],
        'mcpToolName' => 'save_labels',
        'description' => 'creates or updates translatable labels (insert if no row with the id exists, otherwise update), requires an admin user. The body is a JSON array of label objects: [{"id": "<GUID of the label, a new random GUID for a new label>", "name": "LBL_MY_LABEL", "scope": "global"|"custom", "global_translations": [{"id": "<GUID of the translation>", "syslanguagelabel_id": "<the label id>", "syslanguage": "en_us", "translation_default": "My label", "translation_short": "", "translation_long": ""}, {..., "syslanguage": "de_DE", "translation_default": "Mein Label"}], "custom_translations": [...]}]. Every label needs at least an en_us and a de_DE translation; translations without translation_default are skipped. scope global writes to syslanguagelabels/syslanguagetranslations, custom to the syslanguagecustom* tables. Look a label up first (by name or search) to reuse it and its ids instead of creating a duplicate. The writes are recorded in the currently active change request. Returns true.',
        'options' => ['adminOnly' => true, 'validate' => true, 'excludeBodyValidation' => true],
        'parameters' => [
            ValidationMiddleware::ANONYMOUS_ARRAY => [
                'in' => 'body',
                'description' => 'array of label objects, each {"id", "name", "scope": "global"|"custom", "global_translations": [{"id", "syslanguagelabel_id", "syslanguage", "translation_default", "translation_short", "translation_long"}], "custom_translations": [...]}',
                'type' => ValidationMiddleware::TYPE_COMPLEX,
                'required' => true
            ]
        ]
    ],
    [
        'method' => 'delete',
        'route' => '/configuration/syslanguages/labels/{id}/[{environment}]',
        'class' => SpiceLanguageController::class,
        'function' => 'LanguageDeleteLabel',
        'description' => 'deletes a label name',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'id' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_GUID,
                'required' => true
            ],
            'environment' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/configuration/syslanguages/labels/search/{search_term}',
        'class' => SpiceLanguageController::class,
        'function' => 'LanguageSearchLabel',
        'scope' => 'read',
        'mcpToolName' => 'search_labels',
        'description' => 'searches the translatable labels (global and custom), requires an admin user. Matches every label whose name or any of its translations (default, short or long text, in any language) contains the search term. Returns a JSON array sorted by name, one object per label: {"id", "name", "scope": "global"|"custom", "global_translations": [{"id", "syslanguagelabel_id", "syslanguage", "translation_default", "translation_short", "translation_long"}], "custom_translations": [...]}. Use it to find an existing label to reuse before creating a new one.',
        'options' => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => [
            'search_term' => [
                'in' => 'path',
                'description' => 'the text to search for in the label names and translations, e.g. a part of the label name or of the translated text',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'Account Name',
                'required' => true
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/configuration/syslanguages/labels/{label_name}',
        'class' => SpiceLanguageController::class,
        'function' => 'LanguageGetLabel',
        'scope' => 'read',
        'mcpToolName' => 'get_label_by_name',
        'description' => 'reads one translatable label by its exact name (e.g. LBL_ACCOUNT_NAME), the global label first, the custom one if there is no global label. Returns {"id", "name", "scope": "global"|"custom", "global_translations": [{"id", "syslanguagelabel_id", "syslanguage", "translation_default", "translation_short", "translation_long"}], "custom_translations": [...]} with the translations of all languages, or 0 if no label with this name exists.',
        'options' => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => [
            'label_name' => [
                'in' => 'path',
                'description' => 'the exact name of the label',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'LBL_ACCOUNT_NAME',
                'required' => false
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/syslanguages/load/{language}',
        'class' => SpiceLanguageController::class,
        'function' => 'LanguageLoadDefault',
        'description' => 'loads the default language',
        'options' => ['noAuth' => false, 'adminOnly' => false],
        'parameters' => [
            'language' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/configuration/syslanguages/language/{language}',
        'class' => ConfServerController::class,
        'function' => 'getLanguageLabels',
        'description' => 'gets json for a language',
        'options' => ['noAuth' => true, 'adminOnly' => false],
        'parameters' => [
            'language' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/configuration/syslanguages/setdefault/{language}',
        'class' => SpiceLanguageController::class,
        'function' => 'LanguageSetDefault',
        'description' => 'sets a default language',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'language' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_STRING,
                'required' => true
            ]
        ]
    ],
    [
        'method' => 'post',
        'route' => '/configuration/syslanguages/filesToDB',
        'class' => SpiceLanguageController::class,
        'function' => 'LanguageTransferToDB',
        'description' => 'transfers value from a file to a database',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'confirmed' => [
                'in' => 'body',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_BOOL,
                'example' => true,
                'required' => false
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/configuration/syslanguage/{language}/{scope}/labels/untranslated',
        'class' => SpiceLanguageController::class,
        'function' => 'LanguageGetRawLabels',
        'description' => 'et the untranslated labels',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'language' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'en_us',
                'required' => true
            ],
            'scope' => [
                'in' => 'path',
                'description' => 'the scope to be assessed',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'options' => ['custom', 'global'],
                'required' => true
            ]
        ]
    ],[
        'method' => 'put',
        'route' => '/configuration/syslanguage/{language}/{scope}/labels/untranslated',
        'class' => SpiceLanguageController::class,
        'function' => 'LanguageTranslateRawLabels',
        'description' => 'translate untranslated labels',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'language' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_STRING,
                'example' => 'en_us',
                'required' => true
            ],
            'scope' => [
                'in' => 'path',
                'description' => '',
                'type' => ValidationMiddleware::TYPE_ENUM,
                'options' => ['custom', 'global'],
                'required' => true
            ],
            'limit' => [
                'in' => 'query',
                'description' => 'an optional number to limit the number of records to be translated',
                'type' => ValidationMiddleware::TYPE_NUMERIC,
                'required' => false
            ]
        ]
    ],
    [
        'method' => 'get',
        'route' => '/syslanguage/labels/translate/cantranslate',
        'class' => SpiceLanguageController::class,
        'function' => 'LanguageTranslateAPIKEYGet',
        'description' => 'translates a label using the google Translate API',
        'options' => ['adminOnly' => true]
    ],
    [
        'method' => 'post',
        'route' => '/syslanguage/labels/translate/{fromlanguage}/{tolanguage}',
        'class' => SpiceLanguageController::class,
        'function' => 'LanguageTranslateLabel',
        'description' => 'translates a label using the google Translate API',
        'options' => ['adminOnly' => true, 'validate' => true],
        'parameters' => [
            'fromlanguage' => [
                'in' => 'path',
                'description' => 'the language to translate from',
                'type' => ValidationMiddleware::TYPE_STRING
            ],
            'tolanguage' => [
                'in' => 'path',
                'description' => 'the language to translate to',
                'type' => ValidationMiddleware::TYPE_STRING
            ],
            'labels'=> [
                'in' => 'body',
                'description' => 'the language to translate to',
                'type' => ValidationMiddleware::TYPE_ARRAY
            ]
        ]
    ],
];

/**
 * register the Extension
 */
$RESTManager->registerExtension('syslanguages', '1.0', ['apikey' => !empty(SpiceConfig::getInstance()->get('googleapi.languagekey'))], $routes);
