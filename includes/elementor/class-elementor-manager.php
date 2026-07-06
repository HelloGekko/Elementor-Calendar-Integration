<?php
/**
 * Registreert de Elementor-widget en -categorie.
 *
 * @package HelloGekko\ECI\Elementor
 */

namespace HelloGekko\ECI\Elementor;

defined( 'ABSPATH' ) || exit;

class Elementor_Manager {

	/**
	 * Minimaal vereiste Elementor-versie.
	 */
	const MIN_ELEMENTOR_VERSION = '3.5.0';

	/**
	 * Haak in op Elementor.
	 */
	public function hooks() {
		add_action( 'elementor/elements/categories_registered', array( $this, 'register_category' ) );
		add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );
		add_action( 'admin_notices', array( $this, 'maybe_missing_elementor_notice' ) );
	}

	/**
	 * Is Elementor actief en voldoende recent?
	 *
	 * @return bool
	 */
	public static function is_elementor_ready() {
		return did_action( 'elementor/loaded' ) && defined( 'ELEMENTOR_VERSION' ) && version_compare( ELEMENTOR_VERSION, self::MIN_ELEMENTOR_VERSION, '>=' );
	}

	/**
	 * Registreer een eigen widget-categorie.
	 *
	 * @param \Elementor\Elements_Manager $elements_manager Manager.
	 */
	public function register_category( $elements_manager ) {
		$elements_manager->add_category(
			'hellogekko',
			array(
				'title' => __( 'HelloGekko', 'elementor-calendar-integration' ),
				'icon'  => 'eicon-calendar',
			)
		);
	}

	/**
	 * Registreer de widget(s).
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Manager.
	 */
	public function register_widgets( $widgets_manager ) {
		require_once ECI_PLUGIN_DIR . 'includes/elementor/class-booking-widget.php';
		$widgets_manager->register( new Booking_Widget() );
	}

	/**
	 * Toon een melding als Elementor ontbreekt.
	 */
	public function maybe_missing_elementor_notice() {
		if ( self::is_elementor_ready() ) {
			return;
		}
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>';
		echo esc_html__( 'Elementor Calendar Integration heeft Elementor (3.5+) nodig voor de boekings-widget. Installeer/activeer Elementor om de widget te gebruiken.', 'elementor-calendar-integration' );
		echo '</p></div>';
	}
}
