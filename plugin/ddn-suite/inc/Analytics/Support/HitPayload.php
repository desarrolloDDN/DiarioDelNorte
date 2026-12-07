<?php
/**
 * Limpia lo que llega del navegador al registrar lecturas e impresiones:
 * es un punto de entrada público, así que solo pasan enteros positivos,
 * sin repetidos y con un tope por petición. Sin llamadas a WordPress.
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Analytics\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HitPayload {

	/** Máximo de notas con impresión que se aceptan en una sola petición. */
	public const MAX_SEEN = 60;

	/**
	 * @param mixed $read ID de la nota abierta (o nada).
	 * @param mixed $seen Lista de IDs mostrados en pantalla.
	 * @return array{read:int,seen:int[]}
	 */
	public static function clean( $read, $seen ): array {
		$ids = array();
		foreach ( is_array( $seen ) ? $seen : array() as $value ) {
			$id = self::id( $value );
			if ( $id > 0 ) {
				$ids[ $id ] = $id;
			}
			if ( count( $ids ) >= self::MAX_SEEN ) {
				break;
			}
		}

		return array(
			'read' => self::id( $read ),
			'seen' => array_values( $ids ),
		);
	}

	/** @param mixed $value */
	private static function id( $value ): int {
		if ( is_int( $value ) ) {
			return max( 0, $value );
		}

		return is_string( $value ) && ctype_digit( $value ) ? (int) $value : 0;
	}
}
