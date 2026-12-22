<?php

/*
 * Written by Studio on this server and kept out of git: the repository brings no wp-config.php. Every
 * setting comes from the .env beside it; a constant this copy of the site needs can go here.
 */

(static function (string $file): void {
    $load = require '/usr/local/lib/studio/app-env.php';
    $load($file);
})(__DIR__.'__ENV_FILE__');

define('DB_NAME', (string) getenv('DB_NAME'));
define('DB_USER', (string) getenv('DB_USER'));
define('DB_PASSWORD', (string) getenv('DB_PASSWORD'));
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_CHARSET', getenv('DB_CHARSET') ?: 'utf8mb4');
define('DB_COLLATE', (string) getenv('DB_COLLATE'));

define('WP_HOME', (string) getenv('WP_HOME'));
define('WP_SITEURL', (string) (getenv('WP_SITEURL') ?: getenv('WP_HOME')));

define('AUTH_KEY', (string) getenv('AUTH_KEY'));
define('SECURE_AUTH_KEY', (string) getenv('SECURE_AUTH_KEY'));
define('LOGGED_IN_KEY', (string) getenv('LOGGED_IN_KEY'));
define('NONCE_KEY', (string) getenv('NONCE_KEY'));
define('AUTH_SALT', (string) getenv('AUTH_SALT'));
define('SECURE_AUTH_SALT', (string) getenv('SECURE_AUTH_SALT'));
define('LOGGED_IN_SALT', (string) getenv('LOGGED_IN_SALT'));
define('NONCE_SALT', (string) getenv('NONCE_SALT'));

define('WP_ENVIRONMENT_TYPE', getenv('WP_ENVIRONMENT_TYPE') ?: 'production');
define('WP_DEBUG', filter_var(getenv('WP_DEBUG'), FILTER_VALIDATE_BOOL));
define('WP_DEBUG_LOG', WP_DEBUG);
define('DISABLE_WP_CRON', filter_var(getenv('DISABLE_WP_CRON'), FILTER_VALIDATE_BOOL));
define('FS_METHOD', 'direct');
define('DISALLOW_FILE_EDIT', true);

$table_prefix = getenv('DB_PREFIX') ?: 'wp_';

if (! defined('ABSPATH')) {
    define('ABSPATH', __DIR__.'/');
}

require_once ABSPATH.'wp-settings.php';
