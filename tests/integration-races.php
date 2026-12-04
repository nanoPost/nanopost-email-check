<?php
/**
 * Answers in the wrong order, overlapping saves, a replaced key, old evidence and the
 * uninstall of a copied site. Loaded by integration.php, before integration-screen.php.
 *
 * @package NanoPost_Email_Check
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.Files.FileName, Squiz.Commenting.FunctionComment.Missing, WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Test file, not shipped; DOM properties are camelCase.

defined( 'ABSPATH' ) || exit;

// ---------------------------------------------------------------------------------------
np_section( 'Races: a connect answer belongs to its own token' );
np_reset();
// While the first connect waits for its answer, another request starts a connect for
// another address: its token replaces the first one.
$np_race = static function ( $pre, $args, $url ) {
	static $done = false;
	if ( ! $done && false !== strpos( $url, '/connect' ) ) {
		$done = true;
		NanoPost_Email_Check_Connection::begin( 'second@example.com' );
	}
	return $pre;
};
add_filter( 'pre_http_request', $np_race, 5, 3 );
np_app_answer(
	201,
	array(
		'address'   => 'canary+first@nanopost.example',
		'check_url' => 'https://app.example/checks/FIRST',
		'check'     => np_app_block( 'unconfirmed', 'first@example.com', 'pending' ),
	)
);
$np_call = NanoPost_Email_Check_App::connect( 'first@example.com' );
remove_filter( 'pre_http_request', $np_race, 5 );
np_app_take();
$np_conn = NanoPost_Email_Check_Connection::get();
np_assert( ! $np_call['ok'] && 'superseded' === $np_call['error'], 'the older answer is refused: a newer connect replaced its token', $np_call );
np_assert( '' === $np_conn['address'] && 'second@example.com' === $np_conn['pending_for'] && 'second@example.com' === $np_conn['alert_email'], 'the newer connect stays pending, with its own address; no address from the older answer', $np_conn );
np_assert( null === NanoPost_Email_Check_Canary::block(), 'the older answer stores no state' );
np_assert( false === NanoPost_Email_Check_Connection::save_from_connect( array( 'address' => 'canary+x@nanopost.example' ), '', 'not-the-token' ), 'save_from_connect: another token saves nothing' );

// ---------------------------------------------------------------------------------------
np_section( 'Races: a late answer changes nothing' );
np_reset();
np_app_connect();
add_filter( 'pre_wp_mail', '__return_true' );
np_app_answer( 202, array( 'check' => np_block() ) );
$np_r = NanoPost_Email_Check_Plugin::run_checks( 'scheduled' )[0];
remove_filter( 'pre_wp_mail', '__return_true' );
np_app_take();
wp_unschedule_hook( NanoPost_Email_Check_Canary::FETCH_HOOK );
$np_now = time();
NanoPost_Email_Check_Canary::take(
	array(
		'check' => np_block(
			array(
				'observed_at' => gmdate( 'Y-m-d\TH:i:s\Z', $np_now ),
				'check_url'   => 'https://app.example/checks/NEW',
				'last_test'   => array(
					'test_id' => $np_r->test_id,
					'sent_at' => gmdate( 'Y-m-d\TH:i:s\Z', $np_now - 120 ),
					'arrival' => 'arrived',
				),
			)
		),
	)
);
$np_row = static function () use ( $np_r ) {
	foreach ( NanoPost_Email_Check_Log::all() as $np_one ) {
		if ( $np_r->test_id === $np_one->test_id ) {
			return $np_one->canary;
		}
	}
	return array();
};
np_assert( 'arrived' === $np_row()['arrival'], 'control: the newer block marks the row arrived', $np_row() );
NanoPost_Email_Check_Canary::take(
	array(
		'check' => np_block(
			array(
				'observed_at' => gmdate( 'Y-m-d\TH:i:s\Z', $np_now - 300 ),
				'check_url'   => 'https://app.example/checks/OLD',
				'last_test'   => array(
					'test_id' => $np_r->test_id,
					'sent_at' => gmdate( 'Y-m-d\TH:i:s\Z', $np_now - 120 ),
					'arrival' => 'waiting',
				),
			)
		),
	)
);
np_assert( 'arrived' === $np_row()['arrival'], 'an older block does not set the row back to waiting', $np_row() );
np_assert( 'https://app.example/checks/NEW' === NanoPost_Email_Check_Connection::get()['check_url'], 'an older block does not change the page link', NanoPost_Email_Check_Connection::get()['check_url'] );
NanoPost_Email_Check_Canary::take_test_answer(
	array(
		'test_id' => $np_r->test_id,
		'status'  => 'waiting',
	)
);
np_assert( 'arrived' === $np_row()['arrival'], 'a late "waiting" for one test does not replace "arrived"', $np_row() );

// ---------------------------------------------------------------------------------------
np_section( 'Races: old evidence is not a green verdict' );
$np_old = gmdate( 'Y-m-d\TH:i:s\Z', time() - 3 * DAY_IN_SECONDS );
update_option(
	NanoPost_Email_Check_Canary::OPTION,
	array(
		'block'  => np_block(
			array(
				'observed_at'      => $np_old,
				'next_expected_by' => gmdate( 'Y-m-d\TH:i:s\Z', time() - 2 * DAY_IN_SECONDS ),
				'last_arrival'     => array(
					'received_at' => $np_old,
					'test_id'     => 'aaaaaaaaaaaa',
					'spf'         => 'pass',
					'dkim'        => 'pass',
					'dmarc'       => 'pass',
				),
			)
		),
		'got_at' => time() - 3 * DAY_IN_SECONDS,
	)
);
$np_title = np_xpath( np_render_screen() )->query( '//div[@id="nanopost-email-check-verdict"]//h2' )->item( 0 )->textContent;
np_assert( 'Email is arriving.' !== $np_title, 'three-day-old arrival: not "Email is arriving."', $np_title );
np_reset();

// ---------------------------------------------------------------------------------------
np_section( 'Races: a replaced account key' );
np_reset();
NanoPost_Email_Check_Key::forget();
$np_key_now = 'key-old';
$np_key_f   = static function () use ( &$np_key_now ) {
	return $np_key_now;
};
add_filter( 'nanopost_email_check_account_key', $np_key_f, 99 );
// The key connects only from a public site address; the CI site is localhost.
$np_key_home = static function () {
	return 'https://shop.example.com';
};
add_filter( 'home_url', $np_key_home );
// The old key's connect timed out: its token stays pending, and it waits an hour.
NanoPost_Email_Check_Connection::begin( 'key:' . NanoPost_Email_Check_Key::fingerprint( 'key-old' ), '' );
update_option(
	NanoPost_Email_Check_Key::OPTION,
	array(
		'next_try'    => time() + HOUR_IN_SECONDS,
		'waiting_for' => NanoPost_Email_Check_Key::fingerprint( 'key-old' ),
	),
	false
);
np_assert( 'waiting' === NanoPost_Email_Check_Key::blocked_reason(), 'control: the old key waits an hour', NanoPost_Email_Check_Key::blocked_reason() );
$np_key_now = 'key-new';
np_assert( '' === NanoPost_Email_Check_Key::blocked_reason(), 'a new key is not blocked by the old key\'s pending token or its wait', NanoPost_Email_Check_Key::blocked_reason() );
NanoPost_Email_Check_Connection::begin( 'owner@example.com' );
np_assert( 'connected' === NanoPost_Email_Check_Key::blocked_reason(), 'a pending "Turn on" with an address still blocks the key', NanoPost_Email_Check_Key::blocked_reason() );
remove_filter( 'nanopost_email_check_account_key', $np_key_f, 99 );
remove_filter( 'home_url', $np_key_home );
NanoPost_Email_Check_Key::forget();
np_reset();
