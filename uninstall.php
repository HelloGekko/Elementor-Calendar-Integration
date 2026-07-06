<?php
/**
 * Opruimen bij verwijderen van de plugin.
 *
 * @package HelloGekko\ECI
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Verwijder opties.
delete_option( 'eci_settings' );
delete_option( 'eci_accounts' );
delete_option( 'eci_crypto_key' );
delete_option( 'eci_db_version' );

// Verwijder de boekingen-tabel.
$table = $wpdb->prefix . 'eci_bookings';
$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB

// Verwijder tijdelijke ICS-map.
$upload = wp_upload_dir();
if ( empty( $upload['error'] ) ) {
	$dir = trailingslashit( $upload['basedir'] ) . 'eci-tmp';
	if ( is_dir( $dir ) ) {
		foreach ( (array) glob( trailingslashit( $dir ) . '*' ) as $file ) {
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	}
}
