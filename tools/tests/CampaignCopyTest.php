<?php
/**
 * Pruebas de la copia de campañas.
 */

declare(strict_types=1);

use DiarioDelNorte\Suite\Ads\Support\CampaignCopy;

ddn_test(
	'CampaignCopy: copia pausada, sin id ni evidencia, fechas vencidas fuera',
	static function (): void {
		$now = strtotime( '2026-06-15 12:00:00 UTC' );
		$row = array(
			'id'           => '7',
			'name'         => 'Oferta',
			'active'       => '1',
			'priority'     => '10',
			'evidence_ids' => '3,4',
			'created_at'   => '2026-01-01 00:00:00',
			'starts_at'    => '2026-06-01 00:00:00',
			'ends_at'      => '2026-07-01 00:00:00',
		);

		$copy = CampaignCopy::row( $row, ' (copia)', $now, '2026-06-15 12:00:00' );
		ddn_assert( ! isset( $copy['id'] ), 'no arrastra el id' );
		ddn_assert( 'Oferta (copia)' === $copy['name'], 'nombre marcado como copia' );
		ddn_assert( 0 === $copy['active'], 'nace pausada' );
		ddn_assert( '' === $copy['evidence_ids'], 'sin evidencia' );
		ddn_assert( '10' === $copy['priority'], 'conserva la configuración' );
		ddn_assert( '2026-07-01 00:00:00' === $copy['ends_at'], 'conserva fechas vigentes' );

		$row['ends_at'] = '2026-06-10 00:00:00';
		$row['name']    = str_repeat( 'ñ', 191 );
		$copy           = CampaignCopy::row( $row, ' (copia)', $now, '2026-06-15 12:00:00' );
		ddn_assert( null === $copy['starts_at'] && null === $copy['ends_at'], 'no nace vencida' );
		ddn_assert( 191 === mb_strlen( $copy['name'] ), 'el nombre cabe en la columna' );
	}
);
