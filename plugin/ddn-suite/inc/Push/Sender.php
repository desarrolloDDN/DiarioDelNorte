<?php
/**
 * Envía una noticia a la app y lo deja en el historial. Lo usan el envío
 * manual y el automático.
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Push;

use DiarioDelNorte\Suite\Push\Support\PushMessage;
use WP_Error;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Sender {

	public const HISTORY   = 'ddn_push_history';
	public const SENT_META = '_ddn_push_sent';

	public function __construct( private readonly FcmClient $client ) {}

	/**
	 * Título y texto vacíos toman el titular y la bajada de la noticia.
	 *
	 * @return true|WP_Error
	 */
	public function send( WP_Post $post, string $title, string $body, string $by ) {
		$title = '' !== $title ? $title : html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
		$body  = '' !== $body ? $body : html_entity_decode( wp_strip_all_tags( get_the_excerpt( $post ) ), ENT_QUOTES, 'UTF-8' );

		$result = $this->client->send(
			PushMessage::build( $title, $body, (string) get_permalink( $post ), (string) get_the_post_thumbnail_url( $post, 'ddn-card' ) )
		);
		if ( true === $result ) {
			update_post_meta( $post->ID, self::SENT_META, time() );
			$this->record( $post->ID, $title, $by );
		}

		return $result;
	}

	public function record( int $post_id, string $title, string $by ): void {
		$history = (array) get_option( self::HISTORY, array() );
		array_unshift(
			$history,
			array(
				'post_id' => $post_id,
				'title'   => $title,
				'at'      => current_time( 'mysql' ),
				'by'      => $by,
			)
		);
		update_option( self::HISTORY, array_slice( $history, 0, 50 ), false );
	}
}
