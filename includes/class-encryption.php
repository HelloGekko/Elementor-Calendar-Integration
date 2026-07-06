<?php
/**
 * Versleuteling van gevoelige gegevens (OAuth-tokens) at rest.
 *
 * Gebruikt AES-256-CBC met een sleutel die is afgeleid van een per-site
 * gegenereerde random sleutel gecombineerd met de WordPress salts.
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI;

defined( 'ABSPATH' ) || exit;

class Encryption {

	const OPTION_KEY = 'eci_crypto_key';
	const CIPHER     = 'aes-256-cbc';
	const PREFIX     = 'eci1:'; // Versiemarkering voor toekomstige migraties.

	/**
	 * Zorg dat er een versleutelsleutel bestaat.
	 *
	 * @return string
	 */
	public static function ensure_key() {
		$key = get_option( self::OPTION_KEY );
		if ( ! $key ) {
			$key = base64_encode( self::random_bytes( 32 ) );
			// autoload = no: sleutel niet onnodig in elke pagina-load.
			update_option( self::OPTION_KEY, $key, false );
		}
		return $key;
	}

	/**
	 * Afgeleide binaire sleutel (32 bytes).
	 *
	 * @return string
	 */
	private static function derived_key() {
		$stored = self::ensure_key();
		$salt   = defined( 'AUTH_SALT' ) ? AUTH_SALT : 'eci-fallback-salt';
		return hash( 'sha256', $stored . '|' . $salt, true );
	}

	/**
	 * Versleutel een string. Geeft base64-payload terug.
	 *
	 * @param string $plaintext Klare tekst.
	 * @return string
	 */
	public static function encrypt( $plaintext ) {
		if ( '' === (string) $plaintext ) {
			return '';
		}

		if ( ! function_exists( 'openssl_encrypt' ) ) {
			// Fallback: sla op met markering zodat we bij decrypt weten dat het niet versleuteld is.
			return 'eci0:' . base64_encode( (string) $plaintext );
		}

		$iv     = self::random_bytes( 16 );
		$cipher = openssl_encrypt( (string) $plaintext, self::CIPHER, self::derived_key(), OPENSSL_RAW_DATA, $iv );

		if ( false === $cipher ) {
			return 'eci0:' . base64_encode( (string) $plaintext );
		}

		return self::PREFIX . base64_encode( $iv . $cipher );
	}

	/**
	 * Ontsleutel een eerder versleutelde string.
	 *
	 * @param string $payload Versleutelde payload.
	 * @return string
	 */
	public static function decrypt( $payload ) {
		if ( '' === (string) $payload ) {
			return '';
		}

		if ( 0 === strpos( $payload, 'eci0:' ) ) {
			return base64_decode( substr( $payload, 5 ) );
		}

		if ( 0 !== strpos( $payload, self::PREFIX ) ) {
			// Onbekend/legacy formaat: geef ongewijzigd terug.
			return $payload;
		}

		$raw = base64_decode( substr( $payload, strlen( self::PREFIX ) ) );
		if ( false === $raw || strlen( $raw ) <= 16 ) {
			return '';
		}

		$iv     = substr( $raw, 0, 16 );
		$cipher = substr( $raw, 16 );
		$plain  = openssl_decrypt( $cipher, self::CIPHER, self::derived_key(), OPENSSL_RAW_DATA, $iv );

		return false === $plain ? '' : $plain;
	}

	/**
	 * Genereer cryptografisch veilige random bytes met fallback.
	 *
	 * @param int $length Aantal bytes.
	 * @return string
	 */
	public static function random_bytes( $length ) {
		if ( function_exists( 'random_bytes' ) ) {
			try {
				return random_bytes( $length );
			} catch ( \Exception $e ) {
				// Val terug op onderstaande methode.
			}
		}
		if ( function_exists( 'openssl_random_pseudo_bytes' ) ) {
			return openssl_random_pseudo_bytes( $length );
		}
		return substr( str_shuffle( str_repeat( wp_generate_password( 64, true, true ), 4 ) ), 0, $length );
	}

	/**
	 * Genereer een URL-veilig token.
	 *
	 * @param int $bytes Aantal random bytes.
	 * @return string
	 */
	public static function token( $bytes = 24 ) {
		return rtrim( strtr( base64_encode( self::random_bytes( $bytes ) ), '+/', '-_' ), '=' );
	}
}
