<?php
/**
 * Registry van beschikbare providers.
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI;

use HelloGekko\ECI\Providers\Google_Provider;
use HelloGekko\ECI\Providers\Microsoft_Provider;
use HelloGekko\ECI\Providers\Provider_Interface;

defined( 'ABSPATH' ) || exit;

class Provider_Manager {

	/**
	 * Geregistreerde providers (slug => instance).
	 *
	 * @var Provider_Interface[]
	 */
	private static $providers = null;

	/**
	 * Alle providers.
	 *
	 * @return Provider_Interface[]
	 */
	public static function all() {
		if ( null === self::$providers ) {
			$providers = array(
				'google'    => new Google_Provider(),
				'microsoft' => new Microsoft_Provider(),
			);

			/**
			 * Filter om extra providers te registreren.
			 *
			 * @param Provider_Interface[] $providers Providers.
			 */
			self::$providers = apply_filters( 'eci_providers', $providers );
		}
		return self::$providers;
	}

	/**
	 * Eén provider ophalen.
	 *
	 * @param string $slug Slug.
	 * @return Provider_Interface|null
	 */
	public static function get( $slug ) {
		$all = self::all();
		return isset( $all[ $slug ] ) ? $all[ $slug ] : null;
	}

	/**
	 * Provider voor een gegeven account.
	 *
	 * @param array $account Account.
	 * @return Provider_Interface|null
	 */
	public static function for_account( array $account ) {
		return isset( $account['provider'] ) ? self::get( $account['provider'] ) : null;
	}
}
