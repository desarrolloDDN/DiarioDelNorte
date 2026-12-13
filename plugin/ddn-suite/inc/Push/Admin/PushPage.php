<?php
/**
 * Página «Notificaciones» del menú DDN Suite: enviar una noticia a la app,
 * ver el historial y guardar la clave de Firebase.
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Push\Admin;

use DiarioDelNorte\Suite\Calendar\Admin\CalendarPage;
use DiarioDelNorte\Suite\Push\FcmClient;
use DiarioDelNorte\Suite\Push\Install\CapabilityInstaller;
use DiarioDelNorte\Suite\Push\Support\PushMessage;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PushPage {

	public const SLUG = 'ddn-suite-notificaciones';

	private const ACTION_SEND = 'ddn_push_send';
	private const ACTION_KEY  = 'ddn_push_key';
	private const NONCE       = 'ddn_push';
	private const HISTORY     = 'ddn_push_history';

	public function __construct( private readonly FcmClient $client ) {}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 20 );
		add_action( 'admin_post_' . self::ACTION_SEND, array( $this, 'handle_send' ) );
		add_action( 'admin_post_' . self::ACTION_KEY, array( $this, 'handle_key' ) );
		add_filter( 'post_row_actions', array( $this, 'row_action' ), 10, 2 );
	}

	public function menu(): void {
		add_submenu_page(
			CalendarPage::SLUG,
			__( 'Notificaciones de la app', 'ddn-suite' ),
			__( 'Notificaciones', 'ddn-suite' ),
			CapabilityInstaller::CAP,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * @param array<string,string> $actions
	 * @return array<string,string>
	 */
	public function row_action( array $actions, WP_Post $post ): array {
		if ( 'post' === $post->post_type && 'publish' === $post->post_status && current_user_can( CapabilityInstaller::CAP ) ) {
			$actions['ddn_push'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&ddn_post=' . $post->ID ) ),
				esc_html__( 'Notificar a la app', 'ddn-suite' )
			);
		}

		return $actions;
	}

	public function handle_send(): void {
		check_admin_referer( self::NONCE );
		$this->guard();

		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		$post    = get_post( $post_id );
		if ( ! $post instanceof WP_Post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
			$this->back( __( 'Elige una noticia publicada.', 'ddn-suite' ), false );
		}

		$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$body  = isset( $_POST['body'] ) ? sanitize_text_field( wp_unslash( $_POST['body'] ) ) : '';
		$title = '' !== $title ? $title : html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
		$body  = '' !== $body ? $body : html_entity_decode( wp_strip_all_tags( get_the_excerpt( $post ) ), ENT_QUOTES, 'UTF-8' );

		$result = $this->client->send(
			PushMessage::build( $title, $body, (string) get_permalink( $post ), (string) get_the_post_thumbnail_url( $post, 'ddn-card' ) )
		);
		if ( is_wp_error( $result ) ) {
			$this->back( $result->get_error_message(), false );
		}

		$history = (array) get_option( self::HISTORY, array() );
		array_unshift(
			$history,
			array(
				'post_id' => $post_id,
				'title'   => $title,
				'at'      => current_time( 'mysql' ),
				'by'      => wp_get_current_user()->display_name,
			)
		);
		update_option( self::HISTORY, array_slice( $history, 0, 50 ), false );

		$this->back( __( 'Notificación enviada.', 'ddn-suite' ), true );
	}

	public function handle_key(): void {
		check_admin_referer( self::NONCE );
		$this->guard();

		// El JSON no se «sanea» como texto (rompería la clave): se valida al leerlo.
		$json = isset( $_POST['account'] ) ? (string) wp_unslash( $_POST['account'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! empty( $_POST['remove'] ) ) {
			$json = '';
		} elseif ( '' === trim( $json ) ) {
			$this->back( __( 'Pega el contenido del archivo .json de la cuenta de servicio.', 'ddn-suite' ), false );
		}

		if ( ! $this->client->save( $json ) ) {
			$this->back( __( 'Ese texto no es una clave de cuenta de servicio de Firebase.', 'ddn-suite' ), false );
		}

		$this->back( __( 'Configuración guardada.', 'ddn-suite' ), true );
	}

	public function render(): void {
		if ( ! current_user_can( CapabilityInstaller::CAP ) ) {
			wp_die( esc_html__( 'Sin permisos suficientes.', 'ddn-suite' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- solo decide qué mostrar en una pantalla protegida por capability.
		$selected = isset( $_GET['ddn_post'] ) ? absint( wp_unslash( $_GET['ddn_post'] ) ) : 0;
		$notice   = isset( $_GET['ddn_notice'] ) ? sanitize_text_field( wp_unslash( $_GET['ddn_notice'] ) ) : '';
		$ok       = ! empty( $_GET['ddn_ok'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$account = $this->client->account();
		$posts   = get_posts(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
				'numberposts' => 30,
			)
		);
		if ( $selected > 0 && ! in_array( $selected, wp_list_pluck( $posts, 'ID' ), true ) ) {
			$extra = get_post( $selected );
			if ( $extra instanceof WP_Post && 'post' === $extra->post_type && 'publish' === $extra->post_status ) {
				array_unshift( $posts, $extra );
			}
		}
		$history = (array) get_option( self::HISTORY, array() );
		$sent    = array_column( $history, 'post_id' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Notificaciones de la app', 'ddn-suite' ); ?></h1>

			<?php if ( '' !== $notice ) : ?>
				<div class="notice <?php echo $ok ? 'notice-success' : 'notice-error'; ?>"><p><?php echo esc_html( $notice ); ?></p></div>
			<?php endif; ?>

			<?php if ( null !== $account ) : ?>
				<h2><?php esc_html_e( 'Enviar una noticia', 'ddn-suite' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="if(!confirm('<?php echo esc_js( __( '¿Enviar esta notificación a todos los que tienen la app?', 'ddn-suite' ) ); ?>')){return false}this.querySelector('[type=submit]').disabled=true">
					<?php wp_nonce_field( self::NONCE ); ?>
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_SEND ); ?>">
					<table class="form-table" role="presentation">
						<tr>
							<th><label for="ddn-push-post"><?php esc_html_e( 'Noticia', 'ddn-suite' ); ?></label></th>
							<td><select name="post_id" id="ddn-push-post" style="max-width:40rem">
								<?php foreach ( $posts as $ddn_post ) : ?>
									<option value="<?php echo (int) $ddn_post->ID; ?>" <?php selected( $selected, $ddn_post->ID ); ?>>
										<?php echo esc_html( ( in_array( $ddn_post->ID, $sent, true ) ? __( '[Ya enviada] ', 'ddn-suite' ) : '' ) . get_the_title( $ddn_post ) ); ?>
									</option>
								<?php endforeach; ?>
							</select></td>
						</tr>
						<tr>
							<th><label for="ddn-push-title"><?php esc_html_e( 'Título (opcional)', 'ddn-suite' ); ?></label></th>
							<td><input type="text" class="large-text" name="title" id="ddn-push-title" maxlength="100" placeholder="<?php esc_attr_e( 'Vacío: el titular de la noticia', 'ddn-suite' ); ?>"></td>
						</tr>
						<tr>
							<th><label for="ddn-push-body"><?php esc_html_e( 'Texto (opcional)', 'ddn-suite' ); ?></label></th>
							<td><input type="text" class="large-text" name="body" id="ddn-push-body" maxlength="180" placeholder="<?php esc_attr_e( 'Vacío: la bajada de la noticia', 'ddn-suite' ); ?>"></td>
						</tr>
					</table>
					<?php submit_button( __( 'Enviar notificación', 'ddn-suite' ) ); ?>
				</form>

				<h2><?php esc_html_e( 'Enviadas', 'ddn-suite' ); ?></h2>
				<table class="widefat striped" style="max-width:60rem">
					<thead><tr><th><?php esc_html_e( 'Fecha', 'ddn-suite' ); ?></th><th><?php esc_html_e( 'Título', 'ddn-suite' ); ?></th><th><?php esc_html_e( 'Envió', 'ddn-suite' ); ?></th></tr></thead>
					<tbody>
						<?php if ( array() === $history ) : ?>
							<tr><td colspan="3"><?php esc_html_e( 'Todavía no se ha enviado ninguna.', 'ddn-suite' ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $history as $ddn_row ) : ?>
							<tr><td><?php echo esc_html( (string) ( $ddn_row['at'] ?? '' ) ); ?></td><td><?php echo esc_html( (string) ( $ddn_row['title'] ?? '' ) ); ?></td><td><?php echo esc_html( (string) ( $ddn_row['by'] ?? '' ) ); ?></td></tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Conexión con Firebase', 'ddn-suite' ); ?></h2>
			<?php if ( null !== $account ) : ?>
				<p><?php echo esc_html( sprintf( /* translators: %s: id del proyecto. */ __( 'Conectado al proyecto «%s».', 'ddn-suite' ), $account['project_id'] ) ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'En la consola de Firebase: Configuración del proyecto → Cuentas de servicio → Generar nueva clave privada. Pega aquí todo el contenido del archivo .json.', 'ddn-suite' ); ?></p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( self::NONCE ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_KEY ); ?>">
				<textarea name="account" rows="4" class="large-text code" style="max-width:60rem" autocomplete="off"></textarea>
				<p>
					<button type="submit" class="button"><?php esc_html_e( 'Guardar clave', 'ddn-suite' ); ?></button>
					<?php if ( null !== $account ) : ?>
						<button type="submit" class="button button-link-delete" name="remove" value="1"><?php esc_html_e( 'Quitar clave', 'ddn-suite' ); ?></button>
					<?php endif; ?>
				</p>
			</form>
		</div>
		<?php
	}

	private function guard(): void {
		if ( ! current_user_can( CapabilityInstaller::CAP ) ) {
			wp_die( esc_html__( 'Acción no permitida.', 'ddn-suite' ) );
		}
	}

	private function back( string $notice, bool $ok ): never {
		wp_safe_redirect(
			add_query_arg(
				array(
					'ddn_notice' => rawurlencode( $notice ),
					'ddn_ok'     => $ok ? '1' : '',
				),
				admin_url( 'admin.php?page=' . self::SLUG )
			)
		);
		exit;
	}
}
