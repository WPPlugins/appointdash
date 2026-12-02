<?php
/**
 * Plugin Name:       AppointDash
 * Plugin URI:        https://appointdash.com
 * Description:       Appointment Booking Plugin for WordPress
 * Version:           2.0.0
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Author:            AppointDash
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       appointdash
 * Domain Path:       /languages
 *
 * @package AmtekBooking
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


if ( defined( 'APPOINTDASH_VERSION' ) || defined( 'ABK_VERSION' ) ) {
	return;
}


/**
 * Core plugin constants.
 */
define( 'APPOINTDASH_VERSION', '2.0.0' );
define( 'APPOINTDASH_DB_VERSION', '1.17.3' );
define( 'APPOINTDASH_PLUGIN_FILE', __FILE__ );
define( 'APPOINTDASH_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'APPOINTDASH_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'APPOINTDASH_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'APPOINTDASH_INCLUDES_DIR', APPOINTDASH_PLUGIN_DIR . 'includes/' );
define( 'APPOINTDASH_TEMPLATES_DIR', APPOINTDASH_PLUGIN_DIR . 'templates/' );
define( 'APPOINTDASH_ASSETS_URL', APPOINTDASH_PLUGIN_URL . 'assets/' );


/**
 * Packaged builds ship includes/Core/build-stamp.php (written by scripts/build.php).
 */
$appointdash_build_stamp = APPOINTDASH_INCLUDES_DIR . 'Core/build-stamp.php';
if ( is_readable( $appointdash_build_stamp ) ) {
	require_once $appointdash_build_stamp;
}


if ( ! defined( 'APPOINTDASH_BUILD_ID' ) ) {
	define( 'APPOINTDASH_BUILD_ID', 'dev' );
}


/**
 * Register the internal class autoloader.
 */
require_once APPOINTDASH_INCLUDES_DIR . 'Core/Autoloader.php';
\AmtekBooking\Core\Autoloader::register();


/**
 * Activation, deactivation, and uninstall hooks.
 *
 * Uninstall::run() does the cleanup. An optional package may swap in its own
 * uninstall hook when it is loaded, because WordPress keeps only one callback
 * per plugin file.
 */
register_activation_hook( __FILE__, array( \AmtekBooking\Core\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \AmtekBooking\Core\Deactivator::class, 'deactivate' ) );
$appointdash_uninstall = array( \AmtekBooking\Core\Uninstall::class, 'run' );
register_uninstall_hook( __FILE__, $appointdash_uninstall );

/**
 * Boot the plugin once all plugins are loaded.
 */
add_action(
	'plugins_loaded',
	static function (): void {
		\AmtekBooking\Core\Plugin::instance()->boot();
	}
);
