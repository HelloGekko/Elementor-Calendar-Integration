<?php
/**
 * Verzorgt de OAuth-flow voor het koppelen van agenda-accounts.
 *
 * We gebruiken een schone, query-loze callback-URL (via een rewrite-endpoint),
 * omdat sommige providers geen query-parameters in de redirect-URI toestaan.
 *
 * @package HelloGekko\ECI\Admin
 */

namespace HelloGekko\ECI\Admin;

use HelloGekko\ECI\Encryption;
use HelloGekko\ECI\Provider_Manager;
use HelloGekko\ECI\Settings;

defined( 'ABSPATH' ) || exit;

class OAuth_Controller {

	const QUERY_VAR = 'eci_oauth';
	const STATE_TTL = 600; // 10 minuten.

	/**
	 * Haak in op WordPress.
	 */
	public function hooks() {
		add_action( 'init', array( $this, 'add_rewrite' ) );
		add_filter( 'query_vars', array( $this, 'register_query_var' ) );
		// Op 'init' (voordat WordPress een 404 afhandelt) zodat de callback
		// altijd wordt afgevangen, ook zonder actieve rewrite-regel.
		add_action( 'init', array( $this, 'maybe_handle_callback' ), 20 );
		add_action( 'admin_init', array( $this, 'maybe_start_connect' ) );
		add_action( 'admin_init', array( $this, 'maybe_disconnect' ) );
	}

	/**
	 * Registreer de rewrite-regel voor de callback.
	 */
	public function add_rewrite() {
		add_rewrite_rule( '^eci-oauth/?$', 'index.php?' . self::QUERY_VAR . '=1', 'top' );

		// Self-healing: als de regel nog niet is weggeschreven (bv. na een
		// plugin-update), eenmalig de rewrite-regels verversen.
		if ( get_option( 'eci_rewrite_v' ) !== ECI_VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'eci_rewrite_v', ECI_VERSION, false );
		}
	}

	/**
	 * Registreer de query-var.
	 *
	 * @param array $vars Query-vars.
	 * @return array
	 */
	public function register_query_var( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * De callback-URL die bij de provider geregistreerd moet worden.
	 *
	 * @return string
	 */
	public static function redirect_uri() {
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( '/eci-oauth/' );
		}
		return home_url( '/?' . self::QUERY_VAR . '=1' );
	}

	/**
	 * Start de OAuth-flow vanuit de admin.
	 */
	public function maybe_start_connect() {
		if ( ! isset( $_GET['eci_connect'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Onvoldoende rechten.', 'elementor-calendar-integration' ) );
		}
		check_admin_referer( 'eci_connect' );

		$slug     = sanitize_key( wp_unslash( $_GET['eci_connect'] ) );
		$provider = Provider_Manager::get( $slug );
		if ( ! $provider || ! $provider->is_configured() ) {
			$this->redirect_with_notice( 'error', __( 'Deze provider is nog niet geconfigureerd (client-ID/secret ontbreekt).', 'elementor-calendar-integration' ) );
		}

		$state = Encryption::token( 16 );
		set_transient( 'eci_oauth_state_' . $state, array( 'provider' => $slug, 'user' => get_current_user_id() ), self::STATE_TTL );

		$url = $provider->get_authorize_url( $state, self::redirect_uri() );
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/**
	 * Bepaal of het huidige verzoek de OAuth-callback is.
	 *
	 * We leunen niet uitsluitend op de rewrite-regel (die kan ontbreken als
	 * de permalinks nog niet ververst zijn); daarom detecteren we óók op het
	 * URL-pad zodat de callback altijd wordt afgevangen — ook bij een 404.
	 *
	 * @return bool
	 */
	private function is_callback_request() {
		if ( get_query_var( self::QUERY_VAR ) || isset( $_GET[ self::QUERY_VAR ] ) ) {
			return true;
		}

		// Pad-gebaseerde detectie: .../eci-oauth(/) met een OAuth-respons erop.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$path = trim( $path, '/' );

		if ( '' === $path ) {
			return false;
		}

		$segments = explode( '/', $path );
		$last     = end( $segments );

		if ( 'eci-oauth' !== $last ) {
			return false;
		}

		// Alleen behandelen als er ook echt een OAuth-respons meekomt.
		return isset( $_GET['state'] ) || isset( $_GET['code'] ) || isset( $_GET['error'] );
	}

	/**
	 * Verwerk de callback van de provider.
	 */
	public function maybe_handle_callback() {
		if ( ! $this->is_callback_request() ) {
			return;
		}

		// Provider-fout (bv. toegang geweigerd).
		if ( isset( $_GET['error'] ) ) {
			$this->finish( 'error', sanitize_text_field( wp_unslash( $_GET['error_description'] ?? $_GET['error'] ) ) );
		}

		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';

		if ( '' === $code || '' === $state ) {
			$this->finish( 'error', __( 'Ongeldige OAuth-respons.', 'elementor-calendar-integration' ) );
		}

		$stored = get_transient( 'eci_oauth_state_' . $state );
		delete_transient( 'eci_oauth_state_' . $state );

		if ( ! $stored || empty( $stored['provider'] ) ) {
			$this->finish( 'error', __( 'De OAuth-sessie is verlopen. Probeer opnieuw te koppelen.', 'elementor-calendar-integration' ) );
		}

		// Alleen een ingelogde beheerder mag koppelen.
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			$this->finish( 'error', __( 'Log in als beheerder en probeer opnieuw te koppelen.', 'elementor-calendar-integration' ) );
		}

		$provider = Provider_Manager::get( $stored['provider'] );
		if ( ! $provider ) {
			$this->finish( 'error', __( 'Onbekende provider.', 'elementor-calendar-integration' ) );
		}

		$account = $provider->connect( $code, self::redirect_uri() );
		if ( is_wp_error( $account ) ) {
			$this->finish( 'error', $account->get_error_message() );
		}

		$id                = $stored['provider'][0] . '_' . substr( md5( $account['email'] . microtime() ), 0, 12 );
		$account['id']     = $id;
		$account['created'] = time();
		Settings::save_account( $id, $account );

		$this->finish( 'success', sprintf(
			/* translators: %s: e-mailadres */
			__( 'Account %s is gekoppeld.', 'elementor-calendar-integration' ),
			$account['email']
		) );
	}

	/**
	 * Ontkoppel een account.
	 */
	public function maybe_disconnect() {
		if ( ! isset( $_GET['eci_disconnect'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Onvoldoende rechten.', 'elementor-calendar-integration' ) );
		}
		check_admin_referer( 'eci_disconnect' );

		$id = sanitize_text_field( wp_unslash( $_GET['eci_disconnect'] ) );
		Settings::delete_account( $id );

		$this->redirect_with_notice( 'success', __( 'Account ontkoppeld.', 'elementor-calendar-integration' ) );
	}

	/**
	 * Rond de callback af: sla een notice op en stuur naar de accounts-pagina.
	 *
	 * @param string $type    success|error.
	 * @param string $message Boodschap.
	 */
	private function finish( $type, $message ) {
		set_transient( 'eci_admin_notice', array( 'type' => $type, 'message' => $message ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=eci-accounts' ) );
		exit;
	}

	/**
	 * Redirect terug naar de accounts-pagina met een notice.
	 *
	 * @param string $type    success|error.
	 * @param string $message Boodschap.
	 */
	private function redirect_with_notice( $type, $message ) {
		set_transient( 'eci_admin_notice', array( 'type' => $type, 'message' => $message ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=eci-accounts' ) );
		exit;
	}
}
