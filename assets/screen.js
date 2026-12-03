/**
 * Small helpers on the plugin screen. Without JavaScript the screen works as before: all
 * log rows show, and the sidebar button is a plain link to the Email Canary option.
 *
 * - Recent tests: the newest rows show; "Show all" opens the older ones.
 * - "Send test alert" sends to the saved webhook URL, so it waits while the field holds
 *   another URL, and the last-delivery line (about the saved URL) hides.
 * - The sidebar button selects the Email Canary option and moves the focus to its field.
 */
( function () {
	'use strict';

	var log = document.getElementById( 'nanopost-email-check-log' );

	// Recent tests. canary.js can replace the log's content: then it folds again.
	function fold() {
		if ( log ) {
			log.classList.add( 'npec-js', 'npec-folded' );
		}
	}
	fold();
	document.addEventListener( 'npec:log', fold );

	document.addEventListener( 'click', function ( event ) {
		var more = event.target.closest ? event.target.closest( '.npec-more button' ) : null;
		if ( more && log ) {
			if ( ! more.dataset.more ) {
				more.dataset.more = more.textContent;
			}
			var folded = log.classList.toggle( 'npec-folded' );
			more.setAttribute( 'aria-expanded', folded ? 'false' : 'true' );
			more.textContent = folded ? more.dataset.more : more.dataset.less;
			return;
		}

		var pick = event.target.closest ? event.target.closest( '.npec-pick-canary' ) : null;
		var radio = document.getElementById( 'nanopost_email_check_where_canary' );
		if ( pick && radio ) {
			event.preventDefault();
			if ( ! radio.disabled && ! radio.checked ) {
				radio.checked = true;
				radio.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
			}
			var field = document.getElementById( 'nanopost_email_check_alert_email' );
			var target = field && field.offsetParent ? field : radio;
			target.scrollIntoView( { block: 'center' } );
			target.focus( { preventScroll: true } );
		}
	} );

	// "Send test alert".
	var url = document.getElementById( 'nanopost_email_check_webhook_url' );
	var row = document.getElementById( 'nanopost-email-check-test-alert' );
	var button = row ? row.querySelector( 'button[type="submit"]' ) : null;
	var note = row ? row.querySelector( '[data-edited]' ) : null;
	var delivery = document.querySelector( '.npec-delivery' );
	if ( url && button && note ) {
		var saved = url.getAttribute( 'data-saved' ) || '';
		var plain = note.textContent;
		url.addEventListener( 'input', function () {
			var edited = url.value.trim() !== saved;
			button.disabled = edited;
			note.textContent = edited ? note.getAttribute( 'data-edited' ) : plain;
			if ( delivery ) {
				delivery.hidden = edited;
			}
		} );
	}
} )();
