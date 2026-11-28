<?php
/**
 * Plugins loaded by the application. Themes are plugins too; they are all loaded and the one
 * selected in Dashboard > Options (theme) is activated per request.
 */
return [
    'Authentication' => [],
    'Dashboard' => ['routes' => false, 'bootstrap' => false],
    'DefaultDark' => ['routes' => false, 'bootstrap' => false],
    'Theme10Tr' => ['routes' => false, 'bootstrap' => false],
    'Minimal' => ['routes' => false, 'bootstrap' => false],
];
