<?php
/**
 * Weergave: instellingenpagina.
 *
 * @var array  $settings     Huidige instellingen.
 * @var string $redirect_uri Callback-URL voor de providers.
 *
 * @package HelloGekko\ECI\Admin
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap eci-wrap">
	<h1><?php esc_html_e( 'Afspraken — Instellingen', 'elementor-calendar-integration' ); ?></h1>

	<div class="eci-callout">
		<strong><?php esc_html_e( 'Redirect-URI (callback):', 'elementor-calendar-integration' ); ?></strong>
		<code class="eci-code"><?php echo esc_html( $redirect_uri ); ?></code>
		<p class="description">
			<?php esc_html_e( 'Voeg deze exacte URL toe als geautoriseerde redirect-URI in de Google Cloud Console en/of de Azure-app-registratie.', 'elementor-calendar-integration' ); ?>
		</p>
	</div>

	<form method="post" action="options.php">
		<?php settings_fields( 'eci_settings_group' ); ?>

		<h2 class="title"><?php esc_html_e( 'Google Agenda', 'elementor-calendar-integration' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Maak in de Google Cloud Console een OAuth-client (type: webtoepassing) aan en zet de Calendar API aan.', 'elementor-calendar-integration' ); ?>
		</p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="eci-g-id"><?php esc_html_e( 'Client-ID', 'elementor-calendar-integration' ); ?></label></th>
				<td><input name="eci_settings[google][client_id]" id="eci-g-id" type="text" class="regular-text" value="<?php echo esc_attr( $settings['google']['client_id'] ); ?>" autocomplete="off"></td>
			</tr>
			<tr>
				<th scope="row"><label for="eci-g-secret"><?php esc_html_e( 'Client-secret', 'elementor-calendar-integration' ); ?></label></th>
				<td>
					<input name="eci_settings[google][client_secret]" id="eci-g-secret" type="password" class="regular-text" value="<?php echo esc_attr( $settings['google']['client_secret'] ); ?>" autocomplete="off">
				</td>
			</tr>
		</table>

		<h2 class="title"><?php esc_html_e( 'Microsoft / Outlook', 'elementor-calendar-integration' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Registreer een app in Azure (Microsoft Entra ID) met de gedelegeerde rechten: offline_access, User.Read en Calendars.ReadWrite.', 'elementor-calendar-integration' ); ?>
		</p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="eci-m-id"><?php esc_html_e( 'Application (client) ID', 'elementor-calendar-integration' ); ?></label></th>
				<td><input name="eci_settings[microsoft][client_id]" id="eci-m-id" type="text" class="regular-text" value="<?php echo esc_attr( $settings['microsoft']['client_id'] ); ?>" autocomplete="off"></td>
			</tr>
			<tr>
				<th scope="row"><label for="eci-m-secret"><?php esc_html_e( 'Client-secret', 'elementor-calendar-integration' ); ?></label></th>
				<td><input name="eci_settings[microsoft][client_secret]" id="eci-m-secret" type="password" class="regular-text" value="<?php echo esc_attr( $settings['microsoft']['client_secret'] ); ?>" autocomplete="off"></td>
			</tr>
			<tr>
				<th scope="row"><label for="eci-m-tenant"><?php esc_html_e( 'Tenant', 'elementor-calendar-integration' ); ?></label></th>
				<td>
					<input name="eci_settings[microsoft][tenant]" id="eci-m-tenant" type="text" class="regular-text" value="<?php echo esc_attr( $settings['microsoft']['tenant'] ); ?>">
					<p class="description"><?php esc_html_e( 'Gebruik "common" voor alle accounts, "organizations" voor zakelijke accounts, of je specifieke tenant-ID.', 'elementor-calendar-integration' ); ?></p>
				</td>
			</tr>
		</table>

		<h2 class="title"><?php esc_html_e( 'E-mail', 'elementor-calendar-integration' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="eci-from-name"><?php esc_html_e( 'Afzendernaam', 'elementor-calendar-integration' ); ?></label></th>
				<td><input name="eci_settings[email][from_name]" id="eci-from-name" type="text" class="regular-text" value="<?php echo esc_attr( $settings['email']['from_name'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="eci-from-email"><?php esc_html_e( 'Afzender-e-mail', 'elementor-calendar-integration' ); ?></label></th>
				<td><input name="eci_settings[email][from_email]" id="eci-from-email" type="email" class="regular-text" value="<?php echo esc_attr( $settings['email']['from_email'] ); ?>"></td>
			</tr>
		</table>

		<h2 class="title"><?php esc_html_e( 'ActiveCampaign', 'elementor-calendar-integration' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Vul hier je API-gegevens in (Instellingen → Ontwikkelaar in ActiveCampaign). Per widget kies je vervolgens de lijst en tags. De sleutel blijft server-side en komt nooit in de paginabron.', 'elementor-calendar-integration' ); ?>
		</p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="eci-ac-url"><?php esc_html_e( 'API-URL', 'elementor-calendar-integration' ); ?></label></th>
				<td>
					<input name="eci_settings[activecampaign][api_url]" id="eci-ac-url" type="url" class="regular-text" value="<?php echo esc_attr( $settings['activecampaign']['api_url'] ); ?>" placeholder="https://jouwaccount.api-us1.com" autocomplete="off">
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="eci-ac-key"><?php esc_html_e( 'API-sleutel', 'elementor-calendar-integration' ); ?></label></th>
				<td><input name="eci_settings[activecampaign][api_key]" id="eci-ac-key" type="password" class="regular-text" value="<?php echo esc_attr( $settings['activecampaign']['api_key'] ); ?>" autocomplete="off"></td>
			</tr>
		</table>

		<h2 class="title"><?php esc_html_e( 'Beheerpagina', 'elementor-calendar-integration' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="eci-manage-page"><?php esc_html_e( 'Pagina voor annuleren/verzetten', 'elementor-calendar-integration' ); ?></label></th>
				<td>
					<?php
					wp_dropdown_pages(
						array(
							'name'              => 'eci_settings[manage_page_id]',
							'id'                => 'eci-manage-page',
							'selected'          => (int) $settings['manage_page_id'],
							'show_option_none'  => __( '— Homepagina gebruiken —', 'elementor-calendar-integration' ),
							'option_none_value' => 0,
						)
					);
					?>
					<p class="description"><?php esc_html_e( 'Plaats op deze pagina de shortcode [eci_manage] zodat bezoekers hun afspraak kunnen annuleren of verzetten.', 'elementor-calendar-integration' ); ?></p>
				</td>
			</tr>
		</table>

		<?php submit_button(); ?>
	</form>
</div>
