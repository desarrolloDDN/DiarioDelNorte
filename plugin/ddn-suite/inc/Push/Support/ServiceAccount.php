<?php
/**
 * Lee la clave de cuenta de servicio de Firebase (el .json que se pega en
 * el panel). Sin llamadas a WordPress.
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Push\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ServiceAccount {

	/** Único destino válido para pedir el token: nunca el que traiga el archivo. */
	public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

	/** @return array{project_id:string,client_email:string,private_key:string}|null */
	public static function parse( string $json ): ?array {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || 'service_account' !== ( $data['type'] ?? '' ) ) {
			return null;
		}

		$project = is_string( $data['project_id'] ?? null ) ? $data['project_id'] : '';
		$email   = is_string( $data['client_email'] ?? null ) ? $data['client_email'] : '';
		$key     = is_string( $data['private_key'] ?? null ) ? $data['private_key'] : '';

		if ( 1 !== preg_match( '/^[a-z][a-z0-9-]{4,28}[a-z0-9]$/', $project )
			|| ! str_ends_with( $email, '.iam.gserviceaccount.com' )
			|| ! str_contains( $key, 'PRIVATE KEY' ) ) {
			return null;
		}

		return array(
			'project_id'   => $project,
			'client_email' => $email,
			'private_key'  => $key,
		);
	}
}
