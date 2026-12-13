<?php
/**
 * JWT firmado con RS256, lo que Google exige para entregar un token a una
 * cuenta de servicio. Sin librerías ni llamadas a WordPress.
 *
 * @package DiarioDelNorte\Suite
 */

declare(strict_types=1);

namespace DiarioDelNorte\Suite\Push\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Jwt {

	/** @param array<string,mixed> $claims */
	public static function sign( array $claims, string $private_key ): ?string {
		if ( ! function_exists( 'openssl_sign' ) ) {
			return null;
		}

		// Clase sin WordPress (se prueba sola): json_encode nativo.
		// phpcs:disable WordPress.WP.AlternativeFunctions.json_encode_json_encode
		$header = (string) json_encode(
			array(
				'alg' => 'RS256',
				'typ' => 'JWT',
			)
		);
		$data   = self::encode( $header ) . '.' . self::encode( (string) json_encode( $claims ) );
		// phpcs:enable WordPress.WP.AlternativeFunctions.json_encode_json_encode

		$key = openssl_pkey_get_private( $private_key );
		if ( false === $key ) {
			return null;
		}

		$signature = '';
		if ( ! openssl_sign( $data, $signature, $key, OPENSSL_ALGO_SHA256 ) ) {
			return null;
		}

		return $data . '.' . self::encode( $signature );
	}

	private static function encode( string $bytes ): string {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- formato JWT, no ofuscación.
	}
}
