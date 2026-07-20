<?php
/**
 * Orkestreert het volledige boekingsproces: valideren, event aanmaken bij
 * de provider, opslaan in de database, mails versturen, en later annuleren
 * of verzetten.
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI;

defined( 'ABSPATH' ) || exit;

class Booking_Service {

	/**
	 * Maak een nieuwe boeking aan.
	 *
	 * @param array $request Gevalideerde aanvraag (zie Rest_Controller::book()).
	 * @return array|\WP_Error De aangemaakte boeking of een fout.
	 */
	public static function create( array $request ) {
		$account = Settings::account( $request['account_id'] );
		if ( ! $account ) {
			return new \WP_Error( 'eci_unknown_account', __( 'De gekozen agenda bestaat niet meer.', 'elementor-calendar-integration' ) );
		}
		$account['id'] = $request['account_id'];

		$provider = Provider_Manager::for_account( $account );
		if ( ! $provider ) {
			return new \WP_Error( 'eci_no_provider', __( 'Onbekende agenda-provider.', 'elementor-calendar-integration' ) );
		}

		$tz = new \DateTimeZone( ECI_TIMEZONE );
		try {
			$start = new \DateTimeImmutable( $request['start'], $tz );
		} catch ( \Exception $e ) {
			return new \WP_Error( 'eci_bad_start', __( 'Ongeldig starttijdstip.', 'elementor-calendar-integration' ) );
		}
		$duration = max( 5, (int) $request['duration'] );
		$end      = $start->modify( '+' . $duration . ' minutes' );

		// Niet in het verleden.
		if ( $start <= new \DateTimeImmutable( 'now', $tz ) ) {
			return new \WP_Error( 'eci_past', __( 'Dit tijdstip ligt in het verleden.', 'elementor-calendar-integration' ) );
		}

		$utc       = new \DateTimeZone( 'UTC' );
		$start_utc = $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$end_utc   = $end->setTimezone( $utc )->format( 'Y-m-d H:i:s' );

		// Dubbele boeking voorkomen (eigen administratie).
		if ( Booking_Repository::has_conflict( $account['id'], $start_utc, $end_utc ) ) {
			return new \WP_Error( 'eci_slot_taken', __( 'Dit tijdslot is zojuist bezet geraakt. Kies een ander moment.', 'elementor-calendar-integration' ) );
		}

		// Live controle bij de provider.
		$busy = $provider->get_busy( $account, $start->setTimezone( $utc ), $end->setTimezone( $utc ) );
		if ( is_wp_error( $busy ) ) {
			return $busy;
		}
		foreach ( $busy as $b ) {
			if ( $start->getTimestamp() < $b['end']->getTimestamp() && $end->getTimestamp() > $b['start']->getTimestamp() ) {
				return new \WP_Error( 'eci_slot_taken', __( 'Dit tijdslot is niet meer beschikbaar. Kies een ander moment.', 'elementor-calendar-integration' ) );
			}
		}

		$service_title = $request['service_title'] ? $request['service_title'] : __( 'Afspraak', 'elementor-calendar-integration' );

		// Agenda-titel: gebruik het (ondertekende) sjabloon uit de widget met
		// variabelen; val terug op het standaardgedrag "dienst — naam".
		$email_config  = isset( $request['email_config'] ) && is_array( $request['email_config'] ) ? $request['email_config'] : null;
		$title_template = ( $email_config && ! empty( $email_config['event_title'] ) )
			? $email_config['event_title']
			: Email_Templates::default_event_title();

		$title_source = array(
			'account_id'     => $account['id'],
			'customer_name'  => $request['customer_name'],
			'customer_email' => $request['customer_email'],
			'customer_phone' => $request['customer_phone'],
			'service_title'  => $service_title,
			'start_utc'      => $start_utc,
			'end_utc'        => $end_utc,
			'duration_min'   => $duration,
			'fields'         => is_array( $request['fields'] ) ? $request['fields'] : array(),
		);
		$event_title = Email_Templates::render_plain( $title_template, $title_source );
		if ( '' === $event_title ) {
			$event_title = $service_title;
		}

		// Bewaar het titel-sjabloon (interne sleutel) zodat verzetten later
		// dezelfde titel opbouwt.
		if ( is_array( $request['fields'] ) ) {
			$request['fields']['_event_title_tpl'] = $title_template;
		}

		// Event opbouwen.
		$event = array(
			'title'          => $event_title,
			'description'    => self::build_description( $request ),
			'start'          => $start,
			'end'            => $end,
			'attendee_name'  => $request['customer_name'],
			'attendee_email' => $request['customer_email'],
			'location'       => isset( $request['location'] ) ? (string) $request['location'] : '',
			'add_meet'       => ! empty( $request['add_meet'] ),
		);

		$created = $provider->create_event( $account, $event );
		if ( is_wp_error( $created ) ) {
			return $created;
		}

		$manage_token = Encryption::token( 24 );

		$booking_id = Booking_Repository::insert(
			array(
				'account_id'     => $account['id'],
				'provider'       => $account['provider'],
				'event_id'       => $created['event_id'],
				'manage_token'   => $manage_token,
				'status'         => 'confirmed',
				'customer_name'  => $request['customer_name'],
				'customer_email' => $request['customer_email'],
				'customer_phone' => $request['customer_phone'],
				'service_title'  => $service_title,
				'start_utc'      => $start_utc,
				'end_utc'        => $end_utc,
				'duration_min'   => $duration,
				'fields'         => $request['fields'],
				'meeting_url'    => $created['meeting_url'],
				'source_url'     => $request['source_url'],
			)
		);

		if ( is_wp_error( $booking_id ) ) {
			// Rol het agenda-event terug om weesafspraken te voorkomen.
			$provider->delete_event( $account, $created['event_id'] );
			return $booking_id;
		}

		$booking = Booking_Repository::get( $booking_id );

		/**
		 * Actie na een succesvolle boeking.
		 *
		 * @param array $booking Boeking.
		 * @param array $account Account.
		 */
		do_action( 'eci_booking_created', $booking, $account );

		Mailer::send_confirmation( $booking, $account, $email_config );

		return $booking;
	}

	/**
	 * Annuleer een boeking op basis van het beheertoken.
	 *
	 * @param string $token Beheertoken.
	 * @return array|\WP_Error De geannuleerde boeking.
	 */
	public static function cancel_by_token( $token ) {
		$booking = Booking_Repository::get_by_token( $token );
		if ( ! $booking ) {
			return new \WP_Error( 'eci_not_found', __( 'Afspraak niet gevonden.', 'elementor-calendar-integration' ) );
		}
		if ( 'cancelled' === $booking['status'] ) {
			return $booking;
		}

		$account = Settings::account( $booking['account_id'] );
		if ( $account ) {
			$account['id'] = $booking['account_id'];
			$provider      = Provider_Manager::for_account( $account );
			if ( $provider && $booking['event_id'] ) {
				$provider->delete_event( $account, $booking['event_id'] );
			}
		}

		Booking_Repository::update( $booking['id'], array( 'status' => 'cancelled' ) );
		$booking['status'] = 'cancelled';

		do_action( 'eci_booking_cancelled', $booking, $account );

		if ( $account ) {
			Mailer::send_cancellation( $booking, $account );
		}

		return $booking;
	}

	/**
	 * Verzet een boeking naar een nieuw tijdstip.
	 *
	 * @param string $token     Beheertoken.
	 * @param string $new_start Nieuw starttijdstip (ISO, lokale tz).
	 * @return array|\WP_Error De bijgewerkte boeking.
	 */
	public static function reschedule_by_token( $token, $new_start ) {
		$booking = Booking_Repository::get_by_token( $token );
		if ( ! $booking ) {
			return new \WP_Error( 'eci_not_found', __( 'Afspraak niet gevonden.', 'elementor-calendar-integration' ) );
		}
		if ( 'cancelled' === $booking['status'] ) {
			return new \WP_Error( 'eci_cancelled', __( 'Deze afspraak is geannuleerd en kan niet worden verzet.', 'elementor-calendar-integration' ) );
		}

		$account = Settings::account( $booking['account_id'] );
		if ( ! $account ) {
			return new \WP_Error( 'eci_unknown_account', __( 'De agenda bestaat niet meer.', 'elementor-calendar-integration' ) );
		}
		$account['id'] = $booking['account_id'];
		$provider      = Provider_Manager::for_account( $account );
		if ( ! $provider ) {
			return new \WP_Error( 'eci_no_provider', __( 'Onbekende agenda-provider.', 'elementor-calendar-integration' ) );
		}

		$tz = new \DateTimeZone( ECI_TIMEZONE );
		try {
			$start = new \DateTimeImmutable( $new_start, $tz );
		} catch ( \Exception $e ) {
			return new \WP_Error( 'eci_bad_start', __( 'Ongeldig starttijdstip.', 'elementor-calendar-integration' ) );
		}
		$end = $start->modify( '+' . (int) $booking['duration_min'] . ' minutes' );

		if ( $start <= new \DateTimeImmutable( 'now', $tz ) ) {
			return new \WP_Error( 'eci_past', __( 'Dit tijdstip ligt in het verleden.', 'elementor-calendar-integration' ) );
		}

		$utc       = new \DateTimeZone( 'UTC' );
		$start_utc = $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$end_utc   = $end->setTimezone( $utc )->format( 'Y-m-d H:i:s' );

		// Verwijder oude event, maak nieuwe aan.
		if ( $booking['event_id'] ) {
			$provider->delete_event( $account, $booking['event_id'] );
		}

		$title_template = ( ! empty( $booking['fields']['_event_title_tpl'] ) )
			? $booking['fields']['_event_title_tpl']
			: Email_Templates::default_event_title();
		$event_title = Email_Templates::render_plain(
			$title_template,
			array(
				'account_id'     => $booking['account_id'],
				'customer_name'  => $booking['customer_name'],
				'customer_email' => $booking['customer_email'],
				'customer_phone' => $booking['customer_phone'],
				'service_title'  => $booking['service_title'],
				'start_utc'      => $start_utc,
				'end_utc'        => $end_utc,
				'duration_min'   => $booking['duration_min'],
				'fields'         => is_array( $booking['fields'] ) ? $booking['fields'] : array(),
			)
		);
		if ( '' === $event_title ) {
			$event_title = $booking['service_title'];
		}

		$created = $provider->create_event(
			$account,
			array(
				'title'          => $event_title,
				'description'    => $booking['service_title'],
				'start'          => $start,
				'end'            => $end,
				'attendee_name'  => $booking['customer_name'],
				'attendee_email' => $booking['customer_email'],
				'location'       => '',
				'add_meet'       => ! empty( $booking['meeting_url'] ),
			)
		);
		if ( is_wp_error( $created ) ) {
			return $created;
		}

		Booking_Repository::update(
			$booking['id'],
			array(
				'event_id'    => $created['event_id'],
				'meeting_url' => $created['meeting_url'],
				'start_utc'   => $start_utc,
				'end_utc'     => $end_utc,
				'status'      => 'confirmed',
			)
		);

		$booking = Booking_Repository::get( $booking['id'] );

		do_action( 'eci_booking_rescheduled', $booking, $account );

		Mailer::send_confirmation( $booking, $account );

		return $booking;
	}

	/**
	 * Bouw de beschrijving voor het agenda-event uit de ingevulde velden.
	 *
	 * @param array $request Aanvraag.
	 * @return string
	 */
	private static function build_description( array $request ) {
		$lines = array();
		$lines[] = __( 'Naam:', 'elementor-calendar-integration' ) . ' ' . $request['customer_name'];
		$lines[] = __( 'E-mail:', 'elementor-calendar-integration' ) . ' ' . $request['customer_email'];
		if ( $request['customer_phone'] ) {
			$lines[] = __( 'Telefoon:', 'elementor-calendar-integration' ) . ' ' . $request['customer_phone'];
		}

		if ( ! empty( $request['fields'] ) && is_array( $request['fields'] ) ) {
			foreach ( $request['fields'] as $label => $value ) {
				if ( '' !== $label && '_' === $label[0] ) {
					continue; // Interne sleutels (bv. _config) niet tonen.
				}
				if ( in_array( $label, array( 'name', 'email', 'phone' ), true ) ) {
					continue;
				}
				$value   = is_array( $value ) ? implode( ', ', $value ) : $value;
				$lines[] = $label . ': ' . $value;
			}
		}

		$lines[] = '';
		$lines[] = __( 'Geboekt via', 'elementor-calendar-integration' ) . ' ' . get_bloginfo( 'name' );

		return implode( "\n", $lines );
	}

	/**
	 * Bouw de beheer-URL voor een boeking.
	 *
	 * @param array $booking Boeking.
	 * @return string
	 */
	public static function manage_url( array $booking ) {
		$page_id = (int) Settings::get( 'manage_page_id', 0 );
		$base    = $page_id ? get_permalink( $page_id ) : home_url( '/' );
		if ( ! $base ) {
			$base = home_url( '/' );
		}
		return add_query_arg( 'eci_token', rawurlencode( $booking['manage_token'] ), $base );
	}
}
