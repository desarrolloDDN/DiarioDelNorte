<?php
/**
 * Fila de la copia de una campaña (lógica pura, sin WordPress).
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Ads\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CampaignCopy {

	private const NAME_MAX = 191;

	/**
	 * Conserva la configuración (zonas, creatividad, destino, prioridad…).
	 * La copia nace pausada, sin evidencia y, si la original ya terminó,
	 * sin fechas, para que no nazca vencida.
	 *
	 * @param array<string,mixed> $row        Fila original de la tabla.
	 * @param string              $suffix     Texto que se añade al nombre.
	 * @param int                 $now        Marca de tiempo actual.
	 * @param string              $created_at Fecha de creación en UTC.
	 * @return array<string,mixed>
	 */
	public static function row( array $row, string $suffix, int $now, string $created_at ): array {
		unset( $row['id'] );

		$name = (string) ( $row['name'] ?? '' );
		$room = self::NAME_MAX - mb_strlen( $suffix );

		$row['name']         = mb_substr( $name, 0, max( 0, $room ) ) . $suffix;
		$row['active']       = 0;
		$row['evidence_ids'] = '';
		$row['created_at']   = $created_at;

		if ( ! empty( $row['ends_at'] ) && strtotime( (string) $row['ends_at'] . ' UTC' ) < $now ) {
			$row['starts_at'] = null;
			$row['ends_at']   = null;
		}

		return $row;
	}
}
