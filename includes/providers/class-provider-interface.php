<?php
/**
 * Contract waar elke agenda-provider (Google, Microsoft, ...) aan voldoet.
 *
 * De hele plugin praat uitsluitend via deze interface met een provider,
 * zodat nieuwe providers zonder wijzigingen aan de boekings-engine
 * toegevoegd kunnen worden.
 *
 * @package HelloGekko\ECI
 */

namespace HelloGekko\ECI\Providers;

defined( 'ABSPATH' ) || exit;

interface Provider_Interface {

	/**
	 * Machine-naam van de provider (bv. "google").
	 *
	 * @return string
	 */
	public function get_slug();

	/**
	 * Leesbare naam (bv. "Google Agenda").
	 *
	 * @return string
	 */
	public function get_label();

	/**
	 * Is de provider correct geconfigureerd (client id/secret aanwezig)?
	 *
	 * @return bool
	 */
	public function is_configured();

	/**
	 * Bouw de OAuth-autorisatie-URL.
	 *
	 * @param string $state        Anti-CSRF state.
	 * @param string $redirect_uri Callback-URL.
	 * @return string
	 */
	public function get_authorize_url( $state, $redirect_uri );

	/**
	 * Wissel een autorisatiecode in voor tokens en bouw een account-array.
	 *
	 * @param string $code         Autorisatiecode.
	 * @param string $redirect_uri Callback-URL (moet gelijk zijn aan die bij authorize).
	 * @return array|\WP_Error Accountgegevens of fout.
	 */
	public function connect( $code, $redirect_uri );

	/**
	 * Haal bezette periodes op tussen twee momenten (UTC).
	 *
	 * @param array              $account Accountgegevens.
	 * @param \DateTimeImmutable $from    Startgrens (UTC).
	 * @param \DateTimeImmutable $to      Eindgrens (UTC).
	 * @return array|\WP_Error Lijst van array( 'start' => DateTimeImmutable, 'end' => DateTimeImmutable ).
	 */
	public function get_busy( array $account, \DateTimeImmutable $from, \DateTimeImmutable $to );

	/**
	 * Maak een afspraak/event aan in de agenda van het account.
	 *
	 * @param array $account Accountgegevens.
	 * @param array $event   Event-data (title, description, start, end, attendee_name, attendee_email, add_meet).
	 * @return array|\WP_Error array( 'event_id' => string, 'meeting_url' => string ).
	 */
	public function create_event( array $account, array $event );

	/**
	 * Verwijder (annuleer) een event.
	 *
	 * @param array  $account  Accountgegevens.
	 * @param string $event_id Event-ID.
	 * @return true|\WP_Error
	 */
	public function delete_event( array $account, $event_id );
}
