<?php
/* * *******************************************************************************
* This file is part of KReporter. KReporter is an enhancement developed
* by SpiceCRM Flexco. All rights are (c) 2016 by SpiceCRM Flexco.
*
* This Version of the KReporter is licensed software and may only be used in
* alignment with the License Agreement received with this Software.
* This Software is copyrighted and may not be further distributed without
* witten consent of SpiceCRM Flexco.
*
* You can contact us at info@kreporter.org
******************************************************************************* */






/*
 * prototype class for an integration item 
 * all integration items should be based on this class and then extend the methods herein. 
 * KReporter expects these functions to be available
 */

class kreportintegrationplugin
{

    var $pluginName = 'prototype';

    public function __construct()
    {

    }

    public function checkAccess($thisReport)
    {
        return true;
    }

    public function wrapText($var)
    {
        return '\'' . $var . '\'';
    }

    public function wrapFunction($var)
    {
        return 'function(){' . $var . '();}';
    }

}
