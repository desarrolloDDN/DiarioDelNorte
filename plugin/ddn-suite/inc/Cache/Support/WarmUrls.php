<?php
/**
 * Qué páginas se «calientan» tras publicar. Lógica pura (sin WordPress).
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Cache\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WarmUrls {

	public const MAX = 6;

	/**
	 * La portada primero (es la que más visitas recibe), luego la nota
	 * publicada y las páginas relacionadas. Solo direcciones del propio
	 * sitio, sin repetidas y con un tope.
	 *
	 * @param string       $home  Portada (https://sitio/).
	 * @param array<mixed> $more  Otras direcciones candidatas.
	 * @return list<string>
	 */
	public static function build( string $home, array $more ): array {
		$host = (string) wp_parse_url( $home, PHP_URL_HOST );
		$out  = array();
		foreach ( array_merge( array( $home ), $more ) as $url ) {
			if ( ! is_string( $url ) || '' === $url || in_array( $url, $out, true ) ) {
				continue;
			}
			$parts = wp_parse_url( $url );
			if ( ! is_array( $parts ) || ! isset( $parts['host'], $parts['scheme'] ) || $parts['host'] !== $host || ! in_array( $parts['scheme'], array( 'http', 'https' ), true ) ) {
				continue;
			}
			$out[] = $url;
			if ( count( $out ) >= self::MAX ) {
				break;
			}
		}
		return $out;
	}
}
