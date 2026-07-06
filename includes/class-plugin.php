<?php
/**
 * Hoofd-plugin: laadt tekstdomein, assets, REST, admin, Elementor en shortcodes.
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI;

use HelloGekko\ECI\Admin\Admin;
use HelloGekko\ECI\Admin\OAuth_Controller;
use HelloGekko\ECI\Elementor\Elementor_Manager;
use HelloGekko\ECI\Rest\Rest_Controller;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/**
	 * Singleton-instantie.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Geef de enige instantie terug.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	/**
	 * Start de plugin.
	 */
	private function boot() {
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_front_assets' ), 5 );

		// Zorg dat de DB up-to-date is (bij update van de plugin).
		add_action( 'plugins_loaded', array( $this, 'maybe_upgrade' ), 20 );

		// Shortcodes.
		( new Shortcodes() )->register();

		// OAuth-flow (admin + front-end callback).
		( new OAuth_Controller() )->hooks();

		// Admin-interface.
		if ( is_admin() ) {
			( new Admin() )->hooks();
		}

		// Elementor.
		add_action(
			'plugins_loaded',
			function () {
				if ( did_action( 'elementor/loaded' ) ) {
					( new Elementor_Manager() )->hooks();
				}
			},
			20
		);
	}

	/**
	 * Laad de vertalingen.
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'elementor-calendar-integration', false, dirname( ECI_PLUGIN_BASENAME ) . '/languages' );
	}

	/**
	 * Voer een DB-upgrade uit indien nodig.
	 */
	public function maybe_upgrade() {
		if ( get_option( 'eci_db_version' ) !== ECI_VERSION ) {
			Activator::create_tables();
		}
	}

	/**
	 * Registreer de REST-routes.
	 */
	public function register_rest() {
		( new Rest_Controller() )->register_routes();
	}

	/**
	 * Registreer (en configureer) de front-end assets.
	 */
	public function register_front_assets() {
		wp_register_style( 'eci-booking', ECI_PLUGIN_URL . 'assets/css/booking.css', array(), ECI_VERSION );
		wp_register_script( 'eci-booking', ECI_PLUGIN_URL . 'assets/js/booking.js', array(), ECI_VERSION, true );

		wp_localize_script(
			'eci-booking',
			'eciData',
			array(
				'rest'     => esc_url_raw( rest_url( Rest_Controller::REST_NAMESPACE ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'timezone' => ECI_TIMEZONE,
				'i18n'     => array(
					'generic_error' => __( 'Er ging iets mis. Probeer het opnieuw.', 'elementor-calendar-integration' ),
					'required'      => __( 'Dit veld is verplicht.', 'elementor-calendar-integration' ),
					'sending'       => __( 'Bezig met bevestigen…', 'elementor-calendar-integration' ),
					'cancel_confirm' => __( 'Weet je zeker dat je deze afspraak wilt annuleren?', 'elementor-calendar-integration' ),
					'cancel'        => __( 'Afspraak annuleren', 'elementor-calendar-integration' ),
					'reschedule'    => __( 'Verzetten', 'elementor-calendar-integration' ),
					'cancelled'     => __( 'Deze afspraak is geannuleerd.', 'elementor-calendar-integration' ),
					'choose_new'    => __( 'Kies een nieuw moment', 'elementor-calendar-integration' ),
					'join'          => __( 'Online deelnemen', 'elementor-calendar-integration' ),
					'loading'       => __( 'Laden…', 'elementor-calendar-integration' ),
				),
			)
		);
	}
}
