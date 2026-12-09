<?php
/**
 * PHPUnit bootstrap.  The plugin's files refuse to load outside WordPress, so this defines just enough to let them
 * declare their classes.  No WordPress code is executed by the API surface tests.
 */

define('ABSPATH', __DIR__ . '/');
define('WPINC', 'wp-includes');
define('TOUCHPOINT_COMPOSER_ENABLED', true); // Normally defined by touchpoint-wp.php; the Composer autoloader is in use.

// WordPress time constants, which some class constants are defined in terms of.
foreach ([
    'MINUTE_IN_SECONDS' => 60,
    'HOUR_IN_SECONDS'   => 3600,
    'DAY_IN_SECONDS'    => 86400,
    'WEEK_IN_SECONDS'   => 604800,
    'MONTH_IN_SECONDS'  => 2592000,
    'YEAR_IN_SECONDS'   => 31536000,
] as $name => $value) {
    if (!defined($name)) {
        define($name, $value);
    }
}

// Minimal stand-ins for the WordPress classes that plugin classes extend, so reflection can resolve their parents.
if (!class_exists('WP_User')) {
    class WP_User {}
}
if (!class_exists('WP_User_Query')) {
    class WP_User_Query {}
}

// Resolves plugin classes (PSR-4) so files can load in any order.
require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once __DIR__ . '/ApiSurface.php';
