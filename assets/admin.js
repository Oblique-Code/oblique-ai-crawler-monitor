/**
 * Oblique AI Scout — Admin JavaScript
 *
 * Handles copy-to-clipboard for the cache-exclusion patterns and the toast notice.
 *
 * @package Oblique_AI_Scout
 */

( function ( $ ) {
	'use strict';

	var ObliqueScout = {
		/**
		 * Initialize on DOM ready.
		 */
		init: function () {
			this.bindCopyButton();
		},

		/**
		 * Copy-to-clipboard for bot patterns.
		 */
		bindCopyButton: function () {
			$( '#oblique-copy-btn' ).on( 'click', function ( e ) {
				e.preventDefault();

				var el   = document.getElementById( 'oblique-ua-patterns' );
				var btn  = this;
				var orig = btn.innerHTML;

				if ( ! el ) {
					return;
				}

				var onSuccess = function () {
					ObliqueScout.showToast();
					btn.textContent = '✅ ' + ( obliqueScout.i18n.copied || 'Copied!' );
					setTimeout( function () {
						btn.innerHTML = orig;
					}, 2000 );
				};

				// The Clipboard API needs a secure context (HTTPS or localhost).
				if ( navigator.clipboard && window.isSecureContext ) {
					navigator.clipboard.writeText( el.innerText ).then( onSuccess, function () {
						ObliqueScout.selectForManualCopy( el );
					} );
				} else {
					ObliqueScout.selectForManualCopy( el );
				}
			} );
		},

		/**
		 * Fallback: select the patterns so the user can press Ctrl/Cmd+C.
		 *
		 * Replaces the deprecated document.execCommand( 'copy' ).
		 *
		 * @param {HTMLElement} el Element whose text should be selected.
		 */
		selectForManualCopy: function ( el ) {
			var range     = document.createRange();
			var selection = window.getSelection();

			range.selectNodeContents( el );
			selection.removeAllRanges();
			selection.addRange( range );

			/* eslint-disable-next-line no-alert */
			window.alert( obliqueScout.i18n.copyFail || 'Please copy the selected patterns manually.' );
		},

		/**
		 * Show a centered toast notification.
		 */
		showToast: function () {
			var $toast = $( '#oblique-toast' );
			if ( ! $toast.length ) {
				return;
			}

			$toast.removeClass( 'oais-toast--visible' );

			// Force reflow so the animation restarts.
			void $toast[ 0 ].offsetWidth;

			$toast.addClass( 'oais-toast--visible' );

			setTimeout( function () {
				$toast.removeClass( 'oais-toast--visible' );
			}, 2200 );
		}
	};

	$( function () {
		ObliqueScout.init();
	} );
}( jQuery ) );
