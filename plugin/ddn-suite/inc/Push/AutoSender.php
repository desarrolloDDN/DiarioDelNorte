<?php
/**
 * Envío automático al publicar. No envía en el momento: programa la tarea
 * unos minutos después, cuando ya están guardadas la imagen y la sección, y
 * así hay margen para despublicar un error.
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Push;

use DiarioDelNorte\Suite\Push\Support\AutoRule;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AutoSender {

	public const OPTION = 'ddn_push_auto';
	public const EVENT  = 'ddn_push_auto_send';
	public const DELAY  = 120;

	private const SKIP_META = '_ddn_push_skip';
	private const NONCE     = 'ddn_push_skip';

	public function __construct( private readonly Sender $sender ) {}

	public function register(): void {
		add_action( 'transition_post_status', array( $this, 'on_transition' ), 10, 3 );
		add_action( self::EVENT, array( $this, 'send' ) );
		add_action( 'add_meta_boxes_post', array( $this, 'meta_box' ) );
		add_action( 'save_post_post', array( $this, 'save_box' ) );
	}

	public function on_transition( string $new_status, string $old_status, WP_Post $post ): void {
		if ( defined( 'WP_IMPORTING' ) || AutoRule::OFF === $this->settings()['mode'] ) {
			return;
		}

		$published = (int) get_post_time( 'U', true, $post );
		if ( ! AutoRule::is_new_publication( $old_status, $new_status, $post->post_type, $post->post_password, $published, time() ) ) {
			return;
		}

		if ( ! wp_next_scheduled( self::EVENT, array( $post->ID ) ) ) {
			wp_schedule_single_event( time() + self::DELAY, self::EVENT, array( $post->ID ) );
		}
	}

	/** Se vuelve a comprobar todo: en esos minutos la noticia pudo cambiar. */
	public function send( int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || 'post' !== $post->post_type || 'publish' !== $post->post_status
			|| '' !== $post->post_password || get_post_meta( $post_id, self::SKIP_META, true ) ) {
			return;
		}

		$categories = array_map( 'intval', (array) wp_get_post_categories( $post_id ) );
		foreach ( $categories as $category ) {
			$categories = array_merge( $categories, get_ancestors( $category, 'category' ) );
		}
		if ( ! AutoRule::matches( $this->settings(), $categories ) ) {
			return;
		}

		// Reserva antes de enviar: una noticia nunca sale dos veces sola.
		if ( ! add_post_meta( $post_id, Sender::SENT_META, time(), true ) ) {
			return;
		}

		$result = $this->sender->send( $post, '', '', __( 'Automático', 'ddn-suite' ) );
		if ( is_wp_error( $result ) ) {
			delete_post_meta( $post_id, Sender::SENT_META );
			$this->sender->record(
				$post_id,
				/* translators: %s: motivo del fallo. */
				sprintf( __( 'No se envió: %s', 'ddn-suite' ), $result->get_error_message() ),
				__( 'Automático', 'ddn-suite' )
			);
		}
	}

	public function meta_box(): void {
		if ( AutoRule::OFF === $this->settings()['mode'] ) {
			return;
		}

		add_meta_box(
			'ddn-push',
			__( 'App móvil', 'ddn-suite' ),
			function ( WP_Post $post ): void {
				wp_nonce_field( self::NONCE, self::NONCE );
				printf(
					'<label><input type="checkbox" name="ddn_push_skip" value="1" %s> %s</label>',
					checked( (bool) get_post_meta( $post->ID, self::SKIP_META, true ), true, false ),
					esc_html__( 'No enviar notificación de esta noticia', 'ddn-suite' )
				);
			},
			'post',
			'side'
		);
	}

	public function save_box( int $post_id ): void {
		$nonce = isset( $_POST[ self::NONCE ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( empty( $_POST['ddn_push_skip'] ) ) {
			delete_post_meta( $post_id, self::SKIP_META );
		} else {
			update_post_meta( $post_id, self::SKIP_META, 1 );
		}
	}

	/** @return array{mode:string,categories:list<int>} */
	private function settings(): array {
		return AutoRule::settings( get_option( self::OPTION ) );
	}
}
