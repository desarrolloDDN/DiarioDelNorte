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
	// Solo se abren direcciones del propio periódico.
	function openNews( url ) {
		if ( url && url.indexOf( cfg.home ) === 0 ) {
			go( url );
		}
	}

	// Android no muestra el aviso con la app abierta (iPhone sí): se pinta aquí.
	function banner( note ) {
		if ( ! note || ! note.title ) {
			return;
		}
		var old = document.querySelector( '.ddn-app-notice' );
		if ( old ) {
			old.remove();
		}
		var box = document.createElement( 'button' );
		var title = document.createElement( 'strong' );
		var body = document.createElement( 'span' );
		box.type = 'button';
		box.className = 'ddn-app-notice';
		title.textContent = note.title;
		body.textContent = note.body || '';
		box.appendChild( title );
		box.appendChild( body );
		box.addEventListener( 'click', function () {
			box.remove();
			openNews( note.data && note.data.url );
		} );
		document.body.appendChild( box );
		window.setTimeout( function () { box.remove(); }, 8000 );
	}

	function notifications() {
		var messaging = plugins.FirebaseMessaging;
		if ( ! messaging ) {
			return;
		}

		messaging.addListener( 'notificationActionPerformed', function ( event ) {
			var data = event && event.notification && event.notification.data;
			openNews( data && data.url );
		} );

		if ( window.Capacitor.getPlatform && window.Capacitor.getPlatform() === 'android' ) {
			messaging.addListener( 'notificationReceived', function ( event ) {
				banner( event && event.notification );
			} );
		}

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
