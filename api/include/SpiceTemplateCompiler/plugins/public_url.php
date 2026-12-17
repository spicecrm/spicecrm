<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceTemplateCompiler\plugins;

use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * the public url of the installation: the site url of the general settings without its api path, e.g. for images a landing page loads from the crm
 * @return string
 */
function public_url(): string
{
    return preg_replace('#/api$#', '', rtrim((string)(SpiceConfig::getInstance()->config['site_url'] ?? ''), '/'));
}
