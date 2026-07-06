<?php
/**
 * Google-provider: koppelt Google Agenda via OAuth 2.0 en de Calendar API.
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI\Providers;

use HelloGekko\ECI\Encryption;

defined( 'ABSPATH' ) || exit;

class Google_Provider extends Abstract_Provider {

	const AUTH_ENDPOINT  = 'https://accounts.google.com/o/oauth2/v2/auth';
	const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';
	const API_BASE       = 'https://www.googleapis.com/calendar/v3';
	const USERINFO       = 'https://www.googleapis.com/oauth2/v3/userinfo';

	const SCOPES = 'openid email https://www.googleapis.com/auth/calendar.events https://www.googleapis.com/auth/calendar.readonly';

	/**
	 * {@inheritDoc}
	 */
	public function get_slug() {
		return 'google';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label() {
		return __( 'Google Agenda', 'elementor-calendar-integration' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function token_endpoint() {
		return self::TOKEN_ENDPOINT;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function refresh_params() {
		return array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_authorize_url( $state, $redirect_uri ) {
		$args = array(
			'client_id'              => $this->client_id(),
			'redirect_uri'           => $redirect_uri,
			'response_type'          => 'code',
			'scope'                  => self::SCOPES,
			'access_type'            => 'offline',
			'include_granted_scopes' => 'true',
			'prompt'                 => 'consent',
			'state'                  => $state,
		);
		return self::AUTH_ENDPOINT . '?' . http_build_query( $args );
	}

	/**
	 * {@inheritDoc}
	 */
	public function connect( $code, $redirect_uri ) {
		$response = wp_remote_post(
			self::TOKEN_ENDPOINT,
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
				'body'    => array(
					'code'          => $code,
					'client_id'     => $this->client_id(),
					'client_secret' => $this->client_secret(),
					'redirect_uri'  => $redirect_uri,
					'grant_type'    => 'authorization_code',
				),
			)
		);

		$data = $this->parse_json_response( $response );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( empty( $data['access_token'] ) || empty( $data['refresh_token'] ) ) {
			return new \WP_Error(
				'eci_google_no_refresh',
				__( 'Google gaf geen refresh-token terug. Verwijder de toegang in je Google-account en koppel opnieuw (met "toestemming vragen").', 'elementor-calendar-integration' )
			);
		}

		$tokens = $this->build_tokens( $data );

		// Haal e-mailadres op ter identificatie.
		$email = '';
		$info  = $this->api_request( 'GET', self::USERINFO, $data['access_token'] );
		if ( ! is_wp_error( $info ) && ! empty( $info['email'] ) ) {
			$email = sanitize_email( $info['email'] );
		}

		return array(
			'provider'    => 'google',
			'email'       => $email,
			'label'       => $email,
			'calendar_id' => 'primary',
			'tokens'      => $tokens,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_busy( array $account, \DateTimeImmutable $from, \DateTimeImmutable $to ) {
		$account = $this->ensure_access_token( $account );
		if ( is_wp_error( $account ) ) {
			return $account;
		}

		$calendar_id = isset( $account['calendar_id'] ) && $account['calendar_id'] ? $account['calendar_id'] : 'primary';

		$body = array(
			'timeMin' => $from->format( 'c' ),
			'timeMax' => $to->format( 'c' ),
			'items'   => array( array( 'id' => $calendar_id ) ),
		);

		$data = $this->api_request( 'POST', self::API_BASE . '/freeBusy', $account['_access_token'], $body );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$busy = array();
		if ( isset( $data['calendars'][ $calendar_id ]['busy'] ) && is_array( $data['calendars'][ $calendar_id ]['busy'] ) ) {
			foreach ( $data['calendars'][ $calendar_id ]['busy'] as $slot ) {
				if ( empty( $slot['start'] ) || empty( $slot['end'] ) ) {
					continue;
				}
				try {
					$busy[] = array(
						'start' => new \DateTimeImmutable( $slot['start'] ),
						'end'   => new \DateTimeImmutable( $slot['end'] ),
					);
				} catch ( \Exception $e ) {
					continue;
				}
			}
		}

		return $busy;
	}

	/**
	 * {@inheritDoc}
	 */
	public function create_event( array $account, array $event ) {
		$account = $this->ensure_access_token( $account );
		if ( is_wp_error( $account ) ) {
			return $account;
		}

		$calendar_id = isset( $account['calendar_id'] ) && $account['calendar_id'] ? $account['calendar_id'] : 'primary';
		$tz          = ECI_TIMEZONE;

		$payload = array(
			'summary'     => $event['title'],
			'description' => $event['description'],
			'start'       => array(
				'dateTime' => $event['start']->format( 'c' ),
				'timeZone' => $tz,
			),
			'end'         => array(
				'dateTime' => $event['end']->format( 'c' ),
				'timeZone' => $tz,
			),
			'attendees'   => array(
				array(
					'email'       => $event['attendee_email'],
					'displayName' => $event['attendee_name'],
				),
			),
			'reminders'   => array( 'useDefault' => true ),
		);

		if ( ! empty( $event['location'] ) ) {
			$payload['location'] = $event['location'];
		}

		$url = self::API_BASE . '/calendars/' . rawurlencode( $calendar_id ) . '/events?sendUpdates=all';

		if ( ! empty( $event['add_meet'] ) ) {
			$payload['conferenceData'] = array(
				'createRequest' => array(
					'requestId'             => 'eci-' . Encryption::token( 8 ),
					'conferenceSolutionKey' => array( 'type' => 'hangoutsMeet' ),
				),
			);
			$url .= '&conferenceDataVersion=1';
		}

		$data = $this->api_request( 'POST', $url, $account['_access_token'], $payload );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$meeting_url = '';
		if ( ! empty( $data['hangoutLink'] ) ) {
			$meeting_url = $data['hangoutLink'];
		} elseif ( ! empty( $data['conferenceData']['entryPoints'] ) ) {
			foreach ( $data['conferenceData']['entryPoints'] as $entry ) {
				if ( isset( $entry['entryPointType'] ) && 'video' === $entry['entryPointType'] && ! empty( $entry['uri'] ) ) {
					$meeting_url = $entry['uri'];
					break;
				}
			}
		}

		return array(
			'event_id'    => isset( $data['id'] ) ? $data['id'] : '',
			'meeting_url' => $meeting_url,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function delete_event( array $account, $event_id ) {
		$account = $this->ensure_access_token( $account );
		if ( is_wp_error( $account ) ) {
			return $account;
		}

		$calendar_id = isset( $account['calendar_id'] ) && $account['calendar_id'] ? $account['calendar_id'] : 'primary';
		$url         = self::API_BASE . '/calendars/' . rawurlencode( $calendar_id ) . '/events/' . rawurlencode( $event_id ) . '?sendUpdates=all';

		$result = $this->api_request( 'DELETE', $url, $account['_access_token'] );
		if ( is_wp_error( $result ) ) {
			// 404/410: event bestaat al niet meer — behandel als succes.
			$status = (int) ( $result->get_error_data()['status'] ?? 0 );
			if ( 404 === $status || 410 === $status ) {
				return true;
			}
			return $result;
		}

		return true;
	}
}
