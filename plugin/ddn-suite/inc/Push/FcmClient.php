<?php
/**
 * Envía el mensaje a Firebase Cloud Messaging (API HTTP v1). La clave de
 * la cuenta de servicio se guarda cifrada y nunca se vuelve a mostrar.
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Push;

use DiarioDelNorte\Suite\Push\Support\Jwt;
use DiarioDelNorte\Suite\Push\Support\ServiceAccount;
use DiarioDelNorte\Suite\Subscribers\Support\Crypto;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class FcmClient {

	private const OPTION = 'ddn_push_account';
	private const TOKEN  = 'ddn_push_token';

	/** @return array{project_id:string,client_email:string,private_key:string}|null */
	public function account(): ?array {
		$stored = (string) get_option( self::OPTION, '' );

		return '' === $stored ? null : ServiceAccount::parse( Crypto::decrypt( $stored, wp_salt( 'secure_auth' ) ) );
	}

	/** Guarda la clave si es válida; cadena vacía la borra. */
	public function save( string $json ): bool {
		delete_transient( self::TOKEN );
		if ( '' === trim( $json ) ) {
			delete_option( self::OPTION );
			return true;
		}
		if ( null === ServiceAccount::parse( $json ) ) {
			return false;
		}

		update_option( self::OPTION, Crypto::encrypt( $json, wp_salt( 'secure_auth' ) ), false );

		return true;
	}

	/**
	 * @param array<string,mixed> $message
	 * @return true|WP_Error
	 */
	public function send( array $message ) {
		$account = $this->account();
		if ( null === $account ) {
			return new WP_Error( 'ddn_push', __( 'Falta configurar la clave de Firebase.', 'ddn-suite' ) );
		}

		$token = $this->token( $account );
		if ( $token instanceof WP_Error ) {
			return $token;
		}

		$response = wp_remote_post(
			'https://fcm.googleapis.com/v1/projects/' . $account['project_id'] . '/messages:send',
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json; charset=UTF-8',
				),
				'body'    => (string) wp_json_encode( $message ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			/* translators: 1: código HTTP, 2: mensaje de Firebase. */
			return new WP_Error( 'ddn_push', sprintf( __( 'Firebase respondió %1$d: %2$s', 'ddn-suite' ), $code, (string) ( $body['error']['message'] ?? '' ) ) );
		}

		return true;
	}

	/**
	 * @param array{project_id:string,client_email:string,private_key:string} $account
	 * @return string|WP_Error
	 */
	private function token( array $account ) {
		$cached = get_transient( self::TOKEN );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$now = time();
		$jwt = Jwt::sign(
			array(
				'iss'   => $account['client_email'],
				'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
				'aud'   => ServiceAccount::TOKEN_URL,
				'iat'   => $now,
				'exp'   => $now + HOUR_IN_SECONDS,
			),
			$account['private_key']
		);
		if ( null === $jwt ) {
			return new WP_Error( 'ddn_push', __( 'No se pudo firmar con la clave (revisa la extensión OpenSSL y el archivo).', 'ddn-suite' ) );
		}

		$response = wp_remote_post(
			ServiceAccount::TOKEN_URL,
			array(
				'timeout' => 20,
				'body'    => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $jwt,
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body  = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$token = is_array( $body ) && is_string( $body['access_token'] ?? null ) ? $body['access_token'] : '';
		if ( '' === $token ) {
			return new WP_Error( 'ddn_push', __( 'Google no entregó el permiso de envío: revisa la clave.', 'ddn-suite' ) );
		}

		set_transient( self::TOKEN, $token, 50 * MINUTE_IN_SECONDS );

		return $token;
	}
}
