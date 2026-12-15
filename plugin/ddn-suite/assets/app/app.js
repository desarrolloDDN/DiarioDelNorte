( function () {
	'use strict';

	var cfg = window.ddnApp;
	if ( ! cfg || navigator.userAgent.indexOf( 'DDNApp' ) === -1 ) {
		return;
	}
	document.documentElement.classList.add( 'ddn-app' );

	// La página ocupa toda la pantalla (también bajo el borde del Duo o la
	// barra de estado); app.css reparte los márgenes seguros por dentro.
	var viewport = document.querySelector( 'meta[name="viewport"]' );
	if ( viewport && viewport.content.indexOf( 'viewport-fit' ) === -1 ) {
		viewport.content += ', viewport-fit=cover';
	}

	var plugins = ( window.Capacitor && window.Capacitor.Plugins ) || {};

	function go( url ) {
		// Mismo aviso de «cargando» que el tema pone al tocar un enlace.
		document.documentElement.classList.add( 'is-navigating' );
		window.location.href = url;
	}

	// --- Uso de la app (anónimo) ----------------------------------------
	// Un código al azar por instalación: no identifica a la persona.
	function deviceId() {
		var id = window.localStorage.getItem( 'ddnDevice' );
		if ( ! /^[a-f0-9]{32}$/.test( id || '' ) ) {
			id = Array.prototype.map.call( window.crypto.getRandomValues( new Uint8Array( 16 ) ), function ( b ) {
				return ( '0' + b.toString( 16 ) ).slice( -2 );
			} ).join( '' );
			window.localStorage.setItem( 'ddnDevice', id );
		}
		return id;
	}

	// sendBeacon llega aunque enseguida se cambie de página.
	function report( notify, open ) {
		if ( ! cfg.stats || ! navigator.sendBeacon ) {
			return false;
		}
		var data = {
			device: deviceId(),
			platform: window.Capacitor && window.Capacitor.getPlatform ? window.Capacitor.getPlatform() : '',
			notify: notify,
			open: open || ''
		};
		return navigator.sendBeacon( cfg.stats, new window.Blob( [ JSON.stringify( data ) ], { type: 'application/json' } ) );
	}

	// Una vez al día, o antes si cambia el permiso de avisos.
	function active( notify ) {
		var mark = new Date().toDateString() + '|' + notify;
		if ( window.localStorage.getItem( 'ddnPing' ) !== mark && report( notify ) ) {
			window.localStorage.setItem( 'ddnPing', mark );
		}
	}

	// --- Notificaciones -------------------------------------------------
	// Solo se abren direcciones del propio periódico.
	function openNews( data ) {
		if ( ! data ) {
			return;
		}
		if ( data.push ) {
			report( 1, data.push );
		}
		if ( data.url && data.url.indexOf( cfg.home ) === 0 ) {
			go( data.url );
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
			openNews( note.data );
		} );
		document.body.appendChild( box );
		window.setTimeout( function () { box.remove(); }, 8000 );
	}

	function notifications() {
		var messaging = plugins.FirebaseMessaging;
		if ( ! messaging ) {
			active( 0 );
			return;
		}

		messaging.addListener( 'notificationActionPerformed', function ( event ) {
			openNews( event && event.notification && event.notification.data );
		} );

		if ( window.Capacitor.getPlatform && window.Capacitor.getPlatform() === 'android' ) {
			messaging.addListener( 'notificationReceived', function ( event ) {
				banner( event && event.notification );
			} );
		}

		messaging.checkPermissions().then( function ( status ) {
			active( status.receive === 'granted' ? 1 : 0 );
		} ).catch( function () {} );

		if ( window.sessionStorage.getItem( 'ddnPush' ) ) {
			return;
		}
		messaging.requestPermissions().then( function ( status ) {
			if ( status.receive !== 'granted' ) {
				return null;
			}
			active( 1 );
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
