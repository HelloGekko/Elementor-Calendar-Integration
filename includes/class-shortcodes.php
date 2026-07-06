<?php
/**
 * Front-end shortcode voor het beheren (annuleren/verzetten) van een afspraak.
 *
 * Gebruik: [eci_manage]
 * De pagina wordt geopend met ?eci_token=XXXX vanuit de bevestigingsmail.
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI;

defined( 'ABSPATH' ) || exit;

class Shortcodes {

	/**
	 * Registreer de shortcodes.
	 */
	public function register() {
		add_shortcode( 'eci_manage', array( $this, 'render_manage' ) );
	}

	/**
	 * Render de beheer-shortcode.
	 *
	 * @return string
	 */
	public function render_manage() {
		$token = isset( $_GET['eci_token'] ) ? sanitize_text_field( wp_unslash( $_GET['eci_token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		if ( '' === $token ) {
			return '<div class="eci-manage eci-manage--empty">' . esc_html__( 'Geen afspraak opgegeven.', 'elementor-calendar-integration' ) . '</div>';
		}

		$booking = Booking_Repository::get_by_token( $token );
		if ( ! $booking ) {
			return '<div class="eci-manage eci-manage--empty">' . esc_html__( 'Afspraak niet gevonden. Mogelijk is de link verlopen.', 'elementor-calendar-integration' ) . '</div>';
		}

		// Zorg dat de front-end assets geladen zijn (shortcode kan buiten Elementor staan).
		wp_enqueue_style( 'eci-booking' );
		wp_enqueue_script( 'eci-booking' );

		$config = isset( $booking['fields']['_config'] ) && is_array( $booking['fields']['_config'] )
			? $booking['fields']['_config']
			: Availability::normalize_config( array( 'duration' => $booking['duration_min'] ) );

		$data = array(
			'token'    => $booking['manage_token'],
			'account'  => $booking['account_id'],
			'duration' => (int) $booking['duration_min'],
			'service'  => $booking['service_title'],
			'status'   => $booking['status'],
			'when'     => Formatter::human_range( $booking['start_utc'], $booking['end_utc'] ),
			'meeting'  => $booking['meeting_url'],
			'config'   => $config,
		);

		return sprintf(
			'<div class="eci-booking eci-manage" data-eci-manage="%s"></div>',
			esc_attr( wp_json_encode( $data ) )
		);
	}
}
