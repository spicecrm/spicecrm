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
    'id' => 'ktargetlistexport',
    'type' => 'integration',
    'category' => 'export',
    'displayname' => 'LBL_TARGETLIST_EXPORT',
    'integration' => [
        'include' => 'ktargetlistexport.php',
        'class' => 'ktargetlistexport'
    ],
    'includes' => [
        'view' => 'ktargetlistexportmenu.js',
        'viewItem' => 'SpiceCRM.KReporter.Viewer.integrationplugins.ktargetlistexport.menuitem'
    ]
];

