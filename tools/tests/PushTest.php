<?php
/**
 * Pruebas de las notificaciones: clave de Firebase, firma y mensaje.
 */

declare(strict_types=1);

use DiarioDelNorte\Suite\Push\Support\AppPing;
use DiarioDelNorte\Suite\Push\Support\AutoRule;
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

ddn_test(
	'AutoRule: apagado si no hay ajuste, y solo anuncia publicaciones nuevas',
	static function (): void {
		ddn_assert( 'off' === AutoRule::settings( false )['mode'], 'sin ajuste: apagado' );
		ddn_assert( 'off' === AutoRule::settings( array( 'mode' => 'x' ) )['mode'], 'valor raro: apagado' );
		$now = 1000000;
		ddn_assert( AutoRule::is_new_publication( 'draft', 'publish', 'post', '', $now, $now ), 'borrador publicado' );
		ddn_assert( AutoRule::is_new_publication( 'future', 'publish', 'post', '', $now, $now ), 'programada' );
		ddn_assert( ! AutoRule::is_new_publication( 'publish', 'publish', 'post', '', $now, $now ), 'edición: no' );
		ddn_assert( ! AutoRule::is_new_publication( 'draft', 'publish', 'page', '', $now, $now ), 'página: no' );
		ddn_assert( AutoRule::is_new_publication( 'draft', 'publish', 'ddn_edition', '', $now, $now ), 'edición impresa' );
		ddn_assert( ! AutoRule::is_new_publication( 'draft', 'publish', 'post', 'clave', $now, $now ), 'con contraseña: no' );
		ddn_assert( ! AutoRule::is_new_publication( 'draft', 'publish', 'post', '', $now - 90000, $now ), 'con fecha antigua: no' );
	}
);

ddn_test(
	'AutoRule: filtra por sección',
	static function (): void {
		$some = AutoRule::settings(
			array(
				'mode'       => 'categories',
				'categories' => array( '3', '3', '0' ),
			)
		);
		ddn_assert( array( 3 ) === $some['categories'], 'limpia los ids' );
		ddn_assert( AutoRule::matches( $some, array( 7, 3 ) ), 'sección marcada' );
		ddn_assert( ! AutoRule::matches( $some, array( 7 ) ), 'otra sección: no' );
		ddn_assert( AutoRule::matches( AutoRule::settings( array( 'mode' => 'all' ) ), array() ), 'todas' );
		ddn_assert( ! AutoRule::matches( AutoRule::settings( null ), array( 3 ) ), 'apagado: ninguna' );
	}
);

ddn_test(
	'AutoRule: la edición impresa se activa aparte de las noticias',
	static function (): void {
		$only_edition = AutoRule::settings( array( 'mode' => 'off', 'edition' => '1' ) );
		ddn_assert( AutoRule::enabled( $only_edition, 'ddn_edition' ), 'edición activada' );
		ddn_assert( ! AutoRule::enabled( $only_edition, 'post' ), 'noticias apagadas' );

		$only_news = AutoRule::settings( array( 'mode' => 'all' ) );
		ddn_assert( AutoRule::enabled( $only_news, 'post' ), 'noticias activadas' );
		ddn_assert( ! AutoRule::enabled( $only_news, 'ddn_edition' ), 'edición apagada' );
		ddn_assert( ! AutoRule::enabled( $only_news, 'page' ), 'página: nunca' );
	}
);

ddn_test(
	'AppPing: solo acepta códigos y envíos bien formados, y no guarda el código',
	static function (): void {
		$code = str_repeat( 'ab', 16 );
		$ok   = AppPing::clean( $code, 'android', 1, '0123456789ab' );
		ddn_assert( null !== $ok && hash( 'sha256', $code ) === $ok['device'], 'guarda la huella' );
		ddn_assert( 1 === $ok['notify'] && '0123456789ab' === $ok['open'], 'avisos y apertura' );
		ddn_assert( '' === AppPing::clean( $code, 'ios', 0, "x' OR 1" )['open'], 'envío raro: se ignora' );
		ddn_assert( null === AppPing::clean( 'corto', 'ios', 0, '' ), 'código inválido' );
		ddn_assert( null === AppPing::clean( $code . "\n", 'ios', 0, '' ), 'salto de línea al final' );
		ddn_assert( null === AppPing::clean( $code, 'windows', 0, '' ), 'plataforma inválida' );
		ddn_assert( null === AppPing::clean( array( $code ), 'ios', 0, '' ), 'no es texto' );
	}
);
