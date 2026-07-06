<?php
/**
 * Microsoft-provider: koppelt Outlook/Microsoft 365-agenda via OAuth 2.0
 * en de Microsoft Graph API.
 *
 * Bewuste keuze: we gebruiken de gewone Graph Calendar API (i.p.v. de
 * losse Microsoft Bookings-API). Zo werkt de koppeling met vrijwel elk
 * Microsoft 365-account en krijg je exact dezelfde boekings-UI als bij Google.
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI\Providers;

defined( 'ABSPATH' ) || exit;

class Microsoft_Provider extends Abstract_Provider {

	const API_BASE = 'https://graph.microsoft.com/v1.0';
	const SCOPES   = 'offline_access openid email User.Read Calendars.ReadWrite';

	/**
	 * {@inheritDoc}
	 */
	public function get_slug() {
		return 'microsoft';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label() {
		return __( 'Microsoft / Outlook', 'elementor-calendar-integration' );
	}

	/**
	 * Tenant uit de instellingen (standaard "common").
	 *
	 * @return string
	 */
	protected function tenant() {
		$tenant = (string) \HelloGekko\ECI\Settings::get( 'microsoft.tenant', 'common' );
		return $tenant ? $tenant : 'common';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function token_endpoint() {
		return 'https://login.microsoftonline.com/' . rawurlencode( $this->tenant() ) . '/oauth2/v2.0/token';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function refresh_params() {
		return array( 'scope' => self::SCOPES );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_authorize_url( $state, $redirect_uri ) {
		$args = array(
			'client_id'     => $this->client_id(),
			'response_type' => 'code',
			'redirect_uri'  => $redirect_uri,
			'response_mode' => 'query',
			'scope'         => self::SCOPES,
			'state'         => $state,
			'prompt'        => 'consent',
		);
		return 'https://login.microsoftonline.com/' . rawurlencode( $this->tenant() ) . '/oauth2/v2.0/authorize?' . http_build_query( $args );
	}

	/**
	 * {@inheritDoc}
	 */
	public function connect( $code, $redirect_uri ) {
		$response = wp_remote_post(
			$this->token_endpoint(),
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
				'body'    => array(
					'code'          => $code,
					'client_id'     => $this->client_id(),
					'client_secret' => $this->client_secret(),
					'redirect_uri'  => $redirect_uri,
					'grant_type'    => 'authorization_code',
					'scope'         => self::SCOPES,
				),
			)
		);

		$data = $this->parse_json_response( $response );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( empty( $data['access_token'] ) ) {
			return new \WP_Error( 'eci_ms_no_token', __( 'Microsoft gaf geen toegangstoken terug.', 'elementor-calendar-integration' ) );
		}

		$tokens = $this->build_tokens( $data );

		// Identiteit ophalen.
		$email = '';
		$me    = $this->api_request( 'GET', self::API_BASE . '/me', $data['access_token'] );
		if ( ! is_wp_error( $me ) ) {
			if ( ! empty( $me['mail'] ) ) {
				$email = sanitize_email( $me['mail'] );
			} elseif ( ! empty( $me['userPrincipalName'] ) ) {
				$email = sanitize_email( $me['userPrincipalName'] );
			}
		}

		return array(
			'provider'    => 'microsoft',
			'email'       => $email,
			'label'       => $email,
			'calendar_id' => '', // Leeg = standaardagenda van de gebruiker.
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

		$schedule_id = ! empty( $account['email'] ) ? $account['email'] : 'me';

		$body = array(
			'schedules'               => array( $schedule_id ),
			'startTime'               => array(
				'dateTime' => $from->format( 'Y-m-d\TH:i:s' ),
				'timeZone' => 'UTC',
			),
			'endTime'                 => array(
				'dateTime' => $to->format( 'Y-m-d\TH:i:s' ),
				'timeZone' => 'UTC',
			),
			'availabilityViewInterval' => 15,
		);

		$data = $this->api_request( 'POST', self::API_BASE . '/me/calendar/getSchedule', $account['_access_token'], $body );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$busy = array();
		if ( ! empty( $data['value'][0]['scheduleItems'] ) && is_array( $data['value'][0]['scheduleItems'] ) ) {
			foreach ( $data['value'][0]['scheduleItems'] as $item ) {
				$status = isset( $item['status'] ) ? $item['status'] : 'busy';
				if ( 'free' === $status ) {
					continue;
				}
				if ( empty( $item['start']['dateTime'] ) || empty( $item['end']['dateTime'] ) ) {
					continue;
				}
				try {
					$start_tz = isset( $item['start']['timeZone'] ) ? $item['start']['timeZone'] : 'UTC';
					$end_tz   = isset( $item['end']['timeZone'] ) ? $item['end']['timeZone'] : 'UTC';
					$busy[]   = array(
						'start' => new \DateTimeImmutable( $item['start']['dateTime'], new \DateTimeZone( $this->normalize_tz( $start_tz ) ) ),
						'end'   => new \DateTimeImmutable( $item['end']['dateTime'], new \DateTimeZone( $this->normalize_tz( $end_tz ) ) ),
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

		$tz = ECI_TIMEZONE;

		$payload = array(
			'subject'   => $event['title'],
			'body'      => array(
				'contentType' => 'HTML',
				'content'     => nl2br( esc_html( $event['description'] ) ),
			),
			'start'     => array(
				'dateTime' => $event['start']->format( 'Y-m-d\TH:i:s' ),
				'timeZone' => $tz,
			),
			'end'       => array(
				'dateTime' => $event['end']->format( 'Y-m-d\TH:i:s' ),
				'timeZone' => $tz,
			),
			'attendees' => array(
				array(
					'emailAddress' => array(
						'address' => $event['attendee_email'],
						'name'    => $event['attendee_name'],
					),
					'type'         => 'required',
				),
			),
		);

		if ( ! empty( $event['location'] ) ) {
			$payload['location'] = array( 'displayName' => $event['location'] );
		}

		if ( ! empty( $event['add_meet'] ) ) {
			$payload['isOnlineMeeting']       = true;
			$payload['onlineMeetingProvider'] = 'teamsForBusiness';
		}

		$data = $this->api_request( 'POST', self::API_BASE . '/me/events', $account['_access_token'], $payload );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$meeting_url = '';
		if ( ! empty( $data['onlineMeeting']['joinUrl'] ) ) {
			$meeting_url = $data['onlineMeeting']['joinUrl'];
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

		$url    = self::API_BASE . '/me/events/' . rawurlencode( $event_id );
		$result = $this->api_request( 'DELETE', $url, $account['_access_token'] );

		if ( is_wp_error( $result ) ) {
			$status = (int) ( $result->get_error_data()['status'] ?? 0 );
			if ( 404 === $status || 410 === $status ) {
				return true;
			}
			return $result;
		}

		return true;
	}

	/**
	 * Normaliseer een Graph-tijdzonenaam naar iets dat PHP begrijpt.
	 *
	 * @param string $tz Tijdzone.
	 * @return string
	 */
	private function normalize_tz( $tz ) {
		if ( in_array( $tz, array( 'UTC', 'GMT' ), true ) ) {
			return 'UTC';
		}
		// Val terug op UTC bij Windows-namen; getSchedule levert standaard UTC.
		try {
			new \DateTimeZone( $tz );
			return $tz;
		} catch ( \Exception $e ) {
			return 'UTC';
		}
	}
}
