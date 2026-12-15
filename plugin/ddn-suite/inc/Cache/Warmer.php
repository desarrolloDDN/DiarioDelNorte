<?php
/**
 * Precalentamiento de la caché de páginas tras publicar.
 *
 * Al publicar o editar una nota el servidor vacía la caché de la portada y
 * de la nota; la primera persona que entra después espera a que WordPress
 * arme la página (1–2 s más que con caché). Unos segundos después de
 * publicar, el sitio pide esas páginas él mismo y esa espera la absorbe el
 * servidor, no el lector.
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Cache;

use DiarioDelNorte\Suite\Cache\Support\WarmUrls;
use DiarioDelNorte\Suite\PrintEdition\EditionPostType;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Warmer {

	public const EVENT = 'ddn_suite_warm_cache';
	public const DELAY = 45;

	public function register(): void {
		add_action( 'transition_post_status', array( $this, 'on_transition' ), 20, 3 );
		add_action( self::EVENT, array( $this, 'warm' ) );
	}

	public function on_transition( string $new_status, string $old_status, WP_Post $post ): void {
		unset( $old_status );
		if ( 'publish' !== $new_status || ! in_array( $post->post_type, array( 'post', EditionPostType::TYPE ), true ) ) {
			return;
		}
		// Mismos argumentos: WordPress no programa dos veces la misma tarea cercana.
		wp_schedule_single_event( time() + self::DELAY, self::EVENT, array( (int) $post->ID ) );
	}

	public function warm( int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
			return;
		}

		$more = array( (string) get_permalink( $post ) );
		if ( EditionPostType::TYPE === $post->post_type ) {
			$more[] = (string) get_post_type_archive_link( EditionPostType::TYPE );
		} else {
			foreach ( array_slice( get_the_category( $post_id ), 0, 2 ) as $term ) {
				$more[] = (string) get_category_link( $term );
			}
		}

		foreach ( WarmUrls::build( home_url( '/' ), $more ) as $url ) {
			wp_remote_get(
				$url,
				array(
					'timeout'     => 15,
					'redirection' => 0,
					'user-agent'  => 'DDN-Cache-Warmup',
				)
			);
		}
	}
}
