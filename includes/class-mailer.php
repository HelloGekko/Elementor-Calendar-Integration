<?php
/**
 * Verstuurt bevestigings- en annuleringsmails naar bezoeker en organisator.
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI;

defined( 'ABSPATH' ) || exit;

class Mailer {

	/**
	 * Verstuur de bevestiging naar de bezoeker en de organisator.
	 *
	 * @param array $booking Boeking.
	 * @param array $account Account.
	 */
	public static function send_confirmation( array $booking, array $account ) {
		$ics     = Ics::build( $booking, 'REQUEST' );
		$subject = sprintf(
			/* translators: %s: naam van de afspraak/dienst */
			__( 'Bevestiging afspraak: %s', 'elementor-calendar-integration' ),
			$booking['service_title']
		);

		// Naar bezoeker.
		self::send(
			$booking['customer_email'],
			$subject,
			self::render_customer_body( $booking, $account ),
			$ics,
			'afspraak.ics'
		);

		// Naar organisator.
		$organizer = ! empty( $account['email'] ) ? $account['email'] : Settings::get( 'email.from_email', get_option( 'admin_email' ) );
		if ( $organizer ) {
			self::send(
				$organizer,
				sprintf(
					/* translators: 1: dienst, 2: klantnaam */
					__( 'Nieuwe boeking: %1$s — %2$s', 'elementor-calendar-integration' ),
					$booking['service_title'],
					$booking['customer_name']
				),
				self::render_organizer_body( $booking ),
				$ics,
				'afspraak.ics'
			);
		}
	}

	/**
	 * Verstuur annuleringsmails.
	 *
	 * @param array $booking Boeking.
	 * @param array $account Account.
	 */
	public static function send_cancellation( array $booking, array $account ) {
		$ics     = Ics::build( $booking, 'CANCEL' );
		$subject = sprintf(
			/* translators: %s: dienst */
			__( 'Geannuleerd: %s', 'elementor-calendar-integration' ),
			$booking['service_title']
		);

		self::send(
			$booking['customer_email'],
			$subject,
			self::render_cancel_body( $booking ),
			$ics,
			'annulering.ics'
		);

		$organizer = ! empty( $account['email'] ) ? $account['email'] : Settings::get( 'email.from_email', get_option( 'admin_email' ) );
		if ( $organizer ) {
			self::send( $organizer, $subject, self::render_cancel_body( $booking ), $ics, 'annulering.ics' );
		}
	}

	/**
	 * Lage-niveau verzendfunctie met .ics-bijlage.
	 *
	 * @param string $to           Ontvanger.
	 * @param string $subject      Onderwerp.
	 * @param string $body_html    HTML-inhoud.
	 * @param string $ics          ICS-inhoud.
	 * @param string $ics_filename Bestandsnaam.
	 */
	private static function send( $to, $subject, $body_html, $ics, $ics_filename ) {
		$from_name  = Settings::get( 'email.from_name', get_bloginfo( 'name' ) );
		$from_email = Settings::get( 'email.from_email', get_option( 'admin_email' ) );

		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			sprintf( 'From: %s <%s>', $from_name, $from_email ),
		);

		// Schrijf de .ics tijdelijk weg voor de bijlage.
		$attachments = array();
		$tmp         = self::write_temp_ics( $ics, $ics_filename );
		if ( $tmp ) {
			$attachments[] = $tmp;
		}

		wp_mail( $to, $subject, $body_html, $headers, $attachments );

		if ( $tmp && file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}
	}

	/**
	 * Schrijf de ICS naar een tijdelijk bestand.
	 *
	 * @param string $ics      Inhoud.
	 * @param string $filename Bestandsnaam.
	 * @return string|false Pad of false.
	 */
	private static function write_temp_ics( $ics, $filename ) {
		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			return false;
		}
		$dir = trailingslashit( $upload['basedir'] ) . 'eci-tmp';
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$path = trailingslashit( $dir ) . uniqid( 'ics-', true ) . '-' . sanitize_file_name( $filename );
		if ( false === file_put_contents( $path, $ics ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return false;
		}
		return $path;
	}

	/**
	 * Bouw de HTML-body voor de bezoeker.
	 *
	 * @param array $booking Boeking.
	 * @param array $account Account.
	 * @return string
	 */
	private static function render_customer_body( array $booking, array $account ) {
		$when   = Formatter::human_range( $booking['start_utc'], $booking['end_utc'] );
		$manage = Booking_Service::manage_url( $booking );

		$lines   = array();
		$lines[] = '<p>' . sprintf(
			/* translators: %s: naam */
			esc_html__( 'Beste %s,', 'elementor-calendar-integration' ),
			esc_html( $booking['customer_name'] )
		) . '</p>';
		$lines[] = '<p>' . sprintf(
			/* translators: %s: dienst */
			esc_html__( 'Je afspraak "%s" is bevestigd.', 'elementor-calendar-integration' ),
			esc_html( $booking['service_title'] )
		) . '</p>';
		$lines[] = '<p><strong>' . esc_html__( 'Wanneer:', 'elementor-calendar-integration' ) . '</strong> ' . esc_html( $when ) . '<br>';
		$lines[] = '<strong>' . esc_html__( 'Tijdzone:', 'elementor-calendar-integration' ) . '</strong> Europe/Amsterdam</p>';

		if ( ! empty( $booking['meeting_url'] ) ) {
			$lines[] = '<p><strong>' . esc_html__( 'Online deelnemen:', 'elementor-calendar-integration' ) . '</strong><br>';
			$lines[] = '<a href="' . esc_url( $booking['meeting_url'] ) . '">' . esc_html( $booking['meeting_url'] ) . '</a></p>';
		}

		if ( $manage ) {
			$lines[] = '<p>' . esc_html__( 'Wil je de afspraak annuleren of verzetten?', 'elementor-calendar-integration' ) . '<br>';
			$lines[] = '<a href="' . esc_url( $manage ) . '">' . esc_html__( 'Beheer je afspraak', 'elementor-calendar-integration' ) . '</a></p>';
		}

		$lines[] = '<p>' . esc_html__( 'Met vriendelijke groet,', 'elementor-calendar-integration' ) . '<br>' . esc_html( Settings::get( 'email.from_name', get_bloginfo( 'name' ) ) ) . '</p>';

		return self::wrap( implode( "\n", $lines ) );
	}

	/**
	 * Bouw de HTML-body voor de organisator.
	 *
	 * @param array $booking Boeking.
	 * @return string
	 */
	private static function render_organizer_body( array $booking ) {
		$when  = Formatter::human_range( $booking['start_utc'], $booking['end_utc'] );
		$lines = array();

		$lines[] = '<p>' . esc_html__( 'Er is een nieuwe afspraak geboekt.', 'elementor-calendar-integration' ) . '</p>';
		$lines[] = '<ul>';
		$lines[] = '<li><strong>' . esc_html__( 'Dienst:', 'elementor-calendar-integration' ) . '</strong> ' . esc_html( $booking['service_title'] ) . '</li>';
		$lines[] = '<li><strong>' . esc_html__( 'Wanneer:', 'elementor-calendar-integration' ) . '</strong> ' . esc_html( $when ) . '</li>';
		$lines[] = '<li><strong>' . esc_html__( 'Naam:', 'elementor-calendar-integration' ) . '</strong> ' . esc_html( $booking['customer_name'] ) . '</li>';
		$lines[] = '<li><strong>' . esc_html__( 'E-mail:', 'elementor-calendar-integration' ) . '</strong> ' . esc_html( $booking['customer_email'] ) . '</li>';
		if ( $booking['customer_phone'] ) {
			$lines[] = '<li><strong>' . esc_html__( 'Telefoon:', 'elementor-calendar-integration' ) . '</strong> ' . esc_html( $booking['customer_phone'] ) . '</li>';
		}

		if ( ! empty( $booking['fields'] ) && is_array( $booking['fields'] ) ) {
			foreach ( $booking['fields'] as $label => $value ) {
				if ( '' !== $label && '_' === $label[0] ) {
					continue; // Interne sleutels (bv. _config) niet tonen.
				}
				if ( in_array( $label, array( 'name', 'email', 'phone' ), true ) ) {
					continue;
				}
				$value   = is_array( $value ) ? implode( ', ', $value ) : $value;
				$lines[] = '<li><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $value ) . '</li>';
			}
		}
		$lines[] = '</ul>';

		return self::wrap( implode( "\n", $lines ) );
	}

	/**
	 * Bouw de HTML-body voor een annulering.
	 *
	 * @param array $booking Boeking.
	 * @return string
	 */
	private static function render_cancel_body( array $booking ) {
		$when  = Formatter::human_range( $booking['start_utc'], $booking['end_utc'] );
		$lines = array();
		$lines[] = '<p>' . sprintf(
			/* translators: 1: dienst, 2: tijdstip */
			esc_html__( 'De afspraak "%1$s" op %2$s is geannuleerd.', 'elementor-calendar-integration' ),
			esc_html( $booking['service_title'] ),
			esc_html( $when )
		) . '</p>';
		return self::wrap( implode( "\n", $lines ) );
	}

	/**
	 * Omhul de inhoud met een eenvoudige HTML-wrapper.
	 *
	 * @param string $content Inhoud.
	 * @return string
	 */
	private static function wrap( $content ) {
		return '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;color:#222;line-height:1.5;">' . $content . '</div>';
	}
}
