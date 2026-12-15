<?php
/**
 * Pruebas de las páginas que se precalientan tras publicar.
 */

declare(strict_types=1);

use DiarioDelNorte\Suite\Cache\Support\WarmUrls;

ddn_test(
	'WarmUrls: portada primero, solo el propio sitio, sin repetidas y con tope',
	static function (): void {
		$home = 'https://diariodelnorte.net/';
		$urls = WarmUrls::build(
			$home,
			array(
				'https://diariodelnorte.net/nota-1/',
				'https://diariodelnorte.net/',
				'https://otro-sitio.example/malo/',
				'ftp://diariodelnorte.net/x',
				'',
				42,
				'https://diariodelnorte.net/contenido/laguajira/',
			)
		);
		ddn_assert( $urls[0] === $home, 'la portada va primero' );
		ddn_assert(
			array( $home, 'https://diariodelnorte.net/nota-1/', 'https://diariodelnorte.net/contenido/laguajira/' ) === $urls,
			'sin repetidas, sin otros dominios ni protocolos raros'
		);

		$many = array();
		for ( $i = 0; $i < 20; $i++ ) {
			$many[] = "https://diariodelnorte.net/n{$i}/";
		}
		ddn_assert( WarmUrls::MAX === count( WarmUrls::build( $home, $many ) ), 'respeta el tope' );
	}
);
