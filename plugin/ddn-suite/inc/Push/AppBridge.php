<?php
/**
 * Adapta el sitio cuando se ve dentro de la app (barra inferior, compartir
 * nativo y suscripción a las notificaciones). El script va en todas las
 * páginas porque el caché las sirve iguales; solo actúa si el navegador es
 * el de la app (lleva «DDNApp» en su identificación).
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Push;

use DiarioDelNorte\Suite\Push\Support\PushMessage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AppBridge {

	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	public function enqueue(): void {
		foreach ( array( 'css', 'js' ) as $type ) {
			$file    = DDN_SUITE_DIR . 'assets/app/app.' . $type;
			$url     = DDN_SUITE_URL . 'assets/app/app.' . $type;
			$version = file_exists( $file ) ? (string) filemtime( $file ) : DDN_SUITE_VERSION;
			if ( 'css' === $type ) {
				wp_enqueue_style( 'ddn-suite-app', $url, array(), $version );
			} else {
				wp_enqueue_script( 'ddn-suite-app', $url, array(), $version, true );
			}
		}

		$account = (string) apply_filters( is_user_logged_in() ? 'ddn/account_url' : 'ddn/login_url', '' );
		wp_localize_script(
			'ddn-suite-app',
			'ddnApp',
			array(
				'topic'   => PushMessage::TOPIC,
				'stats'   => rest_url( AppStatsController::ROUTE . AppStatsController::PATH ),
				'home'    => home_url( '/' ),
				'edition' => home_url( '/edicion-impresa/' ),
				'account' => '' !== $account ? $account : home_url( '/' ),
			)
		);
	}
}
