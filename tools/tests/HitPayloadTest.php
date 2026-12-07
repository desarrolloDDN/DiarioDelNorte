<?php
/**
 * Pruebas de la limpieza de lo que manda el navegador al registrar visitas.
 */

declare(strict_types=1);

use DiarioDelNorte\Suite\Analytics\Support\HitPayload;

ddn_test(
	'HitPayload: solo pasan enteros positivos, sin repetidos',
	static function (): void {
		$r = HitPayload::clean( '15', array( 3, '3', '7', -1, 0, '9abc', 2.5, null, array( 1 ), 7 ) );
		ddn_assert( 15 === $r['read'], 'la nota leída llega como texto numérico' );
		ddn_assert( array( 3, 7 ) === $r['seen'], 'quedan 3 y 7 una sola vez' );
		$r = HitPayload::clean( '1; DROP TABLE x', 'no es una lista' );
		ddn_assert( 0 === $r['read'] && array() === $r['seen'], 'basura: no se registra nada' );
	}
);

ddn_test(
	'HitPayload: una petición no puede inflar sin límite',
	static function (): void {
		$r = HitPayload::clean( null, range( 1, 500 ) );
		ddn_assert( HitPayload::MAX_SEEN === count( $r['seen'] ), 'se corta en el máximo' );
		$r = HitPayload::clean( null, array_fill( 0, 500, 8 ) );
		ddn_assert( array( 8 ) === $r['seen'], 'la misma nota repetida cuenta una vez' );
	}
);
