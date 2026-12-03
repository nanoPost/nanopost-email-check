<?php
/**
 * The plugin screen after the 1.11.0 UI review: the verdict for stopped schedules, the
 * help links, the log order and fold, the webhook test button, and the confirm states.
 * Loaded by integration.php.
 *
 * @package NanoPost_Email_Check
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Test file, not shipped; DOM properties are camelCase.

defined( 'ABSPATH' ) || exit;

// ---------------------------------------------------------------------------------------
np_section( 'Screen: verdict when the schedule stopped' );
np_reset();
NanoPost_Email_Check_Log::add( new NanoPost_Email_Check_Result( 'wp_mail', 'scheduled', true, '', 'owner@example.com', time() - 3 * DAY_IN_SECONDS ) );
wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', NanoPost_Email_Check_Scheduler::HOOK );
np_schedule_state( time() - 9 * DAY_IN_SECONDS, time() - 3 * DAY_IN_SECONDS );
$np_x     = np_xpath( np_render_screen() );
$np_title = $np_x->query( '//div[@id="nanopost-email-check-verdict"]//h2' )->item( 0 );
np_assert( 'Scheduled tests have stopped.' === $np_title->textContent && false !== strpos( $np_title->getAttribute( 'class' ), 'npec-title-warn' ), 'stopped, last test passed: the stop is the amber title, not "Email is sending."', $np_title->textContent );
$np_verdict = $np_x->query( '//div[@id="nanopost-email-check-verdict"]' )->item( 0 )->textContent;
np_assert( false !== strpos( $np_verdict, 'Last test ' ) && false === strpos( $np_verdict, 'Last test sent' ), 'the last test stays as a fact: "Last test", never "Last test sent"', $np_verdict );
np_assert( false === strpos( $np_verdict, 'The schedule stopped.' ) && false !== strpos( $np_verdict, 'No scheduled check has finished since' ), 'the title says it, so the paragraph does not repeat "The schedule stopped."', $np_verdict );

NanoPost_Email_Check_Log::add( new NanoPost_Email_Check_Result( 'wp_mail', 'manual', false, 'SMTP Error: Could not authenticate.', 'owner@example.com' ) );
$np_verdict = np_xpath( np_render_screen() )->query( '//div[@id="nanopost-email-check-verdict"]' )->item( 0 )->textContent;
np_assert( false !== strpos( $np_verdict, 'The last test could not be sent.' ) && false !== strpos( $np_verdict, 'The schedule stopped.' ) && false === strpos( $np_verdict, 'Last test sent' ), 'a failed last test keeps its red title; the stop shows under it', $np_verdict );
wp_clear_scheduled_hook( NanoPost_Email_Check_Scheduler::HOOK );
delete_option( NanoPost_Email_Check_Scheduler::STATE_OPTION );

// ---------------------------------------------------------------------------------------
np_section( 'Screen: log first, folded after 5 rows' );
np_reset();
for ( $np_i = 7; $np_i > 0; $np_i-- ) {
	NanoPost_Email_Check_Log::add( new NanoPost_Email_Check_Result( 'wp_mail', 'scheduled', true, '', 'owner@example.com', time() - $np_i * HOUR_IN_SECONDS ) );
}
$np_x = np_xpath( np_render_screen() );
np_assert( 1 === $np_x->query( '//div[@id="nanopost-email-check-log"]/following-sibling::form[@id="nanopost-email-check-settings"]' )->length, 'Recent tests comes before the settings' );
np_assert( 5 === $np_x->query( '//table[contains(@class,"npec-log")]/tbody[not(@class)]/tr' )->length && 2 === $np_x->query( '//table[contains(@class,"npec-log")]/tbody[@class="npec-older"]/tr' )->length, 'the newest 5 rows first, the older ones in their own body' );
np_assert( 'Show all 7 tests' === trim( $np_x->query( '//p[@class="npec-more"]/button' )->item( 0 )->textContent ), '"Show all 7 tests"' );
np_assert( 7 === $np_x->query( '//td[@class="npec-sent-to" and @data-label="Sent to"]' )->length, 'each "Sent to" cell has its label for the phone layout' );
np_assert( wp_script_is( 'nanopost-email-check-screen', 'enqueued' ), 'the screen script is loaded' );

np_reset();
NanoPost_Email_Check_Log::add( new NanoPost_Email_Check_Result( 'wp_mail', 'manual', true, '', 'owner@example.com' ) );
$np_x = np_xpath( np_render_screen() );
np_assert( 0 === $np_x->query( '//tbody[@class="npec-older"]' )->length && 0 === $np_x->query( '//p[@class="npec-more"]' )->length, 'a short log: no fold, no button' );

// ---------------------------------------------------------------------------------------
np_section( 'Screen: webhook' );
np_reset();
update_option( NanoPost_Email_Check_Settings::OPTION, array( 'webhook_url' => 'https://hooks.slack.com/services/T000/B000/XXXX' ) );
$np_x     = np_xpath( np_render_screen() );
$np_input = $np_x->query( '//input[@id="nanopost_email_check_webhook_url"]' )->item( 0 );
np_assert( $np_input->getAttribute( 'value' ) === $np_input->getAttribute( 'data-saved' ) && '' !== $np_input->getAttribute( 'data-saved' ), 'the field carries the saved URL, for the test button' );
np_assert( 1 === $np_x->query( '//p[@id="nanopost-email-check-test-alert"]/span[@data-edited="Save this URL before you send a test alert."]' )->length, 'the test button has its text for an edited URL' );
$np_help = $np_x->query( '//input[@id="nanopost_email_check_webhook_url"]/following-sibling::p[contains(@class,"description")]' )->item( 0 )->textContent;
np_assert( false !== strpos( $np_help, 'Leave empty to turn off chat alerts.' ) && false === strpos( $np_help, 'no outside requests' ), 'webhook help: an empty field turns off chat alerts (Email Canary still calls nanoPost)', $np_help );

// ---------------------------------------------------------------------------------------
np_section( 'Screen: help links for each Email Canary warning' );
np_reset();
np_app_connect();
$np_put = static function ( $extra ) {
	update_option(
		NanoPost_Email_Check_Canary::OPTION,
		array(
			'block'  => np_block( $extra ),
			'got_at' => time(),
		)
	);
};
NanoPost_Email_Check_Log::add( new NanoPost_Email_Check_Result( 'wp_mail', 'scheduled', true, '', 'owner@example.com', time() - 120 ) );
$np_put( array() );
$np_link = np_xpath( np_render_screen() )->query( '//div[@id="nanopost-email-check-verdict"]//a[contains(.,"What these results mean")]' )->item( 0 );
np_assert( null !== $np_link && false !== strpos( $np_link->getAttribute( 'href' ), '/email-check-plugin/auth-results/' ) && '#dkim-not-signed' === substr( $np_link->getAttribute( 'href' ), -16 ), 'the labels link to the results page, at the first result that is not a pass', null === $np_link ? '' : $np_link->getAttribute( 'href' ) );

$np_pass = array(
	'received_at' => gmdate( 'Y-m-d\TH:i:s\Z', time() - 60 ),
	'test_id'     => 'aaaaaaaaaaaa',
	'spf'         => 'pass',
	'dkim'        => 'pass',
	'dmarc'       => 'pass',
);
$np_put( array( 'last_arrival' => $np_pass ) );
$np_link = np_xpath( np_render_screen() )->query( '//div[@id="nanopost-email-check-verdict"]//a[contains(.,"What these results mean")]' )->item( 0 );
np_assert( null !== $np_link && '#spf-dkim-or-dmarc-passed' === substr( $np_link->getAttribute( 'href' ), -25 ), 'all passed: the part for a pass', null === $np_link ? '' : $np_link->getAttribute( 'href' ) );
np_assert( 'https://nanopo.st/email-check-plugin/auth-results/?utm_source=wp-admin&utm_medium=email-check&utm_content=log#spf-did-not-pass' === NanoPost_Email_Check_Help::auth_results( array( 'spf' => 'fail', 'dkim' => 'pass', 'dmarc' => 'fail' ), NanoPost_Email_Check_Help::PLACE_LOG ), 'the first result that is not a pass decides the part' );
np_assert( '#spf-soft-fail' === substr( NanoPost_Email_Check_Help::auth_results( array( 'spf' => 'softfail', 'dkim' => 'pass', 'dmarc' => 'pass' ) ), -14 ) && '#dmarc-no-record' === substr( NanoPost_Email_Check_Help::auth_results( array( 'spf' => 'pass', 'dkim' => 'pass', 'dmarc' => 'none' ) ), -16 ) && '#other-results' === substr( NanoPost_Email_Check_Help::auth_results( array( 'spf' => 'temperror', 'dkim' => 'pass', 'dmarc' => 'pass' ) ), -14 ), 'soft fail, no record and other results have their parts' );

$np_missing_block = static function ( $reason ) {
	return array(
		'arrival'          => 'missing',
		'next_expected_by' => null,
		'last_arrival'     => null,
		'last_test'        => array(
			'test_id' => 'dddddddddddd',
			'sent_at' => gmdate( 'Y-m-d\TH:i:s\Z', time() - 1800 ),
			'arrival' => 'missing',
			'reason'  => $reason,
		),
	);
};
$np_put( $np_missing_block( null ) );
$np_link = np_xpath( np_render_screen() )->query( '//p[contains(@class,"nanopost-email-check-problem")]//a[contains(.,"What to do")]' )->item( 0 );
np_assert( null !== $np_link && '#when-a-test-email-does-not-arrive' === substr( $np_link->getAttribute( 'href' ), -34 ) && false !== strpos( $np_link->getAttribute( 'href' ), '/email-check-plugin/canary/' ), 'a missing test with no help link from nanoPost: the help page part for it', null === $np_link ? '' : $np_link->getAttribute( 'href' ) );
$np_put( $np_missing_block( 'refused_spf' ) );
$np_link = np_xpath( np_render_screen() )->query( '//p[contains(@class,"nanopost-email-check-problem")]//a[contains(.,"What to do")]' )->item( 0 );
np_assert( null !== $np_link && '#refused-spf' === substr( $np_link->getAttribute( 'href' ), -12 ), 'a refusal with no help link from nanoPost: its part of the results page', null === $np_link ? '' : $np_link->getAttribute( 'href' ) );
np_assert( '' === NanoPost_Email_Check_Help::refusal( 'dns_changed' ) && '#refused-message-size' === substr( NanoPost_Email_Check_Help::refusal( 'refused_size' ), -21 ), 'refusal anchors only for refused_* codes' );

// ---------------------------------------------------------------------------------------
np_section( 'Screen: confirm and stopped states' );
$np_put(
	array(
		'alerts_to' => array(
			array(
				'email' => 'owner@example.com',
				'state' => 'confirmed',
			),
			array(
				'email' => 'new@example.com',
				'state' => 'pending',
			),
		),
	)
);
$np_area = np_xpath( np_render_screen() )->query( '//div[@id="nanopost-email-check-canary"]' )->item( 0 )->textContent;
np_assert( false !== strpos( $np_area, 'Alerts go to owner@example.com.' ) && false !== strpos( $np_area, 'New alert address: new@example.com. Open the email we sent there and click its confirm link. Until then, alerts go to the current address.' ), 'a change: the current address, then the new one with the step to take', $np_area );

$np_put(
	array(
		'watching'       => 'stopped',
		'stopped_reason' => 'owner',
	)
);
$np_x    = np_xpath( np_render_screen() );
$np_link = $np_x->query( '//div[@id="nanopost-email-check-canary"]//a[contains(.,"Open in nanoPost")]' )->item( 0 );
np_assert( null !== $np_link && 'https://app.example/checks/01JD' === $np_link->getAttribute( 'href' ), 'stopped: the history link shows next to the state, outside the folded option' );
np_assert( 1 === $np_x->query( '//aside[@id="nanopost-email-check-offer"]//a[contains(@class,"npec-pick-canary") and .="Turn it on again"]' )->length, 'stopped: the side box button says "Turn it on again"' );
// The site stays connected: the uninstall test after this file needs a connection.
