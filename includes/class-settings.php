<?php
/**
 * Centrale toegang tot plugin-instellingen en gekoppelde accounts.
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI;

defined( 'ABSPATH' ) || exit;

class Settings {

	const OPTION_SETTINGS = 'eci_settings';
	const OPTION_ACCOUNTS = 'eci_accounts';

	/**
	 * Haal alle instellingen op (met defaults).
	 *
	 * @return array
	 */
	public static function all() {
		$defaults = array(
			'google'         => array(
				'client_id'     => '',
				'client_secret' => '',
			),
			'microsoft'      => array(
				'client_id'     => '',
				'client_secret' => '',
				'tenant'        => 'common',
			),
			'email'          => array(
				'from_name'  => get_bloginfo( 'name' ),
				'from_email' => get_option( 'admin_email' ),
			),
			'activecampaign' => array(
				'api_url' => '',
				'api_key' => '',
			),
			'manage_page_id' => 0,
		);

		$stored = get_option( self::OPTION_SETTINGS, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return self::deep_merge( $defaults, $stored );
	}

	/**
	 * Haal een genest instelling op via "groep.key".
	 *
	 * @param string $path    Pad, bv. "google.client_id".
	 * @param mixed  $default Standaardwaarde.
	 * @return mixed
	 */
	public static function get( $path, $default = '' ) {
		$all  = self::all();
		$node = $all;
		foreach ( explode( '.', $path ) as $key ) {
			if ( is_array( $node ) && array_key_exists( $key, $node ) ) {
				$node = $node[ $key ];
			} else {
				return $default;
			}
		}
		return $node;
	}

	/**
	 * Sla de volledige instellingen op.
	 *
	 * @param array $settings Instellingen.
	 */
	public static function save( array $settings ) {
		update_option( self::OPTION_SETTINGS, $settings );
	}

	/* ---------------------------------------------------------------------
	 * Accounts
	 * ------------------------------------------------------------------- */

	/**
	 * Alle gekoppelde accounts (tokens blijven versleuteld).
	 *
	 * @return array
	 */
	public static function accounts() {
		$accounts = get_option( self::OPTION_ACCOUNTS, array() );
		return is_array( $accounts ) ? $accounts : array();
	}

	/**
	 * Eén account ophalen.
	 *
	 * @param string $id Account-ID.
	 * @return array|null
	 */
	public static function account( $id ) {
		$accounts = self::accounts();
		return isset( $accounts[ $id ] ) ? $accounts[ $id ] : null;
	}

	/**
	 * Account opslaan / bijwerken.
	 *
	 * @param string $id      Account-ID.
	 * @param array  $account Accountgegevens.
	 */
	public static function save_account( $id, array $account ) {
		$accounts        = self::accounts();
		$accounts[ $id ] = $account;
		update_option( self::OPTION_ACCOUNTS, $accounts );
	}

	/**
	 * Account verwijderen.
	 *
	 * @param string $id Account-ID.
	 */
	public static function delete_account( $id ) {
		$accounts = self::accounts();
		if ( isset( $accounts[ $id ] ) ) {
			unset( $accounts[ $id ] );
			update_option( self::OPTION_ACCOUNTS, $accounts );
		}
	}

	/**
	 * Accounts als eenvoudige lijst voor selecties (id => label).
	 *
	 * @return array
	 */
	public static function account_options() {
		$options = array();
		foreach ( self::accounts() as $id => $account ) {
			$provider          = isset( $account['provider'] ) ? ucfirst( $account['provider'] ) : '';
			$label             = isset( $account['label'] ) && $account['label'] ? $account['label'] : ( isset( $account['email'] ) ? $account['email'] : $id );
			$options[ $id ]    = sprintf( '%s (%s)', $label, $provider );
		}
		return $options;
	}

	/**
	 * Diepe merge van defaults met opgeslagen waarden.
	 *
	 * @param array $defaults Defaults.
	 * @param array $override Opgeslagen.
	 * @return array
	 */
	private static function deep_merge( array $defaults, array $override ) {
		foreach ( $override as $key => $value ) {
			if ( isset( $defaults[ $key ] ) && is_array( $defaults[ $key ] ) && is_array( $value ) ) {
				$defaults[ $key ] = self::deep_merge( $defaults[ $key ], $value );
			} else {
				$defaults[ $key ] = $value;
			}
		}
		return $defaults;
	}
}
