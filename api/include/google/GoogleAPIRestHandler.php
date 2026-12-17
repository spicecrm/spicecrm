<?php
namespace SpiceCRM\includes\google;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\Logger\APILogEntryHandler;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlWrapper;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use Exception;

class GoogleAPIRestHandler
{
    // check if we can geocode
    static function canGeoCode()
    {
        return !!SpiceConfig::getInstance()->get('googleapi.geocodingkey');
    }

    public function search($term, $locationbias = 'ipbias')
    {
        $results = [
            'status' => 'NOK'
        ];

        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $currentLanguage = $current_user->getPreference('language');

        $lang = 'en';
        if (!empty($currentLanguage)) {
            $lang = strtolower(substr($currentLanguage, 0, 2));
        }

        $geocodingkey = SpiceConfig::getInstance()->config['googleapi']['geocodingkey'] ?: SpiceConfig::getInstance()->config['googleapi']['mapskey'];

        // Timeout in seconds
        // curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $ch = curl_init();
        $curlOptions = [
            CURLOPT_SSL_VERIFYPEER => 0,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_URL            => "https://maps.googleapis.com/maps/api/place/findplacefromtext/json?key={$geocodingkey}&locationbias=".trim($locationbias)."&inputtype=textquery&language={$lang}&fields=photos,formatted_address,name,place_id&input=" . urlencode($term),
            CURLOPT_HEADER         => 1
        ];
        curl_setopt_array($ch, $curlOptions);

        // Timeout in seconds
        // curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $logEntryHandler = new APILogEntryHandler();
        $logEntryHandler->generateOutgoingLogEntry($curlOptions, '/google/search');
        $logEntryHandler->writeOutogingLogEntry();

        $response = curl_exec($ch);

        $logEntryHandler->updateOutgoingLogEntry($ch, $response);

        $info = curl_getinfo($ch);

        $response = substr($response, $info['header_size']);

        if ($response) {
            $results = json_decode($response);
        }

        return $results;
    }

    public function autocomplete($term)
    {


        $results = [
            'status' => 'NOK'
        ];

        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $currentLanguage = $current_user->getPreference('language');

        $lang = 'en';
        if (!empty($currentLanguage)) {
            $lang = strtolower(substr($currentLanguage, 0, 2));
        }

        $geocodingkey = SpiceConfig::getInstance()->config['googleapi']['geocodingkey'] ?: SpiceConfig::getInstance()->config['googleapi']['mapskey'];


        $ch = curl_init();
        $curlOptions = [
            CURLOPT_SSL_VERIFYPEER => 0,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_URL            => "https://maps.googleapis.com/maps/api/place/autocomplete/json?key={$geocodingkey}&types=geocode&language={$lang}&input=" . urlencode($term),
            CURLOPT_HEADER         => 1
        ];
        curl_setopt_array($ch, $curlOptions);

        // Timeout in seconds
        // curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $logEntryHandler = new APILogEntryHandler();
        $logEntryHandler->generateOutgoingLogEntry($curlOptions, '/google/autocomplete');
        $logEntryHandler->writeOutogingLogEntry();

        $response = curl_exec($ch);

        $logEntryHandler->updateOutgoingLogEntry($ch, $response);

        $info = curl_getinfo($ch);

        $response = substr($response, $info['header_size']);

        if ($response) {
            $results = json_decode($response);
        }

        return $results;
    }

    public function getplacedetails($placeid)
    {
        $db = DBManagerFactory::getInstance();

        $results = [
            'status' => 'NOK'
        ];

        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        $currentLanguage = $current_user->getPreference('language');

        $lang = 'en';
        if (!empty($currentLanguage)) {
            $lang = strtolower(substr($currentLanguage, 0, 2));
        }

        $geocodingkey = SpiceConfig::getInstance()->config['googleapi']['geocodingkey'] ?: SpiceConfig::getInstance()->config['googleapi']['mapskey'];

        $ch = curl_init();
        $curlOptions = [
            CURLOPT_SSL_VERIFYPEER => 0,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_URL            => "https://maps.googleapis.com/maps/api/place/details/json?language={$lang}&key={$geocodingkey}&placeid={$placeid}",
            CURLOPT_HEADER         => 1
        ];
        curl_setopt_array($ch, $curlOptions);

        $logEntryHandler = new APILogEntryHandler();
        $logEntryHandler->generateOutgoingLogEntry($curlOptions, '/google/placedetails');
        $logEntryHandler->writeOutogingLogEntry();

        $response = curl_exec($ch);

        $logEntryHandler->updateOutgoingLogEntry($ch, $response);

        $info = curl_getinfo($ch);

        $response = substr($response, $info['header_size']);

        if ($response) {
            $responseObject = json_decode($response);
            $addrArray = [];
            foreach ($responseObject->result->address_components as $resultItem) {
                foreach ($resultItem->types as $resultType) {
                    $addrArray[$resultType] = ['long' => $resultItem->long_name,'short' => $resultItem->short_name];
                }
            }

            // build state
            $state = $db->fetchByAssoc($db->query("SELECT sc FROM syscountrystates WHERE cc='{$addrArray['country']['short']}' AND google_aa like '%{$addrArray['administrative_area_level_1']['short']}%'"));

            $results['status'] = 'OK';
            $results['address'] = [
                'street' => $addrArray['route']['long'] . ' ' . $addrArray['street_number']['long'],
                'street_name' => $addrArray['route']['long'],
                'street_number' => $addrArray['street_number']['long'],
                'city' => $addrArray['locality']['long'],
                'district' => $addrArray['sublocality_level_1']['long'],
                'state' => $state ? $state['sc'] : $addrArray['administrative_area_level_1']['short'],
                'postalcode' => $addrArray['postal_code']['short'],
                'country' => $addrArray['country']['short'],
                'location' => $responseObject->result->geometry->location
            ];
            $results['formatted_address'] = $responseObject->result->formatted_address;
            $results['formatted_phone_number'] = $responseObject->result->formatted_phone_number;
            $results['international_phone_number'] = $responseObject->result->international_phone_number;
            $results['website'] = $responseObject->result->website;
            $results['name'] = $responseObject->result->name;
        }

        return $results;
    }

