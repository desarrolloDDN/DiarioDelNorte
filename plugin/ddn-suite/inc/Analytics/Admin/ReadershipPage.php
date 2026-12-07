<?php
/**
 * Página «Estadísticas» del menú DDN Suite: notas más leídas, autor más
 * leído y lecturas por día, para el rango de fechas elegido.
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Analytics\Admin;

use DateTimeImmutable;
use DiarioDelNorte\Suite\Analytics\Install\CapabilityInstaller;
use DiarioDelNorte\Suite\Analytics\ReadershipRepository;
use DiarioDelNorte\Suite\Analytics\Support\DateRange;
use DiarioDelNorte\Suite\Support\Db;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ReadershipPage {

	public const SLUG = 'ddn-suite-estadisticas';

	private const TOP_POSTS   = 20;
	private const TOP_AUTHORS = 10;
	private const PER_PAGE    = 50;

	public function __construct( private readonly ReadershipRepository $repo ) {}

	public function register_hooks(): void {
		add_filter( 'post_row_actions', array( $this, 'row_action' ), 10, 2 );
	}

	/**
	 * Enlace «Informe de lectura» en el listado de Entradas.
	 *
	 * @param array<string,string> $actions
	 * @return array<string,string>
	 */
	public function row_action( array $actions, \WP_Post $post ): array {
		if ( 'post' === $post->post_type && 'publish' === $post->post_status && current_user_can( CapabilityInstaller::CAP ) ) {
			$actions['ddn_report'] = sprintf( '<a href="%s">%s</a>', esc_url( PostReport::url( $post->ID ) ), esc_html__( 'Informe de lectura', 'ddn-suite' ) );
		}

		return $actions;
	}

	public function render(): void {
		if ( ! current_user_can( CapabilityInstaller::CAP ) ) {
			wp_die( esc_html__( 'Sin permisos suficientes.', 'ddn-suite' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- informe de solo lectura, protegido por capability.
		$report_id = isset( $_GET['ddn_post'] ) ? absint( wp_unslash( $_GET['ddn_post'] ) ) : 0;
		if ( $report_id > 0 ) {
			( new PostReport( $this->repo ) )->render( $report_id );
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filtro de solo lectura de una pantalla ya protegida por capability.
		$raw_from  = isset( $_GET['ddn_from'] ) ? sanitize_text_field( wp_unslash( $_GET['ddn_from'] ) ) : '';
		$raw_to    = isset( $_GET['ddn_to'] ) ? sanitize_text_field( wp_unslash( $_GET['ddn_to'] ) ) : '';
		$author_id = isset( $_GET['ddn_author'] ) ? absint( wp_unslash( $_GET['ddn_author'] ) ) : 0;
		$role      = isset( $_GET['ddn_role'] ) ? sanitize_key( wp_unslash( $_GET['ddn_role'] ) ) : '';
		$scope_raw = isset( $_GET['ddn_scope'] ) ? sanitize_key( wp_unslash( $_GET['ddn_scope'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$today = current_time( 'Y-m-d' );
		$range = DateRange::resolve( $raw_from, $raw_to, $today );
		$from  = $range['from'];
		$to    = $range['to'];

		$roles = $this->repo->roles();
		if ( ! isset( $roles[ $role ] ) ) {
			$role = '';
		}

		$author_names = $this->repo->authors_with_posts( $role );

		// Por defecto el ranking general solo cuenta notas PUBLICADAS en el
		// rango (si no, entran notas viejas que reciben visitas hoy); al ver
		// a un autor se listan todas sus notas. `ddn_scope` lo cambia.
		$scope    = in_array( $scope_raw, array( 'range', 'all' ), true ) ? $scope_raw : ( $author_id > 0 ? 'all' : 'range' );
		$in_range = 'range' === $scope;
		if ( ! isset( $author_names[ $author_id ] ) ) {
			$author_id = 0;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo paginación de lectura.
		$page       = isset( $_GET['ddn_page'] ) ? max( 1, absint( wp_unslash( $_GET['ddn_page'] ) ) ) : 1;
		$post_count = 0;

		$totals = $this->repo->totals( $from, $to, $author_id, $role, $in_range );
		if ( $author_id > 0 ) {
			$listing    = $this->repo->author_posts( $from, $to, $author_id, self::PER_PAGE, $page, $in_range );
			$posts      = $listing['rows'];
			$post_count = $listing['total'];
		} else {
			$posts = $this->repo->top_posts( $from, $to, self::TOP_POSTS, 0, $role, $in_range );
		}
		$authors = $this->repo->top_authors( $from, $to, 1000, $role, $in_range );
		$daily   = $this->repo->daily( $from, $to, $author_id, $role, $in_range );

		$average = $totals['posts'] > 0 ? $totals['views'] / $totals['posts'] : 0;

		$impressions        = $this->repo->totals( $from, $to, $author_id, $role, $in_range, Db::IMPRESSIONS )['views'];
		$author_impressions = array_column( $this->repo->top_authors( $from, $to, 1000, $role, $in_range, Db::IMPRESSIONS ), 'views', 'author_id' );
		$top                = $authors[0] ?? null;

		$rank        = 0;
		$share       = 0.0;
		$published   = 0;
		$author_name = $author_names[ $author_id ] ?? '';
		if ( $author_id > 0 ) {
			foreach ( $authors as $ddn_i => $ddn_row ) {
				if ( $ddn_row['author_id'] === $author_id ) {
					$rank = $ddn_i + 1;
					break;
				}
			}
			$site_views = $this->repo->totals( $from, $to, 0, $role, $in_range )['views'];
			$share      = $site_views > 0 ? $totals['views'] / $site_views * 100 : 0.0;
			$published  = $this->repo->published_count( $from, $to, $author_id );
		}
		?>
		<div class="wrap ddn-stats">
			<h1>
				<?php esc_html_e( 'Estadísticas de lectura', 'ddn-suite' ); ?>
				<?php if ( $author_id > 0 ) : ?>
					<span class="ddn-stats__who">— <?php echo esc_html( $author_name ); ?></span>
				<?php elseif ( '' !== $role ) : ?>
					<span class="ddn-stats__who">— <?php echo esc_html( $roles[ $role ] ); ?></span>
				<?php endif; ?>
			</h1>

			<?php $this->filters( $from, $to, $today, $author_id, $author_names, $role, $roles, $scope ); ?>

			<?php $this->search_box(); ?>

			<?php if ( 0 === $totals['views'] ) : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e( 'Todavía no hay lecturas registradas en ese rango.', 'ddn-suite' ); ?></p></div>
			<?php endif; ?>

			<div class="ddn-stats__cards">
				<div class="ddn-stats__card">
					<span><?php echo esc_html( number_format_i18n( $impressions ) ); ?></span>
					<?php esc_html_e( 'Impresiones', 'ddn-suite' ); ?>
				</div>
				<div class="ddn-stats__card">
					<span><?php echo esc_html( number_format_i18n( $totals['views'] ) ); ?></span>
					<?php esc_html_e( 'Lecturas', 'ddn-suite' ); ?>
				</div>
				<div class="ddn-stats__card">
					<span><?php echo esc_html( number_format_i18n( $totals['posts'] ) ); ?></span>
					<?php esc_html_e( 'Notas leídas', 'ddn-suite' ); ?>
				</div>
				<div class="ddn-stats__card">
					<span><?php echo esc_html( number_format_i18n( $average, 1 ) ); ?></span>
					<?php esc_html_e( 'Lecturas por nota', 'ddn-suite' ); ?>
				</div>
				<?php if ( $author_id > 0 ) : ?>
					<div class="ddn-stats__card">
						<span><?php echo esc_html( number_format_i18n( $published ) ); ?></span>
						<?php esc_html_e( 'Notas publicadas en el período', 'ddn-suite' ); ?>
					</div>
					<div class="ddn-stats__card ddn-stats__card--author">
						<span><?php echo esc_html( $rank > 0 ? '#' . $rank : '—' ); ?></span>
						<?php
						echo esc_html(
							$rank > 0
								/* translators: 1: total de autores con lecturas, 2: porcentaje de las lecturas del sitio. */
								? sprintf( __( 'Puesto de %1$s autores · %2$s%% de las lecturas', 'ddn-suite' ), number_format_i18n( count( $authors ) ), number_format_i18n( $share, 1 ) )
								: __( 'Sin lecturas en el período', 'ddn-suite' )
						);
						?>
					</div>
				<?php else : ?>
					<div class="ddn-stats__card ddn-stats__card--author">
						<span><?php echo esc_html( null !== $top ? $top['name'] : '—' ); ?></span>
						<?php
						echo esc_html(
							null !== $top
								/* translators: %s: número de lecturas del autor. */
								? sprintf( __( 'Autor más leído · %s lecturas', 'ddn-suite' ), number_format_i18n( $top['views'] ) )
								: __( 'Autor más leído', 'ddn-suite' )
						);
						?>
					</div>
				<?php endif; ?>
			</div>

			<?php $this->chart( $from, $to, $daily ); ?>

			<div class="ddn-stats__tables">
				<section>
					<h2>
						<?php
						if ( $author_id > 0 ) {
							/* translators: 1: nombre del autor, 2: cantidad de notas. */
							echo esc_html( sprintf( __( 'Notas de %1$s, de más a menos leídas (%2$s)', 'ddn-suite' ), $author_name, number_format_i18n( $post_count ) ) );
						} else {
							esc_html_e( 'Notas más leídas', 'ddn-suite' );
						}
						?>
					</h2>
					<table class="widefat striped">
						<thead>
							<tr>
								<th class="ddn-stats__num">#</th>
								<th><?php esc_html_e( 'Nota', 'ddn-suite' ); ?></th>
								<th><?php esc_html_e( 'Autor', 'ddn-suite' ); ?></th>
								<th><?php esc_html_e( 'Sección', 'ddn-suite' ); ?></th>
								<th class="ddn-stats__num"><?php esc_html_e( 'Impresiones', 'ddn-suite' ); ?></th>
								<th class="ddn-stats__num"><?php esc_html_e( 'Lecturas', 'ddn-suite' ); ?></th>
								<th></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( array() === $posts ) : ?>
								<tr><td colspan="7"><?php esc_html_e( 'Sin datos.', 'ddn-suite' ); ?></td></tr>
							<?php endif; ?>
							<?php foreach ( $posts as $ddn_i => $ddn_post ) : ?>
								<tr>
									<td class="ddn-stats__num"><?php echo (int) ( ( $page - 1 ) * self::PER_PAGE + $ddn_i + 1 ); ?></td>
									<td>
										<a href="<?php echo esc_url( $ddn_post['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $ddn_post['title'] ); ?></a>
										<br><small><?php echo esc_html( $ddn_post['published'] ); ?></small>
									</td>
									<td><?php echo esc_html( $ddn_post['author'] ); ?></td>
									<td><?php echo esc_html( $ddn_post['category'] ); ?></td>
									<td class="ddn-stats__num"><?php echo esc_html( number_format_i18n( $ddn_post['impressions'] ) ); ?></td>
									<td class="ddn-stats__num"><strong><?php echo esc_html( number_format_i18n( $ddn_post['views'] ) ); ?></strong></td>
									<td><a class="button button-small" href="<?php echo esc_url( PostReport::url( $ddn_post['post_id'] ) ); ?>"><?php esc_html_e( 'Informe', 'ddn-suite' ); ?></a></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<?php if ( $author_id > 0 && $post_count > self::PER_PAGE ) : ?>
						<div class="tablenav"><div class="tablenav-pages">
							<?php
							echo wp_kses_post(
								(string) paginate_links(
									array(
										'base'      => add_query_arg(
											'ddn_page',
											'%#%',
											add_query_arg(
												array(
													'ddn_author' => $author_id,
													'ddn_role'   => $role,
													'ddn_scope'  => $scope,
													'ddn_from' => $from,
													'ddn_to'   => $to,
												),
												admin_url( 'admin.php?page=' . self::SLUG )
											)
										),
										'format'    => '',
										'current'   => $page,
										'total'     => (int) ceil( $post_count / self::PER_PAGE ),
										'prev_text' => '«',
										'next_text' => '»',
									)
								)
							);
							?>
						</div></div>
					<?php endif; ?>
				</section>

				<?php if ( 0 === $author_id ) : ?>
				<section>
					<h2><?php esc_html_e( 'Autores más leídos', 'ddn-suite' ); ?></h2>
					<table class="widefat striped">
						<thead>
							<tr>
								<th class="ddn-stats__num">#</th>
								<th><?php esc_html_e( 'Autor', 'ddn-suite' ); ?></th>
								<th><?php esc_html_e( 'Tipo', 'ddn-suite' ); ?></th>
								<th class="ddn-stats__num"><?php esc_html_e( 'Notas', 'ddn-suite' ); ?></th>
								<th class="ddn-stats__num"><?php esc_html_e( 'Impresiones', 'ddn-suite' ); ?></th>
								<th class="ddn-stats__num"><?php esc_html_e( 'Lecturas', 'ddn-suite' ); ?></th>
								<th class="ddn-stats__num"><?php esc_html_e( 'Por nota', 'ddn-suite' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( array() === $authors ) : ?>
								<tr><td colspan="7"><?php esc_html_e( 'Sin datos.', 'ddn-suite' ); ?></td></tr>
							<?php endif; ?>
							<?php foreach ( array_slice( $authors, 0, self::TOP_AUTHORS ) as $ddn_i => $ddn_author ) : ?>
								<tr>
									<td class="ddn-stats__num"><?php echo (int) $ddn_i + 1; ?></td>
									<td><a href="
									<?php
									echo esc_url(
										add_query_arg(
											array(
												'ddn_author' => $ddn_author['author_id'],
												'ddn_role' => $role,
												'ddn_scope' => $scope,
												'ddn_from' => $from,
												'ddn_to'   => $to,
											),
											admin_url( 'admin.php?page=' . self::SLUG )
										)
									);
									?>
													"><?php echo esc_html( $ddn_author['name'] ); ?></a></td>
									<td><?php echo esc_html( $ddn_author['role'] ); ?></td>
									<td class="ddn-stats__num"><?php echo esc_html( number_format_i18n( $ddn_author['posts'] ) ); ?></td>
									<td class="ddn-stats__num"><?php echo esc_html( number_format_i18n( (int) ( $author_impressions[ $ddn_author['author_id'] ] ?? 0 ) ) ); ?></td>
									<td class="ddn-stats__num"><strong><?php echo esc_html( number_format_i18n( $ddn_author['views'] ) ); ?></strong></td>
									<td class="ddn-stats__num"><?php echo esc_html( number_format_i18n( $ddn_author['posts'] > 0 ? $ddn_author['views'] / $ddn_author['posts'] : 0, 1 ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</section>
				<?php endif; ?>
			</div>

			<?php if ( $author_id > 0 ) : ?>
				<p><a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=post&author=' . $author_id ) ); ?>"><?php esc_html_e( 'Ver todas las notas del autor', 'ddn-suite' ); ?></a></p>
			<?php endif; ?>

			<p class="description">
				<?php if ( $author_id > 0 ) : ?>
					<?php esc_html_e( 'Se listan todas las notas publicadas del autor; las lecturas corresponden al rango de fechas elegido (0 = sin lecturas en ese rango).', 'ddn-suite' ); ?>
					<br>
				<?php endif; ?>
				<?php esc_html_e( 'Lectura: apertura de la nota. Impresión: la nota apareció en la pantalla de un visitante. No incluye al personal de redacción ni robots. Solo notas publicadas. Los datos se guardan 400 días; las impresiones empiezan a contarse desde esta versión.', 'ddn-suite' ); ?>
			</p>
		</div>
		<?php
		$this->styles();
	}

	/** Buscar cualquier noticia por título para generar su informe. */
	private function search_box(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- búsqueda de solo lectura, protegida por capability.
		$term = isset( $_GET['ddn_search'] ) ? sanitize_text_field( wp_unslash( $_GET['ddn_search'] ) ) : '';
		?>
		<form method="get" class="ddn-stats__search">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
			<input type="search" name="ddn_search" value="<?php echo esc_attr( $term ); ?>" placeholder="<?php esc_attr_e( 'Título de la noticia…', 'ddn-suite' ); ?>">
			<?php submit_button( __( 'Buscar noticia para informe', 'ddn-suite' ), 'secondary', '', false ); ?>
		</form>
		<?php
		if ( '' === $term ) {
			return;
		}

		$found = get_posts(
			array(
				's'           => $term,
				'post_type'   => 'post',
				'post_status' => 'publish',
				'numberposts' => 15,
			)
		);
		echo '<ul class="ddn-stats__results">';
		if ( array() === $found ) {
			echo '<li>' . esc_html__( 'No se encontraron noticias.', 'ddn-suite' ) . '</li>';
		}
		foreach ( $found as $post ) {
			printf(
				'<li><a href="%s">%s</a> <small>%s</small></li>',
				esc_url( PostReport::url( $post->ID ) ),
				esc_html( get_the_title( $post ) ),
				esc_html( (string) get_the_date( '', $post ) )
			);
		}
		echo '</ul>';
	}

	/**
	 * @param array<int,string>    $author_names
	 * @param array<string,string> $roles
	 */
	private function filters( string $from, string $to, string $today, int $author_id, array $author_names, string $role, array $roles, string $scope ): void {
		$base    = admin_url( 'admin.php?page=' . self::SLUG );
		$presets = array(
			__( 'Hoy', 'ddn-suite' )      => 1,
			__( '7 días', 'ddn-suite' )   => 7,
			__( '30 días', 'ddn-suite' )  => 30,
			__( '90 días', 'ddn-suite' )  => 90,
			__( '12 meses', 'ddn-suite' ) => 365,
		);
		$end     = new DateTimeImmutable( $today );
		?>
		<div class="ddn-stats__filters">
			<nav class="ddn-stats__presets">
				<?php foreach ( $presets as $ddn_label => $ddn_days ) : ?>
					<?php
					$ddn_start  = $end->modify( '-' . ( $ddn_days - 1 ) . ' days' )->format( 'Y-m-d' );
					$ddn_active = ( $from === $ddn_start && $to === $today );
					$ddn_query  = array(
						'ddn_from'   => $ddn_start,
						'ddn_to'     => $today,
						'ddn_author' => $author_id,
						'ddn_role'   => $role,
						'ddn_scope'  => $scope,
					);
					?>
					<a class="button<?php echo $ddn_active ? ' button-primary' : ''; ?>" href="<?php echo esc_url( add_query_arg( $ddn_query, $base ) ); ?>"><?php echo esc_html( $ddn_label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<form method="get" class="ddn-stats__range">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<label><?php esc_html_e( 'Notas', 'ddn-suite' ); ?>
					<select name="ddn_scope">
						<option value="range" <?php selected( $scope, 'range' ); ?>><?php esc_html_e( 'Publicadas en el rango', 'ddn-suite' ); ?></option>
						<option value="all" <?php selected( $scope, 'all' ); ?>><?php esc_html_e( 'Todas (incluye antiguas)', 'ddn-suite' ); ?></option>
					</select>
				</label>
				<label><?php esc_html_e( 'Tipo de usuario', 'ddn-suite' ); ?>
					<select name="ddn_role">
						<option value=""><?php esc_html_e( 'Todos', 'ddn-suite' ); ?></option>
						<?php foreach ( $roles as $ddn_slug => $ddn_role_name ) : ?>
							<option value="<?php echo esc_attr( $ddn_slug ); ?>" <?php selected( $role, $ddn_slug ); ?>><?php echo esc_html( $ddn_role_name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'Autor', 'ddn-suite' ); ?>
					<select name="ddn_author">
						<option value="0"><?php esc_html_e( 'Todos los autores', 'ddn-suite' ); ?></option>
						<?php foreach ( $author_names as $ddn_id => $ddn_name ) : ?>
							<option value="<?php echo (int) $ddn_id; ?>" <?php selected( $author_id, $ddn_id ); ?>><?php echo esc_html( $ddn_name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'Desde', 'ddn-suite' ); ?> <input type="date" name="ddn_from" value="<?php echo esc_attr( $from ); ?>" max="<?php echo esc_attr( $today ); ?>"></label>
				<label><?php esc_html_e( 'Hasta', 'ddn-suite' ); ?> <input type="date" name="ddn_to" value="<?php echo esc_attr( $to ); ?>" max="<?php echo esc_attr( $today ); ?>"></label>
				<?php submit_button( __( 'Ver', 'ddn-suite' ), 'secondary', '', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * @param array<string,int> $daily
	 */
	private function chart( string $from, string $to, array $daily ): void {
		$day = new DateTimeImmutable( $from );
		$end = new DateTimeImmutable( $to );

		$series = array();
		while ( $day <= $end ) {
			$key            = $day->format( 'Y-m-d' );
			$series[ $key ] = $daily[ $key ] ?? 0;
			$day            = $day->modify( '+1 day' );
		}
		$max = max( 1, (int) max( $series ) );
		?>
		<section class="ddn-stats__chart">
			<h2><?php esc_html_e( 'Lecturas por día', 'ddn-suite' ); ?></h2>
			<div class="ddn-stats__bars" role="img" aria-label="<?php esc_attr_e( 'Gráfico de lecturas por día', 'ddn-suite' ); ?>">
				<?php foreach ( $series as $ddn_day => $ddn_views ) : ?>
					<span
						class="ddn-stats__bar"
						style="height:<?php echo esc_attr( (string) max( 2, (int) round( $ddn_views / $max * 100 ) ) ); ?>%"
						title="<?php echo esc_attr( mysql2date( get_option( 'date_format' ), $ddn_day ) . ': ' . number_format_i18n( $ddn_views ) ); ?>"
					></span>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
	}

	private function styles(): void {
		?>
		<style>
		.ddn-stats__filters{display:flex;flex-wrap:wrap;gap:1rem 2rem;align-items:flex-end;margin:1rem 0 1.25rem}
		.ddn-stats__presets{display:flex;gap:.4rem;flex-wrap:wrap}
		.ddn-stats__range{display:flex;gap:.75rem;align-items:flex-end;flex-wrap:wrap}
		.ddn-stats__range label{display:flex;flex-direction:column;font-size:12px;font-weight:600;gap:.25rem}
		.ddn-stats__cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:1rem;margin:0 0 1.5rem}
		.ddn-stats__card{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:1rem;font-size:12px;color:#646970;text-transform:uppercase;letter-spacing:.03em}
		.ddn-stats__card span{display:block;font-size:26px;font-weight:700;color:#1d2327;text-transform:none;letter-spacing:0;line-height:1.2;margin-bottom:.25rem;overflow-wrap:anywhere}
		.ddn-stats__card--author span{font-size:20px;color:#bf0202}
		.ddn-stats__chart{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:1rem 1.25rem;margin-bottom:1.5rem}
		.ddn-stats__chart h2{margin-top:0}
		.ddn-stats__bars{display:flex;align-items:flex-end;gap:2px;height:140px}
		.ddn-stats__bar{flex:1 1 0;min-width:2px;background:#bf0202;opacity:.85;border-radius:2px 2px 0 0}
		.ddn-stats__bar:hover{opacity:1}
		.ddn-stats__tables{display:grid;grid-template-columns:minmax(0,3fr) minmax(0,2fr);gap:1.5rem;align-items:start;margin-bottom:1rem}
		.ddn-stats__tables h2{margin-top:0}
		.ddn-stats__search{display:flex;gap:.5rem;margin:0 0 1rem;flex-wrap:wrap}
		.ddn-stats__search input[type=search]{min-width:min(26rem,100%)}
		.ddn-stats__results{margin:0 0 1.25rem;padding:.75rem 1rem;background:#fff;border:1px solid #dcdcde}
		.ddn-stats__who{font-weight:400;color:#bf0202}
		.ddn-stats__num{text-align:right;white-space:nowrap}
		@media (max-width:1100px){.ddn-stats__tables{grid-template-columns:1fr}}
		</style>
		<?php
	}
}
