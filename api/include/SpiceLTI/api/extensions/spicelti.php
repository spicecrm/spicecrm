<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

use SpiceCRM\includes\Middleware\ValidationMiddleware;
use SpiceCRM\includes\RESTManager;
use SpiceCRM\includes\SpiceLTI\api\controllers\SpiceLTIController;
use SpiceCRM\includes\SpiceLTI\SpiceLTIPlatform;
use SpiceCRM\includes\SpiceSwagger\OpenApiResponse;

$RESTManager = RESTManager::getInstance();
# isActive: the platform and the tool are configured, online units can be added; deepLinking: their content can be selected in the tool
$RESTManager->registerExtension('spicelti', '1.0', ['isActive' => SpiceLTIPlatform::isConfigured(), 'deepLinking' => SpiceLTIPlatform::isConfigured() && !empty(SpiceLTIPlatform::getSetting('tooldeeplinkurl'))]);

$openAPI = new OpenApiResponse();

$routes = [
    [
        'method'      => 'get',
        'route'       => '/lti/jwks',
        'class'       => SpiceLTIController::class,
        'function'    => 'getKeySet',
        'description' => 'the public key set of the LTI 1.3 platform, which the tool uses to verify launch messages and access tokens',
        'options'     => ['noAuth' => true, 'validate' => false],
        'responses'   => $openAPI->json('the JSON web key set with the RSA key of the platform. 503 when the platform is not configured')->object(
            $openAPI->property('keys', ValidationMiddleware::TYPE_ARRAY, '[{"kty":"RSA","alg":"RS256","use":"sig","kid":"5f0c...","n":"rv9T...","e":"AQAB"}]', ['description' => 'one key with kty, alg, use, kid, n and e'], true)
        ),
    ],
    [
        'method'      => 'post',
        'route'       => '/lti/token',
        'class'       => SpiceLTIController::class,
        'function'    => 'issueAccessToken',
        'description' => 'OAuth2 client credentials grant of the LTI 1.3 platform: the tool authenticates with a JWT signed by its own key and gets an access token for the assignment and grade services',
        'options'     => ['noAuth' => true, 'validate' => false],
        'parameters'  => [
            'grant_type' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'always client_credentials',
                'example'     => 'client_credentials',
                'required'    => true,
            ],
            'client_assertion_type' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'always urn:ietf:params:oauth:client-assertion-type:jwt-bearer',
                'example'     => 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer',
                'required'    => true,
            ],
            'client_assertion' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the JWT the tool signed with its key: iss and sub are the client id, aud the token url',
                'example'     => 'eyJhbGciOiJSUzI1NiIsInR5cCI6IkpXVCJ9...',
                'required'    => true,
            ],
            'scope' => [
                'in'          => 'body',
                'type'        => ValidationMiddleware::TYPE_STRING,
                'description' => 'the space separated scopes of the assignment and grade services requested',
                'example'     => 'https://purl.imsglobal.org/spec/lti-ags/scope/lineitem https://purl.imsglobal.org/spec/lti-ags/scope/score',
                'required'    => true,
            ],
        ],
        'responses'   => $openAPI->json('the access token. 400 when the grant, the assertion or the scope is invalid, 503 when the platform is not configured')->object(
            $openAPI->property('access_token', ValidationMiddleware::TYPE_STRING, 'eyJhbGciOiJSUzI1NiIsInR5cCI6IkpXVCJ9...', ['description' => 'the bearer token for the service calls'], true),
            $openAPI->property('token_type', ValidationMiddleware::TYPE_STRING, 'Bearer', ['description' => 'always Bearer'], true),
            $openAPI->property('expires_in', ValidationMiddleware::TYPE_NUMERIC, '3600', ['description' => 'seconds the token is valid'], true),
            $openAPI->property('scope', ValidationMiddleware::TYPE_STRING, 'https://purl.imsglobal.org/spec/lti-ags/scope/score', ['description' => 'the granted scopes'], true)
        ),
    ],
];

$RESTManager->registerRoutes($routes);
