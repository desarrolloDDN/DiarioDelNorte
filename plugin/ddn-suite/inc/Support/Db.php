<?php
/**
 * Envoltura fina sobre $wpdb: nombres de tabla del plugin y helpers de
 * consulta con sentencias preparadas.
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Db {

	public const CAMPAIGNS       = 'ddn_ad_campaigns';
	public const EVENTS          = 'ddn_ad_events';
	public const PAGEVIEWS       = 'ddn_pageviews';
	public const RADIO_PLAYS     = 'ddn_radio_plays';
	public const SAVED_ARTICLES  = 'ddn_saved_articles';
	public const READING_HISTORY = 'ddn_reading_history';
	public const ACTIVITY_LOG    = 'ddn_activity_log';
	public const IMPRESSIONS     = 'ddn_impressions';
	public const APP_DEVICES     = 'ddn_app_devices';
	public const APP_OPENS       = 'ddn_app_opens';

	public static function table( string $name ): string {
		global $wpdb;

		return $wpdb->prefix . $name;
	}

	public static function charset_collate(): string {
		global $wpdb;

		return $wpdb->get_charset_collate();
	}
}
