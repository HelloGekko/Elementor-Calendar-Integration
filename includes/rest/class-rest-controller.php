<?php
/**
 * REST-API voor de front-end: beschikbare slots ophalen, boeken,
 * annuleren en verzetten.
 *
 * De endpoints zijn publiek (bezoekers boeken anoniem). Tegen spam
 * gebruiken we een honeypot-veld en herbevestigen we de beschikbaarheid
 * live bij de provider vóór het aanmaken.
 *
 * @package HelloGekko\ECI\Rest
 */

namespace HelloGekko\ECI\Rest;

use HelloGekko\ECI\Availability;
use HelloGekko\ECI\Booking_Service;
use HelloGekko\ECI\Email_Templates;
use HelloGekko\ECI\Integrations;
use HelloGekko\ECI\Signer;
use HelloGekko\ECI\Settings;

defined( 'ABSPATH' ) || exit;

class Rest_Controller {

	const REST_NAMESPACE = 'eci/v1';

	/**
	 * Registreer de routes.
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/slots',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'get_slots' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/book',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'book' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/cancel',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'cancel' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/reschedule',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'reschedule' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Endpoint: beschikbare slots.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_slots( \WP_REST_Request $request ) {
		$account_id = sanitize_text_field( (string) $request->get_param( 'account_id' ) );
		$account    = Settings::account( $account_id );
		if ( ! $account ) {
			return new \WP_Error( 'eci_unknown_account', __( 'Onbekende agenda.', 'elementor-calendar-integration' ), array( 'status' => 404 ) );
		}
		$account['id'] = $account_id;

		$config = $this->sanitize_config( (array) $request->get_param( 'config' ) );

		$days = Availability::get_slots( $account, $config );
		if ( is_wp_error( $days ) ) {
			return new \WP_REST_Response(
				array(
					'success' => false,
					'message' => $days->get_error_message(),
				),
				200
			);
		}

		$today = ( new \DateTimeImmutable( 'now', new \DateTimeZone( ECI_TIMEZONE ) ) )->format( 'Y-m-d' );

		return new \WP_REST_Response(
			array(
				'success' => true,
				'today'   => $today,
				'days'    => $days,
			),
			200
		);
	}

	/**
	 * Endpoint: boeking aanmaken.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function book( \WP_REST_Request $request ) {
		// Honeypot: als dit gevuld is, is het waarschijnlijk een bot.
		if ( '' !== trim( (string) $request->get_param( 'website' ) ) ) {
			return $this->error_response( __( 'Er ging iets mis. Probeer het opnieuw.', 'elementor-calendar-integration' ) );
		}

		$account_id = sanitize_text_field( (string) $request->get_param( 'account_id' ) );

		// Uniforme velden verwerken: name/email/tel worden naar de kernvelden
		// gemapt, de rest wordt als extra veld opgeslagen.
		$field_config = (array) $request->get_param( 'field_config' );
		$submitted    = (array) $request->get_param( 'fields' );
		$stored       = array();
		$name         = '';
		$email        = '';
		$phone        = '';
		$name_set     = false;
		$email_set    = false;
		$phone_set    = false;

		foreach ( $field_config as $field ) {
			if ( empty( $field['key'] ) ) {
				continue;
			}
			$key      = sanitize_key( $field['key'] );
			$type     = isset( $field['type'] ) ? sanitize_key( $field['type'] ) : 'text';
			$label    = isset( $field['label'] ) ? sanitize_text_field( $field['label'] ) : $key;
			$required = ! empty( $field['required'] );
			$raw      = isset( $submitted[ $key ] ) ? $submitted[ $key ] : '';

			$value = $this->sanitize_field_value( $type, $raw );

			if ( $required && ( '' === $value || array() === $value ) ) {
				return $this->error_response(
					sprintf(
						/* translators: %s: veldnaam */
						__( 'Vul het veld "%s" in.', 'elementor-calendar-integration' ),
						$label
					)
				);
			}

			if ( 'name' === $type && ! $name_set ) {
				$name     = $value;
				$name_set = true;
			} elseif ( 'email' === $type && ! $email_set ) {
				$email     = sanitize_email( $value );
				$email_set = true;
			} elseif ( 'tel' === $type && ! $phone_set ) {
				$phone     = $value;
				$phone_set = true;
			} elseif ( '' !== $value && array() !== $value ) {
				$stored[ $label ] = $value;
			}
		}

		if ( '' === $name ) {
			return $this->error_response( __( 'Vul je naam in.', 'elementor-calendar-integration' ) );
		}
		if ( ! is_email( $email ) ) {
			return $this->error_response( __( 'Vul een geldig e-mailadres in.', 'elementor-calendar-integration' ) );
		}

		// Afspraaktype (online/fysiek/telefonisch) bepaalt add_meet + locatie.
		$appointment = $this->resolve_appointment( $request );
		if ( null !== $appointment ) {
			$add_meet = $appointment['add_meet'];
			$location = $appointment['location'];
			foreach ( $appointment['fields'] as $k => $v ) {
				$stored[ $k ] = $v;
			}
		} else {
			$add_meet = (bool) $request->get_param( 'add_meet' );
			$location = '';
		}
		if ( '' !== $location ) {
			$stored['Locatie'] = $location;
		}

		// Bewaar de beschikbaarheids-config zodat verzetten later dezelfde regels gebruikt.
		$stored['_config'] = $this->sanitize_config( (array) $request->get_param( 'config' ) );

		$req = array(
			'account_id'     => $account_id,
			'start'          => sanitize_text_field( (string) $request->get_param( 'start' ) ),
			'duration'       => (int) $request->get_param( 'duration' ),
			'service_title'  => sanitize_text_field( (string) $request->get_param( 'service_title' ) ),
			'add_meet'       => $add_meet,
			'location'       => $location,
			'customer_name'  => $name,
			'customer_email' => $email,
			'customer_phone' => $phone,
			'fields'         => $stored,
			'source_url'     => esc_url_raw( (string) $request->get_param( 'source_url' ) ),
			'email_config'   => $this->verify_email_config( $request ),
		);

		$booking = Booking_Service::create( $req );
		if ( is_wp_error( $booking ) ) {
			return $this->error_response( $booking->get_error_message() );
		}

		// Acties na verzenden (webhook + ActiveCampaign). De per-widget-config
		// wordt server-side uit de Elementor-widget gelezen, zodat webhook-URL
		// en lijst niet in de paginabron staan. Fouten mogen de bevestiging
		// nooit blokkeren.
		try {
			$integration_config = $this->resolve_integration_config(
				(int) $request->get_param( 'post_id' ),
				sanitize_text_field( (string) $request->get_param( 'element_id' ) )
			);
			if ( $integration_config ) {
				Integrations::dispatch( $booking, $integration_config );
			}
		} catch ( \Throwable $e ) {
			// Stil falen: de boeking is al gelukt.
			unset( $e );
		}

		return new \WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Je afspraak is bevestigd. Je ontvangt een e-mail met de details.', 'elementor-calendar-integration' ),
				'booking' => $this->public_booking( $booking ),
			),
			200
		);
	}

	/**
	 * Endpoint: annuleren via token.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function cancel( \WP_REST_Request $request ) {
		$token   = sanitize_text_field( (string) $request->get_param( 'token' ) );
		$booking = Booking_Service::cancel_by_token( $token );
		if ( is_wp_error( $booking ) ) {
			return $this->error_response( $booking->get_error_message() );
		}
		return new \WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Je afspraak is geannuleerd.', 'elementor-calendar-integration' ),
			),
			200
		);
	}

	/**
	 * Endpoint: verzetten via token.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function reschedule( \WP_REST_Request $request ) {
		$token   = sanitize_text_field( (string) $request->get_param( 'token' ) );
		$start   = sanitize_text_field( (string) $request->get_param( 'start' ) );
		$booking = Booking_Service::reschedule_by_token( $token, $start );
		if ( is_wp_error( $booking ) ) {
			return $this->error_response( $booking->get_error_message() );
		}
		return new \WP_REST_Response(
			array(
				'success' => true,
				'message' => __( 'Je afspraak is verzet. Je ontvangt een nieuwe bevestiging.', 'elementor-calendar-integration' ),
				'booking' => $this->public_booking( $booking ),
			),
			200
		);
	}

	/* ---------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------- */

	/**
	 * Bepaal (op basis van het geverifieerde afspraaktype) of er een online
	 * link komt en wat de locatie is.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|null array( add_meet, location, fields ) of null.
	 */
	private function resolve_appointment( \WP_REST_Request $request ) {
		$types = $request->get_param( 'types' );
		$sig   = $request->get_param( 'types_sig' );
		$key   = sanitize_text_field( (string) $request->get_param( 'type_key' ) );

		if ( ! is_array( $types ) || empty( $types ) ) {
			return null;
		}
		if ( ! Signer::verify( $types, $sig ) ) {
			return null;
		}

		$chosen = null;
		foreach ( $types as $t ) {
			if ( isset( $t['key'] ) && $t['key'] === $key ) {
				$chosen = $t;
				break;
			}
		}
		if ( ! $chosen ) {
			$chosen = $types[0];
		}

		$mode   = isset( $chosen['mode'] ) ? $chosen['mode'] : 'online';
		$label  = isset( $chosen['label'] ) ? sanitize_text_field( $chosen['label'] ) : '';
		$fields = array();
		if ( '' !== $label ) {
			$fields['Type'] = $label;
		}

		$add_meet = false;
		$location = '';

		if ( 'online' === $mode ) {
			$add_meet = true;
			$location = __( 'Online', 'elementor-calendar-integration' );
		} elseif ( 'phone' === $mode ) {
			$location = __( 'Telefonisch', 'elementor-calendar-integration' );
		} else { // in_person.
			if ( ! empty( $chosen['ask_address'] ) ) {
				$addr   = (array) $request->get_param( 'address' );
				$street = isset( $addr['street'] ) ? sanitize_text_field( $addr['street'] ) : '';
				$zip    = isset( $addr['zip'] ) ? sanitize_text_field( $addr['zip'] ) : '';
				$city   = isset( $addr['city'] ) ? sanitize_text_field( $addr['city'] ) : '';

				$parts    = array_filter( array( $street, trim( $zip . ' ' . $city ) ) );
				$location = implode( ', ', $parts );

				if ( '' !== $street ) {
					$fields['Adres'] = $street;
				}
				if ( '' !== $zip ) {
					$fields['Postcode'] = $zip;
				}
				if ( '' !== $city ) {
					$fields['Plaats'] = $city;
				}
			} else {
				$location = isset( $chosen['address'] ) ? sanitize_text_field( $chosen['address'] ) : '';
			}
		}

		return array(
			'add_meet' => $add_meet,
			'location' => $location,
			'fields'   => $fields,
		);
	}

	/**
	 * Lees de integratie-instellingen (webhook + ActiveCampaign) server-side
	 * uit de Elementor-widget die de boeking plaatste. Zo staan de webhook-URL
	 * en lijst-ID nooit in de paginabron.
	 *
	 * @param int    $post_id    Bericht-ID waarop de widget staat.
	 * @param string $element_id Elementor-element-ID van de widget.
	 * @return array|null Genormaliseerde config of null.
	 */
	private function resolve_integration_config( $post_id, $element_id ) {
		if ( $post_id <= 0 || '' === $element_id || ! class_exists( '\Elementor\Plugin' ) ) {
			return null;
		}

		$document = \Elementor\Plugin::$instance->documents->get( $post_id );
		if ( ! $document ) {
			return null;
		}

		$settings = $this->find_element_settings( $document->get_elements_data(), $element_id );
		if ( null === $settings ) {
			return null;
		}

		$tags = array();
		if ( ! empty( $settings['ac_tags'] ) ) {
			foreach ( explode( ',', (string) $settings['ac_tags'] ) as $tag ) {
				$tag = trim( $tag );
				if ( '' !== $tag ) {
					$tags[] = sanitize_text_field( $tag );
				}
			}
		}

		return array(
			'webhook'        => array(
				'enabled' => isset( $settings['webhook_enabled'] ) && 'yes' === $settings['webhook_enabled'],
				'url'     => isset( $settings['webhook_url'] ) ? esc_url_raw( trim( (string) $settings['webhook_url'] ) ) : '',
			),
			'activecampaign' => array(
				'enabled' => isset( $settings['ac_enabled'] ) && 'yes' === $settings['ac_enabled'],
				'list_id' => isset( $settings['ac_list_id'] ) ? (int) $settings['ac_list_id'] : 0,
				'tags'    => $tags,
			),
		);
	}

	/**
	 * Zoek recursief de instellingen van een Elementor-element op ID.
	 *
	 * @param array  $elements   Elementen-boom (get_elements_data()).
	 * @param string $element_id Gezocht element-ID.
	 * @return array|null De ruwe instellingen of null.
	 */
	private function find_element_settings( $elements, $element_id ) {
		if ( ! is_array( $elements ) ) {
			return null;
		}
		foreach ( $elements as $element ) {
			if ( isset( $element['id'] ) && $element['id'] === $element_id ) {
				return isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();
			}
			if ( ! empty( $element['elements'] ) ) {
				$found = $this->find_element_settings( $element['elements'], $element_id );
				if ( null !== $found ) {
					return $found;
				}
			}
		}
		return null;
	}

	/**
	 * Verifieer en normaliseer de (ondertekende) e-mailconfig uit de widget.
	 *
	 * Zonder geldige handtekening geven we null terug; dan gebruikt de mailer
	 * de standaardtemplates. Zo kan een bezoeker de mailinhoud/ontvanger niet
	 * manipuleren.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|null
	 */
	private function verify_email_config( \WP_REST_Request $request ) {
		$config = $request->get_param( 'email' );
		$sig    = $request->get_param( 'email_sig' );

		if ( ! is_array( $config ) || ! is_string( $sig ) ) {
			return null;
		}

		if ( ! Email_Templates::verify( $config, $sig ) ) {
			return null;
		}

		// Geverifieerd = door de beheerder ingesteld. Licht opschonen.
		return array(
			'send_customer'     => ! empty( $config['send_customer'] ),
			'send_organizer'    => ! empty( $config['send_organizer'] ),
			'customer_subject'  => isset( $config['customer_subject'] ) ? (string) $config['customer_subject'] : '',
			'customer_body'     => isset( $config['customer_body'] ) ? wp_kses_post( (string) $config['customer_body'] ) : '',
			'organizer_to'      => isset( $config['organizer_to'] ) ? sanitize_email( (string) $config['organizer_to'] ) : '',
			'organizer_subject' => isset( $config['organizer_subject'] ) ? (string) $config['organizer_subject'] : '',
			'organizer_body'    => isset( $config['organizer_body'] ) ? wp_kses_post( (string) $config['organizer_body'] ) : '',
			'event_title'       => isset( $config['event_title'] ) ? sanitize_text_field( (string) $config['event_title'] ) : '',
		);
	}

	/**
	 * Sanitize de beschikbaarheids-config vanuit de client.
	 *
	 * @param array $config Ruwe config.
	 * @return array
	 */
	private function sanitize_config( array $config ) {
		$clean = array(
			'duration'         => isset( $config['duration'] ) ? (int) $config['duration'] : 30,
			'step'             => isset( $config['step'] ) ? (int) $config['step'] : 0,
			'buffer_before'    => isset( $config['buffer_before'] ) ? (int) $config['buffer_before'] : 0,
			'buffer_after'     => isset( $config['buffer_after'] ) ? (int) $config['buffer_after'] : 0,
			'min_notice_hours' => isset( $config['min_notice_hours'] ) ? (int) $config['min_notice_hours'] : 4,
			'max_days_ahead'   => isset( $config['max_days_ahead'] ) ? (int) $config['max_days_ahead'] : 30,
			'max_per_day'      => isset( $config['max_per_day'] ) ? (int) $config['max_per_day'] : 0,
		);

		$hours = array();
		if ( isset( $config['hours'] ) && is_array( $config['hours'] ) ) {
			foreach ( $config['hours'] as $dow => $intervals ) {
				$dow = (int) $dow;
				if ( $dow < 1 || $dow > 7 || ! is_array( $intervals ) ) {
					continue;
				}
				foreach ( $intervals as $interval ) {
					if ( ! is_array( $interval ) || count( $interval ) < 2 ) {
						continue;
					}
					$hours[ $dow ][] = array(
						$this->sanitize_hhmm( $interval[0] ),
						$this->sanitize_hhmm( $interval[1] ),
					);
				}
			}
		}
		if ( ! empty( $hours ) ) {
			$clean['hours'] = $hours;
		}

		return $clean;
	}

	/**
	 * Sanitize een "HH:MM"-string.
	 *
	 * @param string $value Waarde.
	 * @return string
	 */
	private function sanitize_hhmm( $value ) {
		if ( preg_match( '/^([0-1]?[0-9]|2[0-3]):([0-5][0-9])$/', trim( (string) $value ), $m ) ) {
			return sprintf( '%02d:%02d', (int) $m[1], (int) $m[2] );
		}
		return '09:00';
	}

	/**
	 * Sanitize een veldwaarde op basis van het type.
	 *
	 * @param string $type Type.
	 * @param mixed  $raw  Ruwe waarde.
	 * @return mixed
	 */
	private function sanitize_field_value( $type, $raw ) {
		switch ( $type ) {
			case 'email':
				return sanitize_email( (string) $raw );
			case 'textarea':
				return sanitize_textarea_field( (string) $raw );
			case 'checkbox':
				return $raw ? 1 : '';
			case 'select':
				return sanitize_text_field( (string) $raw );
			case 'tel':
			case 'text':
			default:
				return sanitize_text_field( (string) $raw );
		}
	}

	/**
	 * Publieke, veilige weergave van een boeking.
	 *
	 * @param array $booking Boeking.
	 * @return array
	 */
	private function public_booking( array $booking ) {
		return array(
			'service_title' => $booking['service_title'],
			'start_utc'     => $booking['start_utc'],
			'end_utc'       => $booking['end_utc'],
			'meeting_url'   => $booking['meeting_url'],
			'manage_token'  => $booking['manage_token'],
		);
	}

	/**
	 * Standaard foutrespons (HTTP 200 met success=false voor eenvoudige afhandeling in JS).
	 *
	 * @param string $message Boodschap.
	 * @return \WP_REST_Response
	 */
	private function error_response( $message ) {
		return new \WP_REST_Response(
			array(
				'success' => false,
				'message' => $message,
			),
			200
		);
	}
}
