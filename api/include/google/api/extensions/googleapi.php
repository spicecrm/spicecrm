<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\google\api\controllers\GoogleApiController;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

/**
 * get a Rest Manager Instance
 */
$RESTManager = RESTManager::getInstance();
$openAPI = new OpenApiResponse();

$routes = [
    [
        'method'      => 'get',
        'route'       => '/channels/google/places/search/{term}/{locationBias}',
        'class'       => GoogleApiController::class,
        'function'    => 'search',
        'description' => 'start a search',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'term'         => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'required'    => true,
                'description' => 'Search term',
            ],
            'locationBias' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'required'    => true,
                'description' => 'Location bias',
            ],
        ],
        'responses' => $openAPI->json('what the google place search found, handed through as it comes back. status is google\'s own - OK when the search ran, ZERO_RESULTS when nothing matched - and NOK when the request to google itself failed, in which case no candidates are present')->object(
            $openAPI->property('status', ValidationMiddleware::TYPE_STRING, 'OK', [], true),
            $openAPI->propertyArrayOfObjects('candidates',
                $openAPI->property('name', ValidationMiddleware::TYPE_STRING, 'Stephansdom'),
                $openAPI->property('formatted_address', ValidationMiddleware::TYPE_STRING, 'Stephansplatz 3, 1010 Wien, Austria'),
                $openAPI->property('place_id', ValidationMiddleware::TYPE_STRING, 'ChIJj0mEmvIHbUcRTEsqjnLBLXY'),
            ),
        ),
    ],
    [
        'method'      => 'get',
        'route'       => '/channels/google/geocode/reverse',
        'class'       => GoogleApiController::class,
        'function'    => 'reverseGeocode',
        'description' => 'resolves a pair of geo coordinates into the address they lie at, read from the google geocoding service with the key the system is configured with. Answers {"address": "..."} - an empty address where the service resolves the coordinates to nothing or no geocoding key is configured',
        'options'     => ['validate' => true],
        'parameters'  => [
            'latitude'  => [
                'in'          => 'query',
                'type'        => ValidationMiddleware::TYPE_NUMERIC,
                'required'    => true,
                'description' => 'the latitude of the point to resolve, in decimal degrees',
                'example'     => '48.208176',
            ],
            'longitude' => [
                'in'          => 'query',
                'type'        => ValidationMiddleware::TYPE_NUMERIC,
                'required'    => true,
                'description' => 'the longitude of the point to resolve, in decimal degrees',
                'example'     => '16.373819',
            ],
        ],
        'responses' => $openAPI->json('the address the coordinates lie at. Empty whenever none can be established - coordinates google resolves to nothing, such as a point at sea, or a system with no google geocoding key configured - so a caller filling a field in should leave that field as it is rather than clear it')->object(
            $openAPI->property('address', ValidationMiddleware::TYPE_STRING, 'Stephansplatz 3, 1010 Wien, Austria', [], true),
        ),
    ],
    [
        'method'      => 'get',
        'route'       => '/channels/google/route/distance',
        'class'       => GoogleApiController::class,
        'function'    => 'routeDistance',
        'description' => 'the distance a vehicle covers driving between two points, as google routes it. Answers 0 metres where google can route no way between the two, or where no google key is configured',
        'options'     => ['validate' => true],
        'parameters'  => [
            'from_latitude'  => ['in' => 'query', 'type' => ValidationMiddleware::TYPE_NUMERIC, 'required' => true, 'description' => 'the latitude the drive starts at, in decimal degrees', 'example' => '48.208176'],
            'from_longitude' => ['in' => 'query', 'type' => ValidationMiddleware::TYPE_NUMERIC, 'required' => true, 'description' => 'the longitude the drive starts at, in decimal degrees', 'example' => '16.373819'],
            'to_latitude'    => ['in' => 'query', 'type' => ValidationMiddleware::TYPE_NUMERIC, 'required' => true, 'description' => 'the latitude the drive ends at, in decimal degrees', 'example' => '47.809490'],
            'to_longitude'   => ['in' => 'query', 'type' => ValidationMiddleware::TYPE_NUMERIC, 'required' => true, 'description' => 'the longitude the drive ends at, in decimal degrees', 'example' => '13.055010'],
        ],
        'responses' => $openAPI->json('the driving distance between the two points, in metres. 0 means google routed no way between them - two points on different continents, or a pair it has no road data for - so a caller filling a field in should leave that field as it is rather than write a zero')->object(
            $openAPI->property('distance', ValidationMiddleware::TYPE_NUMERIC, '295000', [], true),
        ),
    ],
    [
        'method'      => 'get',
        'route'       => '/channels/google/places/autocomplete/{term}',
        'class'       => GoogleApiController::class,
        'function'    => 'autocomplete',
        'description' => 'get the autocompletion',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'term' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'required'    => true,
                'description' => 'Auto completion term',
            ],
        ],
        'responses' => $openAPI->json('what google offers as completions of the term, handed through as it comes back. Each prediction carries the place_id the details route is then called with')->object(
            $openAPI->property('status', ValidationMiddleware::TYPE_STRING, 'OK', [], true),
            $openAPI->propertyArrayOfObjects('predictions',
                $openAPI->property('description', ValidationMiddleware::TYPE_STRING, 'Stephansplatz 3, Vienna, Austria'),
                $openAPI->property('place_id', ValidationMiddleware::TYPE_STRING, 'ChIJj0mEmvIHbUcRTEsqjnLBLXY'),
            ),
        ),
    ],
    [
        'method'      => 'get',
        'route'       => '/channels/google/places/{placeId}',
        'class'       => GoogleApiController::class,
        'function'    => 'getPlaceDetails',
        'description' => 'get the details of a place',
        'options'     => ['noAuth' => false, 'adminOnly' => false, 'validate' => true],
        'parameters'  => [
            'placeId' => [
                'in'          => 'path',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'required'    => true,
                'description' => 'Google place ID',
            ],
        ],
        'responses' => $openAPI->json('the place broken into the parts a record is filled from: the address split into its components, the formatted address, the phone numbers, the website and the name. status is OK once the place was resolved and NOK when it was not, in which case nothing but status is present. state is the SpiceCRM state code where the country and google area match syscountrystates, and google\'s own area code otherwise')->object(
            $openAPI->property('status', ValidationMiddleware::TYPE_STRING, 'OK', [], true),
            $openAPI->propertyObject('address',
                $openAPI->property('street', ValidationMiddleware::TYPE_STRING, 'Stephansplatz 3'),
                $openAPI->property('street_name', ValidationMiddleware::TYPE_STRING, 'Stephansplatz'),
                $openAPI->property('street_number', ValidationMiddleware::TYPE_STRING, '3'),
                $openAPI->property('city', ValidationMiddleware::TYPE_STRING, 'Wien'),
                $openAPI->property('district', ValidationMiddleware::TYPE_STRING, 'Innere Stadt'),
                $openAPI->property('state', ValidationMiddleware::TYPE_STRING, 'W'),
                $openAPI->property('postalcode', ValidationMiddleware::TYPE_STRING, '1010'),
                $openAPI->property('country', ValidationMiddleware::TYPE_STRING, 'AT'),
                $openAPI->propertyObject('location',
                    $openAPI->property('lat', ValidationMiddleware::TYPE_NUMERIC, '48.208176'),
                    $openAPI->property('lng', ValidationMiddleware::TYPE_NUMERIC, '16.373819'),
                ),
            ),
            $openAPI->property('formatted_address', ValidationMiddleware::TYPE_STRING, 'Stephansplatz 3, 1010 Wien, Austria'),
            $openAPI->property('formatted_phone_number', ValidationMiddleware::TYPE_STRING, '01 515523054'),
            $openAPI->property('international_phone_number', ValidationMiddleware::TYPE_STRING, '+43 1 515523054'),
            $openAPI->property('website', ValidationMiddleware::TYPE_STRING, 'https://www.stephanskirche.at/'),
            $openAPI->property('name', ValidationMiddleware::TYPE_STRING, 'Stephansdom'),
        ),
    ],
];

/**
 * register the Extension
 */
# geocoding says whether the routes above can resolve anything at all - the frontend offers a lookup
# only where they can. The key itself never leaves the backend, only the fact that one is configured
$RESTManager->registerExtension(
    'google_api',
    '1.0',
    [
        'key'       => SpiceConfig::getInstance()->config['googleapi']['mapskey']? 'xxx' : '',
        'geocoding' => !empty(SpiceConfig::getInstance()->get('googleapi.geocodingkey') ?: SpiceConfig::getInstance()->get('googleapi.mapskey')),
        # the same key routes as geocodes, but the two are separate google APIs and either can be left
        # disabled on the key, so a consumer of one is not told anything about the other
        'routing'   => !empty(SpiceConfig::getInstance()->get('googleapi.geocodingkey') ?: SpiceConfig::getInstance()->get('googleapi.mapskey')),
    ],
    $routes
);
