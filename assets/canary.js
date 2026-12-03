/**
 * The state of Email Canary on the plugin screen, while the site is connected.
 *
 * Asks the plugin (admin-ajax) once when the screen opens. The plugin asks nanoPost on the
 * server, at most once a minute; the token never comes here. When the state changed, the
 * answer has where tests go now and the new HTML of the verdict, the Email Canary part and
 * the log, made and escaped on the server. When where tests go changed, the page loads
 * again, so "Where tests go" shows the truth before the owner saves.
 */
( function () {
	'use strict';

	var cfg = window.nanopostEmailCheckCanary;
	var canary = document.getElementById( 'nanopost-email-check-canary' );
	var verdict = document.getElementById( 'nanopost-email-check-verdict' );
	var log = document.getElementById( 'nanopost-email-check-log' );
	if ( ! cfg || ! canary || ! window.fetch ) {
		return;
	}

	var body = new window.FormData();
	body.append( 'action', cfg.action );
	body.append( '_ajax_nonce', cfg.nonce );

	window
		.fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
		.then( function ( response ) {
			return response.json();
		} )
		.then( function ( answer ) {
			if ( ! answer || ! answer.success || ! answer.data.changed ) {
				return;
			}
			if ( cfg.where && answer.data.where && answer.data.where !== cfg.where ) {
				window.location.reload();
				return;
			}
			canary.innerHTML = answer.data.canary;
			if ( verdict && 'string' === typeof answer.data.status ) {
				verdict.innerHTML = answer.data.status;
			}
			if ( log && 'string' === typeof answer.data.log ) {
				log.innerHTML = answer.data.log;
				document.dispatchEvent( new window.Event( 'npec:log' ) );
			}
		} )
		.catch( function () {} );
} )();
