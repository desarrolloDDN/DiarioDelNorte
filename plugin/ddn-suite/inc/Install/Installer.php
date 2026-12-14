<?php
/**
 * Creación y versionado del esquema propio del plugin.
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Install;

use DiarioDelNorte\Suite\PrintEdition\EditionPostType;
use DiarioDelNorte\Suite\Support\Db;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Installer {

	private const OPTION     = 'ddn_suite_db_version';
	private const DB_VERSION = '11';

	/** Hook de activación del plugin. */
	public static function activate(): void {
		self::migrate();
		// La regla de reescritura de /ddn-anuncio/clic/{id} ya se registró
		// en el hook `init` de esta misma petición (ver ClickController).
		flush_rewrite_rules();
	}

	/**
	 * Se ejecuta también en `init` por si el plugin se actualizó vía zip
	 * (o se volvió a subir sin pasar por el hook de activación, que es lo
	 * que hacen algunos gestores de plugins al reinstalar).
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::OPTION ) !== self::DB_VERSION ) {
			self::migrate();
		}

		// No depende de si la versión cambió: cada carga comprueba si la
		// regla de /edicion-impresa/{fecha}/ sigue en las reglas de
		// reescritura guardadas, y solo si falta se refresca (una vez
		// registrado el CPT en `init`). Así, reinstalar el plugin con el
		// mismo zip —lo que antes dejaba la edición impresa en 404 hasta
		// entrar a Ajustes → Enlaces permanentes a mano— se autocorrige
		// solo, sin flushear en cada petición (caro) ni depender de un
		// número de versión que reinstalar no cambia.
		add_action( 'wp_loaded', array( self::class, 'maybe_flush_rewrite_rules' ), 99 );
	}

	/** Refresca las reglas de reescritura solo si de verdad falta la de la edición. */
	public static function maybe_flush_rewrite_rules(): void {
		$rules = get_option( 'rewrite_rules' );
		if ( is_array( $rules ) && isset( $rules[ EditionPostType::RULE_PATTERN ] ) ) {
			return;
		}

		flush_rewrite_rules();
	}

	private static function migrate(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset         = Db::charset_collate();
		$campaigns       = Db::table( Db::CAMPAIGNS );
		$events          = Db::table( Db::EVENTS );
		$pageviews       = Db::table( Db::PAGEVIEWS );
		$radio_plays     = Db::table( Db::RADIO_PLAYS );
		$saved_articles  = Db::table( Db::SAVED_ARTICLES );
		$reading_history = Db::table( Db::READING_HISTORY );
		$activity_log    = Db::table( Db::ACTIVITY_LOG );
		$impressions     = Db::table( Db::IMPRESSIONS );
		$app_devices     = Db::table( Db::APP_DEVICES );
		$app_opens       = Db::table( Db::APP_OPENS );

		dbDelta(
			"CREATE TABLE {$campaigns} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				name VARCHAR(191) NOT NULL,
				advertiser VARCHAR(191) NOT NULL DEFAULT '',
				zone VARCHAR(40) NOT NULL DEFAULT '',
				zones TEXT NOT NULL DEFAULT '',
				type VARCHAR(20) NOT NULL DEFAULT 'image',
				active TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
				priority SMALLINT NOT NULL DEFAULT 10,
				weight SMALLINT UNSIGNED NOT NULL DEFAULT 1,
				category_slugs TEXT NOT NULL DEFAULT '',
				creative LONGTEXT NOT NULL,
				target_url TEXT NOT NULL,
				adsense_client VARCHAR(64) NOT NULL DEFAULT '',
				adsense_slot VARCHAR(64) NOT NULL DEFAULT '',
				evidence_ids TEXT NOT NULL DEFAULT '',
				starts_at DATETIME NULL DEFAULT NULL,
				ends_at DATETIME NULL DEFAULT NULL,
				created_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				KEY zone_active (zone, active),
				KEY priority (priority)
			) {$charset};"
		);

		// v6: la zona única `zone` pasa a la lista `zones`; se copia el
		// valor anterior de las campañas que ya existían.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "UPDATE {$campaigns} SET zones = zone WHERE zones = '' AND zone <> ''" );

		dbDelta(
			"CREATE TABLE {$events} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				campaign_id BIGINT UNSIGNED NOT NULL,
				kind VARCHAR(12) NOT NULL,
				event_day DATE NOT NULL,
				hits INT UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY campaign_kind_day (campaign_id, kind, event_day)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$pageviews} (
				post_id BIGINT UNSIGNED NOT NULL,
				bucket DATETIME NOT NULL,
				hits INT UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY  (post_id, bucket),
				KEY bucket (bucket)
			) {$charset};"
		);

		// v7: escuchas de la radio por día y emisora (arranques + segundos).
		dbDelta(
			"CREATE TABLE {$radio_plays} (
				play_day DATE NOT NULL,
				station SMALLINT UNSIGNED NOT NULL,
				starts INT UNSIGNED NOT NULL DEFAULT 0,
				seconds BIGINT UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY  (play_day, station),
				KEY play_day (play_day)
			) {$charset};"
		);

		if ( ! wp_next_scheduled( 'ddn_suite_prune_pageviews' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'ddn_suite_prune_pageviews' );
		}

		// v8: artículos guardados e historial de lectura por suscriptor.
		dbDelta(
			"CREATE TABLE {$saved_articles} (
				user_id BIGINT UNSIGNED NOT NULL,
				post_id BIGINT UNSIGNED NOT NULL,
				saved_at DATETIME NOT NULL,
				PRIMARY KEY  (user_id, post_id),
				KEY user_saved (user_id, saved_at)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$reading_history} (
				user_id BIGINT UNSIGNED NOT NULL,
				post_id BIGINT UNSIGNED NOT NULL,
				read_at DATETIME NOT NULL,
				PRIMARY KEY  (user_id, post_id),
				KEY user_read (user_id, read_at)
			) {$charset};"
		);

		// v9: bitácora de eventos clave (inicios de sesión, publicaciones,
		// altas/bajas/cambios de rol de usuarios) para el panel «Actividad».
		dbDelta(
			"CREATE TABLE {$activity_log} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				event_type VARCHAR(40) NOT NULL,
				user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				user_login VARCHAR(60) NOT NULL DEFAULT '',
				user_role VARCHAR(60) NOT NULL DEFAULT '',
				object_type VARCHAR(20) NOT NULL DEFAULT '',
				object_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				object_label VARCHAR(191) NOT NULL DEFAULT '',
				ip VARCHAR(45) NOT NULL DEFAULT '',
				created_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				KEY event_created (event_type, created_at),
				KEY user_created (user_id, created_at)
			) {$charset};"
		);

		if ( ! wp_next_scheduled( 'ddn_suite_prune_activity_log' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'ddn_suite_prune_activity_log' );
		}

		// v10: impresiones por nota y hora; las lecturas pasan a registrarse
		// desde el navegador. Se anota desde cuándo, para los informes.
		dbDelta(
			"CREATE TABLE {$impressions} (
				post_id BIGINT UNSIGNED NOT NULL,
				bucket DATETIME NOT NULL,
				hits INT UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY  (post_id, bucket),
				KEY bucket (bucket)
			) {$charset};"
		);
		add_option( 'ddn_stats_browser_since', current_time( 'Y-m-d' ), '', false );

		// v11: uso de la app móvil (instalaciones activas y aperturas de avisos).
		dbDelta(
			"CREATE TABLE {$app_devices} (
				device CHAR(64) NOT NULL,
				platform VARCHAR(10) NOT NULL DEFAULT '',
				notify TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
				first_seen DATE NOT NULL,
				last_seen DATE NOT NULL,
				PRIMARY KEY  (device),
				KEY last_seen (last_seen)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$app_opens} (
				push_id CHAR(12) NOT NULL,
				device CHAR(64) NOT NULL,
				opened_on DATE NOT NULL,
				PRIMARY KEY  (push_id, device),
				KEY opened_on (opened_on)
			) {$charset};"
		);

		update_option( self::OPTION, self::DB_VERSION, false );
	}
}
