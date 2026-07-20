<?php
/**
 * Weergave: accountspagina (koppelen en beheren van agenda's).
 *
 * @var array $accounts  Gekoppelde accounts.
 * @var array $providers Beschikbare providers.
 *
 * @package HelloGekko\ECI\Admin
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap eci-wrap">
	<h1><?php esc_html_e( 'Afspraken — Accounts', 'elementor-calendar-integration' ); ?></h1>

	<h2><?php esc_html_e( 'Nieuw account koppelen', 'elementor-calendar-integration' ); ?></h2>
	<p class="eci-connect-buttons">
		<?php
		foreach ( $providers as $slug => $provider ) :
			$configured = $provider->is_configured();
			$url        = wp_nonce_url( admin_url( 'admin.php?page=eci-accounts&eci_connect=' . $slug ), 'eci_connect' );
			?>
			<a class="button button-primary <?php echo $configured ? '' : 'disabled'; ?>"
				href="<?php echo $configured ? esc_url( $url ) : '#'; ?>"
				<?php echo $configured ? '' : 'aria-disabled="true" onclick="return false;"'; ?>>
				<?php
				printf(
					/* translators: %s: providernaam */
					esc_html__( 'Koppel %s', 'elementor-calendar-integration' ),
					esc_html( $provider->get_label() )
				);
				?>
			</a>
			<?php if ( ! $configured ) : ?>
				<span class="description"><?php esc_html_e( '(configureer eerst client-ID/secret bij Instellingen)', 'elementor-calendar-integration' ); ?></span>
			<?php endif; ?>
		<?php endforeach; ?>
	</p>

	<h2><?php esc_html_e( 'Gekoppelde accounts', 'elementor-calendar-integration' ); ?></h2>

	<?php if ( empty( $accounts ) ) : ?>
		<p><?php esc_html_e( 'Er zijn nog geen accounts gekoppeld.', 'elementor-calendar-integration' ); ?></p>
	<?php else : ?>
		<table class="widefat striped eci-accounts-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Label', 'elementor-calendar-integration' ); ?></th>
					<th><?php esc_html_e( 'Voornaam', 'elementor-calendar-integration' ); ?></th>
					<th><?php esc_html_e( 'Achternaam', 'elementor-calendar-integration' ); ?></th>
					<th><?php esc_html_e( 'Provider', 'elementor-calendar-integration' ); ?></th>
					<th><?php esc_html_e( 'E-mail', 'elementor-calendar-integration' ); ?></th>
					<th><?php esc_html_e( 'Agenda-ID', 'elementor-calendar-integration' ); ?></th>
					<th><?php esc_html_e( 'Element-ID', 'elementor-calendar-integration' ); ?></th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $accounts as $id => $account ) : ?>
					<tr>
						<form method="post">
							<?php wp_nonce_field( 'eci_update_account' ); ?>
							<input type="hidden" name="account_id" value="<?php echo esc_attr( $id ); ?>">
							<td><input type="text" name="label" value="<?php echo esc_attr( $account['label'] ?? '' ); ?>" class="regular-text"></td>
							<td><input type="text" name="first_name" value="<?php echo esc_attr( $account['first_name'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Voornaam', 'elementor-calendar-integration' ); ?>"></td>
							<td><input type="text" name="last_name" value="<?php echo esc_attr( $account['last_name'] ?? '' ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Achternaam', 'elementor-calendar-integration' ); ?>"></td>
							<td><?php echo esc_html( ucfirst( $account['provider'] ?? '' ) ); ?></td>
							<td><?php echo esc_html( $account['email'] ?? '' ); ?></td>
							<td>
								<input type="text" name="calendar_id" value="<?php echo esc_attr( $account['calendar_id'] ?? '' ); ?>" class="regular-text"
									placeholder="<?php echo 'google' === ( $account['provider'] ?? '' ) ? 'primary' : esc_attr__( 'standaardagenda', 'elementor-calendar-integration' ); ?>">
							</td>
							<td><code><?php echo esc_html( $id ); ?></code></td>
							<td class="eci-actions">
								<button type="submit" name="eci_update_account" value="1" class="button"><?php esc_html_e( 'Opslaan', 'elementor-calendar-integration' ); ?></button>
								<a class="button button-link-delete"
									href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=eci-accounts&eci_disconnect=' . rawurlencode( $id ) ), 'eci_disconnect' ) ); ?>"
									onclick="return confirm('<?php echo esc_js( __( 'Dit account ontkoppelen?', 'elementor-calendar-integration' ) ); ?>');">
									<?php esc_html_e( 'Ontkoppel', 'elementor-calendar-integration' ); ?>
								</a>
							</td>
						</form>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description">
			<?php esc_html_e( 'Agenda-ID leeg laten gebruikt de standaardagenda. Voor Google kun je hier een specifiek agenda-adres invullen (bijv. een gedeelde agenda).', 'elementor-calendar-integration' ); ?>
		</p>
		<p class="description">
			<?php esc_html_e( 'Voornaam en achternaam kun je in de widget (agenda-titel en e-mails) gebruiken via de variabelen {{agent_first_name}}, {{agent_last_name}} en {{agent_name}}.', 'elementor-calendar-integration' ); ?>
		</p>
	<?php endif; ?>
</div>
