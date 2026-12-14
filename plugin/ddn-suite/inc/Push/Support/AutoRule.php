<?php
/**
 * Decide qué publicaciones se notifican solas. Sin llamadas a WordPress.
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Push\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AutoRule {

	public const OFF        = 'off';
	public const ALL        = 'all';
	public const CATEGORIES = 'categories';

	private const EDITION = 'ddn_edition';

	/** Una noticia con fecha más antigua que esto no se anuncia (cargas de archivo). */
	private const MAX_AGE = 86400;

	/**
	 * @param mixed $raw Lo guardado en la base; puede no existir.
	 * @return array{mode:string,categories:list<int>,edition:bool}
	 */
	public static function settings( $raw ): array {
		$raw  = is_array( $raw ) ? $raw : array();
		$mode = in_array( $raw['mode'] ?? '', array( self::ALL, self::CATEGORIES ), true ) ? $raw['mode'] : self::OFF;
		$ids  = array_filter( array_map( 'intval', (array) ( $raw['categories'] ?? array() ) ), static fn ( int $id ): bool => $id > 0 );

		return array(
			'mode'       => $mode,
			'categories' => array_values( array_unique( $ids ) ),
			'edition'    => ! empty( $raw['edition'] ),
		);
	}

	/**
	 * Si hay envío automático para este tipo: la edición impresa va con su
	 * propia casilla, aparte de las noticias.
	 *
	 * @param array{mode:string,categories:list<int>,edition:bool} $settings
	 */
	public static function enabled( array $settings, string $type ): bool {
		return self::EDITION === $type ? $settings['edition'] : 'post' === $type && self::OFF !== $settings['mode'];
	}

	/** Solo al publicarse: editar una noticia ya publicada no la vuelve a anunciar. */
	public static function is_new_publication( string $old_status, string $new_status, string $type, string $password, int $published, int $now ): bool {
		return in_array( $type, array( 'post', self::EDITION ), true )
			&& 'publish' === $new_status
			&& 'publish' !== $old_status
			&& '' === $password
			&& $published >= $now - self::MAX_AGE;
	}

	/**
	 * @param array{mode:string,categories:list<int>,edition:bool} $settings
	 * @param array<int>                              $category_ids De la noticia, con sus secciones padre.
	 */
	public static function matches( array $settings, array $category_ids ): bool {
		if ( self::ALL === $settings['mode'] ) {
			return true;
		}

		return self::CATEGORIES === $settings['mode'] && array() !== array_intersect( $settings['categories'], $category_ids );
	}
}
