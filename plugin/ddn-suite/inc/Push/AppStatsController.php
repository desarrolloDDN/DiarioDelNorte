<?php
/**
 * Recibe el aviso diario de la app y el de «abrí esta notificación».
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Push;

use DiarioDelNorte\Suite\Push\Support\AppPing;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AppStatsController {

	public const ROUTE = 'ddn-suite/v1';
	public const PATH  = '/app/ping';

	/** Por minuto y conexión; holgado porque las redes móviles comparten IP. */
	private const MAX_PER_MINUTE = 120;

	public function __construct( private readonly AppStatsRepository $stats ) {}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	public function routes(): void {
		register_rest_route(
			self::ROUTE,
			self::PATH,
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'ping' ),
				// Público a propósito: la app no tiene sesión.
				'permission_callback' => '__return_true',
			)
		);
	}

	public function ping( WP_REST_Request $request ): WP_REST_Response {
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$data  = AppPing::clean( $request->get_param( 'device' ), $request->get_param( 'platform' ), $request->get_param( 'notify' ), $request->get_param( 'open' ) );

		if ( null === $data || ! str_contains( $agent, 'DDNApp' ) || $this->too_many() ) {
			return new WP_REST_Response( null, 204 );
		}

		$this->stats->seen( $data['device'], $data['platform'], $data['notify'] );

		// Solo se cuentan aperturas de envíos que existen.
		if ( '' !== $data['open'] && in_array( $data['open'], array_column( (array) get_option( Sender::HISTORY, array() ), 'id' ), true ) ) {
			$this->stats->opened( $data['open'], $data['device'] );
		}

		return new WP_REST_Response( null, 204 );
	}

	private function too_many(): bool {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'ddn_app_' . substr( wp_hash( $ip . '|' . gmdate( 'YmdHi' ) ), 0, 20 );
		$n   = (int) get_transient( $key ) + 1;
		set_transient( $key, $n, 2 * MINUTE_IN_SECONDS );

		return $n > self::MAX_PER_MINUTE;
	}
}