    /**
     * the address a pair of coordinates lies at, read from the google geocoding service
     * @param float $latitude
     * @param float $longitude
     * @return string the formatted address of the closest result, empty when the service returns none
     * @throws Exception
     */
    public function reverseGeocode(float $latitude, float $longitude): string
    {
        $geocodingkey = SpiceConfig::getInstance()->get('googleapi.geocodingkey') ?: SpiceConfig::getInstance()->get('googleapi.mapskey');
        if (empty($geocodingkey)) return '';

        $currentUser = AuthenticationController::getInstance()->getCurrentUser();

        $response = SpiceCurlWrapper::getRequest('https://maps.googleapis.com/maps/api/geocode/json')
            ->setRouteAlias('google_reverse_geocode')
            ->setQueryParams([
                'latlng' => "{$latitude},{$longitude}",
                'language' => substr((string) $currentUser->getPreference('language'), 0, 2) ?: 'en',
                'key' => $geocodingkey
            ])
            ->send();

        # the wrapper returns the body alone - it sets no CURLOPT_HEADER - so the plain decoder is the
        # right one here. getJsonResponseWithoutHeader() would cut the reported header size off the body
        $results = $response->getJsonResponse();
        if (!is_array($results)) return '';

        # google answers a pair it cannot resolve with an empty result list and an OK status, so the
        # list is what decides rather than the status
        return (string) ($results['results'][0]['formatted_address'] ?? '');
    }

    /**
     * the time zone a pair of coordinates lies in, read from the google time zone service
     * @param float $latitude
     * @param float $longitude
     * @param int|null $timestamp the moment the zone is asked for, now when none is given - a zone is
     *                            resolved for a point in time because the political zones of a place change over the years
     * @return string the olson id of the zone, empty when google knows none for the coordinates
     * @throws Exception
     */
    public function timezoneAt(float $latitude, float $longitude, ?int $timestamp = null): string
    {
        $geocodingkey = SpiceConfig::getInstance()->get('googleapi.geocodingkey') ?: SpiceConfig::getInstance()->get('googleapi.mapskey');
        if (empty($geocodingkey)) return '';

        $response = SpiceCurlWrapper::getRequest('https://maps.googleapis.com/maps/api/timezone/json')
            ->setRouteAlias('google_timezone')
            ->setQueryParams([
                'location' => "{$latitude},{$longitude}",
                'timestamp' => $timestamp ?? time(),
                'key' => $geocodingkey
            ])
            ->send();

        $result = $response->getJsonResponse();

        # a point google has no zone for - one out at sea - answers ZERO_RESULTS rather than an error
        if (!is_array($result) || ($result['status'] ?? '') != 'OK') return '';

        return (string) ($result['timeZoneId'] ?? '');
    }

    /**
     * the distance a vehicle covers between two points, as the google directions api routes it
     * @param float $fromLatitude
     * @param float $fromLongitude
     * @param float $toLatitude
     * @param float $toLongitude
     * @return int the distance in metres, 0 when google can route no way between the two
     * @throws Exception
     */
    public function routeDistance(float $fromLatitude, float $fromLongitude, float $toLatitude, float $toLongitude): int
    {
        $geocodingkey = SpiceConfig::getInstance()->get('googleapi.geocodingkey') ?: SpiceConfig::getInstance()->get('googleapi.mapskey');
        if (empty($geocodingkey)) return 0;

        $response = SpiceCurlWrapper::getRequest('https://maps.googleapis.com/maps/api/directions/json')
            ->setRouteAlias('google_route_distance')
            ->setQueryParams([
                'origin' => "{$fromLatitude},{$fromLongitude}",
                'destination' => "{$toLatitude},{$toLongitude}",
                'mode' => 'driving',
                'key' => $geocodingkey
            ])
            ->send();

        $results = $response->getJsonResponse();

        # two points with no road between them answer ZERO_RESULTS rather than an error
        if (!is_array($results) || ($results['status'] ?? '') != 'OK') return 0;

        # a route is made of legs, one per stop it runs through. A drive from one point to another has a
        # single leg, but they are summed rather than assumed so a via point would be counted as well
        $metres = 0;
        foreach ($results['routes'][0]['legs'] ?? [] as $leg) {
            $metres += (int) ($leg['distance']['value'] ?? 0);
        }

        return $metres;
    }

    public function geocodeAddress($searchString){
        $geocodingkey = SpiceConfig::getInstance()->get('googleapi.geocodingkey');

        $curl = curl_init();
        $curlOptions = [
            CURLOPT_SSL_VERIFYPEER => 0,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_URL            => "https://maps.googleapis.com/maps/api/geocode/json?address={$searchString}&key={$geocodingkey}",
            CURLOPT_HEADER         => 1
        ];
        curl_setopt_array($curl, $curlOptions);

        $logEntryHandler = new APILogEntryHandler();
        $logEntryHandler->generateOutgoingLogEntry($curlOptions, '/google/geocode');
        $logEntryHandler->writeOutogingLogEntry();

        $response = curl_exec($curl);

        $logEntryHandler->updateOutgoingLogEntry($curl, $response);

        $errors = curl_error($curl);
        $info = curl_getinfo($curl);

        if ($response) {
            $body = substr($response, $info['header_size']);
            $results = json_decode($body);

            return $results;

        }

        return false;
    }
}
