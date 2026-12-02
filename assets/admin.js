/**
 * Oblique AI Crawler Monitor — Admin JavaScript
 *
 * Confirm dialogs for destructive buttons, copy-to-clipboard with a toast,
 * and the Settings section menu highlight.
 *
 * @package Oblique_AI_Scout
 */

( function ( $ ) {
	'use strict';

	var i18n = ( window.obliqueScout && window.obliqueScout.i18n ) || {};

	var ObliqueScout = {
		init: function () {
			this.bindConfirm();
			this.bindCopyButton();
			this.bindSectionNav();
		},

		/**
		 * Buttons with data-confirm="delete|purge" ask before submitting.
		 */
		bindConfirm: function () {
			var messages = {
				'delete': i18n.confirmDelete || 'Delete selected entries?',
				purge: i18n.confirmPurge || 'Permanently delete ALL log data? This cannot be undone.'
			};

			$( document ).on( 'click', '.oais-confirm', function ( e ) {
				var key = $( this ).data( 'confirm' );
				/* eslint-disable-next-line no-alert */
				if ( messages[ key ] && ! window.confirm( messages[ key ] ) ) {
					e.preventDefault();
				}
			} );
		},

		/**
		 * Copy-to-clipboard for the cache-exclusion patterns.
		 */
		bindCopyButton: function () {
			$( '#oblique-copy-btn' ).on( 'click', function ( e ) {
				var el = document.getElementById( 'oblique-ua-patterns' );

				e.preventDefault();
				if ( ! el ) {
					return;
				}

				// The Clipboard API needs a secure context (HTTPS or localhost).
				if ( navigator.clipboard && window.isSecureContext ) {
					navigator.clipboard.writeText( el.innerText ).then( function () {
						ObliqueScout.showToast( i18n.copied || 'Copied to clipboard!' );
					}, function () {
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
		 * @param {HTMLElement} el Element whose text should be selected.
		 */
		selectForManualCopy: function ( el ) {
			var range     = document.createRange();
			var selection = window.getSelection();

			range.selectNodeContents( el );
			selection.removeAllRanges();
			selection.addRange( range );
			el.focus();
			ObliqueScout.showToast( i18n.copyFail || 'Press Ctrl+C (Cmd+C on Mac) to copy the selected patterns.' );
		},

		/**
		 * Show a toast message (also announced by screen readers: role="status").
		 *
		 * @param {string} message Text to show.
		 */
		showToast: function ( message ) {
			var $toast = $( '#oblique-toast' );
			if ( ! $toast.length ) {
				return;
			}

			$toast.text( message ).removeClass( 'oais-toast--visible' );
			void $toast[ 0 ].offsetWidth; // Restart the transition.
			$toast.addClass( 'oais-toast--visible' );

			clearTimeout( ObliqueScout.toastTimer );
			ObliqueScout.toastTimer = setTimeout( function () {
				$toast.removeClass( 'oais-toast--visible' );
			}, 2400 );
		},

		/**
		 * Settings: highlight the menu link of the section in view.
		 */
		bindSectionNav: function () {
			var $links = $( '.oais-nav a' );
			if ( ! $links.length ) {
				return;
			}

			function setCurrent( id ) {
				$links.removeClass( 'is-current' ).removeAttr( 'aria-current' );
				$links.filter( '[href="#' + id + '"]' ).addClass( 'is-current' ).attr( 'aria-current', 'location' );
			}

			$links.on( 'click', function () {
				setCurrent( this.getAttribute( 'href' ).slice( 1 ) );
			} );

			if ( 'IntersectionObserver' in window ) {
				var observer = new IntersectionObserver( function ( entries ) {
					entries.forEach( function ( entry ) {
						if ( entry.isIntersecting ) {
							setCurrent( entry.target.id );
						}
					} );
				}, { rootMargin: '-20% 0px -70% 0px' } );

				$( '.oais-section' ).each( function () {
					observer.observe( this );
				} );
			}
		}
	};

	$( function () {
		ObliqueScout.init();
	} );
}( jQuery ) );
