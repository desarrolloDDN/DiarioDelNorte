( function () {
	'use strict';

	var cfg = window.ddnStats || {};
	if ( ! cfg.url || navigator.webdriver || ! window.fetch ) {
		return;
	}

	var MAX = 60;
	var counted = {};
	var queue = [];
	var timer = null;

	function send( data ) {
		window.fetch( cfg.url, {
			method: 'POST',
			keepalive: true,
			credentials: 'omit',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( data )
		} ).catch( function () {} );
	}

	function flush() {
		window.clearTimeout( timer );
		timer = null;
		while ( queue.length ) {
			send( { seen: queue.splice( 0, MAX ) } );
		}
	}

	function idOf( el ) {
		var own = parseInt( el.getAttribute( 'data-ddn-post' ), 10 );
		if ( own > 0 ) {
			return own;
		}
		var match = /(?:^|\s)post-(\d+)(?:\s|$)/.exec( el.className );
		return match ? parseInt( match[ 1 ], 10 ) : 0;
	}

	// La lectura de la nota abierta (si el muro de notas gratis la bloqueó,
	// no se leyó: solo cuenta como impresión).
	var current = parseInt( cfg.postId, 10 ) || 0;
	if ( current ) {
		var blocked = document.documentElement.classList.contains( 'ddn-metered-blocked' );
		counted[ current ] = true;
		send( blocked ? { seen: [ current ] } : { read: current, seen: [ current ] } );
	}

	if ( ! window.IntersectionObserver ) {
		return;
	}

	var observer = new window.IntersectionObserver( function ( entries ) {
		entries.forEach( function ( entry ) {
			var el = entry.target;
			// Las diapositivas ocultas del carrusel no se están viendo.
			if ( ! entry.isIntersecting || el.getAttribute( 'aria-hidden' ) === 'true' ) {
				return;
			}
			var id = idOf( el );
			observer.unobserve( el );
			if ( ! id || counted[ id ] ) {
				return;
			}
			counted[ id ] = true;
			queue.push( id );
			if ( ! timer ) {
				timer = window.setTimeout( flush, 2000 );
			}
		} );
	}, { threshold: 0.5 } );

	var items = document.querySelectorAll( 'article.type-post, [data-ddn-post]' );
	Array.prototype.forEach.call( items, function ( el ) {
		observer.observe( el );
		if ( el.hasAttribute( 'aria-hidden' ) && window.MutationObserver ) {
			new window.MutationObserver( function () {
				observer.unobserve( el );
				observer.observe( el );
			} ).observe( el, { attributes: true, attributeFilter: [ 'aria-hidden' ] } );
		}
	} );

	document.addEventListener( 'visibilitychange', function () {
		if ( 'hidden' === document.visibilityState ) {
			flush();
		}
	} );
}() );
