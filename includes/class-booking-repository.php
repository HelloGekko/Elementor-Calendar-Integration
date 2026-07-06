<?php
/**
 * Opslag en query's voor boekingen (custom database-tabel).
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI;

defined( 'ABSPATH' ) || exit;

class Booking_Repository {

	/**
	 * Tabelnaam.
	 *
	 * @return string
	 */
	public static function table() {
		return Activator::table_name();
	}

	/**
	 * Voeg een boeking toe.
	 *
	 * @param array $data Boekingsvelden.
	 * @return int|\WP_Error Nieuw ID.
	 */
	public static function insert( array $data ) {
		global $wpdb;

		$now = gmdate( 'Y-m-d H:i:s' );

		$row = array(
			'account_id'     => isset( $data['account_id'] ) ? substr( (string) $data['account_id'], 0, 64 ) : '',
			'provider'       => isset( $data['provider'] ) ? substr( (string) $data['provider'], 0, 32 ) : '',
			'event_id'       => isset( $data['event_id'] ) ? (string) $data['event_id'] : '',
			'manage_token'   => isset( $data['manage_token'] ) ? $data['manage_token'] : Encryption::token( 24 ),
			'status'         => isset( $data['status'] ) ? $data['status'] : 'confirmed',
			'customer_name'  => isset( $data['customer_name'] ) ? substr( (string) $data['customer_name'], 0, 191 ) : '',
			'customer_email' => isset( $data['customer_email'] ) ? substr( (string) $data['customer_email'], 0, 191 ) : '',
			'customer_phone' => isset( $data['customer_phone'] ) ? substr( (string) $data['customer_phone'], 0, 64 ) : '',
			'service_title'  => isset( $data['service_title'] ) ? substr( (string) $data['service_title'], 0, 191 ) : '',
			'start_utc'      => $data['start_utc'],
			'end_utc'        => $data['end_utc'],
			'duration_min'   => isset( $data['duration_min'] ) ? (int) $data['duration_min'] : 0,
			'fields'         => isset( $data['fields'] ) ? wp_json_encode( $data['fields'] ) : '',
			'meeting_url'    => isset( $data['meeting_url'] ) ? (string) $data['meeting_url'] : '',
			'source_url'     => isset( $data['source_url'] ) ? (string) $data['source_url'] : '',
			'created_at'     => $now,
			'updated_at'     => $now,
		);

		$result = $wpdb->insert( self::table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		if ( false === $result ) {
			return new \WP_Error( 'eci_db_insert_failed', __( 'De boeking kon niet worden opgeslagen.', 'elementor-calendar-integration' ) );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Haal één boeking op.
	 *
	 * @param int $id ID.
	 * @return array|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', (int) $id ), ARRAY_A ); // phpcs:ignore
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * Haal een boeking op via het beheertoken.
	 *
	 * @param string $token Token.
	 * @return array|null
	 */
	public static function get_by_token( $token ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE manage_token = %s', (string) $token ), ARRAY_A ); // phpcs:ignore
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * Werk velden van een boeking bij.
	 *
	 * @param int   $id     ID.
	 * @param array $fields Kolommen => waarden.
	 * @return bool
	 */
	public static function update( $id, array $fields ) {
		global $wpdb;
		$fields['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		if ( isset( $fields['fields'] ) && is_array( $fields['fields'] ) ) {
			$fields['fields'] = wp_json_encode( $fields['fields'] );
		}
		return false !== $wpdb->update( self::table(), $fields, array( 'id' => (int) $id ) ); // phpcs:ignore
	}

	/**
	 * Is er al een bevestigde boeking die overlapt met [start,end] (UTC)?
	 *
	 * @param string $account_id Account.
	 * @param string $start_utc  Start (Y-m-d H:i:s UTC).
	 * @param string $end_utc    Eind (Y-m-d H:i:s UTC).
	 * @return bool
	 */
	public static function has_conflict( $account_id, $start_utc, $end_utc ) {
		global $wpdb;
		$count = $wpdb->get_var( // phpcs:ignore
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . self::table() . " WHERE account_id = %s AND status = 'confirmed' AND start_utc < %s AND end_utc > %s",
				$account_id,
				$end_utc,
				$start_utc
			)
		);
		return (int) $count > 0;
	}

	/**
	 * Bezette periodes uit bevestigde boekingen (voor de beschikbaarheid).
	 *
	 * @param string             $account_id Account.
	 * @param \DateTimeImmutable $from       Van (UTC).
	 * @param \DateTimeImmutable $to         Tot (UTC).
	 * @return array
	 */
	public static function busy_intervals( $account_id, \DateTimeImmutable $from, \DateTimeImmutable $to ) {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore
			$wpdb->prepare(
				'SELECT start_utc, end_utc FROM ' . self::table() . " WHERE account_id = %s AND status = 'confirmed' AND end_utc > %s AND start_utc < %s",
				$account_id,
				$from->format( 'Y-m-d H:i:s' ),
				$to->format( 'Y-m-d H:i:s' )
			),
			ARRAY_A
		);

		$utc       = new \DateTimeZone( 'UTC' );
		$intervals = array();
		foreach ( (array) $rows as $row ) {
			try {
				$intervals[] = array(
					'start' => new \DateTimeImmutable( $row['start_utc'], $utc ),
					'end'   => new \DateTimeImmutable( $row['end_utc'], $utc ),
				);
			} catch ( \Exception $e ) {
				continue;
			}
		}
		return $intervals;
	}

	/**
	 * Tel bevestigde boekingen op een lokale dag.
	 *
	 * @param string             $account_id Account.
	 * @param \DateTimeImmutable $day        Dag (lokale tz).
	 * @return int
	 */
	public static function count_for_day( $account_id, \DateTimeImmutable $day ) {
		global $wpdb;
		$utc         = new \DateTimeZone( 'UTC' );
		$day_start   = $day->setTime( 0, 0, 0 )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$day_end     = $day->setTime( 23, 59, 59 )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );

		$count = $wpdb->get_var( // phpcs:ignore
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . self::table() . " WHERE account_id = %s AND status = 'confirmed' AND start_utc >= %s AND start_utc <= %s",
				$account_id,
				$day_start,
				$day_end
			)
		);
		return (int) $count;
	}

	/**
	 * Lijst met boekingen voor de admin (met eenvoudige filters).
	 *
	 * @param array $args Filters: status, search, per_page, page, orderby, order.
	 * @return array array( 'items' => [], 'total' => int )
	 */
	public static function query( array $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'status'   => '',
				'search'   => '',
				'per_page' => 20,
				'page'     => 1,
				'orderby'  => 'start_utc',
				'order'    => 'DESC',
			)
		);

		$where  = array( '1=1' );
		$params = array();

		if ( $args['status'] ) {
			$where[]  = 'status = %s';
			$params[] = $args['status'];
		}
		if ( $args['search'] ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(customer_name LIKE %s OR customer_email LIKE %s OR service_title LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$allowed_orderby = array( 'start_utc', 'created_at', 'customer_name', 'status' );
		$orderby         = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'start_utc';
		$order           = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';

		$where_sql = implode( ' AND ', $where );

		// Totaal.
		$count_sql = 'SELECT COUNT(*) FROM ' . self::table() . " WHERE {$where_sql}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) ); // phpcs:ignore

		$per_page = max( 1, (int) $args['per_page'] );
		$offset   = max( 0, ( (int) $args['page'] - 1 ) ) * $per_page;

		$list_sql       = 'SELECT * FROM ' . self::table() . " WHERE {$where_sql} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
		$list_params    = array_merge( $params, array( $per_page, $offset ) );
		$rows           = $wpdb->get_results( $wpdb->prepare( $list_sql, $list_params ), ARRAY_A ); // phpcs:ignore

		$items = array();
		foreach ( (array) $rows as $row ) {
			$items[] = self::hydrate( $row );
		}

		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Verwijder een boeking uit de database.
	 *
	 * @param int $id ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		return false !== $wpdb->delete( self::table(), array( 'id' => (int) $id ) ); // phpcs:ignore
	}

	/**
	 * Zet een ruwe DB-rij om naar een bruikbare array.
	 *
	 * @param array $row Rij.
	 * @return array
	 */
	private static function hydrate( array $row ) {
		$row['id']           = (int) $row['id'];
		$row['duration_min'] = (int) $row['duration_min'];
		$row['fields']       = $row['fields'] ? json_decode( $row['fields'], true ) : array();
		if ( ! is_array( $row['fields'] ) ) {
			$row['fields'] = array();
		}
		return $row;
	}
}
