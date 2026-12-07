<?php
/**
 * Informe de lectura de una noticia: impresiones y lecturas totales y por
 * día, listo para imprimir o guardar como PDF. Solo cifras registradas.
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Analytics\Admin;

use DateTimeImmutable;
use DiarioDelNorte\Suite\Analytics\ReadershipRepository;
use DiarioDelNorte\Suite\Analytics\Support\DateRange;
use DiarioDelNorte\Suite\Support\Db;
use WP_Post;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PostReport {

	public function __construct( private readonly ReadershipRepository $repo ) {}

	public static function url( int $post_id ): string {
		return admin_url( 'admin.php?page=' . ReadershipPage::SLUG . '&ddn_post=' . $post_id );
	}

	public function render( int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
			wp_die( esc_html__( 'Noticia no encontrada.', 'ddn-suite' ) );
		}

		$published = (string) get_the_date( 'Y-m-d', $post );
		$today     = current_time( 'Y-m-d' );
		$range     = DateRange::resolve( $published, $today, $today );
		$reads     = $this->repo->post_daily( $post_id, Db::PAGEVIEWS, $range['from'], $range['to'] );
		$views     = $this->repo->post_daily( $post_id, Db::IMPRESSIONS, $range['from'], $range['to'] );

		$total_reads = array_sum( $reads );
		$total_views = array_sum( $views );
		$days        = array_unique( array_merge( array_keys( $reads ), array_keys( $views ) ) );
		rsort( $days );

		$author = get_userdata( (int) $post->post_author );
		$cats   = get_the_category( $post_id );
		$since  = (string) get_option( 'ddn_stats_browser_since', '' );
		$format = (string) get_option( 'date_format' );
		?>
		<div class="wrap ddn-report">
			<p class="ddn-report__toolbar">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . ReadershipPage::SLUG ) ); ?>">&larr; <?php esc_html_e( 'Volver', 'ddn-suite' ); ?></a>
				<button type="button" class="button button-primary" onclick="window.print()"><?php esc_html_e( 'Imprimir / Guardar como PDF', 'ddn-suite' ); ?></button>
			</p>

			<article class="ddn-report__sheet">
				<header class="ddn-report__head">
					<img class="ddn-report__logo" src="<?php echo esc_url( DDN_SUITE_URL . 'assets/img/membrete.png' ); ?>" alt="Sistema Cardenal S.A.S.">
					<h1><?php esc_html_e( 'Informe de lectura de una noticia', 'ddn-suite' ); ?></h1>
				</header>

				<h2><?php echo esc_html( get_the_title( $post ) ); ?></h2>
				<table class="ddn-report__meta">
					<tr><th><?php esc_html_e( 'Autor', 'ddn-suite' ); ?></th><td><?php echo esc_html( $author instanceof WP_User ? $author->display_name : '—' ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Sección', 'ddn-suite' ); ?></th><td><?php echo esc_html( array() !== $cats ? $cats[0]->name : '—' ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Publicada', 'ddn-suite' ); ?></th><td><?php echo esc_html( (string) get_the_date( '', $post ) ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Enlace', 'ddn-suite' ); ?></th><td><?php echo esc_html( (string) get_permalink( $post ) ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Periodo', 'ddn-suite' ); ?></th><td><?php echo esc_html( mysql2date( $format, $range['from'] ) . ' – ' . mysql2date( $format, $range['to'] ) ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Generado', 'ddn-suite' ); ?></th><td><?php echo esc_html( mysql2date( $format, $today ) ); ?></td></tr>
				</table>

				<div class="ddn-report__kpis">
					<div><span><?php echo esc_html( number_format_i18n( $total_views ) ); ?></span><?php esc_html_e( 'Impresiones', 'ddn-suite' ); ?></div>
					<div><span><?php echo esc_html( number_format_i18n( $total_reads ) ); ?></span><?php esc_html_e( 'Lecturas', 'ddn-suite' ); ?></div>
				</div>

				<?php if ( array() !== $days ) : ?>
					<table class="ddn-report__daily">
						<thead><tr><th><?php esc_html_e( 'Día', 'ddn-suite' ); ?></th><th><?php esc_html_e( 'Impresiones', 'ddn-suite' ); ?></th><th><?php esc_html_e( 'Lecturas', 'ddn-suite' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $days as $ddn_day ) : ?>
								<tr>
									<td><?php echo esc_html( mysql2date( $format, $ddn_day ) ); ?></td>
									<td><?php echo esc_html( number_format_i18n( $views[ $ddn_day ] ?? 0 ) ); ?></td>
									<td><?php echo esc_html( number_format_i18n( $reads[ $ddn_day ] ?? 0 ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php else : ?>
					<p><?php esc_html_e( 'Todavía no hay datos registrados para esta noticia.', 'ddn-suite' ); ?></p>
				<?php endif; ?>

				<p class="ddn-report__note">
					<?php esc_html_e( 'Lectura: apertura de la página de la noticia. Impresión: la noticia (titular o tarjeta) apareció en la pantalla de un visitante. No incluye al personal de redacción ni robots.', 'ddn-suite' ); ?>
					<?php
					if ( '' !== $since ) {
						echo ' ';
						echo esc_html(
							sprintf(
								/* translators: %s: fecha. */
								__( 'Las impresiones se registran desde el %s; las lecturas anteriores a esa fecha se contaban en el servidor y pueden estar incompletas.', 'ddn-suite' ),
								mysql2date( $format, $since )
							)
						);
					}
					?>
				</p>
			</article>
		</div>
		<style>
		.ddn-report__toolbar{display:flex;align-items:center;gap:1rem;margin:1rem 0}
		.ddn-report__sheet{background:#fff;border:1px solid #dcdcde;max-width:820px;padding:3rem;color:#1d2327}
		.ddn-report__head{border-bottom:2px solid #bf0202;padding-bottom:1.25rem;margin-bottom:1.5rem}
		.ddn-report__logo{display:block;width:200px;height:auto;margin-bottom:1rem}
		.ddn-report__sheet h1{margin:0;font-size:24px;font-weight:600}
		.ddn-report__meta{border-collapse:collapse;margin-bottom:1.5rem}
		.ddn-report__meta th{text-align:left;padding:4px 1.5rem 4px 0;color:#646970;white-space:nowrap}
		.ddn-report__meta td{padding:4px 0;overflow-wrap:anywhere}
		.ddn-report__kpis{display:flex;gap:1rem;margin:1.5rem 0}
		.ddn-report__kpis div{flex:1;border:1px solid #dcdcde;border-radius:6px;padding:1rem;text-align:center;font-size:12px;color:#646970;text-transform:uppercase}
		.ddn-report__kpis span{display:block;font-size:28px;font-weight:700;color:#1d2327}
		.ddn-report__daily{border-collapse:collapse;width:100%;font-size:13px}
		.ddn-report__daily th,.ddn-report__daily td{border:1px solid #dcdcde;padding:6px 10px;text-align:left}
		.ddn-report__note{margin-top:1.5rem;font-size:12px;color:#646970}
		@media print{
			#adminmenumain,#wpadminbar,#wpfooter,#screen-meta,#screen-meta-links,.ddn-report__toolbar,.update-nag,.notice{display:none!important}
			html.wp-toolbar{padding-top:0!important}
			html,body,#wpwrap,#wpcontent,#wpbody,#wpbody-content,.wrap,.ddn-report{background:#fff!important}
			#wpcontent,#wpbody-content,#wpbody,.wrap{margin:0!important;padding:0!important}
			.ddn-report__sheet{border:0;max-width:none;padding:0}
			@page{margin:1.4cm}
		}
		</style>
		<?php
	}
}
