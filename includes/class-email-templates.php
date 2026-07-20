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
			'{{location}}'     => __( 'Locatie/type van de afspraak (Online, adres, Telefonisch)', 'elementor-calendar-integration' ),
			'{{meeting_url}}'  => __( 'URL van de online vergaderlink', 'elementor-calendar-integration' ),
			'{{manage_url}}'   => __( 'Link om te annuleren/verzetten', 'elementor-calendar-integration' ),
			'{{meeting_block}}' => __( 'Volledige "Online deelnemen"-regel (alleen als er een link is)', 'elementor-calendar-integration' ),
			'{{manage_block}}' => __( 'Volledige "Beheer je afspraak"-regel', 'elementor-calendar-integration' ),
			'{{all_fields}}'   => __( 'Tabel met alle ingevulde velden', 'elementor-calendar-integration' ),
			'{{field:Label}}'  => __( 'Eén specifiek veld op naam, bv. {{field:Bedrijf}}', 'elementor-calendar-integration' ),
			'{{agent_first_name}}' => __( 'Voornaam van de agenda (Accounts)', 'elementor-calendar-integration' ),
			'{{agent_last_name}}'  => __( 'Achternaam van de agenda (Accounts)', 'elementor-calendar-integration' ),
			'{{agent_name}}'   => __( 'Volledige naam van de agenda (voor + achter)', 'elementor-calendar-integration' ),
			'{{agent_label}}'  => __( 'Label van de agenda (Accounts)', 'elementor-calendar-integration' ),
			'{{site_name}}'    => __( 'Naam van de website', 'elementor-calendar-integration' ),
		);
	}

	/**
	 * Haal de naamvelden van het gekoppelde account (de "agenda") op.
	 *
	 * @param array $booking Boeking(-achtige) array met account_id.
	 * @return array met sleutels first, last, full, label.
	 */
	private static function agent_names( array $booking ) {
		$first = '';
		$last  = '';
		$label = '';

		$account_id = isset( $booking['account_id'] ) ? $booking['account_id'] : '';
		if ( $account_id ) {
			$account = Settings::account( $account_id );
			if ( is_array( $account ) ) {
				$first = isset( $account['first_name'] ) ? (string) $account['first_name'] : '';
				$last  = isset( $account['last_name'] ) ? (string) $account['last_name'] : '';
				$label = isset( $account['label'] ) ? (string) $account['label'] : '';
			}
		}

		return array(
			'first' => $first,
			'last'  => $last,
			'full'  => trim( $first . ' ' . $last ),
			'label' => $label,
		);
	}

	/**
	 * Variabelen die zinvol zijn voor de agenda-titel (plein tekst).
	 *
	 * @return array token => omschrijving
	 */
	public static function title_tokens() {
		return array(
			'{{service}}'  => __( 'Naam van de afspraak', 'elementor-calendar-integration' ),
			'{{name}}'     => __( 'Naam van de bezoeker', 'elementor-calendar-integration' ),
			'{{email}}'    => __( 'E-mailadres van de bezoeker', 'elementor-calendar-integration' ),
			'{{phone}}'    => __( 'Telefoonnummer', 'elementor-calendar-integration' ),
			'{{date}}'     => __( 'Datum', 'elementor-calendar-integration' ),
			'{{time}}'     => __( 'Starttijd', 'elementor-calendar-integration' ),
			'{{location}}' => __( 'Locatie/type (Online, adres, Telefonisch)', 'elementor-calendar-integration' ),
			'{{field:Label}}' => __( 'Eén specifiek veld, bv. {{field:Bedrijf}}', 'elementor-calendar-integration' ),
			'{{agent_first_name}}' => __( 'Voornaam van de agenda (Accounts)', 'elementor-calendar-integration' ),
			'{{agent_name}}' => __( 'Volledige naam van de agenda', 'elementor-calendar-integration' ),
			'{{agent_label}}' => __( 'Label van de agenda', 'elementor-calendar-integration' ),
			'{{site_name}}' => __( 'Naam van de website', 'elementor-calendar-integration' ),
		);
	}

	/**
	 * Standaard agenda-titel (behoudt het oude gedrag: dienst — naam).
	 *
	 * @return string
	 */
	public static function default_event_title() {
		return '{{service}} — {{name}}';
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
		$agent = self::agent_names( $booking );

		return array(
			'{{agent_first_name}}' => esc_html( $agent['first'] ),
			'{{agent_last_name}}'  => esc_html( $agent['last'] ),
			'{{agent_name}}'       => esc_html( $agent['full'] ),
			'{{agent_label}}'      => esc_html( $agent['label'] ),
			'{{name}}'          => esc_html( $booking['customer_name'] ),
			'{{email}}'         => esc_html( $booking['customer_email'] ),
			'{{phone}}'         => esc_html( $booking['customer_phone'] ),
			'{{service}}'       => esc_html( $booking['service_title'] ),
			'{{datetime}}'      => esc_html( Formatter::human_range( $booking['start_utc'], $booking['end_utc'] ) ),
			'{{date}}'          => esc_html( Formatter::human_date( $start ) ),
			'{{time}}'          => esc_html( $start->format( 'H:i' ) ),
			'{{duration}}'      => (int) $booking['duration_min'],
			'{{location}}'      => esc_html( isset( $booking['fields']['Locatie'] ) ? $booking['fields']['Locatie'] : '' ),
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
	 * Render een template als platte tekst (voor de agenda-titel of andere
	 * niet-HTML velden). Waarden worden NIET ge-escaped, want dit is geen HTML.
	 *
	 * @param string $template Template met tokens.
	 * @param array  $booking  Boeking(-achtige) array.
	 * @return string
	 */
	public static function render_plain( $template, array $booking ) {
		$template = (string) $template;

		// Specifiek veld: {{field:Label}}.
		$template = preg_replace_callback(
			'/\{\{\s*field\s*:\s*([^}]+?)\s*\}\}/',
			function ( $m ) use ( $booking ) {
				$label = trim( $m[1] );
				if ( isset( $booking['fields'][ $label ] ) ) {
					$val = $booking['fields'][ $label ];
					return is_array( $val ) ? implode( ', ', $val ) : (string) $val;
				}
				return '';
			},
			$template
		);

		$start  = Formatter::to_local( $booking['start_utc'] );
		$agent  = self::agent_names( $booking );
		$values = array(
			'{{agent_first_name}}' => $agent['first'],
			'{{agent_last_name}}'  => $agent['last'],
			'{{agent_name}}'       => $agent['full'],
			'{{agent_label}}'      => $agent['label'],
			'{{service}}'   => (string) $booking['service_title'],
			'{{name}}'      => (string) $booking['customer_name'],
			'{{email}}'     => (string) $booking['customer_email'],
			'{{phone}}'     => (string) $booking['customer_phone'],
			'{{date}}'      => Formatter::human_date( $start ),
			'{{time}}'      => $start->format( 'H:i' ),
			'{{datetime}}'  => Formatter::human_range( $booking['start_utc'], $booking['end_utc'] ),
			'{{duration}}'  => (string) (int) $booking['duration_min'],
			'{{location}}'  => isset( $booking['fields']['Locatie'] ) ? (string) $booking['fields']['Locatie'] : '',
			'{{site_name}}' => get_bloginfo( 'name' ),
		);

		$result = strtr( $template, $values );

		// Ruim overgebleven onbekende tokens en dubbele spaties netjes op.
		$result = preg_replace( '/\{\{[^}]*\}\}/', '', $result );
		$result = trim( preg_replace( '/\s{2,}/', ' ', $result ) );

		return $result;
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
	 * Ondertekening (via de generieke Signer)
	 * ------------------------------------------------------------------- */

	/**
	 * Onderteken een e-mailconfig.
	 *
	 * @param array $config Config.
	 * @return string
	 */
	public static function sign( array $config ) {
		return Signer::sign( $config );
	}

	/**
	 * Verifieer een handtekening.
	 *
	 * @param array  $config    Config.
	 * @param string $signature Handtekening.
	 * @return bool
	 */
	public static function verify( array $config, $signature ) {
		return Signer::verify( $config, $signature );
	}
}
