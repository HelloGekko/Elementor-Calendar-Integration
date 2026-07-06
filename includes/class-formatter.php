<?php
/**
 * Hulpfuncties voor het weergeven van datums/tijden in het Nederlands
 * en in de vaste tijdzone Europe/Amsterdam.
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI;

defined( 'ABSPATH' ) || exit;

class Formatter {

	/**
	 * Nederlandse dagnamen (0 = zondag).
	 *
	 * @var string[]
	 */
	private static $days = array( 'zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag' );

	/**
	 * Nederlandse maandnamen (1-index).
	 *
	 * @var string[]
	 */
	private static $months = array( '', 'januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december' );

	/**
	 * Maak van een UTC-datumstring een lokale DateTimeImmutable.
	 *
	 * @param string $utc UTC "Y-m-d H:i:s".
	 * @return \DateTimeImmutable
	 */
	public static function to_local( $utc ) {
		$dt = new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) );
		return $dt->setTimezone( new \DateTimeZone( ECI_TIMEZONE ) );
	}

	/**
	 * Menselijke weergave van een periode, bv. "maandag 7 juli 2026, 14:00 - 14:30".
	 *
	 * @param string $start_utc Start (UTC).
	 * @param string $end_utc   Eind (UTC).
	 * @return string
	 */
	public static function human_range( $start_utc, $end_utc ) {
		$start = self::to_local( $start_utc );
		$end   = self::to_local( $end_utc );

		return sprintf(
			'%s, %s - %s',
			self::human_date( $start ),
			$start->format( 'H:i' ),
			$end->format( 'H:i' )
		);
	}

	/**
	 * Menselijke datum, bv. "maandag 7 juli 2026".
	 *
	 * @param \DateTimeImmutable $dt Datum.
	 * @return string
	 */
	public static function human_date( \DateTimeImmutable $dt ) {
		$dow   = (int) $dt->format( 'w' );
		$month = (int) $dt->format( 'n' );
		return sprintf(
			'%s %d %s %s',
			self::$days[ $dow ],
			(int) $dt->format( 'j' ),
			self::$months[ $month ],
			$dt->format( 'Y' )
		);
	}
}
