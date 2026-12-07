<?php
/**
 * Registra lecturas e impresiones desde el navegador del lector. Se hace
 * así, y no al generar la página en el servidor, porque el sitio sirve las
 * páginas desde caché y esas visitas nunca llegarían a PHP.
 *
 * - Lectura: se abre la página de la nota.
 * - Impresión: la nota (su titular o tarjeta) aparece en la pantalla.
 *
 * No guarda IP ni identifica a nadie: solo contadores por nota y hora. Al
 * personal de redacción no se le carga el script; los robots se descartan.
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Analytics;

use DiarioDelNorte\Suite\Analytics\Support\HitPayload;
use DiarioDelNorte\Suite\Support\Db;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TrackingController {

	/** Peticiones por minuto y conexión antes de ignorarlas (frena abusos). */
	private const MAX_PER_MINUTE = 120;

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	public function routes(): void {
		register_rest_route(
			'ddn-suite/v1',
			'/stats/hit',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'hit' ),
				// Público a propósito: los lectores no tienen sesión y las
				// páginas cacheadas no pueden llevar un nonce vigente.
				'permission_callback' => '__return_true',
			)
		);
	}

	public function enqueue(): void {
		if ( is_admin() || is_preview() || ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) ) {
			return;
		}

		$js = DDN_SUITE_DIR . 'assets/analytics/track.js';
		wp_enqueue_script(
			'ddn-suite-stats',
			DDN_SUITE_URL . 'assets/analytics/track.js',
			array(),
			file_exists( $js ) ? (string) filemtime( $js ) : DDN_SUITE_VERSION,
			true
		);
		wp_localize_script(
			'ddn-suite-stats',
			'ddnStats',
			array(
				'url'    => rest_url( 'ddn-suite/v1/stats/hit' ),
				'postId' => is_singular( 'post' ) ? (string) get_queried_object_id() : '',
			)
		);
	}

	public function hit( WP_REST_Request $request ): WP_REST_Response {
		if ( $this->looks_like_bot() || $this->too_many() ) {
			return new WP_REST_Response( null, 204 );
		}

		$data = HitPayload::clean( $request->get_param( 'read' ), $request->get_param( 'seen' ) );

		if ( $data['read'] > 0 ) {
			$this->add( Db::PAGEVIEWS, $this->published( array( $data['read'] ) ) );
		}
		$this->add( Db::IMPRESSIONS, $this->published( $data['seen'] ) );

		return new WP_REST_Response( null, 204 );
	}

	/**
	 * @param int[] $ids
	 * @return int[] solo las que son notas publicadas.
	 */
	private function published( array $ids ): array {
		return array_values(
			array_filter(
				$ids,
				static fn ( int $id ): bool => 'post' === get_post_type( $id ) && 'publish' === get_post_status( $id )
			)
		);
	}

	/** @param int[] $ids */
	private function add( string $table, array $ids ): void {
		global $wpdb;

		foreach ( $ids as $id ) {
			$wpdb->query(
				$wpdb->prepare(
					'INSERT INTO %i (post_id, bucket, hits) VALUES (%d, %s, 1)
					 ON DUPLICATE KEY UPDATE hits = hits + 1',
					Db::table( $table ),
					$id,
					current_time( 'Y-m-d H:00:00' )
				)
			);
		}
	}

	private function too_many(): bool {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'ddn_hit_' . substr( wp_hash( $ip . '|' . gmdate( 'YmdHi' ) ), 0, 20 );
		$n   = (int) get_transient( $key ) + 1;
		set_transient( $key, $n, 2 * MINUTE_IN_SECONDS );

		return $n > self::MAX_PER_MINUTE;
	}

	/** Robots de búsqueda y de monitoreo. */
	private function looks_like_bot(): bool {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : '';

		foreach ( array( 'bot', 'crawl', 'spider', 'slurp', 'monitor', 'headless' ) as $needle ) {
			if ( str_contains( $ua, $needle ) ) {
				return true;
			}
		}

		return false;
	}
}
