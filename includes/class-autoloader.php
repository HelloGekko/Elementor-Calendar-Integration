<?php
/**
 * PSR-achtige autoloader voor de plugin.
 *
 * Zet klassenamen om naar bestandsnamen volgens de WordPress-conventie:
 *   HelloGekko\ECI\Providers\Google_Provider
 *   -> includes/providers/class-google-provider.php
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI;

defined( 'ABSPATH' ) || exit;

class Autoloader {

	/**
	 * Root-namespace van de plugin.
	 */
	const NAMESPACE_PREFIX = 'HelloGekko\\ECI\\';

	/**
	 * Registreer de autoloader.
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'autoload' ) );
	}

	/**
	 * Laad een klasse op basis van de volledige naam.
	 *
	 * @param string $class Volledige klassenaam.
	 */
	public static function autoload( $class ) {
		if ( 0 !== strpos( $class, self::NAMESPACE_PREFIX ) ) {
			return;
		}

		$relative = substr( $class, strlen( self::NAMESPACE_PREFIX ) );
		$relative = str_replace( '\\', '/', $relative );

		$parts     = explode( '/', $relative );
		$classname = array_pop( $parts );
		$classname = 'class-' . strtolower( str_replace( '_', '-', $classname ) ) . '.php';

		$dir = '';
		if ( ! empty( $parts ) ) {
			$dir = strtolower( str_replace( '_', '-', implode( '/', $parts ) ) ) . '/';
		}

		$file = ECI_PLUGIN_DIR . 'includes/' . $dir . $classname;

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
