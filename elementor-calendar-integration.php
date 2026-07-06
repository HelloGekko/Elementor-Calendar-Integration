<?php
/**
 * Plugin Name:       Elementor Calendar Integration
 * Plugin URI:        https://hellogekko.nl/
 * Description:        Boek afspraken op tijdslots via Google Agenda en Microsoft (Graph) — als volledig te stylen Elementor-widget, met OAuth-koppeling, configureerbare velden, bevestigingsmails en beheer van boekingen.
 * Version:           1.0.0
 * Author:            HelloGekko
 * Author URI:        https://hellogekko.nl/
 * Text Domain:       elementor-calendar-integration
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 *
 * @package HelloGekko\ECI
 */

defined( 'ABSPATH' ) || exit;

define( 'ECI_VERSION', '1.0.0' );
define( 'ECI_PLUGIN_FILE', __FILE__ );
define( 'ECI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ECI_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ECI_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Vaste tijdzone voor de hele plugin (conform wens: altijd Europe/Amsterdam).
define( 'ECI_TIMEZONE', 'Europe/Amsterdam' );

require_once ECI_PLUGIN_DIR . 'includes/class-autoloader.php';
\HelloGekko\ECI\Autoloader::register();

// Activatie / deactivatie.
register_activation_hook( __FILE__, array( '\HelloGekko\ECI\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\HelloGekko\ECI\Deactivator', 'deactivate' ) );

/**
 * Start de plugin zodra alle plugins geladen zijn.
 */
function eci() {
	return \HelloGekko\ECI\Plugin::instance();
}

add_action( 'plugins_loaded', 'eci', 9 );
