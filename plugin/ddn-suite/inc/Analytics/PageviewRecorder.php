<?php
/**
 * Poda de los contadores por hora (lecturas e impresiones) que alimentan
 * «Estadísticas» y «Más leídas». El registro lo hace TrackingController.
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Analytics;

use DiarioDelNorte\Suite\Support\Db;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PageviewRecorder {

	public function register(): void {
		add_action( 'ddn_suite_prune_pageviews', array( $this, 'prune' ) );
	}

	/** Borra los cubos de más de 400 días (WP-Cron diario). */
	public function prune(): void {
		global $wpdb;

		foreach ( array( Db::PAGEVIEWS, Db::IMPRESSIONS ) as $table ) {
			$wpdb->query(
				$wpdb->prepare(
					'DELETE FROM %i WHERE bucket < %s',
					Db::table( $table ),
					gmdate( 'Y-m-d H:00:00', time() - 400 * DAY_IN_SECONDS )
				)
			);
		}
	}
}
