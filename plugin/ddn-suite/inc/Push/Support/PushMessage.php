<?php
/**
 * Arma el mensaje de Firebase para una noticia. Va a un «tema» al que se
 * suscriben todas las apps, así que no hay que guardar los dispositivos.
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Push\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PushMessage {

	public const TOPIC = 'noticias';

	private const MAX_TITLE = 100;
	private const MAX_BODY  = 180;

	/** @return array<string,mixed> */
	public static function build( string $title, string $body, string $url, string $image = '', string $push_id = '' ): array {
		$notification = array(
			'title' => self::cut( $title, self::MAX_TITLE ),
			'body'  => self::cut( $body, self::MAX_BODY ),
		);

		$message = array(
			'topic'        => self::TOPIC,
			'notification' => $notification,
			'data'         => array( 'url' => $url ),
			'android'      => array( 'priority' => 'HIGH' ),
			'apns'         => array( 'payload' => array( 'aps' => array( 'sound' => 'default' ) ) ),
		);

		if ( '' !== $push_id ) {
			$message['data']['push'] = $push_id; // Para contar cuántos la abren.
		}

		if ( str_starts_with( $image, 'https://' ) ) {
			$message['notification']['image']                     = $image;
			$message['apns']['payload']['aps']['mutable-content'] = 1;
			$message['apns']['fcm_options']                       = array( 'image' => $image );
		}

		return array( 'message' => $message );
	}

	private static function cut( string $text, int $max ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		if ( 1 !== preg_match( '/^.{0,' . $max . '}$/us', $text ) ) {
			preg_match( '/^.{0,' . ( $max - 1 ) . '}/us', $text, $head );
			$text = rtrim( $head[0] ?? '' ) . '…';
		}

		return $text;
	}
}
