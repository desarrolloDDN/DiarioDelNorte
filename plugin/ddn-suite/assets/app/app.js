( function () {
	'use strict';

	var cfg = window.ddnApp;
	if ( ! cfg || navigator.userAgent.indexOf( 'DDNApp' ) === -1 ) {
		return;
	}
	document.documentElement.classList.add( 'ddn-app' );

	var plugins = ( window.Capacitor && window.Capacitor.Plugins ) || {};

	function go( url ) {
		window.location.href = url;
	}

	// --- Notificaciones -------------------------------------------------
	function notifications() {
		var messaging = plugins.FirebaseMessaging;
		if ( ! messaging ) {
			return;
		}

		messaging.addListener( 'notificationActionPerformed', function ( event ) {
			var data = event && event.notification && event.notification.data;
			var url = data && data.url;
			// Solo se abren direcciones del propio periódico.
			if ( url && url.indexOf( cfg.home ) === 0 ) {
				go( url );
			}
		} );

		if ( window.sessionStorage.getItem( 'ddnPush' ) ) {
			return;
		}
		messaging.requestPermissions().then( function ( status ) {
			if ( status.receive !== 'granted' ) {
				return null;
			}
			return messaging.getToken().then( function () {
				return messaging.subscribeToTopic( { topic: cfg.topic } );
			} ).then( function () {
				window.sessionStorage.setItem( 'ddnPush', '1' );
			} );
		} ).catch( function () {} );
	}

	// --- Barra inferior -------------------------------------------------
	function sectionLinks() {
		var seen = {};
		var links = [];
		document.querySelectorAll( '.mainnav__menu a, .drawer-nav__list a' ).forEach( function ( a ) {
			var name = a.textContent.trim();
			if ( a.href && a.href !== cfg.home && name && ! seen[ a.href ] ) {
				seen[ a.href ] = true;
				links.push( { href: a.href, name: name } );
			}
		} );
		return links;
	}

	function sheet() {
		var panel = document.createElement( 'nav' );
		panel.className = 'ddn-app-sheet';
		panel.hidden = true;
		sectionLinks().forEach( function ( link ) {
			var a = document.createElement( 'a' );
			a.href = link.href;
			a.textContent = link.name;
			panel.appendChild( a );
		} );
		document.body.appendChild( panel );
		return panel;
	}

	function share() {
		var data = { title: document.title, url: window.location.href };
		if ( plugins.Share ) {
			plugins.Share.share( data ).catch( function () {} );
		}
	}

	function tabs() {
		var panel = sheet();
		var bar = document.createElement( 'nav' );
		bar.className = 'ddn-app-tabs';
		[
			[ 'Inicio', function () { go( cfg.home ); } ],
			[ 'Secciones', function () { panel.hidden = ! panel.hidden; } ],
			[ 'Impresa', function () { go( cfg.edition ); } ],
			[ 'Compartir', share ],
			[ 'Mi cuenta', function () { go( cfg.account ); } ]
		].forEach( function ( item ) {
			var button = document.createElement( 'button' );
			button.type = 'button';
			button.textContent = item[ 0 ];
			button.addEventListener( 'click', item[ 1 ] );
			bar.appendChild( button );
		} );
		document.body.appendChild( bar );
	}

	tabs();
	notifications();
}() );
