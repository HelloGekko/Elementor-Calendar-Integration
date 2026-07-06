<?php
/**
 * Weergave: boekingenoverzicht.
 *
 * @var array  $bookings    Boekingen.
 * @var int    $total       Totaal aantal.
 * @var int    $total_pages Aantal pagina's.
 * @var int    $paged       Huidige pagina.
 * @var string $status      Statusfilter.
 * @var string $search      Zoekterm.
 *
 * @package HelloGekko\ECI\Admin
 */

defined( 'ABSPATH' ) || exit;

use HelloGekko\ECI\Formatter;

$export_url = wp_nonce_url( admin_url( 'admin.php?page=eci-bookings&eci_export=csv' ), 'eci_export' );
?>
<div class="wrap eci-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Boekingen', 'elementor-calendar-integration' ); ?></h1>
	<a href="<?php echo esc_url( $export_url ); ?>" class="page-title-action"><?php esc_html_e( 'Exporteer CSV', 'elementor-calendar-integration' ); ?></a>
	<hr class="wp-header-end">

	<form method="get">
		<input type="hidden" name="page" value="eci-bookings">
		<p class="search-box">
			<label class="screen-reader-text" for="eci-search"><?php esc_html_e( 'Zoek boekingen', 'elementor-calendar-integration' ); ?></label>
			<select name="status">
				<option value=""><?php esc_html_e( 'Alle statussen', 'elementor-calendar-integration' ); ?></option>
				<option value="confirmed" <?php selected( $status, 'confirmed' ); ?>><?php esc_html_e( 'Bevestigd', 'elementor-calendar-integration' ); ?></option>
				<option value="cancelled" <?php selected( $status, 'cancelled' ); ?>><?php esc_html_e( 'Geannuleerd', 'elementor-calendar-integration' ); ?></option>
			</select>
			<input type="search" id="eci-search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Naam, e-mail of dienst', 'elementor-calendar-integration' ); ?>">
			<?php submit_button( __( 'Filter', 'elementor-calendar-integration' ), '', '', false ); ?>
		</p>
	</form>

	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Wanneer', 'elementor-calendar-integration' ); ?></th>
				<th><?php esc_html_e( 'Dienst', 'elementor-calendar-integration' ); ?></th>
				<th><?php esc_html_e( 'Klant', 'elementor-calendar-integration' ); ?></th>
				<th><?php esc_html_e( 'Provider', 'elementor-calendar-integration' ); ?></th>
				<th><?php esc_html_e( 'Status', 'elementor-calendar-integration' ); ?></th>
				<th><?php esc_html_e( 'Online', 'elementor-calendar-integration' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $bookings ) ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'Geen boekingen gevonden.', 'elementor-calendar-integration' ); ?></td></tr>
			<?php else : ?>
				<?php foreach ( $bookings as $b ) : ?>
					<tr>
						<td><?php echo esc_html( Formatter::human_range( $b['start_utc'], $b['end_utc'] ) ); ?></td>
						<td><?php echo esc_html( $b['service_title'] ); ?></td>
						<td>
							<strong><?php echo esc_html( $b['customer_name'] ); ?></strong><br>
							<a href="mailto:<?php echo esc_attr( $b['customer_email'] ); ?>"><?php echo esc_html( $b['customer_email'] ); ?></a>
							<?php if ( $b['customer_phone'] ) : ?><br><?php echo esc_html( $b['customer_phone'] ); ?><?php endif; ?>
						</td>
						<td><?php echo esc_html( ucfirst( $b['provider'] ) ); ?></td>
						<td>
							<?php if ( 'cancelled' === $b['status'] ) : ?>
								<span class="eci-badge eci-badge--cancelled"><?php esc_html_e( 'Geannuleerd', 'elementor-calendar-integration' ); ?></span>
							<?php else : ?>
								<span class="eci-badge eci-badge--confirmed"><?php esc_html_e( 'Bevestigd', 'elementor-calendar-integration' ); ?></span>
							<?php endif; ?>
						</td>
						<td>
							<?php if ( $b['meeting_url'] ) : ?>
								<a href="<?php echo esc_url( $b['meeting_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Link', 'elementor-calendar-integration' ); ?></a>
							<?php else : ?>&mdash;<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>

	<?php if ( $total_pages > 1 ) : ?>
		<div class="tablenav bottom">
			<div class="tablenav-pages">
				<?php
				echo wp_kses_post(
					paginate_links(
						array(
							'base'      => add_query_arg( 'paged', '%#%' ),
							'format'    => '',
							'current'   => $paged,
							'total'     => $total_pages,
							'prev_text' => '‹',
							'next_text' => '›',
						)
					)
				);
				?>
			</div>
		</div>
	<?php endif; ?>
</div>
