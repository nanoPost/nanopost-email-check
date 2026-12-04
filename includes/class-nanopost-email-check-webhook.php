<?php
/**
 * Optional webhook alert.
 *
 * @package NanoPost_Email_Check
 */

defined( 'ABSPATH' ) || exit;

/**
 * Posts a JSON message to the URL the owner entered: on every failed check, and once on the
 * first passing check after a failure. With no URL set, it makes no outside requests.
 */
class NanoPost_Email_Check_Webhook {

	const STATE_OPTION = 'nanopost_email_check_webhook_state';
	const TIMEOUT      = 5;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'nanopost_email_check_result', array( __CLASS__, 'on_result' ) );
	}

	/**
	 * Decide whether a result needs a webhook message, and send it.
	 *
	 * @param NanoPost_Email_Check_Result $result Result.
	 */
	public static function on_result( $result ) {
		if ( ! $result instanceof NanoPost_Email_Check_Result ) {
			return;
		}

		$url = NanoPost_Email_Check_Settings::webhook_url();
		if ( '' === $url ) {
			return;
		}

		$state = self::state();

		// A new URL starts fresh: no recovery message for a failure that went to another URL.
		$url_hash = md5( $url );
		if ( $state['url_hash'] !== $url_hash ) {
			$state['last_status'] = array();
			$state['url_hash']    = $url_hash;
		}

		$previous = isset( $state['last_status'][ $result->check ] ) ? $state['last_status'][ $result->check ] : '';

		// Connected to nanoPost, and nanoPost took the announce call: nanoPost alerts on
		// this failure and sends the recovery, so the plugin stays quiet and forgets its
		// own state. A recovery after the plugin's own fallback alert (sent when the call
		// failed, which nanoPost never saw) still goes out below.
		// The same when nanoPost answered 401: the connection had ended (for example the
		// owner disconnected the site in nanoPost, which then refuses mail to its address).
		// The screen shows "Reconnect", and the next test goes to the recipient setting,
		// where a real mail problem alerts as usual.
		// Not when Email Canary does not watch (ANNOUNCE_UNWATCHED: not confirmed, stopped,
		// over the limit): it sends no alert then, so the plugin's webhook alerts as when
		// not connected.
		if ( in_array( $result->announce, array( NanoPost_Email_Check_Result::ANNOUNCE_OK, NanoPost_Email_Check_Result::ANNOUNCE_ENDED ), true ) && ! $result->passed ) {
			if ( '' !== $previous ) {
				unset( $state['last_status'][ $result->check ] );
				update_option( self::STATE_OPTION, $state, false );
			}
			return;
		}

		if ( $result->passed && 'fail' !== $previous ) {
			// Passing, and nothing to recover from: stay quiet.
			return;
		}

		$status   = $result->passed ? 'pass' : 'fail';
		$delivery = self::send( $url, self::payload( $result, $url ) );

		// Remember the status only once the receiver has it. A failed recovery message is
		// sent again on the next pass.
		if ( $delivery['ok'] ) {
			$state['last_status'][ $result->check ] = $status;
		}
		$state['last_delivery'] = $delivery;
		update_option( self::STATE_OPTION, $state, false );
	}

	/**
	 * Forget the delivered status of one check, so no recovery message follows for a
	 * failure the other side alerted on. Used when the site connects to or disconnects
	 * from nanoPost.
	 *
	 * @param string $check Check id.
	 */
	public static function reset_check( $check ) {
		$stored = get_option( self::STATE_OPTION, array() );
		if ( is_array( $stored ) && isset( $stored['last_status'][ $check ] ) ) {
			unset( $stored['last_status'][ $check ] );
			update_option( self::STATE_OPTION, $stored, false );
		}
	}

	/**
	 * Message body. Google Chat rejects unknown fields, so it gets only "text".
	 *
	 * @param NanoPost_Email_Check_Result $result Result.
	 * @param string                      $url    Webhook URL.
	 * @return array
	 */
	public static function payload( NanoPost_Email_Check_Result $result, $url ) {
		$site = home_url();
		$name = self::site_name();
		$mail = 'wp_mail' === $result->check;

		// "[Email Check]" says which part speaks; "[Email Canary]" messages come from nanoPost.
		if ( $result->passed ) {
			$text = $mail
				/* translators: %s: site address without https://. */
				? sprintf( __( '[Email Check] %s can send its test email again.', 'nanopost-email-check' ), $name )
				/* translators: %s: site address without https://. */
				: sprintf( __( '[Email Check] A check passed again on %s.', 'nanopost-email-check' ), $name );
		} else {
			$text = $mail
				/* translators: 1: site address without https://, 2: error text. */
				? sprintf( __( '[Email Check] %1$s could not send its test email: %2$s', 'nanopost-email-check' ), $name, self::escape_markup( $result->error_message() ) )
				/* translators: 1: site address without https://, 2: error text. */
				: sprintf( __( '[Email Check] A check failed on %1$s: %2$s', 'nanopost-email-check' ), $name, self::escape_markup( $result->error_message() ) );
		}
		$text .= self::details_line();

		if ( self::is_google_chat( $url ) ) {
			return array( 'text' => $text );
		}

		return array(
			'text'   => $text,
			'site'   => $site,
			'status' => $result->passed ? 'pass' : 'fail',
			'error'  => $result->passed ? '' : $result->error_message(),
			'time'   => gmdate( 'c', $result->time ),
		);
	}

	/**
	 * The last line of every message: a link to the plugin screen, so the alert gives a way
	 * to act (contract, "Webhook texts"). Escaped like the rest of the text.
	 *
	 * @return string "\n" and the line.
	 */
	public static function details_line() {
		/* translators: %s: URL of the plugin screen in wp-admin. */
		return "\n" . self::escape_markup( sprintf( __( 'Details: %s', 'nanopost-email-check' ), NanoPost_Email_Check_Admin::page_url() ) );
	}

	/**
	 * The site address without the scheme and trailing slash, as messages name the site.
	 *
	 * @return string
	 */
	public static function site_name() {
		return (string) preg_replace( '#^https?://#i', '', untrailingslashit( home_url() ) );
	}

	/**
	 * Post a sample alert, marked as a test, to the saved URL. The delivery is recorded,
	 * marked as a test; the status per check is not changed, so a test neither starts an
	 * alert nor ends one.
	 *
	 * @return array|null Delivery record, or null when no URL is saved.
	 */
	public static function send_test() {
		$url = NanoPost_Email_Check_Settings::webhook_url();
		if ( '' === $url ) {
			return null;
		}

		$delivery         = self::send( $url, self::test_payload( $url ) );
		$delivery['test'] = true;

		$state                  = self::state();
		$state['last_delivery'] = $delivery;
		update_option( self::STATE_OPTION, $state, false );

		return $delivery;
	}

	/**
	 * Test message body: the fields of a failure alert, so receivers handle it the same
	 * way, plus "test": true. The text and the error say that no check failed. The text
	 * holds no error text from a check, so there is nothing in it to escape.
	 *
	 * @param string $url Webhook URL.
	 * @return array
	 */
	public static function test_payload( $url ) {
		$site = home_url();
		/* translators: %s: site address without https://. */
		$text = sprintf( __( '[Email Check] Test alert from %s. This is only a test of the webhook. No check failed.', 'nanopost-email-check' ), self::site_name() ) . self::details_line();

		if ( self::is_google_chat( $url ) ) {
			return array( 'text' => $text );
		}

		return array(
			'text'   => $text,
			'site'   => $site,
			'status' => 'fail',
			'error'  => __( 'Test alert. No check failed.', 'nanopost-email-check' ),
			'time'   => gmdate( 'c' ),
			'test'   => true,
		);
	}

	/**
	 * Make error text safe for chat receivers. The "error" field keeps the raw text.
	 *
	 * - Escape &, < and > as Slack documents, so the text cannot add mentions such as
	 *   <!channel> or disguised links such as <url|label>. Google Chat reads the same
	 *   syntax.
	 * - Put a zero-width space after the "@" of @everyone, @here, @channel and @all, so
	 *   Discord, Mattermost and Rocket.Chat do not notify everyone. Email addresses are
	 *   not changed.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function escape_markup( $text ) {
		$text = str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), $text );
		return (string) preg_replace( '/(?<![\w.+-])@(everyone|here|channel|all)\b/i', "@\u{200B}\$1", $text );
	}

	/**
	 * True for a Google Chat webhook URL.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_google_chat( $url ) {
		return 'chat.googleapis.com' === strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	}

	/**
	 * POST the JSON body. Uses wp_safe_remote_post(), so local and private addresses are refused.
	 *
	 * @param string $url     URL.
	 * @param array  $payload Body.
	 * @return array Delivery record: time, ok, detail.
	 */
	private static function send( $url, $payload ) {
		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout' => self::TIMEOUT,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'time'   => time(),
				'ok'     => false,
				'detail' => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		return array(
			'time'   => time(),
			'ok'     => $code >= 200 && $code < 300,
			'detail' => trim( $code . ' ' . wp_remote_retrieve_response_message( $response ) ),
		);
	}

	/**
	 * Stored state: last status delivered per check, the last delivery, and a hash of the URL
	 * the state belongs to.
	 *
	 * @return array
	 */
	public static function state() {
		$state = get_option( self::STATE_OPTION, array() );
		$state = is_array( $state ) ? $state : array();

		return array(
			'last_status'   => isset( $state['last_status'] ) && is_array( $state['last_status'] ) ? $state['last_status'] : array(),
			'last_delivery' => isset( $state['last_delivery'] ) && is_array( $state['last_delivery'] ) ? $state['last_delivery'] : array(),
			'url_hash'      => isset( $state['url_hash'] ) && is_string( $state['url_hash'] ) ? $state['url_hash'] : '',
		);
	}
}
