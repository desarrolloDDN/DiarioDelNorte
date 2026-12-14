<?php
/**
 * Uso de la app: un renglón por instalación (código anónimo) y otro por cada
 * notificación que alguien abre. No guarda IP, correo ni usuario.
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Push;

use DiarioDelNorte\Suite\Support\Db;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AppStatsRepository {

	public function register(): void {
		add_action( 'ddn_suite_prune_pageviews', array( $this, 'prune' ) );
	}

	public function seen( string $device, string $platform, int $notify ): void {
		global $wpdb;

		$today = current_time( 'Y-m-d' );
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (device, platform, notify, first_seen, last_seen) VALUES (%s, %s, %d, %s, %s)
				 ON DUPLICATE KEY UPDATE platform = VALUES(platform), notify = VALUES(notify), last_seen = VALUES(last_seen)',
				Db::table( Db::APP_DEVICES ),
				$device,
				$platform,
				$notify,
				$today,
				$today
			)
		);
	}

	/** Cada teléfono cuenta una sola vez por envío. */
	public function opened( string $push_id, string $device ): void {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (push_id, device, opened_on) VALUES (%s, %s, %s)',
				Db::table( Db::APP_OPENS ),
				$push_id,
				$device,
				current_time( 'Y-m-d' )
			)
		);
	}

	/** @return array{today:int,week:int,month:int,notify:int,android:int,ios:int,since:string} */
	public function summary(): array {
		global $wpdb;

		$now = (int) current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- hora local del sitio, como las fechas guardadas.
		$day = static fn ( int $back ): string => gmdate( 'Y-m-d', $now - $back * DAY_IN_SECONDS );

		$row = (array) $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(last_seen >= %s), 0) AS today,
					COALESCE(SUM(last_seen >= %s), 0) AS week,
					COALESCE(SUM(last_seen >= %s), 0) AS month,
					COALESCE(SUM(last_seen >= %s AND notify = 1), 0) AS notify,
					COALESCE(SUM(last_seen >= %s AND platform = 'android'), 0) AS android,
					COALESCE(SUM(last_seen >= %s AND platform = 'ios'), 0) AS ios,
					MIN(first_seen) AS since
				 FROM %i",
				$day( 0 ),
				$day( 6 ),
				$day( 29 ),
				$day( 29 ),
				$day( 29 ),
				$day( 29 ),
				Db::table( Db::APP_DEVICES )
			),
			ARRAY_A
		);

		return array(
			'today'   => (int) ( $row['today'] ?? 0 ),
			'week'    => (int) ( $row['week'] ?? 0 ),
			'month'   => (int) ( $row['month'] ?? 0 ),
			'notify'  => (int) ( $row['notify'] ?? 0 ),
			'android' => (int) ( $row['android'] ?? 0 ),
			'ios'     => (int) ( $row['ios'] ?? 0 ),
			'since'   => (string) ( $row['since'] ?? '' ),
		);
	}

	/**
	 * @param string[] $push_ids
	 * @return array<string,int> teléfonos que abrieron cada envío.
	 */
	public function opens( array $push_ids ): array {
		global $wpdb;

		if ( array() === $push_ids ) {
			return array();
		}

		$marks = implode( ',', array_fill( 0, count( $push_ids ), '%s' ) );
		$rows  = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT push_id, COUNT(*) AS total FROM %i WHERE push_id IN ($marks) GROUP BY push_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- $marks son solo %s.
				array_merge( array( Db::table( Db::APP_OPENS ) ), $push_ids )
			),
			ARRAY_A
		);

		return array_map( 'intval', array_column( $rows, 'total', 'push_id' ) );
	}

	public function prune(): void {
		global $wpdb;

		$limit = gmdate( 'Y-m-d', time() - 365 * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE last_seen < %s', Db::table( Db::APP_DEVICES ), $limit ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE opened_on < %s', Db::table( Db::APP_OPENS ), $limit ) );
	}
}
