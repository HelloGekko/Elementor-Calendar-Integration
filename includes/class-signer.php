<?php
/**
 * Generieke HMAC-ondertekening van configuratie-arrays.
 *
 * Wordt gebruikt om widget-instellingen (e-mailtemplates, afspraaktypen)
 * die via de browser naar de server reizen te beschermen tegen manipulatie.
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI;

defined( 'ABSPATH' ) || exit;

class Signer {

	/**
	 * Geheime sleutel.
	 *
	 * @return string
	 */
	private static function secret() {
		$salt = defined( 'AUTH_SALT' ) ? AUTH_SALT : 'eci-fallback';
		return hash( 'sha256', 'eci-sign|' . $salt . '|' . Encryption::ensure_key() );
	}

	/**
	 * Canonieke JSON (sleutels recursief gesorteerd).
	 *
	 * @param mixed $data Data.
	 * @return string
	 */
	private static function canonical( $data ) {
		if ( is_array( $data ) ) {
			self::ksort_recursive( $data );
		}
		return wp_json_encode( $data );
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
	 * Onderteken data.
	 *
	 * @param mixed $data Data.
	 * @return string
	 */
	public static function sign( $data ) {
		return hash_hmac( 'sha256', self::canonical( $data ), self::secret() );
	}

	/**
	 * Verifieer een handtekening.
	 *
	 * @param mixed  $data      Data.
	 * @param string $signature Handtekening.
	 * @return bool
	 */
	public static function verify( $data, $signature ) {
		if ( ! is_string( $signature ) || '' === $signature ) {
			return false;
		}
		return hash_equals( self::sign( $data ), $signature );
	}
}
