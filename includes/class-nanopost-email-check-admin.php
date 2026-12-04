<?php
/**
 * Admin screen at Tools > Email Check.
 *
 * @package NanoPost_Email_Check
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings form, "Send test alert", "Send test now" and the result log.
 */
class NanoPost_Email_Check_Admin {

	const PAGE        = 'nanopost-email-check';
	const SEND_ACTION = 'nanopost_email_check_send';
	const CAPABILITY  = 'manage_options';
	const SEND_LOCK   = 'nanopost_email_check_send_lock';

	const TEST_ALERT_ACTION = 'nanopost_email_check_test_alert';
	const TEST_ALERT_LOCK   = 'nanopost_email_check_test_alert_lock';
	const TEST_ALERT_FORM   = 'nanopost-email-check-test-alert';

	/**
	 * Log rows shown before "Show all".
	 */
	const LOG_FIRST_ROWS = 5;

	const REVIEW_URL = 'https://wordpress.org/support/plugin/nanopost-email-check/reviews/#new-post';
	const FORUM_URL  = 'https://wordpress.org/support/plugin/nanopost-email-check/';

	/**
	 * The settings form posts here (admin-post.php): it saves the settings, then makes the
	 * one Email Canary change that "Where tests go" asks for (_docs/admin-screen.md).
	 */
	const SAVE_ACTION = 'nanopost_email_check_save';

	/**
	 * Form fields outside the settings option: the "Where tests go" choice, the choice the
	 * form was drawn with, and the Email Canary alert address.
	 */
	const WHERE_FIELD = 'nanopost_email_check_where';
	const SEEN_FIELD  = 'nanopost_email_check_where_seen';
	const ALERT_FIELD = 'nanopost_email_check_alert_email';
	const RESEND_FORM = 'nanopost-email-check-resend';

	const ALERT_EMAIL_ACTION = 'nanopost_email_check_alert_email';
	const RESULT_ACTION      = 'nanopost_email_check_test_result';
	const DISMISS_ENDED      = 'nanopost_email_check_dismiss_ended';
	const STATE_ACTION       = 'nanopost_email_check_canary_state';

