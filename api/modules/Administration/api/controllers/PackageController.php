<?php
namespace SpiceCRM\modules\Administration\api\controllers;

use Exception;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlRequest;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlWrapper;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceInstaller\SpiceInstaller;
use SpiceCRM\includes\SpiceLanguages\SpiceLanguageLoader;
use SpiceCRM\includes\SpiceSlim\SpiceResponse as Response;
use SpiceCRM\includes\SpiceUI\SpiceUIConfLoader;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\modules\Administration\AdministrationAccess;
use SpiceCRM\modules\SystemDeploymentPackages\SystemDeploymentPackageSource;
use Throwable;

class PackageController {

    /**
     * seconds a language package load may run for - it inserts one row per label and per translation
     */
    private const LOAD_LANGUAGE_TIME_LIMIT = 120;

    /**
     * get the url to call for specified repository
     * fallback on default when no repository found
     * @param null $repositoryId
     * @return mixed|string
     * @throws Exception
     */
    public function getRepoUrl($repositoryId = null) {
        $db = DBManagerFactory::getInstance();
        $repositoryUrl = '';
        if ($repositoryId) {
            $repository = $db->fetchByAssoc($db->query("SELECT * FROM sysuipackagerepositories WHERE id = '{$repositoryId}'"));
            $repositoryUrl = $repository['url'];
            if ( substr( $repositoryUrl, -1 ) != '/') $repositoryUrl .= '/';
        }
        if(empty($repositoryUrl)) $repositoryUrl = SystemDeploymentPackageSource::getPublicSource();
        return $repositoryUrl;
    }

    public function getRepositories(Request $req, Response $res, array $args): Response {
        $db = DBManagerFactory::getInstance();
        $repositories = [];
        $repositorieObjects = $db->query("SELECT * FROM sysuipackagerepositories");
        while($repository = $db->fetchByAssoc($repositorieObjects)){
            $repositories[] = $repository;
        }
        return $res->withJson($repositories);
    }

    /**
     * get the package configuration of the specified repository, enriched with the currently loaded packages,
     * the open change requests and the blacklist state
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function getPackages(Request $req, Response $res, array $args): Response {

        AdministrationAccess::checkAdministrator($req);

        $confloader = new SpiceUIConfLoader();

        $repositoryUrl = $this->getRepoUrl($args['repository']);

        $content = SpiceCurlWrapper::getRequest($repositoryUrl . 'config')
            ->setRouteAlias('packageloader_get_config')
            ->setContentType(SpiceCurlRequest::CONTENT_TYPE_JSON)
            ->setSsl(false)
            ->setRawOption(CURLOPT_ENCODING, SpiceCurlRequest::ENCODING_UTF8)
            ->setConfiguredProxy()
            ->send()
            ->getJsonResponse(false);

        if ($confloader->release === true) {
            $content->versions = [];
            $content->versions[0]->version = SpiceConfig::getInstance()->getVersion();
        }
        $content->loaded = $confloader->getCurrentConf();
        $content->opencrs = $confloader->loader->hasOpenChangeRequest();

        // CR1000338 disable blacklisted packages
        if(isset( SpiceConfig::getInstance()->config['packageloader']['blacklist']) && !empty(SpiceConfig::getInstance()->config['packageloader']['blacklist'])) {
            if(is_array(SpiceConfig::getInstance()->config['packageloader']['blacklist'])) {
                $blacklist = SpiceConfig::getInstance()->config['packageloader']['blacklist']; // BWC with array in config_override.php
            } else{
                $blacklist =json_decode(SpiceConfig::getInstance()->config['packageloader']['blacklist'], true);
            }
            if(is_array($blacklist)) {
                foreach ($content->packages as $idx => $package) {
                    if (in_array($package->package, $blacklist)) {
                        $package->extensions = 'locked by admin'; // will disable package load since there is no KREST extension by that name
                    }
                }
            }
        }
        return $res->withJson($content);
    }

    public function loadPackage(Request $req, Response $res, array $args): Response {
        AdministrationAccess::checkAdministrator($req);
        // set a max time limit longer here
        set_time_limit(300);
        // load the package
        $confloader = new SpiceUIConfLoader($this->getRepoUrl($args['repository']));
        $result = ['response' => $confloader->loadPackage($args['package'], '*')];
        SpiceModules::getInstance()->loadModules(true);
        SpiceCache::instance()->resetFull();
        return $res->withJson($result);
    }

    public function deletePackage(Request $req, Response $res, array $args): Response {
        AdministrationAccess::checkAdministrator($req);

        $confloader = new SpiceUIConfLoader();

        if(!$confloader) $this->getLoaders();

        $result = ['response' => $confloader->deletePackage($args['package'])];
        SpiceModules::getInstance()->loadModules(true);
        SpiceCache::instance()->resetFull();

        return $res->withJson($result);
    }

    /**
     * load language entry & corresponding translations for specified language
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function loadLanguage(Request $req, Response $res, array $args): Response {
        set_time_limit(self::LOAD_LANGUAGE_TIME_LIMIT);

        $langloader = new SpiceLanguageLoader($this->getRepoUrl($args['repository']));
        return $res->withJson($langloader->loadLanguage($args['language']));
    }

    /**
     * remove language entry & corresponding translations for specified language
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws ForbiddenException
     */
    public function deleteLanguage(Request $req, Response $res, array $args): Response {
        $langloader = new SpiceLanguageLoader();
        return $res->withJson(['success' => $langloader->deleteLanguage($args['language'])]);
    }

    /**
     * loads metadata from repository
     *
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Exception
     */
    public function loadRepositoriesMetadata(Request $req, Response $res, array $args): Response {
        $confLoader = new SpiceUIConfLoader();
        $repositoriesMetadata = $confLoader->getRepositoryInfo();

        return $res->withJson($repositoriesMetadata);
    }

    /**
     * reload system package
     * @param Request $req
     * @param Response $res
     * @param array $args
     * @return Response
     * @throws Throwable
     */
    public function reloadSystemPackage(Request $req, Response $res, array $args): Response
    {
        SpiceInstaller::reloadSystemPackageFromFile();
        return $res->withJson(['success' => true]);
    }
}
