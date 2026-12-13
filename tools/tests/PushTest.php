<?php
/**
 * Pruebas de las notificaciones: clave de Firebase, firma y mensaje.
 */

declare(strict_types=1);

use DiarioDelNorte\Suite\Push\Support\Jwt;
use DiarioDelNorte\Suite\Push\Support\PushMessage;
use DiarioDelNorte\Suite\Push\Support\ServiceAccount;

ddn_test(
	'ServiceAccount: solo acepta una clave de cuenta de servicio completa',
	static function (): void {
		$good   = array(
			'type'         => 'service_account',
			'project_id'   => 'diario-del-norte',
			'client_email' => 'push@diario-del-norte.iam.gserviceaccount.com',
			'private_key'  => '-----BEGIN PRIVATE KEY-----x',
			'token_uri'    => 'https://atacante.example/token',
		);
		$parsed = ServiceAccount::parse( (string) json_encode( $good ) );
		ddn_assert( null !== $parsed && 'diario-del-norte' === $parsed['project_id'], 'clave válida' );
		ddn_assert( ! isset( $parsed['token_uri'] ), 'se ignora el destino que traiga el archivo' );
		ddn_assert( null === ServiceAccount::parse( 'hola' ), 'texto cualquiera: no' );
		ddn_assert( null === ServiceAccount::parse( (string) json_encode( array( 'project_id' => '../x' ) + $good ) ), 'proyecto con caracteres raros: no' );
	}
);

ddn_test(
	'Jwt: la firma RS256 se verifica con la clave pública',
	static function (): void {
		$key = openssl_pkey_new(
			array(
				'private_key_bits' => 2048,
				'private_key_type' => OPENSSL_KEYTYPE_RSA,
			)
		);
		openssl_pkey_export( $key, $private );
		$public = openssl_pkey_get_details( $key )['key'];
		$jwt    = (string) Jwt::sign( array( 'iss' => 'a' ), $private );
		$parts  = explode( '.', $jwt );
		$sig    = (string) base64_decode( strtr( $parts[2] ?? '', '-_', '+/' ) );
		ddn_assert( 3 === count( $parts ), 'tres partes' );
		ddn_assert( 1 === openssl_verify( $parts[0] . '.' . $parts[1], $sig, $public, OPENSSL_ALGO_SHA256 ), 'firma válida' );
		ddn_assert( null === Jwt::sign( array(), 'no es una clave' ), 'clave mala: null' );
	}
);

ddn_test(
	'PushMessage: va al tema, recorta textos y solo admite imágenes https',
	static function (): void {
		$m = PushMessage::build( str_repeat( 'ñ', 200 ), "dos\n  líneas", 'https://x/nota', 'http://x/i.jpg' )['message'];
		ddn_assert( 'noticias' === $m['topic'], 'tema' );
		ddn_assert( 100 === preg_match_all( '/./u', $m['notification']['title'] ), 'título a 100 caracteres' );
		ddn_assert( 'dos líneas' === $m['notification']['body'], 'sin saltos de línea' );
		ddn_assert( ! isset( $m['notification']['image'] ) && 'https://x/nota' === $m['data']['url'], 'imagen http descartada' );
		$m = PushMessage::build( 't', 'b', 'u', 'https://x/i.jpg' )['message'];
		ddn_assert( 'https://x/i.jpg' === $m['notification']['image'], 'imagen https incluida' );
	}
);
