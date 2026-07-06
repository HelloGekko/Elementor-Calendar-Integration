<?php
/**
 * E-mailtemplates met variabelen (merge tags), plus ondertekening.
 *
 * De templates worden in de Elementor-widget ingesteld. Omdat de widget-
 * instellingen via de browser naar de server reizen, ondertekenen we ze bij
 * het renderen met een HMAC. De server accepteert alleen templates met een
 * geldige handtekening; zo kan een bezoeker onderwerp, bericht of ontvanger
 * niet manipuleren (voorkomt misbruik als spam-relay).
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI;

defined( 'ABSPATH' ) || exit;

class Email_Templates {

	/**
	 * Beschikbare variabelen (voor de hulptekst in de UI).
	 *
	 * @return array token => omschrijving
	 */
	public static function available_tokens() {
		return array(
			'{{name}}'         => __( 'Naam van de bezoeker', 'elementor-calendar-integration' ),
			'{{email}}'        => __( 'E-mailadres van de bezoeker', 'elementor-calendar-integration' ),
			'{{phone}}'        => __( 'Telefoonnummer', 'elementor-calendar-integration' ),
			'{{service}}'      => __( 'Naam van de afspraak', 'elementor-calendar-integration' ),
			'{{datetime}}'     => __( 'Datum + tijd, bv. "maandag 7 juli 2026, 14:00 - 14:30"', 'elementor-calendar-integration' ),
			'{{date}}'         => __( 'Alleen de datum', 'elementor-calendar-integration' ),
			'{{time}}'         => __( 'Alleen de starttijd', 'elementor-calendar-integration' ),
			'{{duration}}'     => __( 'Duur in minuten', 'elementor-calendar-integration' ),
			'{{meeting_url}}'  => __( 'URL van de online vergaderlink', 'elementor-calendar-integration' ),
			'{{manage_url}}'   => __( 'Link om te annuleren/verzetten', 'elementor-calendar-integration' ),
			'{{meeting_block}}' => __( 'Volledige "Online deelnemen"-regel (alleen als er een link is)', 'elementor-calendar-integration' ),
			'{{manage_block}}' => __( 'Volledige "Beheer je afspraak"-regel', 'elementor-calendar-integration' ),
			'{{all_fields}}'   => __( 'Tabel met alle ingevulde velden', 'elementor-calendar-integration' ),
			'{{field:Label}}'  => __( 'Eén specifiek veld op naam, bv. {{field:Bedrijf}}', 'elementor-calendar-integration' ),
			'{{site_name}}'    => __( 'Naam van de website', 'elementor-calendar-integration' ),
		);
	}

	/**
	 * Standaard onderwerp voor de bezoeker.
	 *
	 * @return string
	 */
	public static function default_customer_subject() {
		return __( 'Bevestiging afspraak: {{service}}', 'elementor-calendar-integration' );
	}

	/**
	 * Standaard bericht voor de bezoeker (HTML).
	 *
	 * @return string
	 */
	public static function default_customer_body() {
		return "<p>Beste {{name}},</p>\n"
			. "<p>Je afspraak <strong>{{service}}</strong> is bevestigd.</p>\n"
			. "<p><strong>Wanneer:</strong> {{datetime}} (Europe/Amsterdam)</p>\n"
			. "{{meeting_block}}\n"
			. "{{manage_block}}\n"
			. "<p>Tot dan!<br>{{site_name}}</p>";
	}

	/**
	 * Standaard onderwerp voor de organisator.
	 *
	 * @return string
	 */
	public static function default_organizer_subject() {
		return __( 'Nieuwe boeking: {{service}} — {{name}}', 'elementor-calendar-integration' );
	}

	/**
	 * Standaard bericht voor de organisator (HTML).
	 *
	 * @return string
	 */
	public static function default_organizer_body() {
		return "<p>Er is een nieuwe afspraak geboekt.</p>\n"
			. "{{all_fields}}\n"
			. "<p><strong>Wanneer:</strong> {{datetime}}</p>\n"
			. "{{meeting_block}}";
	}

	/**
	 * Bouw de vervangwaarden voor een boeking.
	 *
	 * @param array $booking Boeking.
	 * @return array
	 */
	private static function values( array $booking ) {
		$manage_url  = Booking_Service::manage_url( $booking );
		$meeting_url = ! empty( $booking['meeting_url'] ) ? $booking['meeting_url'] : '';

		$meeting_block = '';
		if ( $meeting_url ) {
			$meeting_block = '<p><strong>' . esc_html__( 'Online deelnemen:', 'elementor-calendar-integration' ) . '</strong> '
				. '<a href="' . esc_url( $meeting_url ) . '">' . esc_html( $meeting_url ) . '</a></p>';
		}

		$manage_block = '';
		if ( $manage_url ) {
			$manage_block = '<p>' . esc_html__( 'Wijzigen of annuleren?', 'elementor-calendar-integration' ) . ' '
				. '<a href="' . esc_url( $manage_url ) . '">' . esc_html__( 'Beheer je afspraak', 'elementor-calendar-integration' ) . '</a></p>';
		}

		$start = Formatter::to_local( $booking['start_utc'] );

		return array(
			'{{name}}'          => esc_html( $booking['customer_name'] ),
			'{{email}}'         => esc_html( $booking['customer_email'] ),
			'{{phone}}'         => esc_html( $booking['customer_phone'] ),
			'{{service}}'       => esc_html( $booking['service_title'] ),
			'{{datetime}}'      => esc_html( Formatter::human_range( $booking['start_utc'], $booking['end_utc'] ) ),
			'{{date}}'          => esc_html( Formatter::human_date( $start ) ),
			'{{time}}'          => esc_html( $start->format( 'H:i' ) ),
			'{{duration}}'      => (int) $booking['duration_min'],
			'{{meeting_url}}'   => esc_url( $meeting_url ),
			'{{manage_url}}'    => esc_url( $manage_url ),
			'{{meeting_block}}' => $meeting_block,
			'{{manage_block}}'  => $manage_block,
			'{{all_fields}}'    => self::all_fields_html( $booking ),
			'{{site_name}}'     => esc_html( get_bloginfo( 'name' ) ),
		);
	}

	/**
	 * Render een template (onderwerp of body) voor een boeking.
	 *
	 * @param string $template Template met tokens.
	 * @param array  $booking  Boeking.
	 * @return string
	 */
	public static function render( $template, array $booking ) {
		$template = (string) $template;
		$values   = self::values( $booking );

		// Specifiek veld: {{field:Label}}.
		$template = preg_replace_callback(
			'/\{\{\s*field\s*:\s*([^}]+?)\s*\}\}/',
			function ( $m ) use ( $booking ) {
				$label = trim( $m[1] );
				if ( isset( $booking['fields'][ $label ] ) ) {
					$val = $booking['fields'][ $label ];
					return esc_html( is_array( $val ) ? implode( ', ', $val ) : $val );
				}
				return '';
			},
			$template
		);

		// [all-fields] alias (zoals Elementor).
		$template = str_replace( '[all-fields]', $values['{{all_fields}}'], $template );

		return strtr( $template, $values );
	}

	/**
	 * Bouw een HTML-tabel met alle ingevulde velden.
	 *
	 * @param array $booking Boeking.
	 * @return string
	 */
	private static function all_fields_html( array $booking ) {
		$rows = array(
			__( 'Naam', 'elementor-calendar-integration' )     => $booking['customer_name'],
			__( 'E-mail', 'elementor-calendar-integration' )   => $booking['customer_email'],
		);
		if ( $booking['customer_phone'] ) {
			$rows[ __( 'Telefoon', 'elementor-calendar-integration' ) ] = $booking['customer_phone'];
		}

		if ( ! empty( $booking['fields'] ) && is_array( $booking['fields'] ) ) {
			foreach ( $booking['fields'] as $label => $value ) {
				if ( '' !== $label && '_' === $label[0] ) {
					continue;
				}
				$rows[ $label ] = is_array( $value ) ? implode( ', ', $value ) : $value;
			}
		}

		$html = '<table cellpadding="6" cellspacing="0" style="border-collapse:collapse;">';
		foreach ( $rows as $label => $value ) {
			$html .= '<tr>'
				. '<td style="border:1px solid #e5e7eb;font-weight:bold;">' . esc_html( $label ) . '</td>'
				. '<td style="border:1px solid #e5e7eb;">' . esc_html( $value ) . '</td>'
				. '</tr>';
		}
		$html .= '</table>';
		return $html;
	}

	/* ---------------------------------------------------------------------
	 * Ondertekening
	 * ------------------------------------------------------------------- */

	/**
	 * Geheime sleutel voor ondertekening.
	 *
	 * @return string
	 */
	private static function secret() {
		$salt = defined( 'AUTH_SALT' ) ? AUTH_SALT : 'eci-fallback';
		return hash( 'sha256', 'eci-email|' . $salt . '|' . Encryption::ensure_key() );
	}

	/**
	 * Canonieke JSON (sleutels gesorteerd) zodat de handtekening
	 * onafhankelijk is van de volgorde.
	 *
	 * @param array $config Config.
	 * @return string
	 */
	private static function canonical( array $config ) {
		self::ksort_recursive( $config );
		return wp_json_encode( $config );
	}

	/**
	 * Recursief sorteren op sleutel.
	 *
	 * @param array $arr Array (by reference).
	 */
	private static function ksort_recursive( array &$arr ) {
		ksort( $arr );
		foreach ( $arr as &$value ) {
			if ( is_array( $value ) ) {
				self::ksort_recursive( $value );
			}
		}
	}

	/**
	 * Onderteken een e-mailconfig.
	 *
	 * @param array $config Config.
	 * @return string
	 */
	public static function sign( array $config ) {
		return hash_hmac( 'sha256', self::canonical( $config ), self::secret() );
	}

	/**
	 * Verifieer een handtekening.
	 *
	 * @param array  $config    Config.
	 * @param string $signature Handtekening.
	 * @return bool
	 */
	public static function verify( array $config, $signature ) {
		if ( ! is_string( $signature ) || '' === $signature ) {
			return false;
		}
		return hash_equals( self::sign( $config ), $signature );
	}
}
