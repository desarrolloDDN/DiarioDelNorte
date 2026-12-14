<?php
/**
 * Limpia el aviso que manda la app (es un punto de entrada público). Sin
 * llamadas a WordPress.
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Push\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AppPing {

	/**
	 * @param mixed $device   Código aleatorio que la app se inventa al instalarse.
	 * @param mixed $platform «android» o «ios».
	 * @param mixed $notify   Si tiene los avisos permitidos.
	 * @param mixed $open     Envío que se acaba de abrir (o nada).
	 * @return array{device:string,platform:string,notify:int,open:string}|null Null si no es válido.
	 */
	public static function clean( $device, $platform, $notify, $open ): ?array {
		if ( ! is_string( $device ) || 1 !== preg_match( '/^[a-f0-9]{32}$/D', $device ) || ! in_array( $platform, array( 'android', 'ios' ), true ) ) {
			return null;
		}

		return array(
			// Se guarda la huella, no el código.
			'device'   => hash( 'sha256', $device ),
			'platform' => $platform,
			'notify'   => in_array( $notify, array( 1, '1', true ), true ) ? 1 : 0,
			'open'     => is_string( $open ) && self::is_push_id( $open ) ? $open : '',
		);
	}

	public static function is_push_id( string $id ): bool {
		return 1 === preg_match( '/^[a-f0-9]{12}$/D', $id );
	}
}
