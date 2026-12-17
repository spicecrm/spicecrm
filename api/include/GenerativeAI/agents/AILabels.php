<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\agents;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;
use SpiceCRM\includes\SugarObjects\LanguageManager;

/**
 * translates the texts the agents show to the user into the language of the current user
 */
class AILabels
{
    /**
     * the language of the user of the request when it is not the one of the current user, e.g. of an anonymous visitor the agents run for as a configured user
     */
    private static ?string $requestLanguage = null;

    /**
     * sets the language of the user of the request, e.g. de_DE; a value that is no language code is ignored
     * @param string $language
     * @return void
     */
    public static function setRequestLanguage(string $language): void
    {
        if (preg_match('/^[a-z]{2}(_[A-Za-z]{2})?$/', $language)) {
            self::$requestLanguage = $language;
        }
    }

    /**
     * the system language of a language code the model names, e.g. de_DE for de when the system has translations in it, else the code itself, e.g. fr; null for a value that is no language code
     * @param string $code e.g. de, de_DE or de-DE
     * @return string|null
     * @throws \Exception when the translations can not be read
     */
    public static function resolveLanguage(string $code): ?string
    {
        if (!preg_match('/^([a-z]{2})(?:[_-]([a-z]{2}))?$/i', trim($code), $parts)) return null;

        $prefix = strtolower($parts[1]);
        $db = DBManagerFactory::getInstance();
        $condition = !empty($parts[2]) ? 'lower(syslanguage) = ' . $db->quoted($prefix . '_' . strtolower($parts[2])) : 'lower(syslanguage) LIKE ' . $db->quoted($prefix . '_%');
        $syslanguage = $db->getOne("SELECT syslanguage FROM syslanguagetranslations WHERE $condition");

        if (!empty($syslanguage)) return (string)$syslanguage;

        return !empty($parts[2]) ? $prefix . '_' . strtoupper($parts[2]) : $prefix;
    }

    /**
     * the language the agents write in: the language of the request when one is set, else the language of the current user from the user preferences, the system default language when the user has none
     * @return string
     */
    public static function getUserLanguage(): string
    {
        return self::$requestLanguage ?? (AuthenticationController::getInstance()->getCurrentUser()->getPreference('language') ?: SpiceLanguageManager::getSystemDefaultLanguage());
    }

    /**
     * the translation of a label in the language of the current user, the fallback when the label has none
     * @param string $label
     * @param string $fallback
     * @return string
     */
    public static function translate(string $label, string $fallback): string
    {
        return self::findTranslation($label) ?? $fallback;
    }

    /**
     * the translation of a label in a language, the language of the current user by default; null when the label has none
     * @param string $label
     * @param string|null $language e.g. en_us
     * @return string|null
     */
    public static function findTranslation(string $label, ?string $language = null): ?string
    {
        $translation = (string) (LanguageManager::getLabelTranslation($label, $language ?? self::getUserLanguage())['default'] ?? '');

        # an unknown label comes back as its own name
        return $translation === '' || $translation === $label ? null : $translation;
    }

    /**
     * the name of a module in the language of the current user, the module name itself for an unknown module
     * @param string $module
     * @return string
     */
    public static function translateModule(string $module): string
    {
        $label = (string) (SpiceModules::getInstance()->getModuleDetails($module)['module_label'] ?? '');

        return $label === '' ? $module : self::translate($label, $module);
    }

    /**
     * the readable name of an agent or a tool from its label, e.g. LBL_AI_TOOL_GET_MODULE_SCHEMA; the name with blanks for underscores when it has none
     * @param string $prefix the label prefix, e.g. LBL_AI_TOOL_
     * @param string $name the prompt or tool name
     * @return string
     */
    public static function translateName(string $prefix, string $name): string
    {
        # a route placeholder at the end of a generated tool name leaves a trailing separator, e.g. get_module_beanname_
        $key = trim(preg_replace('/[^A-Za-z0-9]+/', '_', $name), '_');

        return self::translate($prefix . strtoupper($key), str_replace('_', ' ', $key));
    }
}
