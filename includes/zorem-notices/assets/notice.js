/* Zorem Notices: custom HTML, banners per tab, side gutter on full-width screens, and dismiss. */
( function () {
	var list = Array.prototype.slice.call( document.querySelectorAll( '.zorem-notice' ) );
	var content = document.getElementById( 'wpcontent' );
	var here = location.href;

	// Some plugin screens remove wp-admin's left padding; top it up to 20px.
	function gutter() {
		list.forEach( function ( n ) {
			if ( ! content || ! n.classList.contains( 'notice' ) || ! n.offsetWidth ) {
				return;
			}
			n.style.marginLeft = '';
			var gap = n.getBoundingClientRect().left - content.getBoundingClientRect().left;
			if ( gap < 20 ) {
				n.style.marginLeft = 20 - gap + 'px';
				n.style.marginRight = '20px';
			}
		} );
	}

	// Settings pages that switch tabs without a page load: show the first message of each
	// place that belongs on the open tab. The same rule as on_tab() in PHP.
	function tabs() {
		if ( here === location.href ) {
			return;
		}
		here = location.href;
		var query = new URLSearchParams( location.search );
		var taken = {};
		list.forEach( function ( n ) {
			var rule = n.dataset.tabs && JSON.parse( n.dataset.tabs );
			var place = n.classList.contains( 'notice' ) ? 'top' : n.dataset.plugin;
			var on = true;
			if ( rule ) {
				var tab = query.get( 'tab' ) || ( rule.all.indexOf( query.get( 'page' ) ) > -1 ? query.get( 'page' ) : rule.all[ 0 ] );
				on = ( 'only' === rule.mode ) === ( rule.pick.indexOf( tab ) > -1 );
			}
			n.hidden = ! on || !! taken[ place ];
			taken[ place ] = taken[ place ] || on;
		} );
		gutter();
	}

	// Copy a coupon and say so in the button. The coupon itself stays readable.
	function copyCode( button ) {
		var code = button.dataset.copy;
		function done() {
			var walk = document.createTreeWalker( button, NodeFilter.SHOW_TEXT );
			var word = button.zoremWord;
			while ( ! button.zoremWord && walk.nextNode() ) {
				var text = walk.currentNode.data.trim();
				if ( text && ( ! word || text !== code ) ) {
					word = { node: walk.currentNode, text: walk.currentNode.data };
				}
			}
			if ( ! word ) {
				return;
			}
			button.zoremWord = word;
			word.node.data = 'Copied!';
			clearTimeout( word.timer );
			word.timer = setTimeout( function () {
				word.node.data = word.text;
			}, 2000 );
		}
		// Sites without HTTPS have no navigator.clipboard.
		function byHand() {
			var area = document.body.appendChild( document.createElement( 'textarea' ) );
			area.value = code;
			area.style.cssText = 'position:fixed;top:0;opacity:0';
			area.select();
			var ok = document.execCommand( 'copy' );
			area.remove();
			button.focus();
			if ( ok ) {
				done();
			}
		}
		if ( navigator.clipboard ) {
			navigator.clipboard.writeText( code ).then( done, byHand );
		} else {
			byHand();
		}
	}

	function click( n, e ) {
		// The path also sees inside the shadow root of custom HTML.
		var target = e.composedPath()[ 0 ];
		var copy = target.closest( '[data-copy]' );
		if ( copy ) {
			copyCode( copy );
		}
		if ( ! target.closest( '.zorem-notice__close,[data-close]' ) ) {
			return;
		}
		n.hidden = true;
		list.splice( list.indexOf( n ), 1 );
		fetch( window.ajaxurl, {
			method: 'POST',
			credentials: 'same-origin',
			body: new URLSearchParams( { action: 'zorem_notices_dismiss', id: n.dataset.id, plugin: n.dataset.plugin, nonce: n.dataset.nonce } )
		} );
	}

	list.slice().forEach( function ( n ) {
		// Browsers that do not know shadowrootmode leave the template in place.
		var host = n.querySelector( '.zorem-notice__html' );
		var html = host && host.querySelector( 'template' );
		if ( html ) {
			host.attachShadow( { mode: 'open' } ).appendChild( html.content );
		}
		n.addEventListener( 'click', function ( e ) {
			click( n, e );
		} );
	} );
	gutter();
	window.addEventListener( 'load', gutter );
	if ( document.querySelector( '.zorem-notice[data-tabs]' ) ) {
		document.addEventListener( 'click', function () {
			setTimeout( tabs );
			setTimeout( tabs, 500 );
		} );
		window.addEventListener( 'popstate', function () {
			setTimeout( tabs );
		} );
	}
}() );
