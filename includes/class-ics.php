<?php
/**
 * Genereert iCalendar (.ics) bestanden voor bevestigingsmails.
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI;

defined( 'ABSPATH' ) || exit;

class Ics {

	/**
	 * Bouw een .ics-string voor een boeking.
	 *
	 * @param array  $booking Boeking (uit repository).
	 * @param string $method  METHOD (REQUEST of CANCEL).
	 * @return string
	 */
	public static function build( array $booking, $method = 'REQUEST' ) {
		$utc       = new \DateTimeZone( 'UTC' );
		$start     = new \DateTimeImmutable( $booking['start_utc'], $utc );
		$end       = new \DateTimeImmutable( $booking['end_utc'], $utc );
		$now       = new \DateTimeImmutable( 'now', $utc );
		$uid       = 'eci-' . $booking['id'] . '-' . $booking['manage_token'] . '@' . wp_parse_url( home_url(), PHP_URL_HOST );
		$status    = ( 'CANCEL' === $method ) ? 'CANCELLED' : 'CONFIRMED';
		$organizer = Settings::get( 'email.from_email', get_option( 'admin_email' ) );

		$description = $booking['service_title'];
		if ( ! empty( $booking['meeting_url'] ) ) {
			$description .= '\n\n' . __( 'Online deelnemen:', 'elementor-calendar-integration' ) . ' ' . $booking['meeting_url'];
		}

		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//HelloGekko//Elementor Calendar Integration//NL',
			'CALSCALE:GREGORIAN',
			'METHOD:' . $method,
			'BEGIN:VEVENT',
			'UID:' . $uid,
			'SEQUENCE:' . ( 'CANCEL' === $method ? 1 : 0 ),
			'DTSTAMP:' . $now->format( 'Ymd\THis\Z' ),
			'DTSTART:' . $start->format( 'Ymd\THis\Z' ),
			'DTEND:' . $end->format( 'Ymd\THis\Z' ),
			'SUMMARY:' . self::escape( $booking['service_title'] ),
			'DESCRIPTION:' . self::escape( $description ),
			'STATUS:' . $status,
			'ORGANIZER:mailto:' . $organizer,
			'ATTENDEE;CN=' . self::escape( $booking['customer_name'] ) . ':mailto:' . $booking['customer_email'],
		);

		if ( ! empty( $booking['meeting_url'] ) ) {
			$lines[] = 'LOCATION:' . self::escape( $booking['meeting_url'] );
			$lines[] = 'URL:' . $booking['meeting_url'];
		}

		$lines[] = 'END:VEVENT';
		$lines[] = 'END:VCALENDAR';

		return implode( "\r\n", $lines ) . "\r\n";
	}

	/**
	 * Escape tekst volgens RFC 5545.
	 *
	 * @param string $text Tekst.
	 * @return string
	 */
	private static function escape( $text ) {
		$text = str_replace( array( '\\', ';', ',' ), array( '\\\\', '\\;', '\\,' ), (string) $text );
		$text = str_replace( array( "\r\n", "\n", "\r" ), '\\n', $text );
		return $text;
	}
}
