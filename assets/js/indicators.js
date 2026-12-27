/**
 * One request per page: counts the visit and fills the empty containers. Stores nothing in the browser.
 */
( function () {
	'use strict';

	var started = false;

	function boxes() {
		var all = Array.prototype.slice.call( document.querySelectorAll( '[data-megv-vc-product]' ) );
		var manual = {};

		all.forEach( function ( box ) {
			if ( box.classList.contains( 'megv-vc--manual' ) ) {
				manual[ box.getAttribute( 'data-megv-vc-product' ) ] = true;
			}
		} );

		// A block or shortcode replaces the automatic box of the same product.
		return all.filter( function ( box ) {
			return ! ( box.classList.contains( 'megv-vc--auto' ) && manual[ box.getAttribute( 'data-megv-vc-product' ) ] );
		} );
	}

	function fill( box, rows ) {
		var list = document.createElement( 'ul' );

		list.className = 'megv-vc__list';
		rows.forEach( function ( row ) {
			var item = document.createElement( 'li' );
			item.className = 'megv-vc__item megv-vc__item--' + row[ 0 ];
			item.textContent = row[ 1 ];
			list.appendChild( item );
		} );
		box.textContent = '';
		box.appendChild( list );
		box.hidden = false;
	}

	function send() {
		var cfg = window.megvVc;
		var targets, ids, totals, framed;

		if ( started || ! cfg || ! window.fetch ) {
			return;
		}

		targets = boxes();
		ids = targets.map( function ( box ) {
			return parseInt( box.getAttribute( 'data-megv-vc-product' ), 10 );
		} );

		// A quick view window shows a product without the visitor going to its page: not a visit.
		framed = /[?&]megv_qv(_send)?=/.test( window.location.search );
		totals = document.querySelectorAll( '[data-megv-vc-total]' );

		if ( ! ids.length && ( framed || ( ! cfg.view && ! cfg.store ) ) ) {
			return;
		}

		started = true;

		window.fetch( cfg.url, {
			method: 'POST',
			credentials: 'same-origin',
			keepalive: true,
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( {
				view: framed ? 0 : cfg.view,
				ids: ids,
				total: totals.length > 0,
				count: ! framed && cfg.count && navigator.webdriver !== true
			} )
		} ).then( function ( response ) {
			return response.ok ? response.json() : null;
		} ).then( function ( data ) {
			if ( ! data || ! data.items ) {
				return;
			}
			targets.forEach( function ( box ) {
				var rows = data.items[ box.getAttribute( 'data-megv-vc-product' ) ];
				if ( rows ) {
					fill( box, rows );
				}
			} );
			if ( data.store ) {
				Array.prototype.forEach.call( document.querySelectorAll( '[data-megv-vc-store]' ), function ( box ) {
					fill( box, [ [ 'store', data.store ] ] );
				} );
			}
			if ( data.total ) {
				Array.prototype.forEach.call( totals, function ( box ) {
					fill( box, [ [ 'total', data.total ] ] );
				} );
			}
		} ).catch( function () {} );
	}

	// Pages loaded in the background or ahead of time are not visits until they are seen.
	function whenSeen() {
		if ( document.prerendering || document.visibilityState === 'hidden' ) {
			document.addEventListener( document.prerendering ? 'prerenderingchange' : 'visibilitychange', whenSeen, { once: true } );
			return;
		}
		send();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', whenSeen );
	} else {
		whenSeen();
	}
}() );
