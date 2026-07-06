<?php
/**
 * Beschikbaarheids-engine: berekent vrije tijdslots op basis van de
 * bezette periodes uit de agenda én de in de widget ingestelde regels
 * (werktijden, afspraakduur, buffers, opzegtermijn, max per dag).
 *
 * Alle berekeningen gebeuren in de vaste tijdzone Europe/Amsterdam.
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI;

defined( 'ABSPATH' ) || exit;

class Availability {

	/**
	 * Bereken beschikbare slots.
	 *
	 * @param array $account Account.
	 * @param array $config  Config (zie normalize_config()).
	 * @return array|\WP_Error Lijst van dagen: array( 'date' => 'Y-m-d', 'label' => .., 'slots' => [ ['start'=>ISO,'end'=>ISO,'label'=>..], .. ] ).
	 */
	public static function get_slots( array $account, array $config ) {
		$config   = self::normalize_config( $config );
		$tz       = new \DateTimeZone( ECI_TIMEZONE );
		$now      = new \DateTimeImmutable( 'now', $tz );
		$earliest = $now->modify( '+' . (int) $config['min_notice_hours'] . ' hours' );

		$range_start = $now->setTime( 0, 0, 0 );
		$range_end   = $range_start->modify( '+' . (int) $config['max_days_ahead'] . ' days' )->setTime( 23, 59, 59 );

		// Bezette periodes uit de agenda (in UTC-grenzen opvragen).
		$provider = Provider_Manager::for_account( $account );
		if ( ! $provider ) {
			return new \WP_Error( 'eci_no_provider', __( 'Onbekende agenda-provider.', 'elementor-calendar-integration' ) );
		}

		$utc  = new \DateTimeZone( 'UTC' );
		$busy = $provider->get_busy(
			$account,
			$range_start->setTimezone( $utc ),
			$range_end->setTimezone( $utc )
		);
		if ( is_wp_error( $busy ) ) {
			return $busy;
		}

		// Voeg eigen (nog bevestigde) WordPress-boekingen toe als bezet.
		$busy = array_merge( $busy, Booking_Repository::busy_intervals( $account['id'], $range_start->setTimezone( $utc ), $range_end->setTimezone( $utc ) ) );

		// Normaliseer bezette periodes naar timestamps voor snelle vergelijking.
		$busy_ts = array();
		foreach ( $busy as $b ) {
			$busy_ts[] = array(
				'start' => $b['start']->getTimestamp(),
				'end'   => $b['end']->getTimestamp(),
			);
		}

		$days = array();

		for ( $offset = 0; $offset <= (int) $config['max_days_ahead']; $offset++ ) {
			$day = $range_start->modify( '+' . $offset . ' days' );
			$dow = (int) $day->format( 'N' ); // 1 (ma) .. 7 (zo).

			if ( empty( $config['hours'][ $dow ] ) ) {
				continue;
			}

			// Max per dag: tel bestaande boekingen op deze dag.
			if ( $config['max_per_day'] > 0 ) {
				$booked_today = Booking_Repository::count_for_day( $account['id'], $day );
				if ( $booked_today >= $config['max_per_day'] ) {
					continue;
				}
				$remaining = $config['max_per_day'] - $booked_today;
			} else {
				$remaining = PHP_INT_MAX;
			}

			$slots = array();

			foreach ( $config['hours'][ $dow ] as $interval ) {
				list( $open_h, $open_m ) = self::parse_time( $interval[0] );
				list( $close_h, $close_m ) = self::parse_time( $interval[1] );

				$cursor    = $day->setTime( $open_h, $open_m );
				$close     = $day->setTime( $close_h, $close_m );
				$duration  = (int) $config['duration'];
				$step      = (int) $config['step'] > 0 ? (int) $config['step'] : $duration;

				while ( true ) {
					$slot_start = $cursor;
					$slot_end   = $cursor->modify( '+' . $duration . ' minutes' );

					if ( $slot_end > $close ) {
						break;
					}

					// Opzegtermijn.
					if ( $slot_start < $earliest ) {
						$cursor = $cursor->modify( '+' . $step . ' minutes' );
						continue;
					}

					// Blokvenster inclusief buffers.
					$block_start = $slot_start->modify( '-' . (int) $config['buffer_before'] . ' minutes' )->getTimestamp();
					$block_end   = $slot_end->modify( '+' . (int) $config['buffer_after'] . ' minutes' )->getTimestamp();

					if ( ! self::overlaps( $block_start, $block_end, $busy_ts ) ) {
						$slots[] = array(
							'start' => $slot_start->format( 'c' ),
							'end'   => $slot_end->format( 'c' ),
							'label' => $slot_start->format( 'H:i' ),
						);
					}

					$cursor = $cursor->modify( '+' . $step . ' minutes' );
				}
			}

			if ( empty( $slots ) ) {
				continue;
			}

			// Sorteer en pas 'resterend' toe.
			usort(
				$slots,
				function ( $a, $b ) {
					return strcmp( $a['start'], $b['start'] );
				}
			);
			if ( count( $slots ) > $remaining ) {
				$slots = array_slice( $slots, 0, $remaining );
			}

			$days[] = array(
				'date'    => $day->format( 'Y-m-d' ),
				'label'   => self::format_day_label( $day ),
				'weekday' => self::weekday_short( $day ),
				'daynum'  => (int) $day->format( 'j' ),
				'month'   => self::month_short( $day ),
				'slots'   => $slots,
			);
		}

		return $days;
	}

	/**
	 * Controleer of [start,end] overlapt met een van de bezette periodes.
	 *
	 * @param int   $start   Start-timestamp.
	 * @param int   $end     Eind-timestamp.
	 * @param array $busy_ts Bezette periodes.
	 * @return bool
	 */
	private static function overlaps( $start, $end, array $busy_ts ) {
		foreach ( $busy_ts as $b ) {
			if ( $start < $b['end'] && $end > $b['start'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Normaliseer en valideer configuratie.
	 *
	 * @param array $config Ruwe config.
	 * @return array
	 */
	public static function normalize_config( array $config ) {
		$defaults = array(
			'duration'         => 30,
			'step'             => 0,
			'buffer_before'    => 0,
			'buffer_after'     => 0,
			'min_notice_hours' => 4,
			'max_days_ahead'   => 30,
			'max_per_day'      => 0,
			'hours'            => self::default_hours(),
		);

		$config = wp_parse_args( $config, $defaults );

		$config['duration']         = max( 5, (int) $config['duration'] );
		$config['step']             = max( 0, (int) $config['step'] );
		$config['buffer_before']    = max( 0, (int) $config['buffer_before'] );
		$config['buffer_after']     = max( 0, (int) $config['buffer_after'] );
		$config['min_notice_hours'] = max( 0, (int) $config['min_notice_hours'] );
		$config['max_days_ahead']   = min( 365, max( 1, (int) $config['max_days_ahead'] ) );
		$config['max_per_day']      = max( 0, (int) $config['max_per_day'] );

		if ( ! is_array( $config['hours'] ) || empty( $config['hours'] ) ) {
			$config['hours'] = self::default_hours();
		}

		return $config;
	}

	/**
	 * Standaard werktijden (ma-vr 09:00-17:00).
	 *
	 * @return array
	 */
	public static function default_hours() {
		$hours = array();
		for ( $d = 1; $d <= 5; $d++ ) {
			$hours[ $d ] = array( array( '09:00', '17:00' ) );
		}
		return $hours;
	}

	/**
	 * Parse "HH:MM" naar [uur, minuut].
	 *
	 * @param string $time Tijd.
	 * @return array
	 */
	private static function parse_time( $time ) {
		$parts  = explode( ':', (string) $time );
		$hour   = isset( $parts[0] ) ? max( 0, min( 23, (int) $parts[0] ) ) : 0;
		$minute = isset( $parts[1] ) ? max( 0, min( 59, (int) $parts[1] ) ) : 0;
		return array( $hour, $minute );
	}

	/**
	 * Nederlandse dag-label, bv. "maandag 7 juli".
	 *
	 * @param \DateTimeImmutable $day Dag.
	 * @return string
	 */
	private static function format_day_label( \DateTimeImmutable $day ) {
		$days   = array( 'zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag' );
		$months = array( '', 'januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december' );

		$dow   = (int) $day->format( 'w' );
		$month = (int) $day->format( 'n' );

		return sprintf( '%s %d %s', $days[ $dow ], (int) $day->format( 'j' ), $months[ $month ] );
	}

	/**
	 * Afgekorte weekdag, bv. "di".
	 *
	 * @param \DateTimeImmutable $day Dag.
	 * @return string
	 */
	private static function weekday_short( \DateTimeImmutable $day ) {
		$short = array( 'zo', 'ma', 'di', 'wo', 'do', 'vr', 'za' );
		return $short[ (int) $day->format( 'w' ) ];
	}

	/**
	 * Afgekorte maand, bv. "jul".
	 *
	 * @param \DateTimeImmutable $day Dag.
	 * @return string
	 */
	private static function month_short( \DateTimeImmutable $day ) {
		$short = array( '', 'jan', 'feb', 'mrt', 'apr', 'mei', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec' );
		return $short[ (int) $day->format( 'n' ) ];
	}
}
