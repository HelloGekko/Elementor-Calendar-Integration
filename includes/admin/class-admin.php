<?php
/**
 * Beheer-interface: menu, instellingen, accounts en boekingenoverzicht.
 *
 * @package HelloGekko\ECI\Admin
 */

namespace HelloGekko\ECI\Admin;

use HelloGekko\ECI\Booking_Repository;
use HelloGekko\ECI\Formatter;
use HelloGekko\ECI\Provider_Manager;
use HelloGekko\ECI\Settings;

defined( 'ABSPATH' ) || exit;

class Admin {

	/**
	 * Haak in op WordPress.
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'maybe_export_csv' ) );
		add_action( 'admin_init', array( $this, 'maybe_update_account' ) );
		add_action( 'admin_notices', array( $this, 'render_notices' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . ECI_PLUGIN_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Registreer het admin-menu.
	 */
	public function register_menu() {
		add_menu_page(
			__( 'Afspraken', 'elementor-calendar-integration' ),
			__( 'Afspraken', 'elementor-calendar-integration' ),
			'manage_options',
			'eci-bookings',
			array( $this, 'render_bookings_page' ),
			'dashicons-calendar-alt',
			56
		);

		add_submenu_page(
			'eci-bookings',
			__( 'Boekingen', 'elementor-calendar-integration' ),
			__( 'Boekingen', 'elementor-calendar-integration' ),
			'manage_options',
			'eci-bookings',
			array( $this, 'render_bookings_page' )
		);

		add_submenu_page(
			'eci-bookings',
			__( 'Accounts', 'elementor-calendar-integration' ),
			__( 'Accounts', 'elementor-calendar-integration' ),
			'manage_options',
			'eci-accounts',
			array( $this, 'render_accounts_page' )
		);

		add_submenu_page(
			'eci-bookings',
			__( 'Instellingen', 'elementor-calendar-integration' ),
			__( 'Instellingen', 'elementor-calendar-integration' ),
			'manage_options',
			'eci-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Registreer de instellingen (Settings API).
	 */
	public function register_settings() {
		register_setting(
			'eci_settings_group',
			Settings::OPTION_SETTINGS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
			)
		);
	}

	/**
	 * Sanitize de instellingen bij opslaan.
	 *
	 * @param mixed $input Ruwe invoer.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();

		$clean = array(
			'google'         => array(
				'client_id'     => isset( $input['google']['client_id'] ) ? sanitize_text_field( $input['google']['client_id'] ) : '',
				'client_secret' => isset( $input['google']['client_secret'] ) ? trim( sanitize_text_field( $input['google']['client_secret'] ) ) : '',
			),
			'microsoft'      => array(
				'client_id'     => isset( $input['microsoft']['client_id'] ) ? sanitize_text_field( $input['microsoft']['client_id'] ) : '',
				'client_secret' => isset( $input['microsoft']['client_secret'] ) ? trim( sanitize_text_field( $input['microsoft']['client_secret'] ) ) : '',
				'tenant'        => isset( $input['microsoft']['tenant'] ) ? sanitize_text_field( $input['microsoft']['tenant'] ) : 'common',
			),
			'email'          => array(
				'from_name'  => isset( $input['email']['from_name'] ) ? sanitize_text_field( $input['email']['from_name'] ) : get_bloginfo( 'name' ),
				'from_email' => isset( $input['email']['from_email'] ) ? sanitize_email( $input['email']['from_email'] ) : get_option( 'admin_email' ),
			),
			'activecampaign' => array(
				'api_url' => isset( $input['activecampaign']['api_url'] ) ? esc_url_raw( trim( $input['activecampaign']['api_url'] ) ) : '',
				'api_key' => isset( $input['activecampaign']['api_key'] ) ? trim( sanitize_text_field( $input['activecampaign']['api_key'] ) ) : '',
			),
			'manage_page_id' => isset( $input['manage_page_id'] ) ? (int) $input['manage_page_id'] : 0,
		);

		if ( '' === $clean['microsoft']['tenant'] ) {
			$clean['microsoft']['tenant'] = 'common';
		}

		return $clean;
	}

	/**
	 * Laad admin-assets op onze pagina's.
	 *
	 * @param string $hook Huidige pagina-hook.
	 */
	public function enqueue( $hook ) {
		if ( false === strpos( $hook, 'eci-' ) ) {
			return;
		}
		$admin_css = ECI_PLUGIN_DIR . 'assets/css/admin.css';
		$version   = is_readable( $admin_css ) && filemtime( $admin_css ) ? (string) filemtime( $admin_css ) : ECI_VERSION;
		wp_enqueue_style( 'eci-admin', ECI_PLUGIN_URL . 'assets/css/admin.css', array(), $version );
	}

	/**
	 * Toon opgeslagen notices.
	 */
	public function render_notices() {
		$notice = get_transient( 'eci_admin_notice' );
		if ( ! $notice ) {
			return;
		}
		delete_transient( 'eci_admin_notice' );
		$class = 'error' === $notice['type'] ? 'notice-error' : 'notice-success';
		printf(
			'<div class="notice %1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $class ),
			esc_html( $notice['message'] )
		);
	}

	/**
	 * Voeg een snelkoppeling toe op de plugin-pagina.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		$url  = admin_url( 'admin.php?page=eci-settings' );
		$link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Instellingen', 'elementor-calendar-integration' ) . '</a>';
		array_unshift( $links, $link );
		return $links;
	}

	/**
	 * Werk het label en de agenda-ID van een account bij.
	 */
	public function maybe_update_account() {
		if ( ! isset( $_POST['eci_update_account'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Onvoldoende rechten.', 'elementor-calendar-integration' ) );
		}
		check_admin_referer( 'eci_update_account' );

		$id      = sanitize_text_field( wp_unslash( $_POST['account_id'] ?? '' ) );
		$account = Settings::account( $id );
		if ( $account ) {
			$account['label']       = sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) );
			$account['first_name']  = sanitize_text_field( wp_unslash( $_POST['first_name'] ?? '' ) );
			$account['last_name']   = sanitize_text_field( wp_unslash( $_POST['last_name'] ?? '' ) );
			$account['calendar_id'] = sanitize_text_field( wp_unslash( $_POST['calendar_id'] ?? '' ) );
			Settings::save_account( $id, $account );
			set_transient( 'eci_admin_notice', array( 'type' => 'success', 'message' => __( 'Account bijgewerkt.', 'elementor-calendar-integration' ) ), 60 );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=eci-accounts' ) );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Pagina's
	 * ------------------------------------------------------------------- */

	/**
	 * Render de instellingenpagina.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings     = Settings::all();
		$redirect_uri = OAuth_Controller::redirect_uri();
		require ECI_PLUGIN_DIR . 'includes/admin/views/settings.php';
	}

	/**
	 * Render de accountspagina.
	 */
	public function render_accounts_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$accounts  = Settings::accounts();
		$providers = Provider_Manager::all();
		require ECI_PLUGIN_DIR . 'includes/admin/views/accounts.php';
	}

	/**
	 * Render de boekingenpagina.
	 */
	public function render_bookings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$status   = isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$paged    = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification
		$per_page = 20;

		$result = Booking_Repository::query(
			array(
				'status'   => $status,
				'search'   => $search,
				'page'     => $paged,
				'per_page' => $per_page,
			)
		);

		$bookings    = $result['items'];
		$total       = $result['total'];
		$total_pages = (int) ceil( $total / $per_page );

		require ECI_PLUGIN_DIR . 'includes/admin/views/bookings.php';
	}

	/**
	 * Exporteer boekingen als CSV.
	 */
	public function maybe_export_csv() {
		if ( ! isset( $_GET['page'], $_GET['eci_export'] ) || 'eci-bookings' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'eci_export' );

		$result = Booking_Repository::query( array( 'per_page' => 100000, 'page' => 1 ) );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=boekingen-' . gmdate( 'Y-m-d' ) . '.csv' );

		$out = fopen( 'php://output', 'w' );
		// UTF-8 BOM voor Excel.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $out, array( 'ID', 'Status', 'Provider', 'Dienst', 'Naam', 'E-mail', 'Telefoon', 'Start (lokaal)', 'Eind (lokaal)', 'Aangemaakt', 'Meeting-URL' ) );

		foreach ( $result['items'] as $b ) {
			$start = Formatter::to_local( $b['start_utc'] );
			$end   = Formatter::to_local( $b['end_utc'] );
			fputcsv(
				$out,
				array(
					$b['id'],
					$b['status'],
					$b['provider'],
					$b['service_title'],
					$b['customer_name'],
					$b['customer_email'],
					$b['customer_phone'],
					$start->format( 'Y-m-d H:i' ),
					$end->format( 'Y-m-d H:i' ),
					$b['created_at'],
					$b['meeting_url'],
				)
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}