	/**
	 * Per-user transient: the test to show proof for.
	 */
	const PROOF_PREFIX = 'nanopost_email_check_proof_';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_' . self::SEND_ACTION, array( __CLASS__, 'handle_send' ) );
		add_action( 'admin_post_' . self::TEST_ALERT_ACTION, array( __CLASS__, 'handle_test_alert' ) );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_' . self::ALERT_EMAIL_ACTION, array( __CLASS__, 'handle_alert_email' ) );
		add_action( 'admin_post_' . self::DISMISS_ENDED, array( __CLASS__, 'handle_dismiss_ended' ) );
		add_action( 'wp_ajax_' . self::RESULT_ACTION, array( __CLASS__, 'ajax_test_result' ) );
		add_action( 'wp_ajax_' . self::STATE_ACTION, array( __CLASS__, 'ajax_canary_state' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( NANOPOST_EMAIL_CHECK_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * URL of the plugin screen.
	 *
	 * @return string
	 */
	public static function page_url() {
		return admin_url( 'tools.php?page=' . self::PAGE );
	}

	/**
	 * Add the screen under Tools.
	 */
	public static function add_page() {
		add_management_page(
			__( 'nanoPost Email Check', 'nanopost-email-check' ),
			__( 'Email Check', 'nanopost-email-check' ),
			self::CAPABILITY,
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Add a "Settings" link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( self::page_url() ), esc_html__( 'Settings', 'nanopost-email-check' ) )
		);
		return $links;
	}

	/**
	 * Register the section and fields. The setting itself is registered on init.
	 */
	public static function register_settings() {
		add_settings_section( 'nanopost_email_check_main', __( 'Settings', 'nanopost-email-check' ), '__return_false', self::PAGE );

		add_settings_field(
			'nanopost_email_check_where',
			__( 'Where tests go', 'nanopost-email-check' ),
			array( __CLASS__, 'field_where' ),
			self::PAGE,
			'nanopost_email_check_main'
		);

		add_settings_field(
			'nanopost_email_check_interval',
			__( 'Test how often', 'nanopost-email-check' ),
			array( __CLASS__, 'field_interval' ),
			self::PAGE,
			'nanopost_email_check_main',
			array( 'label_for' => 'nanopost_email_check_interval' )
		);

		add_settings_field(
			'nanopost_email_check_webhook_url',
			__( 'Chat alerts', 'nanopost-email-check' ),
			array( __CLASS__, 'field_webhook_url' ),
			self::PAGE,
			'nanopost_email_check_main',
			array( 'label_for' => 'nanopost_email_check_webhook_url' )
		);
	}

	/**
	 * Webhook URL field, with "Send test alert" and the result of the last delivery.
	 */
	public static function field_webhook_url() {
		$settings = NanoPost_Email_Check_Settings::get();
		// data-saved: assets/screen.js compares the field with it. "Send test alert" sends to
		// the saved URL, so it waits while the field holds another one.
		printf(
			'<input type="url" class="large-text code" id="nanopost_email_check_webhook_url" name="%1$s[webhook_url]" value="%2$s" data-saved="%2$s" placeholder="https://hooks.slack.com/services/..." autocomplete="off"%3$s />',
			esc_attr( NanoPost_Email_Check_Settings::OPTION ),
			esc_attr( $settings['webhook_url'] ),
			self::disabled( 'webhook_url' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed attribute text.
		);
		self::locked_note( 'webhook_url' );
		echo '<p class="description">';
		esc_html_e( 'A webhook URL for Slack, Google Chat, Discord (Slack-compatible URL) or an automation service. It gets a short message when a check fails, and one when checks pass again. While Email Canary is on, it also gets the Email Canary alerts. Leave empty to turn off chat alerts.', 'nanopost-email-check' );
		echo ' ' . self::help_link( NanoPost_Email_Check_Help::webhook( NanoPost_Email_Check_Help::PLACE_SETTINGS ), __( 'How to set up a webhook', 'nanopost-email-check' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help_link().
		echo '</p>';

		// The button belongs to a separate form after the settings form (forms cannot be
		// nested). It sends to the webhook URL in use (saved, or set in code).
		echo '<p id="nanopost-email-check-test-alert">';
		if ( '' !== $settings['webhook_url'] ) {
			printf( '<button type="submit" class="button" form="%1$s">%2$s</button> ', esc_attr( self::TEST_ALERT_FORM ), esc_html__( 'Send test alert', 'nanopost-email-check' ) );
			printf(
				'<span class="description" data-edited="%1$s">%2$s</span>',
				esc_attr__( 'Save this URL before you send a test alert.', 'nanopost-email-check' ),
				esc_html__( 'Sends a test message to this URL.', 'nanopost-email-check' )
			);
		} else {
			echo '<button type="button" class="button" disabled="disabled">' . esc_html__( 'Send test alert', 'nanopost-email-check' ) . '</button> ';
			echo '<span class="description">' . esc_html__( 'Enter and save a webhook URL to send a test alert.', 'nanopost-email-check' ) . '</span>';
		}
		echo '</p>';

		$delivery = NanoPost_Email_Check_Webhook::state()['last_delivery'];
		if ( '' !== $settings['webhook_url'] && ! empty( $delivery['time'] ) ) {
			$args = array(
				self::format_time( (int) $delivery['time'] ),
				! empty( $delivery['ok'] ) ? __( 'delivered', 'nanopost-email-check' ) : __( 'failed', 'nanopost-email-check' ),
				isset( $delivery['detail'] ) ? (string) $delivery['detail'] : '',
			);
			echo '<p class="description npec-delivery">';
			echo esc_html(
				empty( $delivery['test'] )
					/* translators: 1: date and time, 2: "delivered" or "failed", 3: HTTP status or error text. */
					? vsprintf( __( 'Last webhook message: %1$s, %2$s (%3$s).', 'nanopost-email-check' ), $args )
					/* translators: 1: date and time, 2: "delivered" or "failed", 3: HTTP status or error text. */
					: vsprintf( __( 'Last webhook message (test alert): %1$s, %2$s (%3$s).', 'nanopost-email-check' ), $args )
			);
			echo '</p>';
		}
	}

	/**
	 * Recipient field, in the "Your inbox" option.
	 */
	public static function field_recipient() {
		$settings = NanoPost_Email_Check_Settings::get();
		$admin    = (string) get_option( 'admin_email' );
		echo '<p><label for="nanopost_email_check_recipient">' . esc_html__( 'Send test emails to', 'nanopost-email-check' ) . '</label><br />';
		printf(
			'<input type="email" multiple class="regular-text" id="nanopost_email_check_recipient" name="%1$s[recipient]" value="%2$s" placeholder="%3$s"%4$s />',
			esc_attr( NanoPost_Email_Check_Settings::OPTION ),
			esc_attr( $settings['recipient'] ),
			esc_attr( $admin ),
			self::disabled( 'recipient' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed attribute text.
		);
		echo '</p>';
		self::locked_note( 'recipient' );
		echo '<p class="description">';
		printf(
			/* translators: 1: maximum number of addresses, 2: site admin email address. */
			esc_html__( 'An address you read often, ideally at another provider than this site. Up to %1$d addresses, separated by commas. Empty: the site admin email (%2$s).', 'nanopost-email-check' ),
			(int) NanoPost_Email_Check_Settings::MAX_RECIPIENTS,
			esc_html( $admin )
		);
		echo '</p>';
	}

	/**
	 * The "Where tests go" choice: the owner's inbox, or Email Canary. The two are
	 * exclusive: while Email Canary is on, each test goes only to the canary address. The
	 * choice shows where tests go now (never a stored wish); saving it makes the change
	 * (handle_save()).
	 */
	public static function field_where() {
		$where  = self::current_where();
		$locked = NanoPost_Email_Check_Connection::is_connected() && ! NanoPost_Email_Check_Connection::calls_allowed();

		echo '<fieldset id="nanopost-email-check-where"><legend class="screen-reader-text">' . esc_html__( 'Where tests go', 'nanopost-email-check' ) . '</legend>';
		if ( ! $locked ) {
			printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::SEEN_FIELD ), esc_attr( $where ) );
		}

		echo '<div class="npec-option" id="nanopost-email-check-inbox">';
		self::where_radio( 'inbox', __( 'Your inbox', 'nanopost-email-check' ), $where, $locked );
		echo '<div class="npec-detail">';
		if ( 'canary' === $where ) {
			echo '<p class="description nanopost-email-check-leaving">' . esc_html__( 'Save to turn Email Canary off. Test emails then go to the address below.', 'nanopost-email-check' ) . '</p>';
		}
		self::field_recipient();
		echo '</div></div>';

		echo '<div class="npec-option" id="nanopost-email-check-connection">';
		self::where_radio( 'canary', __( 'Email Canary', 'nanopost-email-check' ), $where, $locked );
		echo '<p class="description">' . esc_html__( 'Proof that each test arrived, SPF, DKIM and DMARC results, and alerts from outside your site.', 'nanopost-email-check' ) . '</p>';
		// Shown whichever option is chosen: they say what happens without a click.
		if ( ! NanoPost_Email_Check_Connection::is_connected() ) {
			self::render_key_line();
		}
		if ( ! self::site_is_public() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'This site address is not public. Test emails from it may never leave the server.', 'nanopost-email-check' ) . '</p></div>';
		}
		echo '<div id="nanopost-email-check-canary">';
		self::render_canary();
		echo '</div>';
		echo '<div class="npec-detail">';
		self::render_canary_fields( $where );
		echo '</div></div>';
		echo '</fieldset>';
	}

	/**
	 * One "Where tests go" radio button with its label.
	 *
	 * @param string $value   inbox or canary.
	 * @param string $label   Label.
	 * @param string $where   The current choice.
	 * @param bool   $locked  True while the plugin may not call nanoPost.
	 */
	private static function where_radio( $value, $label, $where, $locked ) {
		printf(
			'<label class="npec-choice"><input type="radio" id="nanopost_email_check_where_%1$s" name="%2$s" value="%1$s"%3$s%4$s /> %5$s',
			esc_attr( $value ),
			esc_attr( self::WHERE_FIELD ),
			checked( $where, $value, false ),
			$locked ? ' disabled="disabled"' : '',
			esc_html( $label )
		);
		if ( 'canary' === $value ) {
			echo ' <span class="npec-tag">' . esc_html__( 'nanoPost service', 'nanopost-email-check' ) . '</span>';
		}
		echo '</label>';
	}

	/**
	 * Where tests go now: "canary" while Email Canary watches (or waits for its confirm),
	 * else "inbox".
	 *
	 * @return string
	 */
	public static function current_where() {
		return NanoPost_Email_Check_Connection::canary_active() ? 'canary' : 'inbox';
	}

	/**
	 * True when the site was connected with an account key: alerts then go to the
	 * address of the nanoPost account, and the screen has no alert address field.
	 *
	 * @return bool
	 */
	private static function key_connected() {
		return 0 === strpos( NanoPost_Email_Check_Connection::get()['pending_for'], 'key:' );
	}

	/**
	 * Interval field.
	 */
	public static function field_interval() {
		$current = NanoPost_Email_Check_Settings::interval();
		printf(
			'<select id="nanopost_email_check_interval" name="%1$s[interval]"%2$s>',
			esc_attr( NanoPost_Email_Check_Settings::OPTION ),
			self::disabled( 'interval' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed attribute text.
		);
		foreach ( NanoPost_Email_Check_Settings::intervals() as $value => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( $current, $value, false ), esc_html( $label ) );
		}
		echo '</select>';
		self::locked_note( 'interval' );
	}

	/**
	 * Disabled attribute for a field set in code. A disabled field is not sent with the
	 * form, so saving keeps the stored value.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private static function disabled( $key ) {
		return NanoPost_Email_Check_Settings::locked( $key ) ? ' disabled="disabled"' : '';
	}

	/**
	 * "Set in code" note under a field set by a constant or the filter.
	 *
	 * @param string $key Setting key.
	 */
	private static function locked_note( $key ) {
		$source = NanoPost_Email_Check_Settings::source( $key );
		if ( NanoPost_Email_Check_Settings::SOURCE_CONSTANT === $source ) {
			$where = NanoPost_Email_Check_Settings::constant_name( $key );
		} elseif ( NanoPost_Email_Check_Settings::SOURCE_FILTER === $source ) {
			/* translators: %s: filter name. */
			$where = sprintf( __( '%s filter', 'nanopost-email-check' ), NanoPost_Email_Check_Settings::FILTER );
		} else {
			return;
		}
		echo '<p class="description nanopost-email-check-locked">';
		/* translators: %s: constant name, or filter name followed by "filter". */
		echo esc_html( sprintf( __( 'Set in code (%s).', 'nanopost-email-check' ), $where ) );
		echo '</p>';
	}

	/**
	 * Errors for settings in code that were ignored because they are not valid.
	 */
	private static function render_code_errors() {
		foreach ( NanoPost_Email_Check_Settings::errors() as $error ) {
			printf( '<div class="notice notice-error nanopost-email-check-code-error"><p>%s</p></div>', esc_html( $error['message'] ) );
		}
	}

	/**
	 * Handle "Send test now". Runs the checks, stores the outcome for one notice, returns
	 * to the screen. At most one manual test per site each minute, so the button cannot
	 * send a stream of mail.
	 */
	public static function handle_send() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to run email checks.', 'nanopost-email-check' ), 403 );
		}
		check_admin_referer( self::SEND_ACTION );

		if ( false !== get_transient( self::SEND_LOCK ) ) {
			set_transient( self::notice_key(), 'wait', MINUTE_IN_SECONDS );
			wp_safe_redirect( self::page_url() );
			exit;
		}
		set_transient( self::SEND_LOCK, 1, MINUTE_IN_SECONDS );

		$results = NanoPost_Email_Check_Plugin::run_checks( NanoPost_Email_Check_Result::TRIGGER_MANUAL );
		$passed  = ! empty( $results );
		foreach ( $results as $result ) {
			$passed = $passed && $result->passed;
			if ( '' !== $result->test_id ) {
				set_transient( self::PROOF_PREFIX . get_current_user_id(), $result->test_id, 10 * MINUTE_IN_SECONDS );
			}
		}

		set_transient( self::notice_key(), $passed ? 'passed' : 'failed', MINUTE_IN_SECONDS );

		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * Handle "Send test alert". Posts a test message to the saved webhook URL, stores the
	 * outcome for one notice, returns to the screen. At most one test alert per site each
	 * minute.
	 */
	public static function handle_test_alert() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to send test alerts.', 'nanopost-email-check' ), 403 );
		}
		check_admin_referer( self::TEST_ALERT_ACTION );

		if ( '' === NanoPost_Email_Check_Settings::webhook_url() ) {
			$outcome = 'alert-none';
		} elseif ( false !== get_transient( self::TEST_ALERT_LOCK ) ) {
			$outcome = 'alert-wait';
		} else {
			set_transient( self::TEST_ALERT_LOCK, 1, MINUTE_IN_SECONDS );
			$delivery = NanoPost_Email_Check_Webhook::send_test();
			$outcome  = ! empty( $delivery['ok'] ) ? 'alert-sent' : 'alert-failed';
		}

		set_transient( self::notice_key(), $outcome, MINUTE_IN_SECONDS );
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * Handle "Save changes". Saves the settings as options.php would (the same sanitize
	 * callback and "Settings saved." notice), then makes at most one Email Canary change:
	 * the one "Where tests go" asks for. The rules and the table of states are in
	 * _docs/admin-screen.md, part 4.
	 */
	public static function handle_save() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'nanopost-email-check' ), 403 );
		}
		check_admin_referer( self::SAVE_ACTION );

		$where = isset( $_POST[ self::WHERE_FIELD ] ) ? sanitize_key( wp_unslash( $_POST[ self::WHERE_FIELD ] ) ) : '';
		$seen  = isset( $_POST[ self::SEEN_FIELD ] ) ? sanitize_key( wp_unslash( $_POST[ self::SEEN_FIELD ] ) ) : '';
		$email = isset( $_POST[ self::ALERT_FIELD ] ) ? sanitize_email( wp_unslash( $_POST[ self::ALERT_FIELD ] ) ) : null;
		// The sanitize callback of the setting checks each value (update_option() runs it).
		$input = isset( $_POST[ NanoPost_Email_Check_Settings::OPTION ] ) && is_array( $_POST[ NanoPost_Email_Check_Settings::OPTION ] ) ? wp_unslash( $_POST[ NanoPost_Email_Check_Settings::OPTION ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by the setting's sanitize callback.

		// Only the chosen option's field counts: with Email Canary chosen, the recipient
		// setting keeps its stored value.
		if ( 'canary' === $where ) {
			unset( $input['recipient'] );
		}
		update_option( NanoPost_Email_Check_Settings::OPTION, $input );
		if ( array() === get_settings_errors() ) {
			add_settings_error( 'general', 'settings_updated', __( 'Settings saved.', 'nanopost-email-check' ), 'success' );
		}
		set_transient( 'settings_errors', get_settings_errors(), 30 );

		$outcome = self::apply_where( $where, $seen, $email );
		if ( null !== $outcome ) {
			set_transient( self::notice_key(), $outcome, MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', self::page_url() ) );
		exit;
	}

	/**
	 * The one Email Canary change for a save, or null for none.
	 *
	 * @param string      $where "inbox" or "canary" as chosen, or '' (the choice was locked).
	 * @param string      $seen  The choice the form was drawn with.
	 * @param string|null $email The alert address in the form, or null (no field).
	 * @return array|null Outcome for the notice.
	 */
	private static function apply_where( $where, $seen, $email ) {
		if ( ! in_array( $where, array( 'inbox', 'canary' ), true ) ) {
			return null;
		}
		$now = self::current_where();
		if ( $seen !== $now ) {
			// Another tab, another admin, a stop from an alert email or a 401 changed it
			// since the page loaded: a stale form must not turn Email Canary on or off.
			return array( 'outcome' => 'canary-changed' );
		}
		if ( 'inbox' === $where ) {
			return 'canary' === $now ? self::turn_off() : null;
		}
		if ( 'inbox' === $now ) {
			return self::turn_on( (string) $email );
		}
		// Email Canary stays on: only a new alert address is a change.
		if ( null === $email || self::key_connected() ) {
			return null;
		}
		if ( ! is_email( $email ) ) {
			return array( 'outcome' => 'canary-email' );
		}
		if ( strtolower( $email ) === strtolower( self::alert_address( NanoPost_Email_Check_Canary::block() ) ) ) {
			return null;
		}
		return self::change_alert_email( $email );
	}

	/**
	 * Turn Email Canary on, also again after a stop. With the same address and a canary
	 * that only stopped, this is "start" (no new confirm). Otherwise the plugin makes the
	 * canary with a token it made itself: a retry after a lost answer sends the same token.
	 * Then a test goes out at once, for the proof of arrival.
	 *
	 * @param string $email Alert address.
	 * @return array Outcome.
	 */
	private static function turn_on( $email ) {
		if ( ! is_email( $email ) ) {
			return array( 'outcome' => 'canary-email' );
		}

		$block    = NanoPost_Email_Check_Canary::block();
		$recreate = false;
		if ( NanoPost_Email_Check_Connection::is_connected() ) {
			$same = self::is_alert_address( $email, $block );
			if ( $same && ( null === $block || 'not_confirmed' !== $block['stopped_reason'] ) ) {
				// The same address: "start". It also answers when the canary already
				// watches (for example, an earlier save timed out here but reached the app).
				$call = NanoPost_Email_Check_App::start( 'turn_on' );
				if ( $call['ok'] && NanoPost_Email_Check_Connection::canary_active() ) {
					self::send_first_test();
					$block = NanoPost_Email_Check_Canary::block();
					return array( 'outcome' => null !== $block && 'over_limit' === $block['watching'] ? 'canary-over-limit' : 'canary-on-again' );
				}
				if ( 401 !== $call['code'] ) {
					return $call['ok'] || 409 === $call['code'] ? array( 'outcome' => 'canary-still-off' ) : self::failure( 'canary-failed', $call );
				}
				// 401: nanoPost deleted the canary (30 days after it stopped), and the call
				// ended the connection. A new canary, in the same save.
				$recreate = true;
			} elseif ( ! $same ) {
				// Another address: a new canary with a new token (the same token with another
				// address is refused). The old one stops.
				NanoPost_Email_Check_App::disconnect();
			}
			// Not confirmed in 24 hours: POST /connect again with the same token, which
			// starts it again and sends a new confirm email.
		}

		$call = NanoPost_Email_Check_App::connect( $email );
		if ( ! $call['ok'] ) {
			return self::failure( 'canary-failed', $call );
		}
		self::send_first_test();
		return $recreate ? array(
			'outcome' => 'canary-on-new',
			'detail'  => $email,
		) : array( 'outcome' => 'canary-on' );
	}

	/**
	 * The test that goes out at "Turn on", for the proof of arrival.
	 */
	private static function send_first_test() {
		set_transient( self::SEND_LOCK, 1, MINUTE_IN_SECONDS );
		foreach ( NanoPost_Email_Check_Plugin::run_checks( NanoPost_Email_Check_Result::TRIGGER_MANUAL ) as $result ) {
			if ( '' !== $result->test_id ) {
				set_transient( self::PROOF_PREFIX . get_current_user_id(), $result->test_id, 10 * MINUTE_IN_SECONDS );
			}
		}
	}

	/**
	 * Turn Email Canary off. Before the confirm nothing is kept, so the plugin ends the
	 * connection. Otherwise it is a stop that keeps the token. When nanoPost cannot be
	 * reached, nothing changes here: Email Canary still watches.
	 *
	 * @return array Outcome.
	 */
	private static function turn_off() {
		$block = NanoPost_Email_Check_Canary::block();
		if ( null !== $block && 'unconfirmed' === $block['watching'] ) {
			NanoPost_Email_Check_App::disconnect();
			return array( 'outcome' => 'canary-off' );
		}
		$call = NanoPost_Email_Check_App::stop( 'turn_off' );
		if ( ! $call['ok'] && 409 !== $call['code'] ) {
			return self::failure( 'canary-off-failed', $call );
		}
		return array( 'outcome' => 'canary-off' );
	}

	/**
	 * Handle "Resend" of the confirm email.
	 */
	public static function handle_alert_email() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to change Email Canary.', 'nanopost-email-check' ), 403 );
		}
		check_admin_referer( self::ALERT_EMAIL_ACTION );

		$email = isset( $_POST['alert_email'] ) ? sanitize_email( wp_unslash( $_POST['alert_email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			self::done( array( 'outcome' => 'canary-email' ) );
		}
		self::done( self::change_alert_email( $email ) );
	}

	/**
	 * "PUT /alert-email": a resend for the same pending address, else a new address that
	 * gets alerts once it is confirmed.
	 *
	 * @param string $email Address.
	 * @return array Outcome.
	 */
	private static function change_alert_email( $email ) {
		$resend = strtolower( $email ) === strtolower( self::alert_address( NanoPost_Email_Check_Canary::block() ) );
		$call   = NanoPost_Email_Check_App::set_alert_email( $email );
		if ( ! $call['ok'] ) {
			return self::failure( 'email-failed', $call );
		}
		$block   = NanoPost_Email_Check_Canary::block();
		$limited = null !== $block && null !== $block['confirm_mail'] && 'limited' === $block['confirm_mail']['state'];
		return array(
			'outcome' => $limited ? 'email-limited' : ( $resend ? 'email-resent' : 'email-changed' ),
			'detail'  => $email,
		);
	}

	/**
	 * True when an address is one of the canary's own: confirmed, pending, or the one
	 * typed last. Then "Turn on" starts the same canary.
	 *
	 * @param string     $email Address.
	 * @param array|null $block Block, or null.
	 * @return bool
	 */
	private static function is_alert_address( $email, $block ) {
		$own = array( NanoPost_Email_Check_Connection::alert_email() );
		if ( null !== $block ) {
			$own = array_merge( $own, wp_list_pluck( $block['alerts_to'], 'email' ) );
		}
		return in_array( strtolower( $email ), array_map( 'strtolower', array_filter( $own ) ), true );
	}

	/**
	 * The confirmed address that gets the alerts, else alert_address().
	 *
	 * @param array|null $block Block, or null.
	 * @return string
	 */
	private static function confirmed_address( $block ) {
		if ( null !== $block ) {
			foreach ( $block['alerts_to'] as $entry ) {
				if ( 'confirmed' === $entry['state'] ) {
					return $entry['email'];
				}
			}
		}
		return self::alert_address( $block );
	}

	/**
	 * The address the owner set for alerts: the newest pending one, else the confirmed
	 * one, else the one typed last.
	 *
	 * @param array|null $block Block, or null.
	 * @return string
	 */
	public static function alert_address( $block ) {
		$confirmed = '';
		$pending   = '';
		if ( null !== $block ) {
			foreach ( $block['alerts_to'] as $entry ) {
				if ( 'pending' === $entry['state'] ) {
					$pending = $entry['email'];
				} elseif ( '' === $confirmed ) {
					$confirmed = $entry['email'];
				}
			}
		}
		if ( '' !== $pending ) {
			return $pending;
		}
		return '' !== $confirmed ? $confirmed : NanoPost_Email_Check_Connection::alert_email();
	}

	/**
	 * The notice for a failed call.
	 *
	 * @param string $outcome Outcome key.
	 * @param array  $call    Call result.
	 * @return array
	 */
	private static function failure( $outcome, $call ) {
		return array(
			'outcome' => $outcome,
			'detail'  => '' !== $call['message'] ? $call['message'] : self::call_detail( $call ),
		);
	}

	/**
	 * Store the outcome for one notice and go back to the screen.
	 *
	 * @param array $outcome Outcome (and detail).
	 */
	private static function done( $outcome ) {
		set_transient( self::notice_key(), $outcome, MINUTE_IN_SECONDS );
		wp_safe_redirect( self::page_url() . '#nanopost-email-check-connection' );
		exit;
	}

	/**
	 * Hide the "Reconnect" notice.
	 */
	public static function handle_dismiss_ended() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to change this.', 'nanopost-email-check' ), 403 );
		}
		check_admin_referer( self::DISMISS_ENDED );
		NanoPost_Email_Check_Connection::clear_ended_reason();
		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * Proof of arrival, asked by the browser. The plugin calls the app here, on the
	 * server, so the token never reaches the browser.
	 */
	public static function ajax_test_result() {
		check_ajax_referer( self::RESULT_ACTION );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'error' => 'forbidden' ), 403 );
		}

		$test_id = isset( $_POST['test_id'] ) ? sanitize_key( wp_unslash( $_POST['test_id'] ) ) : '';
		if ( ! preg_match( '/^[a-z0-9]{12}$/', $test_id ) ) {
			wp_send_json_error( array( 'error' => 'invalid_test' ), 400 );
		}

		$call = NanoPost_Email_Check_App::test_result( $test_id );
		if ( ! $call['ok'] ) {
			wp_send_json_error(
				array(
					'error'     => $call['error'],
					'check_url' => NanoPost_Email_Check_Connection::get()['check_url'],
				)
			);
		}

		$test   = NanoPost_Email_Check_Canary::take_test_answer( $call['body'] );
		$body   = $call['body'];
		$fields = array();
		foreach ( array( 'sent_at', 'arrived_at' ) as $key ) {
			$fields[ $key ] = isset( $body[ $key ] ) && is_string( $body[ $key ] ) ? $body[ $key ] : null;
		}
		foreach ( array( 'spf', 'dkim', 'dmarc' ) as $key ) {
			$fields[ $key ] = '' === $test[ $key ] ? null : $test[ $key ];
		}
		$fields['status']    = in_array( $test['arrival'], NanoPost_Email_Check_Canary::ARRIVALS, true ) ? $test['arrival'] : 'waiting';
		$fields['arrived']   = 0 === $test['arrived_at'] ? null : self::format_date( $test['arrived_at'] );
		$fields['reason']    = NanoPost_Email_Check_Canary::reason_text( $test['reason'] );
		$fields['help_url']  = $test['help_url'];
		$fields['check_url'] = isset( $body['check_url'] ) && is_string( $body['check_url'] ) ? esc_url_raw( $body['check_url'], array( 'https', 'http' ) ) : NanoPost_Email_Check_Connection::get()['check_url'];
		wp_send_json_success( $fields );
	}

	/**
	 * The state of the canary, asked by the browser when the plugin screen opens. The
	 * plugin calls "GET /check" at most once a minute. When the state changed, the answer
	 * has where tests go now and the new HTML of the verdict, the Email Canary part and
	 * the log (escaped on the server).
	 */
	public static function ajax_canary_state() {
		check_ajax_referer( self::STATE_ACTION );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'error' => 'forbidden' ), 403 );
		}
		if ( ! NanoPost_Email_Check_Connection::is_connected() || ! NanoPost_Email_Check_Canary::refresh_for_screen() ) {
			wp_send_json_success( array( 'changed' => false ) );
		}

		ob_start();
		self::render_canary();
		$canary = (string) ob_get_clean();
		ob_start();
		self::render_status();
		$status = (string) ob_get_clean();
		ob_start();
		self::render_log();
		$log = (string) ob_get_clean();

		wp_send_json_success(
			array(
				'changed' => true,
				'where'   => self::current_where(),
				'status'  => $status,
				'canary'  => $canary,
				'log'     => $log,
			)
		);
	}

	/**
	 * Short text for a failed call: the HTTP status, or the network error.
	 *
	 * @param array $call Call result.
	 * @return string
	 */
	private static function call_detail( $call ) {
		if ( 0 === $call['code'] ) {
			return '' !== $call['message'] ? $call['message'] : $call['error'];
		}
		return 'HTTP ' . $call['code'];
	}

	/**
	 * Per-user key for the one-time "Send test now" and "Send test alert" notice.
	 *
	 * @return string
	 */
	private static function notice_key() {
		return 'nanopost_email_check_sent_' . get_current_user_id();
	}

	/**
	 * Render the screen.
	 */
	public static function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		echo '<div class="wrap">';
		echo '<h1 class="wp-heading-inline">' . esc_html__( 'nanoPost Email Check', 'nanopost-email-check' ) . '</h1> ';
		echo self::help_link( NanoPost_Email_Check_Help::home( NanoPost_Email_Check_Help::PLACE_HEADER ), __( 'Help', 'nanopost-email-check' ), 'page-title-action' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help_link().
		echo '<hr class="wp-header-end">';

		// Screens outside the Settings menu must print these themselves. No argument, so the
		// "Settings saved." message (stored under "general") shows too.
		settings_errors();
		self::render_code_errors();
		self::render_send_notice();
		self::enqueue_canary_assets();

		echo '<div class="npec-layout"><div class="npec-main">';

		// Section ids are stable hooks for styling, tests and documentation screenshots.
		echo '<div id="nanopost-email-check-status" class="npec-box npec-banner">';
		echo '<div id="nanopost-email-check-verdict" class="npec-verdict">';
		self::render_status();
		echo '</div>';
		echo '<div id="nanopost-email-check-send" class="npec-banner-actions">';
		self::render_send_form();
		echo '</div>';
		echo '</div>';

		// Results before settings: the owner comes back to see how tests went.
		echo '<div id="nanopost-email-check-log" class="npec-box">';
		self::render_log();
		echo '</div>';

		echo '<form id="nanopost-email-check-settings" class="npec-box" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::SAVE_ACTION ) . '" />';
		wp_nonce_field( self::SAVE_ACTION );
		do_settings_sections( self::PAGE );
		submit_button( __( 'Save changes', 'nanopost-email-check' ) );
		echo '</form>';

		// Forms that buttons in the settings form submit (forms cannot be nested).
		if ( '' !== NanoPost_Email_Check_Settings::webhook_url() ) {
			echo '<form id="' . esc_attr( self::TEST_ALERT_FORM ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="' . esc_attr( self::TEST_ALERT_ACTION ) . '" />';
			wp_nonce_field( self::TEST_ALERT_ACTION, '_wpnonce', false );
			echo '</form>';
		}
		self::render_resend_form();

		echo '<p id="nanopost-email-check-rate" class="description npec-footer">';
		echo self::help_link( self::FORUM_URL, __( 'Ask in the support forum', 'nanopost-email-check' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help_link().
		echo self::help_link( self::REVIEW_URL, __( 'Rate this plugin on WordPress.org', 'nanopost-email-check' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help_link().
		echo '</p>';

		echo '</div>';
		self::render_sidebar();
		echo '</div>';

		echo '</div>';
	}

	/**
	 * The small Email Canary box beside the page, only while tests go to the inbox. Its
	 * button selects the Email Canary option in the settings.
	 */
	private static function render_sidebar() {
		if ( 'canary' === self::current_where() ) {
			return;
		}
		echo '<aside id="nanopost-email-check-offer" class="npec-side npec-box" aria-labelledby="nanopost-email-check-offer-title">';
		echo '<h2 id="nanopost-email-check-offer-title">' . esc_html__( 'Email Canary', 'nanopost-email-check' ) . '</h2>';
		echo '<p><strong>' . esc_html__( 'The canary in your WordPress mailbox.', 'nanopost-email-check' ) . '</strong></p>';
		echo '<p>' . esc_html__( 'Know that each test email arrived, with its SPF, DKIM and DMARC results. If a test goes missing, an alert reaches you from outside your site.', 'nanopost-email-check' ) . '</p>';
		// A link, so the keyboard reaches it; assets/screen.js selects the option and moves
		// the focus. Without JavaScript it goes to the option.
		$block   = NanoPost_Email_Check_Connection::is_connected() ? NanoPost_Email_Check_Canary::block() : null;
		$stopped = null !== $block && 'stopped' === $block['watching'];
		echo '<p><a href="#nanopost_email_check_where_canary" class="button npec-pick-canary">' . esc_html( $stopped ? __( 'Turn it on again', 'nanopost-email-check' ) : __( 'Set it up', 'nanopost-email-check' ) ) . '</a></p>';
		echo '<p class="description">' . esc_html__( 'A nanoPost service. No sign-up, no password.', 'nanopost-email-check' ) . '</p>';
		echo '</aside>';
	}

	/**
	 * One-time notice after "Send test now" or "Send test alert".
	 */
	private static function render_send_notice() {
		self::render_ended_notice();

		$outcome = get_transient( self::notice_key() );
		if ( false === $outcome ) {
			return;
		}
		delete_transient( self::notice_key() );

		$extra = '';
		if ( is_array( $outcome ) ) {
			$extra   = isset( $outcome['detail'] ) ? (string) $outcome['detail'] : '';
			$outcome = isset( $outcome['outcome'] ) ? (string) $outcome['outcome'] : '';
		}
		$proof = '';
		if ( in_array( $outcome, array( 'passed', 'failed', 'canary-on', 'canary-on-new', 'canary-on-again', 'canary-over-limit' ), true ) ) {
			$proof = get_transient( self::PROOF_PREFIX . get_current_user_id() );
			delete_transient( self::PROOF_PREFIX . get_current_user_id() );
			$proof = is_string( $proof ) && NanoPost_Email_Check_Connection::canary_active() ? $proof : '';
		}

		$delivery = NanoPost_Email_Check_Webhook::state()['last_delivery'];
		$detail   = isset( $delivery['detail'] ) ? (string) $delivery['detail'] : '';

		if ( 'alert-sent' === $outcome ) {
			$class = 'notice-success';
			/* translators: %s: HTTP status, such as "200 OK". */
			$message = sprintf( __( 'The test alert was delivered (%s). Check that it arrived.', 'nanopost-email-check' ), $detail );
		} elseif ( 'alert-failed' === $outcome ) {
			$class = 'notice-error';
			/* translators: %s: HTTP status or error text. */
			$message = sprintf( __( 'The test alert was not delivered (%s). Check the webhook URL.', 'nanopost-email-check' ), $detail );
		} elseif ( 'alert-wait' === $outcome ) {
			$class   = 'notice-warning';
			$message = __( 'A test alert was sent less than one minute ago. Wait one minute, then try again.', 'nanopost-email-check' );
		} elseif ( 'alert-none' === $outcome ) {
			$class   = 'notice-error';
			$message = __( 'No webhook URL is saved. Save a webhook URL first, then send a test alert.', 'nanopost-email-check' );
		} elseif ( 'wait' === $outcome ) {
			$class   = 'notice-warning';
			$message = __( 'A test email was sent less than one minute ago. Wait one minute, then try again.', 'nanopost-email-check' );
		} elseif ( 'canary-on' === $outcome ) {
			$class   = 'notice-success';
			$message = __( 'Email Canary: turned on. A test email went out. Its arrival shows below.', 'nanopost-email-check' );
		} elseif ( 'canary-on-new' === $outcome ) {
			$class = 'notice-success';
			/* translators: %s: email address. */
			$message = sprintf( __( 'Email Canary: turned on as a new canary, because nanoPost deletes a canary 30 days after it stops. We sent a confirm email to %s. A test email went out; its arrival shows below.', 'nanopost-email-check' ), $extra );
		} elseif ( 'canary-changed' === $outcome ) {
			$class   = 'notice-warning';
			$message = __( 'Email Canary changed while this page was open, so this save did not turn it on or off. Check "Where tests go" and save again.', 'nanopost-email-check' );
		} elseif ( 'canary-on-again' === $outcome ) {
			$class   = 'notice-success';
			$message = __( 'Email Canary is on again.', 'nanopost-email-check' );
		} elseif ( 'canary-over-limit' === $outcome ) {
			$class   = 'notice-warning';
			$message = __( 'Email Canary: alerts are OFF. Your nanoPost account has reached its limit of sites. Remove one in nanoPost, or ask us for more.', 'nanopost-email-check' );
		} elseif ( 'canary-still-off' === $outcome ) {
			$class   = 'notice-warning';
			$message = __( 'Email Canary could not turn on again. See why below.', 'nanopost-email-check' );
		} elseif ( 'canary-off' === $outcome ) {
			$class   = 'notice-success';
			$message = __( 'Email Canary is off. Test emails go to your inbox again.', 'nanopost-email-check' );
		} elseif ( 'canary-off-failed' === $outcome ) {
			$class = 'notice-error';
			/* translators: %s: error text or HTTP status. */
			$message = sprintf( __( 'Could not reach nanoPost (%s). Email Canary is still on. Try again later.', 'nanopost-email-check' ), $extra );
		} elseif ( 'canary-failed' === $outcome ) {
			$class = 'notice-error';
			/* translators: %s: error text or HTTP status. */
			$message = sprintf( __( 'Email Canary did not turn on: %s. Nothing changed. Try again later.', 'nanopost-email-check' ), $extra );
		} elseif ( 'canary-email' === $outcome ) {
			$class   = 'notice-error';
			$message = __( 'Enter a valid email address for the alerts.', 'nanopost-email-check' );
		} elseif ( 'email-resent' === $outcome ) {
			$class = 'notice-success';
			/* translators: %s: email address. */
			$message = sprintf( __( 'Email Canary: we sent the confirm email again to %s.', 'nanopost-email-check' ), $extra );
		} elseif ( 'email-changed' === $outcome ) {
			$class = 'notice-success';
			/* translators: %s: email address. */
			$message = sprintf( __( 'Email Canary: we sent a confirm email to %s. Alerts go there once it is confirmed.', 'nanopost-email-check' ), $extra );
		} elseif ( 'email-limited' === $outcome ) {
			$class   = 'notice-warning';
			$message = __( 'Email Canary: we cannot send another confirm email now. Try again tomorrow. Proof of arrival still works.', 'nanopost-email-check' );
		} elseif ( 'email-failed' === $outcome ) {
			$class = 'notice-error';
			/* translators: %s: error text or HTTP status. */
			$message = sprintf( __( 'The alert address did not change: %s. Try again later.', 'nanopost-email-check' ), $extra );
		} elseif ( 'passed' === $outcome && '' !== $proof ) {
			$class   = 'notice-success';
			$message = __( 'WordPress accepted the test email for Email Canary. The proof of arrival shows below.', 'nanopost-email-check' );
		} elseif ( 'passed' === $outcome ) {
			$class   = 'notice-success';
			$message = sprintf(
				/* translators: %s: recipient email address. */
				__( 'WordPress accepted the test email for %s. Check that inbox (and the spam folder) to confirm it arrived.', 'nanopost-email-check' ),
				NanoPost_Email_Check_Settings::recipient()
			);
		} else {
			$class   = 'notice-error';
			$message = __( 'The test email failed. See the error in the log below.', 'nanopost-email-check' );
		}

		printf( '<div class="notice %1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $class ), esc_html( $message ) );

		if ( '' !== $proof ) {
			self::render_proof( $proof );
		}
	}

	/**
	 * Notice after the connection ended without the owner's click.
	 */
	private static function render_ended_notice() {
		$reason = NanoPost_Email_Check_Connection::ended_reason();
		if ( '' === $reason || NanoPost_Email_Check_Connection::is_connected() ) {
			return;
		}
		$message = NanoPost_Email_Check_Connection::ENDED_SITE_CHANGED === $reason
			? __( 'Email Canary is off: the site address changed (a copied or moved site). Turn it on again to use Email Canary from this address.', 'nanopost-email-check' )
			: __( 'Email Canary is off: nanoPost ended it for this site (it was deleted in nanoPost, or stopped for more than 30 days). Test emails go to your inbox again.', 'nanopost-email-check' );

		echo '<div class="notice notice-warning nanopost-email-check-reconnect"><p>' . esc_html( $message ) . '</p><p>';
		echo '<a href="#nanopost-email-check-connection">' . esc_html__( 'Turn on again', 'nanopost-email-check' ) . '</a> &middot; ';
		echo '<a href="' . esc_url( wp_nonce_url( add_query_arg( 'action', self::DISMISS_ENDED, admin_url( 'admin-post.php' ) ), self::DISMISS_ENDED ) ) . '">' . esc_html__( 'Dismiss', 'nanopost-email-check' ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * Proof of arrival box. The browser asks the plugin every 5 seconds for up to 2
	 * minutes (assets/proof.js); without JavaScript, the link to the check stays.
	 *
	 * @param string $test_id Test ID.
	 */
	private static function render_proof( $test_id ) {
		$check_url = NanoPost_Email_Check_Connection::get()['check_url'];
		echo '<div id="nanopost-email-check-proof" class="notice notice-info" data-test-id="' . esc_attr( $test_id ) . '">';
		echo '<p><strong>' . esc_html__( 'Proof of arrival', 'nanopost-email-check' ) . '</strong></p>';
		echo '<p class="nanopost-email-check-proof-status" aria-live="polite">' . esc_html__( 'Waiting for the test email to arrive at nanoPost ...', 'nanopost-email-check' ) . '</p>';
		if ( '' !== $check_url ) {
			echo '<p>' . self::help_link( $check_url, __( 'Open in nanoPost', 'nanopost-email-check' ) ) . ' &middot; '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help_link().
			echo self::help_link( NanoPost_Email_Check_Help::proof( NanoPost_Email_Check_Help::PLACE_PROOF ), __( 'About proof of arrival', 'nanopost-email-check' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help_link().
		}
		echo '</div>';

		wp_enqueue_script( 'nanopost-email-check-proof', plugins_url( 'assets/proof.js', NANOPOST_EMAIL_CHECK_FILE ), array(), NANOPOST_EMAIL_CHECK_VERSION, true );
		wp_localize_script(
			'nanopost-email-check-proof',
			'nanopostEmailCheckProof',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::RESULT_ACTION ),
				'action'  => self::RESULT_ACTION,
				'text'    => array(
					'waiting'     => __( 'Waiting for the test email to arrive at nanoPost ...', 'nanopost-email-check' ),
					/* translators: %s: date and time the email arrived. */
					'arrived'     => __( 'Arrived at nanoPost: %s.', 'nanopost-email-check' ),
					/* translators: 1: SPF result, 2: DKIM result, 3: DMARC result, such as "pass". */
					'auth'        => __( 'SPF: %1$s. DKIM: %2$s. DMARC: %3$s.', 'nanopost-email-check' ),
					'missing'     => __( 'The test email did not arrive at nanoPost in time.', 'nanopost-email-check' ),
					'send_failed' => __( 'The site could not send the test email. See the error in the log below.', 'nanopost-email-check' ),
					'unknown'     => __( 'Email Canary cannot tell now. Email Check sends your test emails as usual.', 'nanopost-email-check' ),
					'unreachable' => __( 'Could not reach nanoPost. Open nanoPost to see the result.', 'nanopost-email-check' ),
					'timeout'     => __( 'No result yet. The email can still arrive: the log below shows it later.', 'nanopost-email-check' ),
					'none'        => __( 'none', 'nanopost-email-check' ),
				),
			)
		);
	}

	/**
	 * The state of Email Canary, under its option in "Where tests go": nothing before the
	 * site connects. The browser replaces it when a newer state comes (assets/canary.js).
	 * Problems with arrivals show in the status banner.
	 */
	private static function render_canary() {
		if ( ! NanoPost_Email_Check_Connection::is_connected() ) {
			return;
		}

		$block = NanoPost_Email_Check_Canary::block();
		if ( null === $block ) {
			echo '<p>' . esc_html__( 'Email Canary: no state from nanoPost yet. It shows here after the next test email.', 'nanopost-email-check' ) . '</p>';
		} else {
			$address = self::alert_address( $block );
			switch ( $block['watching'] ) {
				case 'on':
					if ( NanoPost_Email_Check_Canary::cannot_tell( $block ) ) {
						echo '<p class="nanopost-email-check-state"><span aria-hidden="true">?</span> <strong>' . esc_html__( 'Email Canary cannot tell now.', 'nanopost-email-check' ) . '</strong> ' . esc_html__( 'Email Check sends your test emails as usual.', 'nanopost-email-check' ) . '</p>';
						break;
					}
					echo '<p class="nanopost-email-check-state nanopost-email-check-state-on"><span aria-hidden="true">&#9679;</span> <strong>' . esc_html__( 'Email Canary is on.', 'nanopost-email-check' ) . '</strong> ' . esc_html__( 'It watches each test.', 'nanopost-email-check' ) . '</p>';
					break;
				case 'unconfirmed':
					echo '<div class="notice notice-warning inline"><p><span aria-hidden="true">&#9650;</span> <strong>' . esc_html__( 'Alerts are OFF until you confirm.', 'nanopost-email-check' ) . '</strong> ';
					/* translators: %s: email address. */
					echo esc_html( sprintf( __( 'Open the email we sent to %s and click its confirm link.', 'nanopost-email-check' ), $address ) );
					echo '</p>';
					// The action first; the deadline is a detail.
					echo '<p class="description">';
					if ( $block['confirm_by'] > 0 ) {
						/* translators: %s: date and time. */
						echo esc_html( sprintf( __( 'Until %s, Email Canary shows here whether test emails arrive, but sends no alerts. Then it turns off.', 'nanopost-email-check' ), self::format_date( $block['confirm_by'] ) ) ) . ' ';
					}
					echo self::help_link( NanoPost_Email_Check_Help::canary( NanoPost_Email_Check_Help::CANARY_CONFIRM, NanoPost_Email_Check_Help::PLACE_CANARY ), __( 'Why confirm', 'nanopost-email-check' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help_link().
					echo '</p>';
					self::render_confirm_mail( $block );
					echo '</div>';
					break;
				case 'over_limit':
					echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Email Canary: alerts are OFF.', 'nanopost-email-check' ) . '</strong> ' . esc_html__( 'Your nanoPost account has reached its limit of sites. Remove one in nanoPost, or ask us for more.', 'nanopost-email-check' ) . '</p></div>';
					break;
				case 'stopped':
					// The history link stays in sight: the option's own links fold away while
					// tests go to the inbox.
					echo '<p class="nanopost-email-check-state"><strong>' . esc_html( self::stopped_text( $block['stopped_reason'], $address ) ) . '</strong> <span class="npec-links">';
					self::render_open_link( $block );
					echo '</span></p>';
					break;
				default:
					echo '<p>' . esc_html( NanoPost_Email_Check_Canary::open_text() ) . '</p>';
			}

			if ( 'on' === $block['watching'] ) {
				self::render_alerts_to( $block );
			}
			if ( 'stopped' !== $block['watching'] && NanoPost_Email_Check_Canary::is_old( $block ) && $block['observed_at'] > 0 ) {
				/* translators: %s: date and time. */
				echo '<p class="description">' . esc_html( sprintf( __( 'This is the state as of %s. nanoPost has sent no newer one.', 'nanopost-email-check' ), self::format_date( $block['observed_at'] ) ) ) . '</p>';
			}
		}

		$connection = NanoPost_Email_Check_Connection::get();
		$too_old    = NanoPost_Email_Check_Connection::too_old_message();
		if ( '' !== $too_old ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $too_old ) . ' ' . esc_html__( 'Until then, the plugin does not call nanoPost. Test emails still go to Email Canary.', 'nanopost-email-check' ) . '</p></div>';
		} elseif ( $connection['retry_until'] > time() ) {
			/* translators: %s: date and time. */
			echo '<p class="description">' . esc_html( sprintf( __( 'nanoPost asked the plugin to wait. Calls start again at %s.', 'nanopost-email-check' ), self::format_date( $connection['retry_until'] ) ) ) . '</p>';
		}
	}

	/**
	 * "Alerts go to": the confirmed addresses, a failing one, and one waiting for its
	 * confirm (with "Resend").
	 *
	 * @param array $block Block.
	 */
	private static function render_alerts_to( $block ) {
		$confirmed = array();
		$pending   = array();
		$failing   = array();
		foreach ( $block['alerts_to'] as $entry ) {
			if ( 'pending' === $entry['state'] ) {
				$pending[] = $entry['email'];
			} elseif ( 'confirmed' === $entry['state'] ) {
				$confirmed[] = $entry['email'];
			} elseif ( 'failing' === $entry['state'] ) {
				// Not under "Alerts go to": the alerts do not get there.
				$failing[] = $entry['email'];
			} else {
				/* translators: 1: email address, 2: "Open nanoPost to see." */
				$confirmed[] = sprintf( __( '%1$s (%2$s)', 'nanopost-email-check' ), $entry['email'], NanoPost_Email_Check_Canary::open_text() );
			}
		}
		if ( array() !== $confirmed ) {
			/* translators: %s: one or more email addresses. */
			echo '<p class="nanopost-email-check-alerts-to">' . esc_html( sprintf( __( 'Alerts go to %s.', 'nanopost-email-check' ), implode( ', ', $confirmed ) ) ) . '</p>';
		}
		foreach ( $failing as $email ) {
			echo '<div class="notice notice-warning inline nanopost-email-check-failing"><p><strong>';
			/* translators: %s: email address. */
			echo esc_html( sprintf( __( 'Alerts do not reach %s.', 'nanopost-email-check' ), $email ) ) . '</strong> ';
			if ( self::key_connected() ) {
				esc_html_e( 'Open nanoPost to change it.', 'nanopost-email-check' );
				echo ' ';
				self::render_open_link( $block );
			} else {
				esc_html_e( 'Enter another address below and save.', 'nanopost-email-check' );
			}
			echo '</p></div>';
		}
		if ( array() !== $pending ) {
			/* translators: %s: email address. */
			echo '<p class="nanopost-email-check-pending">' . esc_html( sprintf( __( 'New alert address: %s. Open the email we sent there and click its confirm link. Until then, alerts go to the current address.', 'nanopost-email-check' ), implode( ', ', $pending ) ) ) . '</p>';
			self::render_confirm_mail( $block );
		}
	}

	/**
	 * The text for a canary that stopped watching, by its reason.
	 *
	 * @param string $reason  stopped_reason.
	 * @param string $address Alert address.
	 * @return string
	 */
	private static function stopped_text( $reason, $address ) {
		switch ( $reason ) {
			case 'not_confirmed':
				/* translators: %s: email address. */
				return sprintf( __( 'Email Canary is off: %s was not confirmed.', 'nanopost-email-check' ), $address );
			case 'over_limit':
				return __( 'Email Canary is off: your nanoPost account has reached its limit of sites. Remove one in nanoPost, or ask us for more.', 'nanopost-email-check' );
			case 'mail_link':
				return __( 'Email Canary is off (asked for by email).', 'nanopost-email-check' );
			case 'deactivated':
				return __( 'Email Canary is off (the plugin was deactivated).', 'nanopost-email-check' );
			default:
				return __( 'Email Canary is off.', 'nanopost-email-check' );
		}
	}

	/**
	 * The fields of the Email Canary option. While tests go to the inbox: the alert
	 * address, what saving does, and the consent text (nothing is sent before the save).
	 * While Email Canary is on: the alert address, which a save can change.
	 *
	 * @param string $where The current choice.
	 */
	private static function render_canary_fields( $where ) {
		$connected = NanoPost_Email_Check_Connection::is_connected();
		$block     = NanoPost_Email_Check_Canary::block();

		if ( 'canary' === $where ) {
			if ( self::key_connected() ) {
				echo '<p class="description">' . esc_html__( 'Turned on with an account key: alerts go to the address of the nanoPost account.', 'nanopost-email-check' ) . '</p>';
			} else {
				self::alert_field( self::alert_address( $block ) );
				echo '<p class="description">' . esc_html__( 'To change the address, type a new one and save. We send it a confirm email; alerts go there once it is confirmed.', 'nanopost-email-check' ) . ' ';
				echo self::help_link( NanoPost_Email_Check_Help::canary( NanoPost_Email_Check_Help::CANARY_CHANGE, NanoPost_Email_Check_Help::PLACE_CANARY ), __( 'More', 'nanopost-email-check' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help_link().
				echo '</p>';
			}
			self::render_canary_links();
			return;
		}

		$email = $connected ? self::confirmed_address( $block ) : NanoPost_Email_Check_Connection::alert_email();
		if ( '' === $email ) {
			$user  = wp_get_current_user();
			$email = $user instanceof WP_User ? (string) $user->user_email : '';
		}
		self::alert_field( $email );

		$stopped = $connected && null !== $block && 'stopped' === $block['watching'];
		echo '<p class="description nanopost-email-check-turn-on">';
		if ( $stopped && 'not_confirmed' === $block['stopped_reason'] ) {
			esc_html_e( 'Save to turn it on again. We send a new confirm email to this address. Another address starts a new Email Canary.', 'nanopost-email-check' );
		} elseif ( $stopped ) {
			esc_html_e( 'Save to turn it on again. Another address starts a new Email Canary; nanoPost keeps the history of this one for 30 days.', 'nanopost-email-check' );
		} else {
			esc_html_e( 'Save to turn it on. We send a link to this address to confirm alerts.', 'nanopost-email-check' );
		}
		echo '</p>';
		echo '<p class="description nanopost-email-check-consent">' . esc_html__( 'When you turn on Email Canary, this site sends to nanoPost: the site address, the alert address above, the site\'s time zone, the test interval, the webhook URL, and the versions of this plugin, WordPress and PHP. After each test it sends the test ID, the time, how the test started, and whether WordPress accepted the email, with the error text if it did not. nanoPost keeps the IP address of each call for 30 days. If an account key is set, the site sends it once, to add the site to that nanoPost account.', 'nanopost-email-check' ) . '</p>';
		self::render_canary_links( true );
	}

	/**
	 * "Send alerts to [address]".
	 *
	 * @param string $email Pre-filled address.
	 */
	private static function alert_field( $email ) {
		echo '<p><label for="' . esc_attr( self::ALERT_FIELD ) . '">' . esc_html__( 'Send alerts to', 'nanopost-email-check' ) . '</label><br />';
		echo '<input type="email" class="regular-text" id="' . esc_attr( self::ALERT_FIELD ) . '" name="' . esc_attr( self::ALERT_FIELD ) . '" value="' . esc_attr( $email ) . '" autocomplete="email" /></p>';
	}

	/**
	 * Links about the service: what the site sends, the terms and privacy pages, and how
	 * Email Canary works.
	 *
	 * @param bool $all Also the terms and "How Email Canary works".
	 */
	private static function render_canary_links( $all = false ) {
		echo '<p class="npec-links">';
		if ( NanoPost_Email_Check_Connection::is_connected() ) {
			self::render_open_link( NanoPost_Email_Check_Canary::block() );
		}
		echo self::help_link( NanoPost_Email_Check_Help::canary( NanoPost_Email_Check_Help::CANARY_SENT, NanoPost_Email_Check_Help::PLACE_CANARY ), __( 'What is sent to nanoPost', 'nanopost-email-check' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help_link().
		if ( $all ) {
			echo self::help_link( NanoPost_Email_Check_Help::TERMS_URL, __( 'Terms', 'nanopost-email-check' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help_link().
		}
		echo self::help_link( NanoPost_Email_Check_Help::PRIVACY_URL, __( 'Privacy', 'nanopost-email-check' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help_link().
		if ( $all ) {
			echo self::help_link( NanoPost_Email_Check_Help::canary( NanoPost_Email_Check_Help::CANARY_TURN_ON, NanoPost_Email_Check_Help::PLACE_CANARY ), __( 'How Email Canary works', 'nanopost-email-check' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help_link().
		}
		echo '</p>';
	}

	/**
	 * One line while an account key is set in wp-config.php: what it does on this site, or
	 * why it does not.
	 */
	private static function render_key_line() {
		if ( '' === NanoPost_Email_Check_Key::constant_key() ) {
			return;
		}
		$link  = ' ' . self::help_link( NanoPost_Email_Check_Help::canary( NanoPost_Email_Check_Help::CANARY_KEY, NanoPost_Email_Check_Help::PLACE_CANARY ), __( 'How the account key works', 'nanopost-email-check' ) );
		$error = NanoPost_Email_Check_Key::error();
		if ( '' !== $error ) {
			echo '<div class="notice notice-error inline nanopost-email-check-key"><p>' . esc_html( NanoPost_Email_Check_Key::error_text( $error ) ) . $link . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $link is escaped in help_link().
			return;
		}
		switch ( NanoPost_Email_Check_Key::blocked_reason() ) {
			case 'not_public':
				$text = __( 'An account key is set in wp-config.php, but this site address is not public, so the key does not turn Email Canary on by itself.', 'nanopost-email-check' );
				break;
			case 'not_main_site':
				$text = __( 'An account key is set in wp-config.php. On a network it turns Email Canary on only for the main site. For this site, use WP-CLI: wp email-check connect --key=<key> --url=<site address>', 'nanopost-email-check' );
				break;
			case 'tried':
			case 'ended':
				$text = __( 'An account key is set in wp-config.php. It does not turn Email Canary on by itself again for this site address. Choose Email Canary and save.', 'nanopost-email-check' );
				break;
			default:
				$text = __( 'An account key is set in wp-config.php. Email Canary turns on by itself in a moment, with alerts to the address of the nanoPost account.', 'nanopost-email-check' );
		}
		echo '<p class="description nanopost-email-check-key">' . esc_html( $text ) . $link . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $link is escaped in help_link().
	}

	/**
	 * Resend of the confirm email, or why it cannot go now. The button submits the resend
	 * form after the settings form (forms cannot be nested).
	 *
	 * @param array $block Block.
	 */
	private static function render_confirm_mail( $block ) {
		$mail = $block['confirm_mail'];
		if ( null !== $mail && 'limited' === $mail['state'] ) {
			echo '<p>' . esc_html__( 'Email Canary: we cannot send another confirm email now. Try again tomorrow. Proof of arrival still works.', 'nanopost-email-check' ) . '</p>';
			return;
		}
		echo '<p class="nanopost-email-check-resend">';
		if ( null !== $mail && $mail['next_allowed_at'] > time() ) {
			echo '<button type="button" class="button" disabled="disabled">' . esc_html__( 'Resend', 'nanopost-email-check' ) . '</button> ';
			/* translators: %s: date and time. */
			echo '<span class="description">' . esc_html( sprintf( __( 'You can resend it after %s.', 'nanopost-email-check' ), self::format_date( $mail['next_allowed_at'] ) ) ) . '</span>';
		} else {
			echo '<button type="submit" class="button" form="' . esc_attr( self::RESEND_FORM ) . '">' . esc_html__( 'Resend', 'nanopost-email-check' ) . '</button>';
		}
		echo '</p>';
	}

	/**
	 * The resend form: the address that waits for its confirm.
	 */
	private static function render_resend_form() {
		$block = NanoPost_Email_Check_Connection::is_connected() ? NanoPost_Email_Check_Canary::block() : null;
		if ( null === $block ) {
			return;
		}
		echo '<form id="' . esc_attr( self::RESEND_FORM ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ALERT_EMAIL_ACTION ) . '" />';
		echo '<input type="hidden" name="alert_email" value="' . esc_attr( self::alert_address( $block ) ) . '" />';
		wp_nonce_field( self::ALERT_EMAIL_ACTION );
		echo '</form>';
	}

	/**
	 * The small "Open in nanoPost" link.
	 *
	 * @param array|null $block Block, or null.
	 */
	private static function render_open_link( $block ) {
		$url = null !== $block && '' !== $block['check_url'] ? $block['check_url'] : NanoPost_Email_Check_Connection::get()['check_url'];
		if ( '' !== $url ) {
			echo self::help_link( $url, __( 'Open in nanoPost', 'nanopost-email-check' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help_link().
		}
	}

	/**
	 * False for a site address that the internet cannot reach: localhost, a reserved
	 * name (.local, .test, .example, .invalid, .localhost), or a private or loopback IP.
	 *
	 * @return bool
	 */
	public static function site_is_public() {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( '' === $host || 'localhost' === $host ) {
			return false;
		}
		if ( preg_match( '/\.(local|test|example|invalid|localhost)$/', $host ) ) {
			return false;
		}
		$ip = trim( $host, '[]' );
		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		}
		return true;
	}

	/**
	 * Styles for the screen and the SPF, DKIM and DMARC labels, and the script that asks
	 * for a newer state when the screen opens (while connected).
	 */
	private static function enqueue_canary_assets() {
		wp_register_style( 'nanopost-email-check-canary', false, array(), NANOPOST_EMAIL_CHECK_VERSION );
		wp_enqueue_style( 'nanopost-email-check-canary' );
		wp_add_inline_style( 'nanopost-email-check-canary', NanoPost_Email_Check_Canary::label_css() . self::screen_css() );
		wp_enqueue_script( 'nanopost-email-check-screen', plugins_url( 'assets/screen.js', NANOPOST_EMAIL_CHECK_FILE ), array(), NANOPOST_EMAIL_CHECK_VERSION, true );

		if ( ! NanoPost_Email_Check_Connection::is_connected() ) {
			return;
		}
		wp_enqueue_script( 'nanopost-email-check-canary', plugins_url( 'assets/canary.js', NANOPOST_EMAIL_CHECK_FILE ), array(), NANOPOST_EMAIL_CHECK_VERSION, true );
		wp_localize_script(
			'nanopost-email-check-canary',
			'nanopostEmailCheckCanary',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::STATE_ACTION ),
				'action'  => self::STATE_ACTION,
				'where'   => self::current_where(),
			)
		);
	}

	/**
	 * The screen's layout: one column of boxes, the Email Canary box beside it on a wide
	 * screen. In a browser without :has(), both options of "Where tests go" stay open.
	 *
	 * @return string CSS.
	 */
	private static function screen_css() {
		return '.npec-layout{display:flex;flex-wrap:wrap;align-items:flex-start;gap:20px;max-width:1240px;margin-top:12px}'
			. '.npec-main{flex:999 1 640px;min-width:0;display:flex;flex-direction:column;gap:20px}'
			. '.npec-side{flex:1 1 240px;max-width:320px}'
			. '.npec-box{background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:8px 24px 16px;box-sizing:border-box;margin:0}'
			. '.npec-side.npec-box{padding:4px 20px 12px}.npec-side h2{font-size:1.15em}'
			. '.npec-banner{display:flex;flex-wrap:wrap;align-items:center;gap:12px 24px;padding:20px 24px}'
			. '.npec-verdict{flex:1 1 420px;min-width:0;display:flex;gap:16px;align-items:flex-start}'
			. '.npec-verdict-text{flex:1 1 auto;min-width:0}.npec-verdict-text p{margin:4px 0}'
			. '.npec-icon{flex:0 0 44px;width:44px;height:44px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:22px;font-weight:600}'
			. '.npec-icon-good{background:#edfaef;color:#007017}.npec-icon-bad{background:#fcf0f1;color:#b32d2e}.npec-icon-none{background:#f0f0f1;color:#50575e}'
			. '.npec-title{margin:6px 0 4px;padding:0;font-size:1.4em}.npec-title-bad{color:#b32d2e}'
			. '.npec-banner-actions form{margin:0}.npec-main>form:not(.npec-box){display:none}'
			. '.npec-option{border:1px solid #dcdcde;border-radius:4px;padding:10px 14px;margin:0 0 10px;max-width:680px}'
			. '.npec-option:has(input[type=radio]:checked){border-color:#2271b1;background:#f6f7f7}'
			. '.npec-option:not(:has(input[type=radio]:checked)) .npec-detail{display:none}'
			. '.npec-choice{display:flex;flex-wrap:wrap;align-items:center;gap:6px;font-weight:600}'
			. '.npec-choice input[type=radio]{margin:0 4px 0 0}'
			. '.npec-tag{font-size:11px;font-weight:600;padding:0 7px;border:1px solid #c3c4c7;border-radius:10px;color:#50575e;background:#fff;line-height:1.7}'
			. '.npec-option .notice.inline{margin:8px 0}'
			. '.npec-links a{margin-right:14px}.npec-footer a{margin-right:20px}'
			. '.npec-chip{display:inline-block;padding:0 7px;border-radius:3px;font-size:12px;line-height:1.8;white-space:nowrap}'
			. '.npec-chip-sent{background:#f0f0f1;color:#1d2327}.npec-chip-fail{background:#fcf0f1;color:#8a2424}.npec-chip-ok{background:#edfaef;color:#005c12}'
			. '.npec-scroll{overflow-x:auto}.npec-log{min-width:520px}.npec-log td{vertical-align:top}'
			. '.npec-icon-warn{background:#fcf9e8;color:#996800}.npec-title-warn{color:#8a5d00}'
			// The older rows: the stripes go on from the first body; folded by screen.js.
			. '.striped.npec-log>.npec-older>:nth-child(odd){background-color:transparent}.striped.npec-log>.npec-older>:nth-child(even){background-color:#f6f7f7}'
			. '.npec-more{display:none;margin:10px 0 0}.npec-js .npec-more{display:block}.npec-js.npec-folded .npec-older{display:none}'
			. '.npec-sent-to{overflow-wrap:anywhere}'
			// A narrower label column; Save lines up with the fields.
			. '@media (min-width:783px){#nanopost-email-check-settings .form-table th{width:150px}#nanopost-email-check-settings p.submit{padding-left:170px}}'
			// On a phone each log row is a small stack: no sideways scroll.
			. '@media (max-width:600px){.npec-log{min-width:0}.npec-log thead{display:none}.npec-log tr,.npec-log td{display:block;width:auto}'
			. '.npec-log td{padding:4px 10px}.npec-log tr td:first-child{padding-top:10px}.npec-log tr td:last-child{padding-bottom:10px}'
			. '.npec-log td[data-label]:before{content:attr(data-label) ": ";font-weight:600}.npec-log code{white-space:normal;overflow-wrap:anywhere}}';
	}

	/**
	 * What Email Canary said about one test, for its log row.
	 *
	 * @param NanoPost_Email_Check_Result $result Result.
	 * @return string HTML.
	 */
	private static function canary_cell( $result ) {
		if ( '' === $result->test_id ) {
			return '&mdash;';
		}
		if ( ! $result->passed ) {
			return esc_html__( '(no email to wait for)', 'nanopost-email-check' );
		}
		$canary  = $result->canary;
		$arrival = isset( $canary['arrival'] ) ? (string) $canary['arrival'] : '';
		if ( 'arrived' === $arrival ) {
			$time = isset( $canary['arrived_at'] ) ? (int) $canary['arrived_at'] : 0;
			$html = '<strong class="npec-chip npec-chip-ok">' . esc_html__( 'Arrived', 'nanopost-email-check' ) . '</strong>';
			if ( $time > 0 ) {
				$html .= ' ' . esc_html( self::format_short( $time ) );
			}
			$results = array();
			foreach ( array( 'spf', 'dkim', 'dmarc' ) as $key ) {
				$results[ $key ] = isset( $canary[ $key ] ) ? (string) $canary[ $key ] : '';
			}
			$html .= '<br />' . NanoPost_Email_Check_Canary::auth_labels( $results );
			// The help link only where a result needs explaining: a row of passes stays quiet.
			if ( array( 'pass', 'pass', 'pass' ) !== array_values( $results ) ) {
				$html .= ' ' . self::auth_help_link( $results, NanoPost_Email_Check_Help::PLACE_LOG );
			}
			return $html;
		}
		if ( 'missing' === $arrival ) {
			$html   = '<strong class="npec-chip npec-chip-fail">' . esc_html__( 'Did not arrive', 'nanopost-email-check' ) . '</strong>';
			$reason = NanoPost_Email_Check_Canary::reason_text( isset( $canary['reason'] ) ? (string) $canary['reason'] : '' );
			if ( '' !== $reason ) {
				$html .= '<br />' . esc_html( $reason );
			}
			$help = ! empty( $canary['help_url'] ) ? (string) $canary['help_url'] : NanoPost_Email_Check_Help::refusal( isset( $canary['reason'] ) ? (string) $canary['reason'] : '', NanoPost_Email_Check_Help::PLACE_LOG );
			if ( '' === $help ) {
				$help = NanoPost_Email_Check_Help::canary( NanoPost_Email_Check_Help::CANARY_MISSING, NanoPost_Email_Check_Help::PLACE_LOG );
			}
			return $html . ' ' . self::help_link( $help, __( 'What to do', 'nanopost-email-check' ) );
		}
		if ( 'unknown' === $arrival ) {
			return esc_html__( 'Email Canary cannot tell now', 'nanopost-email-check' );
		}
		if ( '' === $arrival || 'waiting' === $arrival ) {
			return esc_html__( 'No result yet', 'nanopost-email-check' );
		}
		return esc_html( NanoPost_Email_Check_Canary::open_text() );
	}

	/**
	 * "What these results mean", to the help page part for these SPF, DKIM and DMARC
	 * results.
	 *
	 * @param array  $results Array with spf, dkim and dmarc.
	 * @param string $place   Where the link is shown (a PLACE_ constant).
	 * @return string Escaped HTML.
	 */
	private static function auth_help_link( $results, $place ) {
		return self::help_link( NanoPost_Email_Check_Help::auth_results( $results, $place ), __( 'What these results mean', 'nanopost-email-check' ) );
	}

	/**
	 * The verdict in the status banner: one line that says how the last test went, the
	 * last and next test, and what to do when something is wrong.
	 */
	private static function render_status() {
		$latest = NanoPost_Email_Check_Log::latest();
		$next   = NanoPost_Email_Check_Scheduler::next_run();
		$stale  = NanoPost_Email_Check_Alerts::stale_since();
		$block  = NanoPost_Email_Check_Connection::canary_active() ? NanoPost_Email_Check_Canary::block() : null;

		$problems = NanoPost_Email_Check_Canary::problems( $block );
		$arrival  = null !== $block ? $block['last_arrival'] : null;
		// Only a fresh block proves arrival: an old one (its deadline passed with no newer
		// state) says nothing about the tests since. Its date shows in the Email Canary part.
		$arrived = null !== $block && 'arrived' === $block['arrival'] && null !== $arrival && $arrival['received_at'] > 0 && ! NanoPost_Email_Check_Canary::cannot_tell( $block ) && ! NanoPost_Email_Check_Canary::is_old( $block );

		if ( null === $latest ) {
			$state = 'none';
			$title = __( 'No test has run yet.', 'nanopost-email-check' );
		} elseif ( ! $latest->passed ) {
			$state = 'bad';
			$title = __( 'The last test could not be sent.', 'nanopost-email-check' );
		} elseif ( array() !== $problems ) {
			$state = 'bad';
			$title = 'missing' === $problems[0]['type']
				? __( 'The last test did not arrive.', 'nanopost-email-check' )
				/* translators: %s: names such as "DMARC" or "SPF and DMARC". */
				: sprintf( __( 'The last test arrived, but did not pass %s.', 'nanopost-email-check' ), NanoPost_Email_Check_Canary::name_list( $problems[0]['failing'] ) );
		} elseif ( null !== $stale ) {
			// The last test passed, but no scheduled test has run since: that is the news.
			$state = 'warn';
			$title = __( 'Scheduled tests have stopped.', 'nanopost-email-check' );
		} elseif ( $arrived ) {
			$state = 'good';
			$title = __( 'Email is arriving.', 'nanopost-email-check' );
		} else {
			$state = 'good';
			$title = __( 'Email is sending.', 'nanopost-email-check' );
		}

		$icons = array(
			'good' => '&#10003;',
			'bad'  => '&#10005;',
			'warn' => '!',
			'none' => '&#8211;',
		);
		echo '<div class="npec-icon npec-icon-' . esc_attr( $state ) . '" aria-hidden="true">' . $icons[ $state ] . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed entities.
		echo '<div class="npec-verdict-text">';
		echo '<h2 class="npec-title npec-title-' . esc_attr( $state ) . '">' . esc_html( $title ) . '</h2>';

		$facts = array();
		if ( null !== $latest ) {
			/* translators: %s: date and time. */
			$facts[] = sprintf( __( 'Last test %s', 'nanopost-email-check' ), self::format_short_time( $latest->time ) );
		}
		if ( $arrived ) {
			/* translators: %s: date and time. */
			$facts[] = sprintf( __( 'Arrived %s', 'nanopost-email-check' ), self::format_short_time( $arrival['received_at'] ) );
		}
		if ( null === $stale && $next ) {
			/* translators: %s: date and time. */
			$facts[] = sprintf( __( 'Next test %s', 'nanopost-email-check' ), self::format_short_time( $next ) );
		} elseif ( null === $stale ) {
			$facts[] = __( 'Not scheduled', 'nanopost-email-check' );
		}
		if ( array() !== $facts ) {
			echo '<p>' . implode( ' &middot; ', array_map( 'esc_html', $facts ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each part is escaped.
		}

		$mailer = null === $latest ? '' : NanoPost_Email_Check_Mailer::describe( $latest->mailer );
		if ( '' !== $mailer ) {
			echo '<p class="description nanopost-email-check-mailer">' . esc_html( $mailer ) . '</p>';
		}

		if ( $arrived ) {
			echo '<p>' . NanoPost_Email_Check_Canary::auth_labels( $arrival ) . ' ' . self::auth_help_link( $arrival, NanoPost_Email_Check_Help::PLACE_STATUS ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- auth_labels() and help_link() escape.
		}

		if ( null !== $latest && ! $latest->passed ) {
			echo '<p><code>' . esc_html( $latest->error_message() ) . '</code> ';
			echo self::help_link( NanoPost_Email_Check_Help::for_failure( $latest, NanoPost_Email_Check_Help::PLACE_STATUS ), __( 'What this error means', 'nanopost-email-check' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help_link().
			echo '</p>';
		} elseif ( null !== $latest && null === $block ) {
			echo '<p>' . self::help_link( NanoPost_Email_Check_Help::pass( NanoPost_Email_Check_Help::PLACE_STATUS ), __( 'What a pass means', 'nanopost-email-check' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help_link().
		}

		if ( null !== $block ) {
			self::render_problems( $block, $problems );
			if ( 'on' === $block['watching'] && NanoPost_Email_Check_Canary::cannot_tell( $block ) ) {
				echo '<p>' . esc_html__( 'Email Canary cannot tell now. Email Check sends your test emails as usual.', 'nanopost-email-check' ) . '</p>';
			}
		}

		if ( null !== $stale ) {
			echo '<p class="npec-stale">';
			if ( 'warn' !== $state ) {
				echo '<strong>' . esc_html__( 'The schedule stopped.', 'nanopost-email-check' ) . '</strong> ';
			}
			echo esc_html(
				sprintf(
					/* translators: %s: date and time. */
					__( 'No scheduled check has finished since %s. WP-Cron may not be running, or the check may be stopping with a PHP error.', 'nanopost-email-check' ),
					self::format_date( $stale )
				)
			);
			if ( NanoPost_Email_Check_Alerts::wp_cron_disabled() ) {
				echo ' ' . esc_html__( 'DISABLE_WP_CRON is set in wp-config.php, so a cron job on the server must run wp-cron.php.', 'nanopost-email-check' );
			}
			echo ' ' . self::help_link( NanoPost_Email_Check_Help::cron( NanoPost_Email_Check_Help::PLACE_STATUS ), __( 'How to fix WP-Cron', 'nanopost-email-check' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help_link().
			echo '</p>';
		}
		echo '</div>';
	}

	/**
	 * The open Email Canary problems, under the verdict: why, who was emailed, what to do.
	 *
	 * @param array   $block    Block.
	 * @param array[] $problems Problems (NanoPost_Email_Check_Canary::problems()).
	 */
	private static function render_problems( $block, $problems ) {
		$address = self::alert_address( $block );
		foreach ( $problems as $problem ) {
			echo '<p class="nanopost-email-check-problem">' . esc_html( NanoPost_Email_Check_Canary::problem_text( $problem ) );
			$reason = 'missing' === $problem['type'] ? NanoPost_Email_Check_Canary::reason_text( $problem['reason'] ) : __( 'Real emails from this site can be refused.', 'nanopost-email-check' );
			if ( 'missing' === $problem['type'] && '' === $reason && 'ok' === $block['sending'] && $problem['sent_at'] > 0 ) {
				$reason = __( 'Email Check sent it, so it was probably lost or refused after that.', 'nanopost-email-check' );
			}
			if ( '' !== $reason ) {
				echo ' ' . esc_html( $reason );
			}
			if ( null !== $block['alerts_to'] && '' !== $address ) {
				/* translators: %s: email address. */
				echo ' ' . esc_html( sprintf( __( 'We emailed %s.', 'nanopost-email-check' ), $address ) );
			}
			echo ' ' . self::help_link( self::problem_help( $block, $problem ), __( 'What to do', 'nanopost-email-check' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help_link().
			echo '</p>';
		}
	}

	/**
	 * The help link for a problem: the one from nanoPost, else the help page's own part
	 * for it. Every problem gets a next step.
	 *
	 * @param array $block   Block.
	 * @param array $problem Problem (NanoPost_Email_Check_Canary::problems()).
	 * @return string URL.
	 */
	private static function problem_help( $block, $problem ) {
		if ( '' !== $problem['help_url'] ) {
			return $problem['help_url'];
		}
		if ( 'auth' === $problem['type'] && null !== $block['last_arrival'] ) {
			return NanoPost_Email_Check_Help::auth_results( $block['last_arrival'], NanoPost_Email_Check_Help::PLACE_STATUS );
		}
		$refusal = NanoPost_Email_Check_Help::refusal( isset( $problem['reason'] ) ? $problem['reason'] : '', NanoPost_Email_Check_Help::PLACE_STATUS );
		return '' !== $refusal ? $refusal : NanoPost_Email_Check_Help::canary( NanoPost_Email_Check_Help::CANARY_MISSING, NanoPost_Email_Check_Help::PLACE_STATUS );
	}

	/**
	 * "Send test now" form. Posts to admin-post.php. It sends to where tests go now, as
	 * saved.
	 */
	private static function render_send_form() {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::SEND_ACTION ) . '" />';
		wp_nonce_field( self::SEND_ACTION );
		submit_button( __( 'Send test now', 'nanopost-email-check' ), 'primary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Result log table: when, the result (sent or not, and what Email Canary saw), and
	 * where the test went.
	 */
	private static function render_log() {
		$results = NanoPost_Email_Check_Log::all();

		echo '<h2>' . esc_html__( 'Recent tests', 'nanopost-email-check' ) . '</h2>';

		if ( empty( $results ) ) {
			echo '<p>' . esc_html__( 'No results yet.', 'nanopost-email-check' ) . '</p>';
			return;
		}

		echo '<div class="npec-scroll"><table class="widefat striped npec-log"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'When', 'nanopost-email-check' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Result', 'nanopost-email-check' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Sent to', 'nanopost-email-check' ) . '</th>';
		echo '</tr></thead><tbody>';

		$results = array_values( $results );
		foreach ( $results as $index => $result ) {
			if ( self::LOG_FIRST_ROWS === $index ) {
				echo '</tbody><tbody class="npec-older">';
			}
			echo '<tr>';
			echo '<td>' . esc_html( self::format_short( $result->time ) ) . '<br /><span class="description nanopost-email-check-trigger">' . esc_html( $result->trigger_label() ) . '</span></td>';
			echo '<td>' . wp_kses_post( self::status_badge( $result->passed ) );
			if ( '' !== $result->test_id && $result->passed ) {
				echo ' <span class="nanopost-email-check-canary-cell">' . self::canary_cell( $result ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- canary_cell() escapes.
			}
			// The mailer only where it helps: on a failure, and where it changed from the
			// older row below. The status banner always shows the current one.
			$mailer = NanoPost_Email_Check_Mailer::short_label( $result->mailer );
			$older  = isset( $results[ $index + 1 ] ) ? NanoPost_Email_Check_Mailer::short_label( $results[ $index + 1 ]->mailer ) : null;
			if ( '' !== $mailer && ( ! $result->passed || $mailer !== $older ) ) {
				echo '<br /><span class="description" style="overflow-wrap:anywhere;">' . esc_html( $mailer ) . '</span>';
			}
			if ( ! $result->passed ) {
				echo '<br /><code>' . esc_html( $result->error_message() ) . '</code> ';
				echo self::help_link( NanoPost_Email_Check_Help::for_failure( $result, NanoPost_Email_Check_Help::PLACE_LOG ), __( 'What this means', 'nanopost-email-check' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in help_link().
			}
			echo '</td>';
			echo '<td class="npec-sent-to" data-label="' . esc_attr__( 'Sent to', 'nanopost-email-check' ) . '">' . esc_html( self::recipient_label( $result ) ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table></div>';

		$count = count( $results );
		if ( $count > self::LOG_FIRST_ROWS ) {
			// Shown only by screen.js, which folds the older rows (all rows show without it).
			printf(
				'<p class="npec-more"><button type="button" class="button-link" aria-expanded="false" data-less="%1$s">%2$s</button></p>',
				esc_attr__( 'Show fewer tests', 'nanopost-email-check' ),
				/* translators: %d: number of tests in the log. */
				esc_html( sprintf( __( 'Show all %d tests', 'nanopost-email-check' ), $count ) )
			);
		}
	}

	/**
	 * Where a test went, as the owner sees it: "Email Canary" for a test to the canary
	 * address (never the address itself), else the recipient.
	 *
	 * @param NanoPost_Email_Check_Result $result Result.
	 * @return string
	 */
	public static function recipient_label( $result ) {
		return '' !== $result->test_id ? __( 'Email Canary', 'nanopost-email-check' ) : $result->recipient;
	}

	/**
	 * Pass or fail label.
	 *
	 * @param bool $passed Passed.
	 * @return string HTML.
	 */
	private static function status_badge( $passed ) {
		return $passed
			? '<strong class="npec-chip npec-chip-sent">' . esc_html__( 'Sent', 'nanopost-email-check' ) . '</strong>'
			: '<strong class="npec-chip npec-chip-fail">' . esc_html__( 'Could not send', 'nanopost-email-check' ) . '</strong>';
	}

	/**
	 * Link to a help page on nanopo.st, opened in a new tab.
	 *
	 * @param string $url   URL.
	 * @param string $label Link text.
	 * @param string $css_class Optional CSS class.
	 * @return string Escaped HTML.
	 */
	private static function help_link( $url, $label, $css_class = '' ) {
		return sprintf(
			'<a href="%1$s"%2$s target="_blank" rel="noopener">%3$s<span class="screen-reader-text"> %4$s</span></a>',
			esc_url( $url ),
			'' === $css_class ? '' : ' class="' . esc_attr( $css_class ) . '"',
			esc_html( $label ),
			esc_html__( '(opens in a new tab)', 'nanopost-email-check' )
		);
	}

	/**
	 * Site-local date and time.
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	public static function format_date( $time ) {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
	}

	/**
	 * Short site-local date and time for the log: month and day (and the year when it is
	 * not this year), then the time.
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	public static function format_short( $time ) {
		$date = wp_date( 'Y', $time ) === wp_date( 'Y' ) ? 'M j' : 'M j, Y';
		return (string) wp_date( $date . ', ' . get_option( 'time_format' ), $time );
	}

	/**
	 * Short site-local date and time, plus "x ago" or "in x".
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	public static function format_short_time( $time ) {
		$diff = human_time_diff( $time, time() );
		return $time <= time()
			/* translators: 1: date and time, 2: time span such as "5 mins". */
			? sprintf( __( '%1$s (%2$s ago)', 'nanopost-email-check' ), self::format_short( $time ), $diff )
			/* translators: 1: date and time, 2: time span such as "5 mins". */
			: sprintf( __( '%1$s (in %2$s)', 'nanopost-email-check' ), self::format_short( $time ), $diff );
	}

	/**
	 * Site-local date and time, plus "x ago" or "in x".
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	public static function format_time( $time ) {
		$date = self::format_date( $time );
		$diff = human_time_diff( $time, time() );

		return $time <= time()
			/* translators: 1: date and time, 2: time span such as "5 mins". */
			? sprintf( __( '%1$s (%2$s ago)', 'nanopost-email-check' ), $date, $diff )
			/* translators: 1: date and time, 2: time span such as "5 mins". */
			: sprintf( __( '%1$s (in %2$s)', 'nanopost-email-check' ), $date, $diff );
	}
}
