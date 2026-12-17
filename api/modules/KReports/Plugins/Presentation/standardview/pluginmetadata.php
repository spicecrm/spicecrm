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





$pluginmetadata = [
    'id' => 'standard', 
    'displayname' => 'LBL_STANDARDPLUGIN',
    'type' => 'presentation', 
    'phpinclude' => 'standardviewinclude.php',
    'pluginpanel' => 'SpiceCRM.KReporter.Designer.presentationplugins.standardviewpanel',
    'viewpanel' => 'SpiceCRM.KReporter.Viewer.plugins.StandardViewPanel',
    'includes' => [
        'edit' =>  'standardviewpanel.js',
        'view' =>  'standardview.js'
    ]
];


