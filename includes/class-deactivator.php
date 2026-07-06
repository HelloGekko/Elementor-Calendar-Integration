<?php
/**
 * Deactivatie-routines.
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI;

defined( 'ABSPATH' ) || exit;

class Deactivator {

	/**
	 * Draai bij deactivatie. We verwijderen bewust geen data;
	 * dat gebeurt alleen bij verwijderen via uninstall.php.
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}
}
