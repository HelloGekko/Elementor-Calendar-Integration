<?php
/**
 * Verstuurt bevestigings- en annuleringsmails naar bezoeker en organisator,
 * op basis van (in de widget ingestelde) templates met variabelen.
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI;

defined( 'ABSPATH' ) || exit;

class Mailer {

	/**
	 * Verstuur de bevestiging naar de bezoeker en de organisator.
	 *
	 * @param array      $booking Boeking.
	 * @param array      $account Account.
	 * @param array|null $config  Geverifieerde e-mailconfig uit de widget (of null voor defaults).
	 */
	public static function send_confirmation( array $booking, array $account, $config = null ) {
		$config = is_array( $config ) ? $config : array();
		$ics    = Ics::build( $booking, 'REQUEST' );

		$organizer_email = ! empty( $account['email'] ) ? $account['email'] : Settings::get( 'email.from_email', get_option( 'admin_email' ) );

		// --- Bezoeker ---
		$send_customer = ! array_key_exists( 'send_customer', $config ) || $config['send_customer'];
		if ( $send_customer ) {
			$subject = ! empty( $config['customer_subject'] ) ? $config['customer_subject'] : Email_Templates::default_customer_subject();
			$body    = ! empty( $config['customer_body'] ) ? $config['customer_body'] : Email_Templates::default_customer_body();

			self::send(
				$booking['customer_email'],
				self::plain( Email_Templates::render( $subject, $booking ) ),
				self::wrap( Email_Templates::render( $body, $booking ) ),
				$ics,
				'afspraak.ics',
				$organizer_email
			);
		}

		// --- Organisator ---
		$send_organizer = ! array_key_exists( 'send_organizer', $config ) || $config['send_organizer'];
		if ( $send_organizer ) {
			$to = ! empty( $config['organizer_to'] ) ? $config['organizer_to'] : $organizer_email;
			if ( $to ) {
				$subject = ! empty( $config['organizer_subject'] ) ? $config['organizer_subject'] : Email_Templates::default_organizer_subject();
				$body    = ! empty( $config['organizer_body'] ) ? $config['organizer_body'] : Email_Templates::default_organizer_body();

				self::send(
					$to,
					self::plain( Email_Templates::render( $subject, $booking ) ),
					self::wrap( Email_Templates::render( $body, $booking ) ),
					$ics,
					'afspraak.ics',
					$booking['customer_email'] // Reply-To: de bezoeker.
				);
			}
		}
	}

	/**
	 * Verstuur annuleringsmails (standaardtekst).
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
		$body = self::wrap( self::render_cancel_body( $booking ) );

		self::send( $booking['customer_email'], $subject, $body, $ics, 'annulering.ics' );

		$organizer = ! empty( $account['email'] ) ? $account['email'] : Settings::get( 'email.from_email', get_option( 'admin_email' ) );
		if ( $organizer ) {
			self::send( $organizer, $subject, $body, $ics, 'annulering.ics', $booking['customer_email'] );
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
	 * @param string $reply_to     Optioneel Reply-To-adres.
	 */
	private static function send( $to, $subject, $body_html, $ics, $ics_filename, $reply_to = '' ) {
		$from_name  = Settings::get( 'email.from_name', get_bloginfo( 'name' ) );
		$from_email = Settings::get( 'email.from_email', get_option( 'admin_email' ) );

		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
			sprintf( 'From: %s <%s>', $from_name, $from_email ),
		);
		if ( $reply_to && is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}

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
	 * Body voor een annulering.
	 *
	 * @param array $booking Boeking.
	 * @return string
	 */
	private static function render_cancel_body( array $booking ) {
		$when = Formatter::human_range( $booking['start_utc'], $booking['end_utc'] );
		return '<p>' . sprintf(
			/* translators: 1: dienst, 2: tijdstip */
			esc_html__( 'De afspraak "%1$s" op %2$s is geannuleerd.', 'elementor-calendar-integration' ),
			esc_html( $booking['service_title'] ),
			esc_html( $when )
		) . '</p>';
	}

	/**
	 * Zet HTML om naar platte tekst voor een onderwerpregel.
	 *
	 * @param string $text Tekst.
	 * @return string
	 */
	private static function plain( $text ) {
		return trim( wp_strip_all_tags( (string) $text ) );
	}

	/**
	 * Omhul de inhoud met een eenvoudige, responsieve HTML-wrapper.
	 *
	 * @param string $content Inhoud.
	 * @return string
	 */
	private static function wrap( $content ) {
		return '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;color:#222;line-height:1.6;max-width:600px;">' . $content . '</div>';
	}
}
