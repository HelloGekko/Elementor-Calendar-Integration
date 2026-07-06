<?php
/**
 * Gedeelde basis voor OAuth-providers: token-opslag, verversen en HTTP-helpers.
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI\Providers;

use HelloGekko\ECI\Encryption;
use HelloGekko\ECI\Settings;

defined( 'ABSPATH' ) || exit;

abstract class Abstract_Provider implements Provider_Interface {

	/**
	 * Endpoint waar tokens worden ververst.
	 *
	 * @return string
	 */
	abstract protected function token_endpoint();

	/**
	 * Extra parameters voor de refresh-token-call.
	 *
	 * @return array
	 */
	abstract protected function refresh_params();

	/**
	 * Client-ID uit de instellingen.
	 *
	 * @return string
	 */
	protected function client_id() {
		return (string) Settings::get( $this->get_slug() . '.client_id', '' );
	}

	/**
	 * Client-secret uit de instellingen.
	 *
	 * @return string
	 */
	protected function client_secret() {
		return (string) Settings::get( $this->get_slug() . '.client_secret', '' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_configured() {
		return '' !== $this->client_id() && '' !== $this->client_secret();
	}

	/**
	 * Zorg voor een geldig access-token; ververs indien nodig.
	 *
	 * @param array $account Accountgegevens (bevat versleutelde tokens).
	 * @return array|\WP_Error Account met (indien vernieuwd) bijgewerkte tokens en
	 *                         een leesbaar 'access_token' toegevoegd onder de sleutel '_access_token'.
	 */
	protected function ensure_access_token( array $account ) {
		$tokens = isset( $account['tokens'] ) ? $account['tokens'] : array();

		$access_token  = isset( $tokens['access_token'] ) ? Encryption::decrypt( $tokens['access_token'] ) : '';
		$refresh_token = isset( $tokens['refresh_token'] ) ? Encryption::decrypt( $tokens['refresh_token'] ) : '';
		$expires_at    = isset( $tokens['expires_at'] ) ? (int) $tokens['expires_at'] : 0;

		// Nog ~2 minuten geldig? Dan hergebruiken.
		if ( $access_token && $expires_at > ( time() + 120 ) ) {
			$account['_access_token'] = $access_token;
			return $account;
		}

		if ( ! $refresh_token ) {
			return new \WP_Error( 'eci_no_refresh_token', __( 'Geen refresh-token beschikbaar. Koppel het account opnieuw.', 'elementor-calendar-integration' ) );
		}

		$body = array_merge(
			array(
				'client_id'     => $this->client_id(),
				'client_secret' => $this->client_secret(),
				'refresh_token' => $refresh_token,
				'grant_type'    => 'refresh_token',
			),
			$this->refresh_params()
		);

		$response = wp_remote_post(
			$this->token_endpoint(),
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
				'body'    => $body,
			)
		);

		$data = $this->parse_json_response( $response );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( empty( $data['access_token'] ) ) {
			return new \WP_Error( 'eci_refresh_failed', __( 'Vernieuwen van het toegangstoken is mislukt.', 'elementor-calendar-integration' ) );
		}

		$expires_in = isset( $data['expires_in'] ) ? (int) $data['expires_in'] : 3600;

		$account['tokens']['access_token'] = Encryption::encrypt( $data['access_token'] );
		$account['tokens']['expires_at']   = time() + $expires_in;
		// Sommige providers geven een nieuw refresh-token terug.
		if ( ! empty( $data['refresh_token'] ) ) {
			$account['tokens']['refresh_token'] = Encryption::encrypt( $data['refresh_token'] );
		}

		// Persisteer de vernieuwde tokens.
		if ( isset( $account['id'] ) ) {
			$stored = Settings::account( $account['id'] );
			if ( $stored ) {
				$stored['tokens'] = $account['tokens'];
				Settings::save_account( $account['id'], $stored );
			}
		}

		$account['_access_token'] = $data['access_token'];
		return $account;
	}

	/**
	 * Bouw een tokens-array uit een token-response.
	 *
	 * @param array $data Token-response.
	 * @return array
	 */
	protected function build_tokens( array $data ) {
		$expires_in = isset( $data['expires_in'] ) ? (int) $data['expires_in'] : 3600;
		$tokens     = array(
			'access_token' => Encryption::encrypt( isset( $data['access_token'] ) ? $data['access_token'] : '' ),
			'expires_at'   => time() + $expires_in,
			'scope'        => isset( $data['scope'] ) ? $data['scope'] : '',
			'token_type'   => isset( $data['token_type'] ) ? $data['token_type'] : 'Bearer',
		);
		if ( ! empty( $data['refresh_token'] ) ) {
			$tokens['refresh_token'] = Encryption::encrypt( $data['refresh_token'] );
		}
		return $tokens;
	}

	/**
	 * Voer een geauthenticeerde JSON-request uit.
	 *
	 * @param string $method       HTTP-methode.
	 * @param string $url          URL.
	 * @param string $access_token Bearer-token.
	 * @param array  $body         Optionele body (wordt JSON).
	 * @return array|\WP_Error Gedecodeerde response.
	 */
	protected function api_request( $method, $url, $access_token, $body = null ) {
		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . $access_token,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			),
		);

		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $args );
		return $this->parse_json_response( $response );
	}

	/**
	 * Decodeer en valideer een HTTP-response.
	 *
	 * @param array|\WP_Error $response Response van wp_remote_*.
	 * @return array|\WP_Error
	 */
	protected function parse_json_response( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		if ( $code >= 200 && $code < 300 ) {
			// 204 No Content e.d.
			return is_array( $data ) ? $data : array();
		}

		$message = '';
		if ( is_array( $data ) ) {
			if ( isset( $data['error']['message'] ) ) {
				$message = $data['error']['message'];
			} elseif ( isset( $data['error_description'] ) ) {
				$message = $data['error_description'];
			} elseif ( isset( $data['error'] ) && is_string( $data['error'] ) ) {
				$message = $data['error'];
			}
		}

		if ( '' === $message ) {
			$message = sprintf(
				/* translators: %d: HTTP-statuscode */
				__( 'API-fout (HTTP %d).', 'elementor-calendar-integration' ),
				$code
			);
		}

		return new \WP_Error( 'eci_api_error', $message, array( 'status' => $code ) );
	}
}
