<?php
/**
 * Uninstall handler — removes all plugin data.
 */

declare( strict_types=1 );

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// The plugin is inactive during uninstall; load its bootstrap for the
// autoloader. Its hooks target plugins_loaded/init, which have already fired.
require_once __DIR__ . '/giggle-wp.php';

\AM\GiggleWp\Lifecycle::uninstall();
