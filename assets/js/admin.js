/**
 * Cobuyo – admin page script
 *
 * 01. Show/hide fields that depend on a toggle
 * 02. Color code next to the color picker
 * 03. "Rebuild from orders" in batches
 */
( function () {
	'use strict';

	var data = window.cobuyoAdmin || {};
	var i18n = data.i18n || {};


	/* ==========================================================================
	   01. Dependent fields
	   ========================================================================== */

	function initDepends() {
		document.querySelectorAll( '.cobuyo-field[data-depends]' ).forEach( function ( field ) {
			var toggle = document.getElementById( field.getAttribute( 'data-depends' ) );

			if ( ! toggle ) {
				return;
			}

			var sync = function () {
				field.hidden = ! toggle.checked;
			};

			toggle.addEventListener( 'change', sync );
			sync();
		} );
	}


	/* ==========================================================================
	   02. Color code
	   ========================================================================== */

	function initColors() {
		document.querySelectorAll( '.cobuyo-color input[type="color"]' ).forEach( function ( input ) {
			var code = input.parentNode.querySelector( 'code' );

			input.addEventListener( 'input', function () {
				if ( code ) {
					code.textContent = input.value.toUpperCase();
				}
			} );
		} );
	}


	/* ==========================================================================
	   03. Rebuild from orders
	   ========================================================================== */

	function initRebuild() {
		var button   = document.getElementById( 'cobuyo-rebuild' );
		var status   = document.getElementById( 'cobuyo-rebuild-status' );
		var progress = document.getElementById( 'cobuyo-progress' );

		if ( ! button ) {
			return;
		}

		function step( page ) {
			var body = new URLSearchParams();
			body.append( 'action', 'cobuyo_rebuild' );
			body.append( 'nonce', data.nonce );
			body.append( 'page', page );

			fetch( data.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			} ).then( function ( response ) {
				return response.json();
			} ).then( function ( response ) {
				if ( ! response || ! response.success ) {
					throw new Error();
				}

				var result = response.data;

				if ( result.done ) {
					status.textContent = ( i18n.done || '' ).replace( '%1$d', result.orders ).replace( '%2$d', result.pairs );
					progress.hidden    = true;
					button.disabled    = false;

					// Show the new numbers and pairs table.
					window.setTimeout( function () {
						window.location.reload();
					}, 1500 );
					return;
				}

				status.textContent = ( i18n.progress || '' ).replace( '%d', result.orders );
				step( page + 1 );
			} ).catch( function () {
				status.textContent = i18n.error || 'Error';
				progress.hidden    = true;
				button.disabled    = false;
			} );
		}

		button.addEventListener( 'click', function () {
			button.disabled    = true;
			progress.hidden    = false;
			status.textContent = ( i18n.progress || '' ).replace( '%d', 0 );
			step( 1 );
		} );
	}


	/* ---------- Start ---------- */

	document.addEventListener( 'DOMContentLoaded', function () {
		initDepends();
		initColors();
		initRebuild();
	} );

} )();
