/**
 * Cobuyo – storefront script
 *
 * 01. Helpers (price format, requests with nonce)
 * 02. Bundle box: ticking, options, totals
 * 03. Add all to cart
 * 04. View counter
 * 05. Cart suggestions
 * 06. Start
 *
 * Plain JavaScript, no jQuery needed. When jQuery is on the page the
 * WooCommerce "added_to_cart" event is triggered so themes update their
 * mini cart.
 */
( function () {
	'use strict';

	var settings = window.cobuyoData || {};
	var i18n     = settings.i18n || {};


	/* ==========================================================================
	   01. Helpers
	   ========================================================================== */

	/**
	 * Format a number like WooCommerce does (symbol, separators, position).
	 */
	function formatPrice( amount ) {
		var c        = settings.currency || {};
		var decimals = typeof c.decimals === 'number' ? c.decimals : 2;
		var fixed    = Math.abs( amount ).toFixed( decimals );
		var parts    = fixed.split( '.' );

		parts[ 0 ] = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, c.thousand || ',' );

		var number = parts.length > 1 ? parts[ 0 ] + ( c.decimal || '.' ) + parts[ 1 ] : parts[ 0 ];

		if ( c.trimZeros && decimals > 0 ) {
			number = number.replace( new RegExp( '\\' + ( c.decimal || '.' ) + '0+$' ), '' );
		}

		var format = c.format || '%1$s%2$s';

		return ( amount < 0 ? '-' : '' ) + format.replace( '%1$s', c.symbol || '' ).replace( '%2$s', number ).replace( /&nbsp;/g, ' ' );
	}

	/**
	 * POST form data, resolve with the parsed JSON.
	 */
	function post( url, data ) {
		var body = new URLSearchParams();

		Object.keys( data ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );

		return fetch( url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		} ).then( function ( response ) {
			return response.json();
		} );
	}

	/**
	 * Add to cart request with the security nonce.
	 *
	 * A cached page can hold an old nonce. If the server says so, get a
	 * fresh nonce once and send the request again.
	 */
	function addToCart( data, retried ) {
		data.nonce = settings.nonce;

		return post( settings.addUrl, data ).then( function ( response ) {
			var expired = response && ! response.success && response.data && 'invalid_nonce' === response.data.code;

			if ( ! expired || retried || ! settings.nonceUrl ) {
				return response;
			}

			return fetch( settings.nonceUrl, { credentials: 'same-origin' } )
				.then( function ( reply ) {
					return reply.json();
				} )
				.then( function ( fresh ) {
					if ( fresh && fresh.success && fresh.data && fresh.data.nonce ) {
						settings.nonce = fresh.data.nonce;
					}

					return addToCart( data, true );
				} );
		} );
	}

	/**
	 * Read a JSON data attribute safely.
	 */
	function readJson( element, name ) {
		try {
			return JSON.parse( element.getAttribute( name ) || '{}' );
		} catch ( error ) {
			return {};
		}
	}

	/**
	 * Tell the theme and WooCommerce that the cart changed.
	 */
	function cartUpdated( response ) {
		var fragments = response.fragments || {};

		// Replace mini cart parts the theme registered as fragments.
		Object.keys( fragments ).forEach( function ( selector ) {
			document.querySelectorAll( selector ).forEach( function ( node ) {
				var holder = document.createElement( 'div' );
				holder.innerHTML = fragments[ selector ];

				if ( holder.firstElementChild ) {
					node.replaceWith( holder.firstElementChild );
				}
			} );
		} );

		// Classic themes listen to this jQuery event. An empty button set
		// keeps WooCommerce from adding a "View cart" link anywhere.
		if ( window.jQuery ) {
			window.jQuery( document.body ).trigger( 'added_to_cart', [ fragments, response.cart_hash, window.jQuery() ] );
		}

		// Mini Cart block.
		document.body.dispatchEvent( new CustomEvent( 'wc-blocks_added_to_cart', { bubbles: true } ) );
	}


	/* ==========================================================================
	   02. Bundle box
	   ========================================================================== */

	function initBox( box ) {
		var config  = readJson( box, 'data-cobuyo' );
		var button  = box.querySelector( '.cobuyo__button' );
		var message = box.querySelector( '.cobuyo__message' );
		var items   = [];

		box.querySelectorAll( '.cobuyo-item' ).forEach( function ( row ) {
			var data   = readJson( row, 'data-item' );
			var check  = row.querySelector( 'input[type="checkbox"]' );
			var select = row.querySelector( '.cobuyo-item__variation' );
			var price  = row.querySelector( '.cobuyo-item__price' );
			var thumb  = box.querySelector( '[data-thumb="' + data.id + '"]' );

			var item = {
				data: data,
				row: row,
				check: check,
				select: select,
				thumb: thumb,
				price: data.price,
				regular: data.regular,
				variation: 0
			};

			// Variable products: price follows the chosen option.
			if ( select && data.variations ) {
				var applyVariation = function () {
					var chosen = data.variations.filter( function ( v ) {
						return String( v.id ) === select.value;
					} )[ 0 ];

					if ( ! chosen ) {
						return;
					}

					item.variation = chosen.id;
					item.price     = chosen.price;
					item.regular   = chosen.regular;

					price.textContent = formatPrice( chosen.price );

					// Show the option's own image when it has one.
					var img = thumb ? thumb.querySelector( 'img' ) : null;

					if ( img && chosen.image ) {
						img.removeAttribute( 'srcset' );
						img.src = chosen.image;
					}

					update();
				};

				select.addEventListener( 'change', applyVariation );
				applyVariation();
			}

			check.addEventListener( 'change', function () {
				row.classList.toggle( 'is-off', ! check.checked );

				if ( thumb ) {
					thumb.classList.toggle( 'is-off', ! check.checked );
				}

				update();
			} );

			row.classList.toggle( 'is-off', ! check.checked );
			items.push( item );
		} );

		/**
		 * Recalculate total, savings and button text.
		 */
		function update() {
			var selected = items.filter( function ( item ) {
				return item.check.checked;
			} );

			var total    = 0;
			var discount = 0;
			var rule     = config.discount || {};

			selected.forEach( function ( item ) {
				total += item.price;
			} );

			if ( rule.enabled && selected.length >= rule.min ) {
				discount = 'percent' === rule.type ? total * rule.value / 100 : Math.min( rule.value, total );
			}

			var oldPrice = box.querySelector( '.cobuyo__old' );
			var newPrice = box.querySelector( '.cobuyo__new' );
			var save     = box.querySelector( '.cobuyo__save' );

			newPrice.textContent = formatPrice( total - discount );
			oldPrice.textContent = formatPrice( total );
			oldPrice.hidden      = ! ( discount > 0 && config.showSavings );

			save.hidden      = ! ( discount > 0 && config.showSavings );
			save.textContent = ( i18n.youSave || 'You save %s' ).replace( '%s', formatPrice( discount ) );

			button.querySelector( '.cobuyo__button-text' ).textContent = ( i18n.buttonText || 'Add {count} to cart' ).replace( '{count}', selected.length );
			button.disabled = 0 === selected.length;
		}

		button.addEventListener( 'click', function () {
			addAll( box, config, items, button, message );
		} );

		update();
		watchView( box, config.main );
	}


	/* ==========================================================================
	   03. Add all to cart
	   ========================================================================== */

	function addAll( box, config, items, button, message ) {
		var selected = items.filter( function ( item ) {
			return item.check.checked;
		} ).map( function ( item ) {
			return { id: item.data.id, variation: item.variation };
		} );

		if ( ! selected.length ) {
			message.textContent = i18n.pickOne || '';
			return;
		}

		var label = button.querySelector( '.cobuyo__button-text' );
		var text  = label.textContent;

		button.disabled = true;
		box.classList.add( 'is-loading' );
		label.textContent   = i18n.adding || '…';
		message.textContent = '';
		message.classList.remove( 'is-error' );

		addToCart( {
			main: config.main,
			mode: 'bundle',
			items: JSON.stringify( selected )
		} ).then( function ( response ) {
			if ( ! response || ! response.success ) {
				throw new Error( response && response.data && response.data.message ? response.data.message : i18n.error );
			}

			cartUpdated( response.data );

			if ( settings.redirect && settings.cartUrl ) {
				window.location.href = settings.cartUrl;
				return;
			}

			message.innerHTML = '';
			message.appendChild( document.createTextNode( ( i18n.added || 'Added.' ) + ' ' ) );

			var link = document.createElement( 'a' );
			link.href        = settings.cartUrl;
			link.textContent = i18n.viewCart || 'View cart';
			message.appendChild( link );

			box.classList.add( 'is-added' );
		} ).catch( function ( error ) {
			message.textContent = error && error.message ? error.message : i18n.error;
			message.classList.add( 'is-error' );
		} ).then( function () {
			button.disabled = false;
			box.classList.remove( 'is-loading' );
			label.textContent = text;
		} );
	}


	/* ==========================================================================
	   04. View counter
	   ========================================================================== */

	/**
	 * Count a view once per product per browser session, when at least half
	 * of the box was on screen.
	 */
	function watchView( box, productId ) {
		if ( ! settings.analytics || ! settings.viewUrl || ! productId || ! ( 'IntersectionObserver' in window ) ) {
			return;
		}

		var key = 'cobuyo_v_' + productId;

		try {
			if ( window.sessionStorage.getItem( key ) ) {
				return;
			}
		} catch ( error ) {
			// Storage blocked: still count, just not de-duplicated.
		}

		var observer = new IntersectionObserver( function ( entries ) {
			if ( ! entries[ 0 ].isIntersecting ) {
				return;
			}

			observer.disconnect();

			try {
				window.sessionStorage.setItem( key, '1' );
			} catch ( error ) {
				// Ignore.
			}

			post( settings.viewUrl, { product: productId } ).catch( function () {} );
		}, { threshold: 0.5 } );

		observer.observe( box );
	}


	/* ==========================================================================
	   05. Cart suggestions
	   ========================================================================== */

	function initCartSuggestions( section ) {
		section.querySelectorAll( 'button.cobuyo-cart__add' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				button.disabled = true;
				button.classList.add( 'is-loading' );

				addToCart( {
					main: 0,
					mode: 'cart',
					items: JSON.stringify( [ { id: parseInt( button.getAttribute( 'data-product' ), 10 ), variation: 0 } ] )
				} ).then( function ( response ) {
					if ( ! response || ! response.success ) {
						throw new Error();
					}

					// The cart page must show the new line and totals.
					window.location.reload();
				} ).catch( function () {
					button.disabled = false;
					button.classList.remove( 'is-loading' );
					window.alert( i18n.error ); // eslint-disable-line no-alert
				} );
			} );
		} );
	}


	/* ==========================================================================
	   06. Start
	   ========================================================================== */

	function start() {
		document.querySelectorAll( '.cobuyo[data-cobuyo]' ).forEach( initBox );
		document.querySelectorAll( '.cobuyo-cart' ).forEach( initCartSuggestions );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}

} )();
