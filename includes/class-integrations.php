<?php
/**
 * Acties na een succesvolle boeking: een webhook afvuren en/of de klant
 * synchroniseren naar ActiveCampaign. Bewust opgezet zoals de acties na
 * verzenden van een Elementor Pro-formulier.
 *
 * Alle gevoelige gegevens (ActiveCampaign API-sleutel) staan globaal in de
 * plugin-instellingen en blijven server-side. De per-widget-instellingen
 * (lijst, tags, webhook-URL) worden server-side uit de widget gelezen en
 * komen dus nooit in de paginabron terecht.
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI;

defined( 'ABSPATH' ) || exit;

class Integrations {

	/**
	 * Voer de ingestelde acties uit voor een nieuwe boeking.
	 *
	 * @param array $booking Boeking (zie Booking_Repository::get()).
	 * @param array $config  Genormaliseerde widget-config met sleutels
	 *                       'webhook' en 'activecampaign'.
	 */
	public static function dispatch( array $booking, array $config ) {
		if ( ! empty( $config['webhook']['enabled'] ) && ! empty( $config['webhook']['url'] ) ) {
			self::send_webhook( $config['webhook']['url'], $booking );
		}

		if ( ! empty( $config['activecampaign']['enabled'] ) ) {
			self::send_activecampaign( $config['activecampaign'], $booking );
		}
	}

	/**
	 * Bouw een platte payload van de boeking voor externe systemen.
	 *
	 * @param array $booking Boeking.
	 * @return array
	 */
	private static function payload( array $booking ) {
		$fields = array();
		if ( ! empty( $booking['fields'] ) && is_array( $booking['fields'] ) ) {
			foreach ( $booking['fields'] as $label => $value ) {
				if ( '' !== (string) $label && '_' === $label[0] ) {
					continue; // Interne sleutels (bv. _config) overslaan.
				}
				$fields[ $label ] = is_array( $value ) ? implode( ', ', $value ) : $value;
			}
		}

		return array(
			'name'          => $booking['customer_name'],
			'email'         => $booking['customer_email'],
			'phone'         => $booking['customer_phone'],
			'service_title' => $booking['service_title'],
			'start_utc'     => $booking['start_utc'],
			'end_utc'       => $booking['end_utc'],
			'start_local'   => Formatter::to_local( $booking['start_utc'] )->format( 'Y-m-d H:i' ),
			'duration_min'  => isset( $booking['duration_min'] ) ? (int) $booking['duration_min'] : 0,
			'meeting_url'   => $booking['meeting_url'],
			'provider'      => isset( $booking['provider'] ) ? $booking['provider'] : '',
			'source_url'    => isset( $booking['source_url'] ) ? $booking['source_url'] : '',
			'fields'        => $fields,
		);
	}

	/**
	 * Vuur een webhook af met de boekingsgegevens (JSON, fire-and-forget).
	 *
	 * @param string $url     Webhook-URL.
	 * @param array  $booking Boeking.
	 */
	private static function send_webhook( $url, array $booking ) {
		$body = wp_json_encode(
			array(
				'event'   => 'booking.created',
				'site'    => home_url( '/' ),
				'booking' => self::payload( $booking ),
			)
		);

		$response = wp_remote_post(
			$url,
			array(
				'timeout'     => 8,
				'blocking'    => false,
				'headers'     => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'        => $body,
				'user-agent'  => 'ElementorCalendarIntegration/' . ( defined( 'ECI_VERSION' ) ? ECI_VERSION : '1.0' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			self::log( 'Webhook mislukt: ' . $response->get_error_message() );
		}
	}

	/**
	 * Synchroniseer de klant naar ActiveCampaign: contact aanmaken/bijwerken,
	 * aan een lijst toevoegen en tags koppelen.
	 *
	 * @param array $ac      Config met 'list_id' en 'tags'.
	 * @param array $booking Boeking.
	 */
	private static function send_activecampaign( array $ac, array $booking ) {
		$api_url = rtrim( (string) Settings::get( 'activecampaign.api_url' ), '/' );
		$api_key = (string) Settings::get( 'activecampaign.api_key' );

		if ( '' === $api_url || '' === $api_key ) {
			self::log( 'ActiveCampaign overgeslagen: geen globale API-gegevens ingesteld.' );
			return;
		}
		if ( ! is_email( $booking['customer_email'] ) ) {
			return;
		}

		$name  = trim( (string) $booking['customer_name'] );
		$space = strpos( $name, ' ' );
		$first = false === $space ? $name : substr( $name, 0, $space );
		$last  = false === $space ? '' : trim( substr( $name, $space + 1 ) );

		// 1. Contact synchroniseren (maakt aan of werkt bij op e-mail).
		$sync = self::ac_request(
			$api_url,
			$api_key,
			'POST',
			'/api/3/contact/sync',
			array(
				'contact' => array(
					'email'     => $booking['customer_email'],
					'firstName' => $first,
					'lastName'  => $last,
					'phone'     => (string) $booking['customer_phone'],
				),
			)
		);

		if ( is_wp_error( $sync ) || empty( $sync['contact']['id'] ) ) {
			self::log( 'ActiveCampaign: contact synchroniseren mislukt.' );
			return;
		}
		$contact_id = $sync['contact']['id'];

		// 2. Aan lijst toevoegen (status 1 = geabonneerd).
		$list_id = (int) $ac['list_id'];
		if ( $list_id > 0 ) {
			self::ac_request(
				$api_url,
				$api_key,
				'POST',
				'/api/3/contactLists',
				array(
					'contactList' => array(
						'list'    => $list_id,
						'contact' => $contact_id,
						'status'  => 1,
					),
				)
			);
		}

		// 3. Tags koppelen (per naam opzoeken of aanmaken).
		if ( ! empty( $ac['tags'] ) && is_array( $ac['tags'] ) ) {
			foreach ( $ac['tags'] as $tag_name ) {
				$tag_id = self::ac_tag_id( $api_url, $api_key, $tag_name );
				if ( $tag_id ) {
					self::ac_request(
						$api_url,
						$api_key,
						'POST',
						'/api/3/contactTags',
						array(
							'contactTag' => array(
								'contact' => $contact_id,
								'tag'     => $tag_id,
							),
						)
					);
				}
			}
		}
	}

	/**
	 * Zoek een tag-ID op naam of maak de tag aan.
	 *
	 * @param string $api_url  API-URL.
	 * @param string $api_key  API-sleutel.
	 * @param string $tag_name Tagnaam.
	 * @return int|null
	 */
	private static function ac_tag_id( $api_url, $api_key, $tag_name ) {
		$tag_name = trim( (string) $tag_name );
		if ( '' === $tag_name ) {
			return null;
		}

		$found = self::ac_request( $api_url, $api_key, 'GET', '/api/3/tags?search=' . rawurlencode( $tag_name ), null );
		if ( ! is_wp_error( $found ) && ! empty( $found['tags'] ) && is_array( $found['tags'] ) ) {
			foreach ( $found['tags'] as $tag ) {
				if ( isset( $tag['tag'], $tag['id'] ) && strtolower( $tag['tag'] ) === strtolower( $tag_name ) ) {
					return (int) $tag['id'];
				}
			}
		}

		$created = self::ac_request(
			$api_url,
			$api_key,
			'POST',
			'/api/3/tags',
			array( 'tag' => array( 'tag' => $tag_name, 'tagType' => 'contact' ) )
		);
		if ( ! is_wp_error( $created ) && ! empty( $created['tag']['id'] ) ) {
			return (int) $created['tag']['id'];
		}

		return null;
	}

	/**
	 * Voer een ActiveCampaign API-verzoek uit.
	 *
	 * @param string     $api_url  API-URL.
	 * @param string     $api_key  API-sleutel.
	 * @param string     $method   HTTP-methode.
	 * @param string     $path     Pad (begint met /api/3/...).
	 * @param array|null $body     Body (wordt JSON) of null.
	 * @return array|\WP_Error Gedecodeerde respons of fout.
	 */
	private static function ac_request( $api_url, $api_key, $method, $path, $body ) {
		$args = array(
			'method'  => $method,
			'timeout' => 12,
			'headers' => array(
				'Api-Token'    => $api_key,
				'Accept'       => 'application/json',
				'Content-Type' => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( $api_url . $path, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			return new \WP_Error( 'eci_ac_http', 'ActiveCampaign HTTP ' . $code );
		}

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Schrijf een regel naar het debug-log (alleen als WP_DEBUG aan staat).
	 *
	 * @param string $message Bericht.
	 */
	private static function log( $message ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( '[ECI Integrations] ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}
