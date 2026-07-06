<?php
/**
 * Activatie-routines: database-tabel aanmaken en standaardopties zetten.
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI;

defined( 'ABSPATH' ) || exit;

class Activator {

	/**
	 * Draai bij activatie.
	 */
	public static function activate() {
		self::create_tables();
		self::seed_options();

		// Zorg dat de rewrite-regels vers zijn (voor de management-endpoints).
		flush_rewrite_rules();
	}

	/**
	 * Naam van de boekingen-tabel.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'eci_bookings';
	}

	/**
	 * Maak de custom tabel voor boekingen aan.
	 */
	public static function create_tables() {
		global $wpdb;

		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			account_id VARCHAR(64) NOT NULL DEFAULT '',
			provider VARCHAR(32) NOT NULL DEFAULT '',
			event_id VARCHAR(255) NOT NULL DEFAULT '',
			manage_token VARCHAR(64) NOT NULL DEFAULT '',
			status VARCHAR(20) NOT NULL DEFAULT 'confirmed',
			customer_name VARCHAR(191) NOT NULL DEFAULT '',
			customer_email VARCHAR(191) NOT NULL DEFAULT '',
			customer_phone VARCHAR(64) NOT NULL DEFAULT '',
			service_title VARCHAR(191) NOT NULL DEFAULT '',
			start_utc DATETIME NOT NULL,
			end_utc DATETIME NOT NULL,
			duration_min INT(11) NOT NULL DEFAULT 0,
			fields LONGTEXT NULL,
			meeting_url TEXT NULL,
			source_url TEXT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY account_id (account_id),
			KEY manage_token (manage_token),
			KEY start_utc (start_utc),
			KEY status (status)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( 'eci_db_version', ECI_VERSION );
	}

	/**
	 * Zet standaardopties bij eerste installatie.
	 */
	public static function seed_options() {
		if ( false === get_option( 'eci_settings', false ) ) {
			add_option(
				'eci_settings',
				array(
					'google'    => array(
						'client_id'     => '',
						'client_secret' => '',
					),
					'microsoft' => array(
						'client_id'     => '',
						'client_secret' => '',
						'tenant'        => 'common',
					),
					'email'     => array(
						'from_name'  => get_bloginfo( 'name' ),
						'from_email' => get_option( 'admin_email' ),
					),
					'manage_page_id' => 0,
				)
			);
		}

		if ( false === get_option( 'eci_accounts', false ) ) {
			add_option( 'eci_accounts', array() );
		}

		// Genereer een versleutelsleutel als die nog niet bestaat.
		Encryption::ensure_key();
	}
}
