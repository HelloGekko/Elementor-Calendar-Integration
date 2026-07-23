<?php
/**
 * Elementor-widget: "Afspraak boeken".
 *
 * Rendert een container met alle configuratie in data-attributen; de
 * front-end JavaScript bouwt hiermee de stap-voor-stap boekingsflow.
 *
 * @package HelloGekko\ECI\Elementor
 */

namespace HelloGekko\ECI\Elementor;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Background;
use Elementor\Repeater;
use HelloGekko\ECI\Email_Templates;
use HelloGekko\ECI\Signer;
use HelloGekko\ECI\Settings;

defined( 'ABSPATH' ) || exit;

class Booking_Widget extends \Elementor\Widget_Base {

	/**
	 * {@inheritDoc}
	 */
	public function get_name() {
		return 'eci_booking';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title() {
		return __( 'Afspraak boeken', 'elementor-calendar-integration' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon() {
		return 'eicon-calendar';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_categories() {
		return array( 'hellogekko', 'general' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords() {
		return array( 'afspraak', 'agenda', 'booking', 'calendar', 'google', 'microsoft', 'kalender' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_script_depends() {
		return array( 'eci-booking' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_style_depends() {
		return array( 'eci-booking' );
	}

	/**
	 * Registreer alle controls.
	 */
	protected function register_controls() {
		$this->register_header_controls();
		$this->register_content_controls();
		$this->register_types_controls();
		$this->register_field_controls();
		$this->register_email_controls();
		$this->register_integration_controls();
		$this->register_ga4_controls();
		$this->register_redirect_controls();
		$this->register_text_controls();
		$this->register_style_controls();
	}

	/* =====================================================================
	 * CONTENT
	 * ================================================================== */

	/**
	 * Content: titel & intro (met aan/uit-schakelaar).
	 */
	private function register_header_controls() {
		$this->start_controls_section(
			'section_header',
			array(
				'label' => __( 'Titel & intro', 'elementor-calendar-integration' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_heading',
			array(
				'label'        => __( 'Titel tonen', 'elementor-calendar-integration' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Aan', 'elementor-calendar-integration' ),
				'label_off'    => __( 'Uit', 'elementor-calendar-integration' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'text_heading',
			array(
				'label'     => __( 'Titel', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => __( 'Maak een afspraak', 'elementor-calendar-integration' ),
				'condition' => array( 'show_heading' => 'yes' ),
				'dynamic'   => array( 'active' => true ),
			)
		);

		$this->add_control(
			'text_intro',
			array(
				'label'     => __( 'Introtekst', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::TEXTAREA,
				'default'   => '',
				'condition' => array( 'show_heading' => 'yes' ),
				'dynamic'   => array( 'active' => true ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Content: redirect na boeken (eigen sectie).
	 */
	private function register_redirect_controls() {
		$this->start_controls_section(
			'section_redirect',
			array(
				'label' => __( 'Na boeken (redirect)', 'elementor-calendar-integration' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'redirect_url',
			array(
				'label'         => __( 'Redirect-URL', 'elementor-calendar-integration' ),
				'type'          => Controls_Manager::URL,
				'placeholder'   => 'https://…',
				'show_external' => false,
				'options'       => false,
				'description'   => __( 'Laat leeg om een bevestiging in het element te tonen. Vul een URL in (bijv. een bedankpagina) om de bezoeker na een geslaagde boeking door te sturen.', 'elementor-calendar-integration' ),
				'dynamic'       => array( 'active' => true ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Content: agenda + beschikbaarheid.
	 */
	private function register_content_controls() {
		$this->start_controls_section(
			'section_calendar',
			array(
				'label' => __( 'Agenda', 'elementor-calendar-integration' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$accounts = Settings::account_options();

		if ( empty( $accounts ) ) {
			$this->add_control(
				'no_accounts',
				array(
					'type'            => Controls_Manager::RAW_HTML,
					'raw'             => __( 'Er zijn nog geen agenda-accounts gekoppeld. Ga naar <strong>Afspraken → Accounts</strong> in het WordPress-menu om een Google- of Microsoft-agenda te koppelen.', 'elementor-calendar-integration' ),
					'content_classes' => 'elementor-panel-alert elementor-panel-alert-warning',
				)
			);
		}

		$this->add_control(
			'account_id',
			array(
				'label'       => __( 'Agenda / persoon', 'elementor-calendar-integration' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => $accounts,
				'default'     => key( $accounts ),
				'description' => __( 'Selecteer wie er geboekt kan worden via dit element.', 'elementor-calendar-integration' ),
			)
		);

		$this->add_control(
			'service_title',
			array(
				'label'   => __( 'Naam van de afspraak', 'elementor-calendar-integration' ),
				'type'    => Controls_Manager::TEXT,
				'default' => __( 'Kennismakingsgesprek', 'elementor-calendar-integration' ),
			)
		);

		$this->add_control(
			'event_title',
			array(
				'label'       => __( 'Titel in de agenda', 'elementor-calendar-integration' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => Email_Templates::default_event_title(),
				'label_block' => true,
				'placeholder' => Email_Templates::default_event_title(),
				'description' => __( 'Zo verschijnt de afspraak in de agenda. Gebruik variabelen zoals hieronder.', 'elementor-calendar-integration' ),
			)
		);

		// Beschikbare variabelen voor de agenda-titel.
		$title_vars  = '<div style="line-height:1.9;font-size:11px;">';
		foreach ( Email_Templates::title_tokens() as $token => $desc ) {
			$title_vars .= '<code>' . esc_html( $token ) . '</code> — ' . esc_html( $desc ) . '<br>';
		}
		$title_vars .= '</div>';
		$title_vars  = str_replace( array( '{{', '}}' ), array( '&#123;&#123;', '&#125;&#125;' ), $title_vars );
		$this->add_control(
			'event_title_vars',
			array(
				'type' => Controls_Manager::RAW_HTML,
				'raw'  => $title_vars,
			)
		);

		$this->add_control(
			'duration',
			array(
				'label'   => __( 'Duur (minuten)', 'elementor-calendar-integration' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 5,
				'max'     => 480,
				'step'    => 5,
				'default' => 30,
			)
		);

		$this->add_control(
			'add_meet',
			array(
				'label'        => __( 'Online vergaderlink toevoegen', 'elementor-calendar-integration' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Ja', 'elementor-calendar-integration' ),
				'label_off'    => __( 'Nee', 'elementor-calendar-integration' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => __( 'Voegt automatisch een Google Meet- of Microsoft Teams-link toe aan de afspraak.', 'elementor-calendar-integration' ),
			)
		);

		$this->end_controls_section();

		// Beschikbaarheid.
		$this->start_controls_section(
			'section_availability',
			array(
				'label' => __( 'Beschikbaarheid', 'elementor-calendar-integration' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'min_notice_hours',
			array(
				'label'   => __( 'Minimale opzegtermijn (uren)', 'elementor-calendar-integration' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 0,
				'max'     => 720,
				'default' => 4,
			)
		);

		$this->add_control(
			'max_days_ahead',
			array(
				'label'   => __( 'Maximaal vooruit boeken (dagen)', 'elementor-calendar-integration' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 1,
				'max'     => 365,
				'default' => 30,
			)
		);

		$this->add_control(
			'step',
			array(
				'label'       => __( 'Interval tussen starttijden (minuten)', 'elementor-calendar-integration' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 240,
				'default'     => 0,
				'description' => __( 'Laat leeg/0 om de afspraakduur als interval te gebruiken.', 'elementor-calendar-integration' ),
			)
		);

		$this->add_control(
			'buffer_before',
			array(
				'label'   => __( 'Buffer vóór afspraak (minuten)', 'elementor-calendar-integration' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 0,
				'max'     => 240,
				'default' => 0,
			)
		);

		$this->add_control(
			'buffer_after',
			array(
				'label'   => __( 'Buffer ná afspraak (minuten)', 'elementor-calendar-integration' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 0,
				'max'     => 240,
				'default' => 0,
			)
		);

		$this->add_control(
			'max_per_day',
			array(
				'label'       => __( 'Max. afspraken per dag', 'elementor-calendar-integration' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 100,
				'default'     => 0,
				'description' => __( '0 = onbeperkt.', 'elementor-calendar-integration' ),
			)
		);

		$this->add_control(
			'hours_heading',
			array(
				'label'     => __( 'Werktijden', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$hours_repeater = new Repeater();
		$hours_repeater->add_control(
			'day',
			array(
				'label'   => __( 'Dag', 'elementor-calendar-integration' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'1' => __( 'Maandag', 'elementor-calendar-integration' ),
					'2' => __( 'Dinsdag', 'elementor-calendar-integration' ),
					'3' => __( 'Woensdag', 'elementor-calendar-integration' ),
					'4' => __( 'Donderdag', 'elementor-calendar-integration' ),
					'5' => __( 'Vrijdag', 'elementor-calendar-integration' ),
					'6' => __( 'Zaterdag', 'elementor-calendar-integration' ),
					'7' => __( 'Zondag', 'elementor-calendar-integration' ),
				),
				'default' => '1',
			)
		);
		$hours_repeater->add_control(
			'start',
			array(
				'label'   => __( 'Van (uu:mm)', 'elementor-calendar-integration' ),
				'type'    => Controls_Manager::TEXT,
				'default' => '09:00',
			)
		);
		$hours_repeater->add_control(
			'end',
			array(
				'label'   => __( 'Tot (uu:mm)', 'elementor-calendar-integration' ),
				'type'    => Controls_Manager::TEXT,
				'default' => '17:00',
			)
		);

		$this->add_control(
			'working_hours',
			array(
				'label'       => __( 'Werktijden per dag', 'elementor-calendar-integration' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $hours_repeater->get_controls(),
				'default'     => array(
					array( 'day' => '1', 'start' => '09:00', 'end' => '17:00' ),
					array( 'day' => '2', 'start' => '09:00', 'end' => '17:00' ),
					array( 'day' => '3', 'start' => '09:00', 'end' => '17:00' ),
					array( 'day' => '4', 'start' => '09:00', 'end' => '17:00' ),
					array( 'day' => '5', 'start' => '09:00', 'end' => '17:00' ),
				),
				'title_field' => '{{{ day }}} · {{{ start }}}-{{{ end }}}',
				'description' => __( 'Voeg meerdere rijen voor dezelfde dag toe voor bijvoorbeeld een pauze (ochtend en middag apart).', 'elementor-calendar-integration' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Content: afspraaktypen (online / fysiek / telefonisch).
	 */
	private function register_types_controls() {
		$this->start_controls_section(
			'section_types',
			array(
				'label' => __( 'Afspraaktype', 'elementor-calendar-integration' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'types_note',
			array(
				'type' => Controls_Manager::RAW_HTML,
				'raw'  => __( 'Laat dit leeg voor één standaardtype. Voeg types toe om de bezoeker te laten kiezen tussen bijvoorbeeld online, op locatie of telefonisch. Bij "op locatie" kun je een adres tonen of het adres aan de bezoeker vragen; er wordt dan géén Meet/Teams-link aangemaakt.', 'elementor-calendar-integration' ),
			)
		);

		$type_repeater = new Repeater();
		$type_repeater->add_control(
			'label',
			array(
				'label'   => __( 'Naam', 'elementor-calendar-integration' ),
				'type'    => Controls_Manager::TEXT,
				'default' => __( 'Online', 'elementor-calendar-integration' ),
			)
		);
		$type_repeater->add_control(
			'mode',
			array(
				'label'   => __( 'Soort', 'elementor-calendar-integration' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'online'    => __( 'Online (met Meet/Teams-link)', 'elementor-calendar-integration' ),
					'in_person' => __( 'Op locatie (fysiek)', 'elementor-calendar-integration' ),
					'phone'     => __( 'Telefonisch', 'elementor-calendar-integration' ),
				),
				'default' => 'online',
			)
		);
		$type_repeater->add_control(
			'ask_address',
			array(
				'label'        => __( 'Adres aan bezoeker vragen', 'elementor-calendar-integration' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => __( 'Aan: de bezoeker vult zijn adres in (bv. voor een bezoek aan huis). Uit: gebruik het vaste adres hieronder.', 'elementor-calendar-integration' ),
				'condition'    => array( 'mode' => 'in_person' ),
			)
		);
		$type_repeater->add_control(
			'address',
			array(
				'label'       => __( 'Vast adres / locatie', 'elementor-calendar-integration' ),
				'type'        => Controls_Manager::TEXTAREA,
				'default'     => '',
				'placeholder' => __( 'Bv. Kantoor, Voorbeeldstraat 1, Amsterdam', 'elementor-calendar-integration' ),
				'condition'   => array(
					'mode'        => 'in_person',
					'ask_address' => '',
				),
			)
		);

		$this->add_control(
			'appointment_types',
			array(
				'label'       => __( 'Afspraaktypen', 'elementor-calendar-integration' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $type_repeater->get_controls(),
				'default'     => array(),
				'title_field' => '{{{ label }}}',
			)
		);

		$this->add_control(
			'types_label',
			array(
				'label'     => __( 'Label boven de keuze', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => __( 'Kies het type afspraak', 'elementor-calendar-integration' ),
				'separator' => 'before',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Breedte-opties voor velden (kolombreedte, zoals in een form).
	 *
	 * @return array
	 */
	private function width_options() {
		return array(
			'100' => '100%',
			'75'  => '75%',
			'66'  => '66%',
			'50'  => '50%',
			'33'  => '33%',
			'25'  => '25%',
		);
	}

	/**
	 * Content: formulier-velden als één sleepbare lijst (zoals Elementor Forms).
	 * Naam en e-mail zijn nodig voor de boeking; verwijder ze niet.
	 */
	private function register_field_controls() {
		$this->start_controls_section(
			'section_fields',
			array(
				'label' => __( 'Velden', 'elementor-calendar-integration' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'fields_note',
			array(
				'type' => Controls_Manager::RAW_HTML,
				'raw'  => __( 'Sleep om de volgorde te wijzigen. Zorg dat er minstens één veld van het type "Naam" en één van het type "E-mail" is; die zijn nodig voor de afspraak.', 'elementor-calendar-integration' ),
			)
		);

		$field_repeater = new Repeater();
		$field_repeater->add_control(
			'type',
			array(
				'label'   => __( 'Type', 'elementor-calendar-integration' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'name'     => __( 'Naam', 'elementor-calendar-integration' ),
					'email'    => __( 'E-mail', 'elementor-calendar-integration' ),
					'tel'      => __( 'Telefoon', 'elementor-calendar-integration' ),
					'text'     => __( 'Tekst', 'elementor-calendar-integration' ),
					'textarea' => __( 'Tekstvak', 'elementor-calendar-integration' ),
					'select'   => __( 'Keuzelijst', 'elementor-calendar-integration' ),
					'checkbox' => __( 'Aanvinkvakje', 'elementor-calendar-integration' ),
				),
				'default' => 'text',
			)
		);
		$field_repeater->add_control(
			'label',
			array(
				'label'   => __( 'Label', 'elementor-calendar-integration' ),
				'type'    => Controls_Manager::TEXT,
				'default' => __( 'Veld', 'elementor-calendar-integration' ),
				'dynamic' => array( 'active' => true ),
			)
		);
		$field_repeater->add_control(
			'placeholder',
			array(
				'label'     => __( 'Placeholder', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => '',
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'type!' => 'checkbox' ),
			)
		);
		$field_repeater->add_control(
			'options',
			array(
				'label'       => __( 'Opties (één per regel)', 'elementor-calendar-integration' ),
				'type'        => Controls_Manager::TEXTAREA,
				'default'     => '',
				'condition'   => array( 'type' => 'select' ),
				'description' => __( 'Alleen voor keuzelijst.', 'elementor-calendar-integration' ),
			)
		);
		$field_repeater->add_control(
			'required',
			array(
				'label'        => __( 'Verplicht', 'elementor-calendar-integration' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);
		$field_repeater->add_responsive_control(
			'width',
			array(
				'label'          => __( 'Kolombreedte', 'elementor-calendar-integration' ),
				'type'           => Controls_Manager::SELECT,
				'options'        => $this->width_options(),
				'default'        => '100',
				'mobile_default' => '100',
				// Genereert responsive CSS per apparaat (desktop/tablet/mobiel).
				// De --sp-* variabelen (in booking.css) zetten % om naar grid-spans.
				'selectors'      => array(
					'{{WRAPPER}} .eci-field{{CURRENT_ITEM}}' => 'grid-column: span var(--sp-{{VALUE}}, 12);',
				),
			)
		);

		$this->add_control(
			'form_fields',
			array(
				'label'       => __( 'Velden', 'elementor-calendar-integration' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $field_repeater->get_controls(),
				'default'     => array(
					array( 'type' => 'name', 'label' => __( 'Naam', 'elementor-calendar-integration' ), 'required' => 'yes', 'width' => '100' ),
					array( 'type' => 'email', 'label' => __( 'E-mailadres', 'elementor-calendar-integration' ), 'required' => 'yes', 'width' => '100' ),
					array( 'type' => 'tel', 'label' => __( 'Telefoonnummer', 'elementor-calendar-integration' ), 'required' => '', 'width' => '100' ),
				),
				'title_field' => '{{{ label }}} ({{{ type }}})',
			)
		);

		$this->add_control(
			'show_labels',
			array(
				'label'        => __( 'Labels tonen', 'elementor-calendar-integration' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Aan', 'elementor-calendar-integration' ),
				'label_off'    => __( 'Uit', 'elementor-calendar-integration' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
				'description'  => __( 'Uit: alleen placeholders (zoals veel contactformulieren).', 'elementor-calendar-integration' ),
			)
		);

		$this->add_control(
			'show_required',
			array(
				'label'        => __( 'Verplicht-markering (*) tonen', 'elementor-calendar-integration' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Aan', 'elementor-calendar-integration' ),
				'label_off'    => __( 'Uit', 'elementor-calendar-integration' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Content: e-mailtemplates met variabelen (zoals Elementor Forms).
	 */
	private function register_email_controls() {
		$this->start_controls_section(
			'section_email',
			array(
				'label' => __( 'E-mail', 'elementor-calendar-integration' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		// Variabelenlijst.
		$vars  = '<strong>' . esc_html__( 'Beschikbare variabelen', 'elementor-calendar-integration' ) . ':</strong><br>';
		$vars .= '<div style="line-height:1.8;font-size:11px;">';
		foreach ( Email_Templates::available_tokens() as $token => $desc ) {
			$vars .= '<code>' . esc_html( $token ) . '</code> — ' . esc_html( $desc ) . '<br>';
		}
		$vars .= '</div>';

		// Belangrijk: Elementor gebruikt {{ }} als template-syntax in het
		// bedieningspaneel. Letterlijke accolades laten de sectie crashen
		// (leeg). Daarom encoderen we ze naar HTML-entiteiten; ze worden
		// gewoon als {{ }} weergegeven.
		$vars = str_replace( array( '{{', '}}' ), array( '&#123;&#123;', '&#125;&#125;' ), $vars );

		$this->add_control(
			'email_vars',
			array(
				'type' => Controls_Manager::RAW_HTML,
				'raw'  => $vars,
			)
		);

		// --- Bezoeker ---
		$this->add_control(
			'send_customer',
			array(
				'label'        => __( 'Bevestiging naar bezoeker sturen', 'elementor-calendar-integration' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'customer_subject',
			array(
				'label'     => __( 'Onderwerp (bezoeker)', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => Email_Templates::default_customer_subject(),
				'condition' => array( 'send_customer' => 'yes' ),
			)
		);

		$this->add_control(
			'customer_body',
			array(
				'label'     => __( 'Bericht (bezoeker)', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::WYSIWYG,
				'default'   => Email_Templates::default_customer_body(),
				'condition' => array( 'send_customer' => 'yes' ),
			)
		);

		// --- Organisator ---
		$this->add_control(
			'send_organizer',
			array(
				'label'        => __( 'Melding naar organisator sturen', 'elementor-calendar-integration' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'organizer_to',
			array(
				'label'       => __( 'Ontvanger (organisator)', 'elementor-calendar-integration' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Standaard: e-mail van de gekoppelde agenda', 'elementor-calendar-integration' ),
				'condition'   => array( 'send_organizer' => 'yes' ),
			)
		);

		$this->add_control(
			'organizer_subject',
			array(
				'label'     => __( 'Onderwerp (organisator)', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => Email_Templates::default_organizer_subject(),
				'condition' => array( 'send_organizer' => 'yes' ),
			)
		);

		$this->add_control(
			'organizer_body',
			array(
				'label'     => __( 'Bericht (organisator)', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::WYSIWYG,
				'default'   => Email_Templates::default_organizer_body(),
				'condition' => array( 'send_organizer' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Content: acties na verzenden (webhook + ActiveCampaign), net als bij
	 * een Elementor Pro-formulier.
	 */
	private function register_integration_controls() {
		$this->start_controls_section(
			'section_integrations',
			array(
				'label' => __( 'Acties na verzenden', 'elementor-calendar-integration' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		// --- Webhook ---
		$this->add_control(
			'webhook_heading',
			array(
				'label' => __( 'Webhook', 'elementor-calendar-integration' ),
				'type'  => Controls_Manager::HEADING,
			)
		);
		$this->add_control(
			'webhook_enabled',
			array(
				'label'        => __( 'Webhook afvuren na boeking', 'elementor-calendar-integration' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);
		$this->add_control(
			'webhook_url',
			array(
				'label'       => __( 'Webhook-URL', 'elementor-calendar-integration' ),
				'type'        => Controls_Manager::TEXT,
				'input_type'  => 'url',
				'placeholder' => 'https://hooks.example.com/...',
				'description' => __( 'De boekingsgegevens worden als JSON via POST verstuurd (o.a. voor Zapier of Make).', 'elementor-calendar-integration' ),
				'label_block' => true,
				'condition'   => array( 'webhook_enabled' => 'yes' ),
			)
		);

		// --- ActiveCampaign ---
		$this->add_control(
			'ac_heading',
			array(
				'label'     => __( 'ActiveCampaign', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);
		$this->add_control(
			'ac_notice',
			array(
				'type' => Controls_Manager::RAW_HTML,
				'raw'  => esc_html__( 'Vul de globale API-gegevens in onder Afspraken → Instellingen. Hieronder kies je per widget de lijst en tags.', 'elementor-calendar-integration' ),
			)
		);
		$this->add_control(
			'ac_enabled',
			array(
				'label'        => __( 'Contact naar ActiveCampaign sturen', 'elementor-calendar-integration' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);
		$this->add_control(
			'ac_list_id',
			array(
				'label'       => __( 'Lijst-ID', 'elementor-calendar-integration' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'placeholder' => __( 'bv. 1', 'elementor-calendar-integration' ),
				'description' => __( 'Het ID van de lijst waaraan het contact wordt toegevoegd (te vinden in de lijst-URL in ActiveCampaign).', 'elementor-calendar-integration' ),
				'condition'   => array( 'ac_enabled' => 'yes' ),
			)
		);
		$this->add_control(
			'ac_tags',
			array(
				'label'       => __( 'Tags', 'elementor-calendar-integration' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => __( 'website, kennismaking', 'elementor-calendar-integration' ),
				'description' => __( 'Komma-gescheiden. Onbekende tags worden automatisch aangemaakt.', 'elementor-calendar-integration' ),
				'label_block' => true,
				'condition'   => array( 'ac_enabled' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Content: GA4-conversie. Vuurt een event af richting Google Analytics 4
	 * (via de GTM-dataLayer of rechtstreeks via gtag.js) op het moment dat de
	 * boeking daadwerkelijk gelukt is — zelfde aanpak als de plugin
	 * "Elementor Form Conversions for GA4".
	 */
	private function register_ga4_controls() {
		$this->start_controls_section(
			'section_ga4',
			array(
				'label' => __( 'GA4-conversie', 'elementor-calendar-integration' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'ga4_enabled',
			array(
				'label'        => __( 'GA4-event sturen na boeking', 'elementor-calendar-integration' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Ja', 'elementor-calendar-integration' ),
				'label_off'    => __( 'Nee', 'elementor-calendar-integration' ),
				'return_value' => 'yes',
				'default'      => '',
				'description'  => __( 'Vuurt het event af zodra de boeking daadwerkelijk is bevestigd — vóór een eventuele redirect, dus geen bedankpagina-trigger nodig.', 'elementor-calendar-integration' ),
			)
		);

		$this->add_control(
			'ga4_event_name',
			array(
				'label'       => __( 'Eventnaam', 'elementor-calendar-integration' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => 'book_appointment',
				'placeholder' => 'book_appointment',
				'description' => __( 'GA4-eventnaam: letters, cijfers en underscores, beginnend met een letter (max. 40 tekens). Bijvoorbeeld book_appointment of generate_lead.', 'elementor-calendar-integration' ),
				'condition'   => array( 'ga4_enabled' => 'yes' ),
				'dynamic'     => array( 'active' => false ),
				'ai'          => array( 'active' => false ),
			)
		);

		$this->add_control(
			'ga4_mode',
			array(
				'label'       => __( 'Versturen via', 'elementor-calendar-integration' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => array(
					'auto'      => __( 'Automatisch detecteren', 'elementor-calendar-integration' ),
					'datalayer' => __( 'Google Tag Manager (dataLayer)', 'elementor-calendar-integration' ),
					'gtag'      => __( 'GA4 direct (gtag.js)', 'elementor-calendar-integration' ),
				),
				'default'     => 'auto',
				'description' => __( 'Bij GTM maak je een Custom Event-trigger met exact deze eventnaam en koppel je daar je GA4-gebeurtenistag aan.', 'elementor-calendar-integration' ),
				'condition'   => array( 'ga4_enabled' => 'yes' ),
			)
		);

		$this->add_control(
			'ga4_value',
			array(
				'label'       => __( 'Conversiewaarde', 'elementor-calendar-integration' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'step'        => 0.01,
				'description' => __( 'Optioneel. Wordt meegestuurd als de parameter "value".', 'elementor-calendar-integration' ),
				'condition'   => array( 'ga4_enabled' => 'yes' ),
			)
		);

		$this->add_control(
			'ga4_currency',
			array(
				'label'       => __( 'Valuta', 'elementor-calendar-integration' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => 'EUR',
				'placeholder' => 'EUR',
				'description' => __( 'ISO 4217-code. Wordt alleen meegestuurd samen met een conversiewaarde.', 'elementor-calendar-integration' ),
				'condition'   => array( 'ga4_enabled' => 'yes' ),
				'dynamic'     => array( 'active' => false ),
				'ai'          => array( 'active' => false ),
			)
		);

		$ga4_repeater = new Repeater();
		$ga4_repeater->add_control(
			'param_key',
			array(
				'label'       => __( 'Parameternaam', 'elementor-calendar-integration' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => 'product_name',
				'dynamic'     => array( 'active' => false ),
				'ai'          => array( 'active' => false ),
			)
		);
		$ga4_repeater->add_control(
			'param_value',
			array(
				'label'   => __( 'Waarde', 'elementor-calendar-integration' ),
				'type'    => Controls_Manager::TEXT,
				'dynamic' => array( 'active' => true ),
				'ai'      => array( 'active' => false ),
			)
		);

		$this->add_control(
			'ga4_params',
			array(
				'label'         => __( 'Extra eventparameters', 'elementor-calendar-integration' ),
				'type'          => Controls_Manager::REPEATER,
				'fields'        => $ga4_repeater->get_controls(),
				'title_field'   => '{{{ param_key }}}',
				'prevent_empty' => false,
				'description'   => __( 'service_title, appointment_type en booking_start worden automatisch meegestuurd.', 'elementor-calendar-integration' ),
				'condition'     => array( 'ga4_enabled' => 'yes' ),
			)
		);

		$this->add_control(
			'ga4_debug',
			array(
				'label'        => __( 'Debug-logging in console', 'elementor-calendar-integration' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => __( 'Logt het afgevuurde event in de browserconsole. Handig tijdens het testen; zet dit uit in productie.', 'elementor-calendar-integration' ),
				'condition'    => array( 'ga4_enabled' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Beperk een naam tot de GA4-regels voor event-/parameternamen:
	 * alfanumeriek + underscore, beginnend met een letter, max. 40 tekens.
	 *
	 * @param string $name Ruwe naam.
	 * @return string
	 */
	private static function sanitize_ga4_name( $name ) {
		$name = preg_replace( '/[^A-Za-z0-9_]/', '_', trim( (string) $name ) );
		$name = trim( $name, '_' );

		if ( '' === $name ) {
			return '';
		}

		if ( ! preg_match( '/^[A-Za-z]/', $name ) ) {
			$name = 'e_' . $name;
		}

		return substr( $name, 0, 40 );
	}

	/**
	 * Bouw de GA4-configuratie voor de front-end op basis van de widget-instellingen.
	 *
	 * @param array $settings Widget-instellingen.
	 * @return array|null Null als GA4-tracking uit staat.
	 */
	private function build_ga4( $settings ) {
		if ( empty( $settings['ga4_enabled'] ) || 'yes' !== $settings['ga4_enabled'] ) {
			return null;
		}

		$event_name = self::sanitize_ga4_name( isset( $settings['ga4_event_name'] ) ? $settings['ga4_event_name'] : '' );
		if ( '' === $event_name ) {
			$event_name = 'book_appointment';
		}

		$mode = isset( $settings['ga4_mode'] ) ? $settings['ga4_mode'] : 'auto';
		if ( ! in_array( $mode, array( 'auto', 'datalayer', 'gtag' ), true ) ) {
			$mode = 'auto';
		}

		$ga4 = array(
			'event' => $event_name,
			'mode'  => $mode,
			'debug' => ( isset( $settings['ga4_debug'] ) && 'yes' === $settings['ga4_debug'] ) ? 1 : 0,
		);

		if ( isset( $settings['ga4_value'] ) && '' !== $settings['ga4_value'] && is_numeric( $settings['ga4_value'] ) ) {
			$ga4['value'] = (float) $settings['ga4_value'];

			$currency        = isset( $settings['ga4_currency'] ) ? strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $settings['ga4_currency'] ) ) : '';
			$ga4['currency'] = ( '' !== $currency ) ? $currency : 'EUR';
		}

		$params = array();
		if ( ! empty( $settings['ga4_params'] ) && is_array( $settings['ga4_params'] ) ) {
			foreach ( $settings['ga4_params'] as $row ) {
				$key = isset( $row['param_key'] ) ? self::sanitize_ga4_name( $row['param_key'] ) : '';
				if ( '' === $key ) {
					continue;
				}
				$params[ $key ] = isset( $row['param_value'] ) ? (string) $row['param_value'] : '';
			}
		}
		if ( ! empty( $params ) ) {
			$ga4['params'] = $params;
		}

		return $ga4;
	}

	/**
	 * Content: teksten/labels.
	 */
	private function register_text_controls() {
		$this->start_controls_section(
			'section_texts',
			array(
				'label' => __( 'Teksten', 'elementor-calendar-integration' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$texts = array(
			'step_date_label'  => array( __( 'Label: kies een dag', 'elementor-calendar-integration' ), __( 'Kies een dag', 'elementor-calendar-integration' ) ),
			'step_time_label'  => array( __( 'Label: kies een tijd', 'elementor-calendar-integration' ), __( 'Kies een tijd', 'elementor-calendar-integration' ) ),
			'submit_label'     => array( __( 'Knop: bevestigen', 'elementor-calendar-integration' ), __( 'Afspraak bevestigen', 'elementor-calendar-integration' ) ),
			'back_label'       => array( __( 'Knop: terug', 'elementor-calendar-integration' ), __( 'Terug', 'elementor-calendar-integration' ) ),
			'loading_text'     => array( __( 'Laadtekst', 'elementor-calendar-integration' ), __( 'Beschikbaarheid laden…', 'elementor-calendar-integration' ) ),
			'no_slots_text'    => array( __( 'Geen slots-tekst', 'elementor-calendar-integration' ), __( 'Geen beschikbare tijden gevonden.', 'elementor-calendar-integration' ) ),
			'success_title'    => array( __( 'Succes: titel', 'elementor-calendar-integration' ), __( 'Afspraak bevestigd!', 'elementor-calendar-integration' ) ),
			'success_message'  => array( __( 'Succes: bericht', 'elementor-calendar-integration' ), __( 'Je ontvangt een e-mail met alle details.', 'elementor-calendar-integration' ) ),
		);

		foreach ( $texts as $key => $data ) {
			$this->add_control(
				'text_' . $key,
				array(
					'label'   => $data[0],
					'type'    => in_array( $key, array( 'intro', 'success_message' ), true ) ? Controls_Manager::TEXTAREA : Controls_Manager::TEXT,
					'default' => $data[1],
				)
			);
		}

		$this->end_controls_section();
	}

	/* =====================================================================
	 * STYLE
	 * ================================================================== */

	/**
	 * Style-controls (volledig via Elementor te stylen).
	 */
	private function register_style_controls() {
		// Algemeen.
		$this->start_controls_section(
			'style_general',
			array(
				'label' => __( 'Algemeen', 'elementor-calendar-integration' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'max_width',
			array(
				'label'      => __( 'Maximale breedte', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array( 'px' => array( 'min' => 280, 'max' => 1200 ) ),
				'selectors'  => array( '{{WRAPPER}} .eci-booking' => 'max-width: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'accent_color',
			array(
				'label'     => __( 'Accentkleur', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#2563eb',
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-accent: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'accent_contrast',
			array(
				'label'     => __( 'Tekst op accent', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-accent-contrast: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'text_color',
			array(
				'label'     => __( 'Tekstkleur', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#1f2937',
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-text: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'base_typography',
				'selector' => '{{WRAPPER}} .eci-booking',
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'container_background',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => '{{WRAPPER}} .eci-booking',
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'container_border',
				'selector' => '{{WRAPPER}} .eci-booking',
			)
		);

		$this->add_responsive_control(
			'container_radius',
			array(
				'label'      => __( 'Afronding', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 48 ) ),
				'selectors'  => array( '{{WRAPPER}} .eci-booking' => 'border-radius: {{SIZE}}{{UNIT}}; --eci-radius: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'container_padding',
			array(
				'label'      => __( 'Binnenmarge', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .eci-booking' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		// Koppen & labels.
		$this->start_controls_section(
			'style_text',
			array(
				'label' => __( 'Koppen & labels', 'elementor-calendar-integration' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'title_heading',
			array(
				'label' => __( 'Titel', 'elementor-calendar-integration' ),
				'type'  => Controls_Manager::HEADING,
			)
		);
		$this->add_control(
			'title_color',
			array(
				'label'     => __( 'Kleur', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-title' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'selector' => '{{WRAPPER}} .eci-title',
			)
		);

		$this->add_control(
			'intro_heading',
			array(
				'label'     => __( 'Introtekst', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);
		$this->add_control(
			'intro_color',
			array(
				'label'     => __( 'Kleur', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-intro' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'intro_typography',
				'selector' => '{{WRAPPER}} .eci-intro',
			)
		);

		$this->add_control(
			'label_heading',
			array(
				'label'     => __( 'Labels (Kies een dag/tijd)', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);
		$this->add_control(
			'label_color',
			array(
				'label'     => __( 'Kleur', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .eci-label, {{WRAPPER}} .eci-cal-times__label, {{WRAPPER}} .eci-cal__title' => 'color: {{VALUE}};',
				),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'label_typography',
				'selector' => '{{WRAPPER}} .eci-label, {{WRAPPER}} .eci-cal-times__label',
			)
		);

		$this->end_controls_section();

		// Slots.
		$this->start_controls_section(
			'style_slots',
			array(
				'label' => __( 'Tijdslots', 'elementor-calendar-integration' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'slot_typography',
				'selector' => '{{WRAPPER}} .eci-slot',
			)
		);

		$this->start_controls_tabs( 'slot_tabs' );

		$this->start_controls_tab( 'slot_normal', array( 'label' => __( 'Normaal', 'elementor-calendar-integration' ) ) );
		$this->add_control(
			'slot_bg',
			array(
				'label'     => __( 'Achtergrond', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-slot-bg: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'slot_color',
			array(
				'label'     => __( 'Tekst', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#1f2937',
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-slot-color: {{VALUE}};' ),
			)
		);
		$this->end_controls_tab();

		$this->start_controls_tab( 'slot_hover', array( 'label' => __( 'Hover', 'elementor-calendar-integration' ) ) );
		$this->add_control(
			'slot_hover_bg',
			array(
				'label'     => __( 'Achtergrond', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#eef2ff',
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-slot-hover-bg: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'slot_hover_color',
			array(
				'label'     => __( 'Tekst', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-slot-hover-color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'slot_hover_border',
			array(
				'label'     => __( 'Randkleur', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-slot-hover-border: {{VALUE}};' ),
			)
		);
		$this->end_controls_tab();

		$this->start_controls_tab( 'slot_selected', array( 'label' => __( 'Geselecteerd', 'elementor-calendar-integration' ) ) );
		$this->add_control(
			'slot_selected_bg',
			array(
				'label'     => __( 'Achtergrond', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-slot-selected-bg: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'slot_selected_color',
			array(
				'label'     => __( 'Tekst', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-slot-selected-color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'slot_selected_border',
			array(
				'label'     => __( 'Randkleur', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-slot-selected-border: {{VALUE}};' ),
			)
		);
		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_control(
			'slot_border',
			array(
				'label'     => __( 'Randkleur', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-slot-border: {{VALUE}};' ),
				'separator' => 'before',
			)
		);
		$this->add_responsive_control(
			'slot_border_width',
			array(
				'label'      => __( 'Randbreedte', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px' ),
				'selectors'  => array( '{{WRAPPER}} .eci-booking' => '--eci-slot-border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'slot_radius',
			array(
				'label'      => __( 'Afronding', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array( '{{WRAPPER}} .eci-booking' => '--eci-slot-radius: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'slot_padding',
			array(
				'label'      => __( 'Binnenmarge', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .eci-booking' => '--eci-slot-padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		// Velden.
		$this->start_controls_section(
			'style_fields',
			array(
				'label' => __( 'Velden', 'elementor-calendar-integration' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		// -- Invoervelden --
		$this->add_control(
			'field_input_heading',
			array(
				'label' => __( 'Invoervelden', 'elementor-calendar-integration' ),
				'type'  => Controls_Manager::HEADING,
			)
		);
		$this->add_control(
			'field_text_color',
			array(
				'label'     => __( 'Tekstkleur', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-field-text: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'field_placeholder_color',
			array(
				'label'     => __( 'Placeholder-kleur', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-field-placeholder: {{VALUE}};' ),
			)
		);
		// Lettergrootte apart (met !important) zodat 'ie het thema verslaat en
		// voor tekst én placeholder van input/textarea/select gelijk is.
		$this->add_responsive_control(
			'field_font_size',
			array(
				'label'      => __( 'Lettergrootte', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px' => array( 'min' => 8, 'max' => 40 ),
					'em' => array( 'min' => 0.5, 'max' => 3, 'step' => 0.05 ),
				),
				'selectors'  => array(
					'{{WRAPPER}} .eci-input, {{WRAPPER}} .eci-input::placeholder' => 'font-size: {{SIZE}}{{UNIT}} !important;',
				),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'field_typography',
				'label'    => __( 'Typografie (overig)', 'elementor-calendar-integration' ),
				'exclude'  => array( 'font_size' ),
				'selector' => '{{WRAPPER}} .eci-input, {{WRAPPER}} .eci-input::placeholder',
			)
		);
		$this->add_control(
			'field_bg',
			array(
				'label'     => __( 'Achtergrond', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-field-bg: {{VALUE}};' ),
				'separator' => 'before',
			)
		);
		$this->add_control(
			'field_border',
			array(
				'label'     => __( 'Randkleur', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#cbd5e1',
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-field-border: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'field_focus_border',
			array(
				'label'     => __( 'Randkleur bij focus', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-accent: {{VALUE}};' ),
				'description' => __( 'Gebruikt de accentkleur; overschrijft deze voor de focus-rand.', 'elementor-calendar-integration' ),
			)
		);
		$this->add_responsive_control(
			'field_border_width',
			array(
				'label'      => __( 'Randbreedte', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px' ),
				'selectors'  => array( '{{WRAPPER}} .eci-booking' => '--eci-field-border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'field_radius',
			array(
				'label'      => __( 'Afronding', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array( '{{WRAPPER}} .eci-booking' => '--eci-field-radius: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'field_padding',
			array(
				'label'      => __( 'Binnenmarge', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .eci-booking' => '--eci-field-padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		// -- Labels --
		$this->add_control(
			'field_label_heading',
			array(
				'label'     => __( 'Labels', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);
		$this->add_control(
			'field_label_color',
			array(
				'label'     => __( 'Kleur', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-field__label, {{WRAPPER}} .eci-check' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'field_label_typography',
				'selector' => '{{WRAPPER}} .eci-field__label, {{WRAPPER}} .eci-check',
			)
		);
		$this->add_responsive_control(
			'field_label_gap',
			array(
				'label'      => __( 'Afstand label → veld', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 30 ) ),
				'selectors'  => array( '{{WRAPPER}} .eci-booking' => '--eci-field-label-gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		// -- Afstand tussen velden --
		$this->add_responsive_control(
			'fields_col_gap',
			array(
				'label'      => __( 'Kolomafstand', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 60 ) ),
				'selectors'  => array( '{{WRAPPER}} .eci-booking' => '--eci-fields-col-gap: {{SIZE}}{{UNIT}};' ),
				'separator'  => 'before',
			)
		);
		$this->add_responsive_control(
			'fields_row_gap',
			array(
				'label'      => __( 'Rijafstand', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 60 ) ),
				'selectors'  => array( '{{WRAPPER}} .eci-booking' => '--eci-fields-row-gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		// Knop.
		$this->start_controls_section(
			'style_button',
			array(
				'label' => __( 'Knop', 'elementor-calendar-integration' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'button_typography',
				'selector' => '{{WRAPPER}} .eci-btn--primary',
			)
		);

		// Kleuren via CSS-variabelen (var()) zodat jouw keuze niet door de
		// plugin-defaults of het thema wordt overschreven. Normal + Hover.
		$this->start_controls_tabs( 'button_tabs' );

		$this->start_controls_tab( 'button_normal', array( 'label' => __( 'Normaal', 'elementor-calendar-integration' ) ) );
		$this->add_control(
			'button_bg',
			array(
				'label'     => __( 'Achtergrond', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-btn-bg: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'button_color',
			array(
				'label'     => __( 'Tekst', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-btn-color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'button_border_color',
			array(
				'label'     => __( 'Randkleur', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-btn-border-color: {{VALUE}};' ),
			)
		);
		$this->end_controls_tab();

		$this->start_controls_tab( 'button_hover', array( 'label' => __( 'Hover', 'elementor-calendar-integration' ) ) );
		$this->add_control(
			'button_hover_bg',
			array(
				'label'     => __( 'Achtergrond', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-btn-hover-bg: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'button_hover_color',
			array(
				'label'     => __( 'Tekst', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-btn-hover-color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'button_hover_border',
			array(
				'label'     => __( 'Randkleur', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-btn-hover-border: {{VALUE}};' ),
			)
		);
		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_responsive_control(
			'button_border_width',
			array(
				'label'      => __( 'Randbreedte', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px' ),
				'selectors'  => array( '{{WRAPPER}} .eci-booking' => '--eci-btn-border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
				'separator'  => 'before',
			)
		);
		$this->add_responsive_control(
			'button_padding',
			array(
				'label'      => __( 'Binnenmarge', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .eci-booking' => '--eci-btn-padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'button_radius',
			array(
				'label'      => __( 'Afronding', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array( '{{WRAPPER}} .eci-booking' => '--eci-btn-radius: {{SIZE}}{{UNIT}};' ),
			)
		);

		// Breedte + uitlijning.
		$this->add_responsive_control(
			'button_width',
			array(
				'label'     => __( 'Breedte', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::SELECT,
				'options'   => array(
					'100%' => __( 'Volledige breedte', 'elementor-calendar-integration' ),
					'auto' => __( 'Automatisch', 'elementor-calendar-integration' ),
				),
				'default'   => '100%',
				'selectors' => array( '{{WRAPPER}} .eci-btn--primary' => 'width: {{VALUE}} !important;' ),
				'separator' => 'before',
			)
		);
		$this->add_responsive_control(
			'button_align',
			array(
				'label'     => __( 'Uitlijning', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'start'  => array( 'title' => __( 'Links', 'elementor-calendar-integration' ), 'icon' => 'eicon-text-align-left' ),
					'center' => array( 'title' => __( 'Midden', 'elementor-calendar-integration' ), 'icon' => 'eicon-text-align-center' ),
					'end'    => array( 'title' => __( 'Rechts', 'elementor-calendar-integration' ), 'icon' => 'eicon-text-align-right' ),
				),
				'default'   => 'start',
				'selectors' => array( '{{WRAPPER}} .eci-btn--primary' => 'justify-self: {{VALUE}};' ),
				'condition' => array( 'button_width' => 'auto' ),
			)
		);

		// Icoon.
		$this->add_control(
			'button_icon',
			array(
				'label'     => __( 'Icoon', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::ICONS,
				'separator' => 'before',
			)
		);
		$this->add_control(
			'button_icon_position',
			array(
				'label'     => __( 'Icoonpositie', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::SELECT,
				'options'   => array(
					'before' => __( 'Voor de tekst', 'elementor-calendar-integration' ),
					'after'  => __( 'Na de tekst', 'elementor-calendar-integration' ),
				),
				'default'   => 'after',
				'condition' => array( 'button_icon[value]!' => '' ),
			)
		);
		$this->add_responsive_control(
			'button_icon_size',
			array(
				'label'      => __( 'Icoongrootte', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array( 'min' => 8, 'max' => 60 ),
					'em' => array( 'min' => 0.5, 'max' => 4, 'step' => 0.05 ),
				),
				'selectors'  => array( '{{WRAPPER}} .eci-btn--primary' => '--eci-btn-icon-size: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'button_icon[value]!' => '' ),
			)
		);
		$this->add_responsive_control(
			'button_icon_spacing',
			array(
				'label'      => __( 'Icoonafstand', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array( '{{WRAPPER}} .eci-btn--primary' => '--eci-btn-icon-gap: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'button_icon[value]!' => '' ),
			)
		);

		$this->end_controls_section();

		// Samenvatting & navigatie (eigen grootte/kleur, los van het basis-font).
		$this->start_controls_section(
			'style_summary',
			array(
				'label' => __( 'Samenvatting & navigatie', 'elementor-calendar-integration' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'show_summary_icon',
			array(
				'label'        => __( 'Kalender-icoon tonen', 'elementor-calendar-integration' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Aan', 'elementor-calendar-integration' ),
				'label_off'    => __( 'Uit', 'elementor-calendar-integration' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'back_heading',
			array(
				'label'     => __( '"Terug"-knop', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);
		$this->add_control(
			'back_color',
			array(
				'label'     => __( 'Kleur', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-back' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'back_typography',
				'selector' => '{{WRAPPER}} .eci-back',
			)
		);

		$this->add_control(
			'summary_title_heading',
			array(
				'label'     => __( 'Samenvatting: titel', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);
		$this->add_control(
			'summary_title_color',
			array(
				'label'     => __( 'Kleur', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-summary__text strong' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'summary_title_typography',
				'selector' => '{{WRAPPER}} .eci-summary__text strong',
			)
		);

		$this->add_control(
			'summary_sub_heading',
			array(
				'label'     => __( 'Samenvatting: datum/tijd', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);
		$this->add_control(
			'summary_sub_color',
			array(
				'label'     => __( 'Kleur', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-summary__text span' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'summary_sub_typography',
				'selector' => '{{WRAPPER}} .eci-summary__text span',
			)
		);

		$this->add_control(
			'summary_box_heading',
			array(
				'label'     => __( 'Samenvatting: kader', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);
		$this->add_control(
			'summary_bg',
			array(
				'label'     => __( 'Achtergrond', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-summary' => 'background: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'summary_border',
				'selector' => '{{WRAPPER}} .eci-summary',
			)
		);
		$this->add_responsive_control(
			'summary_radius',
			array(
				'label'      => __( 'Afronding', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array( '{{WRAPPER}} .eci-summary' => 'border-radius: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'summary_padding',
			array(
				'label'      => __( 'Padding', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array(
					'{{WRAPPER}} .eci-summary' => '--eci-summary-padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();

		// Kalender (dagen).
		$this->start_controls_section(
			'style_calendar',
			array(
				'label' => __( 'Kalender', 'elementor-calendar-integration' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'day_size',
			array(
				'label'      => __( 'Diameter dag', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 24, 'max' => 64 ) ),
				'selectors'  => array( '{{WRAPPER}} .eci-cal' => '--eci-day-size: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'day_typography',
				'label'    => __( 'Typografie dagen', 'elementor-calendar-integration' ),
				'selector' => '{{WRAPPER}} .eci-cal__day',
			)
		);
		$this->add_control(
			'month_title_color',
			array(
				'label'     => __( 'Kleur maand-titel', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-cal__title' => 'color: {{VALUE}};' ),
				'separator' => 'before',
			)
		);
		$this->add_control(
			'weekday_color',
			array(
				'label'     => __( 'Kleur weekdagen', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-cal__wd' => 'color: {{VALUE}};' ),
			)
		);

		$this->start_controls_tabs( 'day_tabs' );

		$this->start_controls_tab( 'day_available', array( 'label' => __( 'Beschikbaar', 'elementor-calendar-integration' ) ) );
		$this->add_control(
			'day_bg',
			array(
				'label'     => __( 'Achtergrond', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-day-bg: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'day_color',
			array(
				'label'     => __( 'Tekst', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-day-color: {{VALUE}};' ),
			)
		);
		$this->end_controls_tab();

		$this->start_controls_tab( 'day_hover', array( 'label' => __( 'Hover', 'elementor-calendar-integration' ) ) );
		$this->add_control(
			'day_hover_bg',
			array(
				'label'     => __( 'Achtergrond', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-day-hover-bg: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'day_hover_color',
			array(
				'label'     => __( 'Tekst', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-day-hover-color: {{VALUE}};' ),
			)
		);
		$this->end_controls_tab();

		$this->start_controls_tab( 'day_selected', array( 'label' => __( 'Geselecteerd', 'elementor-calendar-integration' ) ) );
		$this->add_control(
			'day_selected_bg',
			array(
				'label'     => __( 'Achtergrond', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-day-selected-bg: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'day_selected_color',
			array(
				'label'     => __( 'Tekst', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-day-selected-color: {{VALUE}};' ),
			)
		);
		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_control(
			'day_today_border',
			array(
				'label'     => __( 'Ring rond vandaag', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-day-today-border: {{VALUE}};' ),
				'separator' => 'before',
			)
		);
		$this->add_control(
			'day_disabled_color',
			array(
				'label'     => __( 'Kleur niet-beschikbaar', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-day-disabled-color: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();

		// Afspraaktype-kaarten.
		$this->start_controls_section(
			'style_types',
			array(
				'label' => __( 'Afspraaktype', 'elementor-calendar-integration' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'type_label_typography',
				'label'    => __( 'Typografie titel', 'elementor-calendar-integration' ),
				'selector' => '{{WRAPPER}} .eci-type__label',
			)
		);
		$this->add_control(
			'type_sub_color',
			array(
				'label'     => __( 'Kleur subtekst', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-type-sub-color: {{VALUE}};' ),
			)
		);
		$this->add_responsive_control(
			'type_border_width',
			array(
				'label'      => __( 'Randbreedte', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px' ),
				'selectors'  => array( '{{WRAPPER}} .eci-booking' => '--eci-type-border-width: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'type_radius',
			array(
				'label'      => __( 'Afronding', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array( '{{WRAPPER}} .eci-booking' => '--eci-type-radius: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'type_padding',
			array(
				'label'      => __( 'Binnenmarge', 'elementor-calendar-integration' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .eci-booking' => '--eci-type-padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->start_controls_tabs( 'type_tabs' );

		$this->start_controls_tab( 'type_normal', array( 'label' => __( 'Normaal', 'elementor-calendar-integration' ) ) );
		$this->add_control(
			'type_bg',
			array(
				'label'     => __( 'Achtergrond', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-type-bg: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'type_color',
			array(
				'label'     => __( 'Tekst', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-type-color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'type_border',
			array(
				'label'     => __( 'Randkleur', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-type-border: {{VALUE}};' ),
			)
		);
		$this->end_controls_tab();

		$this->start_controls_tab( 'type_hover', array( 'label' => __( 'Hover', 'elementor-calendar-integration' ) ) );
		$this->add_control(
			'type_hover_bg',
			array(
				'label'     => __( 'Achtergrond', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-type-hover-bg: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'type_hover_color',
			array(
				'label'     => __( 'Tekst', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-type-hover-color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'type_hover_border',
			array(
				'label'     => __( 'Randkleur', 'elementor-calendar-integration' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .eci-booking' => '--eci-type-hover-border: {{VALUE}};' ),
			)
		);
		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->end_controls_section();
	}

	/* =====================================================================
	 * RENDER
	 * ================================================================== */

	/**
	 * Render de widget op de front-end.
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();

		$account_id = isset( $settings['account_id'] ) ? $settings['account_id'] : '';
		if ( '' === $account_id || ! Settings::account( $account_id ) ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<div class="eci-booking eci-booking--notice">' . esc_html__( 'Selecteer een gekoppelde agenda in de widget-instellingen.', 'elementor-calendar-integration' ) . '</div>';
			}
			return;
		}

		$config = array(
			'duration'         => (int) $settings['duration'],
			'step'             => (int) $settings['step'],
			'buffer_before'    => (int) $settings['buffer_before'],
			'buffer_after'     => (int) $settings['buffer_after'],
			'min_notice_hours' => (int) $settings['min_notice_hours'],
			'max_days_ahead'   => (int) $settings['max_days_ahead'],
			'max_per_day'      => (int) $settings['max_per_day'],
			'hours'            => $this->build_hours( $settings['working_hours'] ),
		);

		$fields = $this->build_fields( $settings['form_fields'] );

		$texts = array();
		foreach ( $settings as $key => $value ) {
			if ( 0 === strpos( $key, 'text_' ) ) {
				$texts[ substr( $key, 5 ) ] = $value;
			}
		}
		$texts['show_heading']       = ( 'yes' === $settings['show_heading'] );
		$texts['show_labels']        = ( 'yes' === $settings['show_labels'] );
		$texts['show_required']      = ( 'yes' === $settings['show_required'] );
		$texts['show_summary_icon']  = ( 'yes' === $settings['show_summary_icon'] );

		$redirect = '';
		if ( ! empty( $settings['redirect_url']['url'] ) ) {
			$redirect = esc_url_raw( $settings['redirect_url']['url'] );
		}

		$email = array(
			'send_customer'     => ( 'yes' === $settings['send_customer'] ),
			'send_organizer'    => ( 'yes' === $settings['send_organizer'] ),
			'customer_subject'  => (string) $settings['customer_subject'],
			'customer_body'     => (string) $settings['customer_body'],
			'organizer_to'      => (string) $settings['organizer_to'],
			'organizer_subject' => (string) $settings['organizer_subject'],
			'organizer_body'    => (string) $settings['organizer_body'],
			'event_title'       => isset( $settings['event_title'] ) ? (string) $settings['event_title'] : '',
		);

		$types = $this->build_types( $settings['appointment_types'] );

		// Knop-icoon renderen (Elementor Icons_Manager).
		$icon_html = '';
		if ( ! empty( $settings['button_icon']['value'] ) ) {
			ob_start();
			\Elementor\Icons_Manager::render_icon( $settings['button_icon'], array( 'aria-hidden' => 'true' ) );
			$icon_html = ob_get_clean();
		}
		$icon_pos = isset( $settings['button_icon_position'] ) ? $settings['button_icon_position'] : 'after';

		$data = array(
			'post'       => (int) get_the_ID(),
			'el'         => $this->get_id(),
			'account'    => $account_id,
			'service'    => $settings['service_title'],
			'duration'   => (int) $settings['duration'],
			'meet'       => ( 'yes' === $settings['add_meet'] ) ? 1 : 0,
			'redirect'   => $redirect,
			'config'     => $config,
			'fields'     => $fields,
			'texts'      => $texts,
			'types'      => $types,
			'types_sig'  => Signer::sign( $types ),
			'types_label' => (string) $settings['types_label'],
			'btn_icon'   => $icon_html,
			'btn_icon_pos' => $icon_pos,
			'email'      => $email,
			'email_sig'  => Email_Templates::sign( $email ),
			'ga4'        => $this->build_ga4( $settings ),
		);

		$heading = ( ! empty( $texts['show_heading'] ) && isset( $texts['heading'] ) ) ? $texts['heading'] : '';
		$intro   = ( ! empty( $texts['show_heading'] ) && isset( $texts['intro'] ) ) ? $texts['intro'] : '';

		// In de Elementor-editor tonen we het volledige formulier (statisch),
		// zodat elk onderdeel live te stylen is. Op de front-end vervangt de
		// JavaScript dit door de interactieve flow.
		$is_edit = \Elementor\Plugin::$instance->editor->is_edit_mode();
		$inner   = $is_edit
			? $this->preview_html( $fields, $texts, $settings['service_title'], $heading, $intro, $icon_html, $icon_pos )
			: $this->skeleton_html( $service = $settings['service_title'], $heading );

		printf(
			'<div class="eci-booking" data-eci="%s">%s</div>',
			esc_attr( wp_json_encode( $data ) ),
			$inner // phpcs:ignore WordPress.Security.EscapeOutput -- opgebouwd met esc_* helpers hieronder.
		);
	}

	/**
	 * Volledige, statische formulier-preview voor de Elementor-editor.
	 *
	 * @param array  $fields  Velddefinities.
	 * @param array  $texts   Teksten/opties.
	 * @param string $service Dienstnaam.
	 * @param string $heading   Kop.
	 * @param string $intro     Intro.
	 * @param string $icon_html Knop-icoon (HTML).
	 * @param string $icon_pos  Icoonpositie (before/after).
	 * @return string
	 */
	private function preview_html( $fields, $texts, $service, $heading, $intro, $icon_html = '', $icon_pos = 'after' ) {
		$show_labels   = ! empty( $texts['show_labels'] );
		$show_required = ! empty( $texts['show_required'] );

		$html = '<div class="eci-preview">';

		if ( '' !== $heading || '' !== $intro ) {
			$html .= '<div class="eci-header">';
			if ( '' !== $heading ) {
				$html .= '<h3 class="eci-title">' . esc_html( $heading ) . '</h3>';
			}
			if ( '' !== $intro ) {
				$html .= '<p class="eci-intro">' . esc_html( $intro ) . '</p>';
			}
			$html .= '</div>';
		}

		$html .= '<div class="eci-form-layout">';

		// Samenvatting (links).
		$summary_icon = ! empty( $texts['show_summary_icon'] ) ? '<span class="eci-summary__icon">🗓</span>' : '';
		$html        .= '<div class="eci-form-aside"><div class="eci-summary">'
			. $summary_icon
			. '<span class="eci-summary__text"><strong>' . esc_html( $service ) . '</strong>'
			. '<span>' . esc_html__( 'gekozen datum & tijd', 'elementor-calendar-integration' ) . '</span></span>'
			. '</div></div>';

		// Formulier (rechts).
		$html .= '<div class="eci-form">';
		foreach ( $fields as $f ) {
			$html .= $this->render_field_html( $f, $show_labels, $show_required );
		}
		$html .= '<div class="eci-form__msg" style="grid-column:span 12"></div>';

		$label_txt = esc_html( isset( $texts['submit_label'] ) ? $texts['submit_label'] : __( 'Afspraak bevestigen', 'elementor-calendar-integration' ) );
		$text_span = '<span class="eci-btn__text">' . $label_txt . '</span>';
		$icon_span = ( '' !== $icon_html ) ? '<span class="eci-btn__icon">' . $icon_html . '</span>' : '';
		$btn_inner = ( 'before' === $icon_pos ) ? $icon_span . $text_span : $text_span . $icon_span;

		$html .= '<button type="button" class="eci-btn eci-btn--primary eci-btn--block" style="grid-column:span 12">' . $btn_inner . '</button>';
		$html .= '</div>'; // .eci-form

		$html .= '</div>'; // .eci-form-layout
		$html .= '</div>'; // .eci-preview

		return $html;
	}

	/**
	 * Render één veld statisch (voor de editor-preview).
	 *
	 * @param array $f             Veld.
	 * @param bool  $show_labels   Labels tonen.
	 * @param bool  $show_required Verplicht-markering tonen.
	 * @return string
	 */
	private function render_field_html( $f, $show_labels, $show_required ) {
		// Kolombreedte komt via Elementor's responsive CSS op de repeater-item-
		// class; geen inline stijl (anders wint die van de responsive regels).
		$item_class = ! empty( $f['item_id'] ) ? ' elementor-repeater-item-' . sanitize_html_class( $f['item_id'] ) : '';
		$req        = ( ! empty( $f['required'] ) && $show_required ) ? ' <span class="eci-req">*</span>' : '';
		$label      = isset( $f['label'] ) ? $f['label'] : '';
		$ph         = isset( $f['placeholder'] ) ? $f['placeholder'] : '';
		$type       = isset( $f['type'] ) ? $f['type'] : 'text';

		if ( 'checkbox' === $type ) {
			return '<div class="eci-field eci-field--check' . esc_attr( $item_class ) . '">'
				. '<label class="eci-check"><input type="checkbox" disabled> <span>' . esc_html( $label ) . ( $req ? ' *' : '' ) . '</span></label>'
				. '</div>';
		}

		$control = '';
		if ( 'textarea' === $type ) {
			$control = '<textarea class="eci-input" placeholder="' . esc_attr( $ph ) . '" disabled></textarea>';
		} elseif ( 'select' === $type ) {
			$control = '<select class="eci-input" disabled><option>' . esc_html( '' !== $ph ? $ph : '—' ) . '</option></select>';
		} else {
			$input_type = ( 'email' === $type ) ? 'email' : ( 'tel' === $type ? 'tel' : 'text' );
			$control    = '<input type="' . esc_attr( $input_type ) . '" class="eci-input" placeholder="' . esc_attr( $ph ) . '" disabled>';
		}

		$out = '<div class="eci-field' . esc_attr( $item_class ) . '">';
		if ( $show_labels ) {
			$out .= '<label class="eci-field__label">' . esc_html( $label ) . $req . '</label>';
		}
		$out .= $control . '</div>';
		return $out;
	}

	/**
	 * Zet een breedte-percentage om naar een grid-span (12 kolommen).
	 *
	 * @param string $w Breedte.
	 * @return int
	 */
	private function width_to_span( $w ) {
		switch ( (string) $w ) {
			case '75':
				return 9;
			case '66':
				return 8;
			case '50':
				return 6;
			case '33':
				return 4;
			case '25':
				return 3;
			default:
				return 12;
		}
	}

	/**
	 * Server-side skelet zodat de widget zichtbaar is vóór de JavaScript laadt
	 * (o.a. in de Elementor-editor). De front-end JS vervangt dit door de
	 * echte agenda.
	 *
	 * @param string $service Dienstnaam.
	 * @param string $heading Kop.
	 * @return string
	 */
	private function skeleton_html( $service, $heading ) {
		$html  = '<div class="eci-skeleton">';
		if ( $heading ) {
			$html .= '<div class="eci-header"><h3 class="eci-title">' . esc_html( $heading ) . '</h3></div>';
		}
		$html .= '<p class="eci-label">' . esc_html__( 'Kies een dag', 'elementor-calendar-integration' ) . '</p>';
		$html .= '<div class="eci-skel-row">';
		for ( $i = 0; $i < 6; $i++ ) {
			$html .= '<span class="eci-skel-pill"></span>';
		}
		$html .= '</div>';
		$html .= '<p class="eci-label">' . esc_html__( 'Kies een tijd', 'elementor-calendar-integration' ) . '</p>';
		$html .= '<div class="eci-skel-row">';
		for ( $i = 0; $i < 6; $i++ ) {
			$html .= '<span class="eci-skel-slot"></span>';
		}
		$html .= '</div>';
		$html .= '</div>';
		return $html;
	}

	/**
	 * Bouw de werktijden-map (dow => intervals) uit de repeater.
	 *
	 * @param array $rows Repeater-rijen.
	 * @return array
	 */
	private function build_hours( $rows ) {
		$hours = array();
		if ( ! is_array( $rows ) ) {
			return $hours;
		}
		foreach ( $rows as $row ) {
			$day = isset( $row['day'] ) ? (int) $row['day'] : 0;
			if ( $day < 1 || $day > 7 ) {
				continue;
			}
			$start = isset( $row['start'] ) ? trim( $row['start'] ) : '';
			$end   = isset( $row['end'] ) ? trim( $row['end'] ) : '';
			if ( '' === $start || '' === $end ) {
				continue;
			}
			$hours[ $day ][] = array( $start, $end );
		}
		return $hours;
	}

	/**
	 * Bouw de afspraaktypen uit de repeater.
	 *
	 * @param array $rows Repeater-rijen.
	 * @return array
	 */
	private function build_types( $rows ) {
		$types = array();
		if ( ! is_array( $rows ) ) {
			return $types;
		}
		$index = 0;
		foreach ( $rows as $row ) {
			$label = isset( $row['label'] ) ? $row['label'] : '';
			if ( '' === $label ) {
				continue;
			}
			$mode = isset( $row['mode'] ) ? $row['mode'] : 'online';
			if ( ! in_array( $mode, array( 'online', 'in_person', 'phone' ), true ) ) {
				$mode = 'online';
			}
			$types[] = array(
				'key'         => 't' . $index,
				'label'       => $label,
				'mode'        => $mode,
				'ask_address' => ( isset( $row['ask_address'] ) && 'yes' === $row['ask_address'] ),
				'address'     => isset( $row['address'] ) ? (string) $row['address'] : '',
			);
			$index++;
		}
		return $types;
	}

	/**
	 * Bouw de (uniforme, sleepbare) velddefinities uit de form_fields-repeater.
	 *
	 * @param array $rows Repeater-rijen.
	 * @return array
	 */
	private function build_fields( $rows ) {
		$fields = array();
		if ( ! is_array( $rows ) ) {
			return $fields;
		}
		$allowed = array( 'name', 'email', 'tel', 'text', 'textarea', 'select', 'checkbox' );
		$index   = 0;
		foreach ( $rows as $row ) {
			$type = isset( $row['type'] ) && in_array( $row['type'], $allowed, true ) ? $row['type'] : 'text';

			$label = isset( $row['label'] ) ? $row['label'] : '';
			if ( '' === $label ) {
				$label = ucfirst( $type );
			}

			$options = array();
			if ( 'select' === $type && ! empty( $row['options'] ) ) {
				foreach ( preg_split( '/\r\n|\r|\n/', $row['options'] ) as $opt ) {
					$opt = trim( $opt );
					if ( '' !== $opt ) {
						$options[] = $opt;
					}
				}
			}

			$fields[] = array(
				'key'         => 'f' . $index,
				'type'        => $type,
				'label'       => $label,
				'placeholder' => isset( $row['placeholder'] ) ? (string) $row['placeholder'] : '',
				'required'    => ( isset( $row['required'] ) && 'yes' === $row['required'] ),
				'options'     => $options,
				'width'       => ( isset( $row['width'] ) && $row['width'] ) ? $row['width'] : '100',
				'item_id'     => isset( $row['_id'] ) ? $row['_id'] : '',
			);
			$index++;
		}
		return $fields;
	}
}
