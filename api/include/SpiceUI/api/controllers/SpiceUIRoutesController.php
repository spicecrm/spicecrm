<?php

namespace SpiceCRM\includes\SpiceUI\api\controllers;

use SpiceCRM\includes\ErrorHandlers\DatabaseException;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\RESTManager;

class SpiceUIRoutesController
{

    /**
     * gets all public routes with the components, modules, default component configs and libraries anonymous visitors may load
     * @return array{routes: array, componentDefs: array, moduleDefs: array, componentDefaultConfigs: array, scripts: array}
     * @throws DatabaseException
     */
    public static function getPublicRoutes(): array
    {
        $components = SpiceUIRepositoryController::getComponents();
        $modules = SpiceUIRepositoryController::getModuleRepository();

        $defaultConfigs = SpiceUIRepositoryController::getComponentDefaultConfigs();

        $publicRoutes = [
            'routes' => [], 'componentDefs' => [], 'moduleDefs' => [], 'componentDefaultConfigs' => [], 'scripts' => []
        ];

        $componentNames = [];
        $libraryNames = [];

        # an initial extension lets anonymous visitors load further components, e.g. one a public route component loads dynamically, with publicComponents in its config, and libraries of the libloader with publicLibraries
        foreach (RESTManager::getInstance()->getInitialExtensions() as $extension) {
            array_push($componentNames, ...array_values((array)($extension['config']['publicComponents'] ?? [])));
            array_push($libraryNames, ...array_values((array)($extension['config']['publicLibraries'] ?? [])));
        }

        # only the named libraries: the sources of others may carry config values such as API keys
        $libraries = SpiceUIRepositoryController::getLibraries();
        foreach ($libraryNames as $libraryName) {
            if (!empty($libraries[$libraryName])) $publicRoutes['scripts'][$libraryName] = $libraries[$libraryName];
        }

        foreach (self::getRoutesDirect() as $route) {
            if ($route['loginrequired'] == 1) continue;
            $publicRoutes['routes'][] = $route;
            $componentNames[] = $route['component'];
        }

        foreach ($componentNames as $componentName) {
            if (empty($components[$componentName])) continue;
            $publicRoutes['componentDefs'][$componentName] = $components[$componentName];
            $publicRoutes['moduleDefs'][$components[$componentName]['module']] = $modules[$components[$componentName]['module']];

            # anonymous visitors have no role, they get the config for all roles only
            if (isset($defaultConfigs[$componentName]['*'])) {
                $publicRoutes['componentDefaultConfigs'][$componentName] = ['*' => $defaultConfigs[$componentName]['*']];
            }
        }

        return $publicRoutes;
    }

    static function getRoutesDirect()
    {
        // check if cached
        $cached = SpiceCache::get('spiceRoutes');
        if($cached) return $cached;

        $db = DBManagerFactory::getInstance();
        $routeArray = [];
        $routes = $db->query("SELECT * FROM sysuiroutes");
        while ($route = $db->fetchByAssoc($routes)) {

            $routeArray[$route['path']] = $route;

        }
        $routes = $db->query("SELECT * FROM sysuicustomroutes");
        while ($route = $db->fetchByAssoc($routes)) {

            $routeArray[$route['path']] = $route;

        }
        $routeArray = array_values($routeArray);
        // set the Cache
        SpiceCache::set('spiceRoutes', $routeArray);

        return $routeArray;
    }

    static function getRoutes($req, $res, $args)
    {
        $db = DBManagerFactory::getInstance();
        $routeArray = [];
        $routes = $db->query("SELECT * FROM sysuiroutes");
        while ($route = $db->fetchByAssoc($routes)) {

            $routeArray[] = $route;

        }
        $routes = $db->query("SELECT * FROM sysuicustomroutes");
        while ($route = $db->fetchByAssoc($routes)) {

            $routeArray[] = $route;

        }
        return $res->withJson($routeArray);
    }
}