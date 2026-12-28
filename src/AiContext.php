<?php
/**
 * Whether the current request comes from an AI app.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails;

use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Tells a person's own work apart from their AI apps' work.
 *
 * On the REST API, Guardrails recognizes the person, not the AI: someone signed
 * in through their browser, with WordPress's login cookie and REST nonce. Every
 * other signed-in REST request counts as AI, however it signed in (Application
 * Password, OAuth, a bearer token, a plugin's own keys), because a list of
 * known AI apps would always miss one, and a missed one would be unrestricted.
 *
 * A request also counts as AI when it comes through a known AI connection's
 * route (see Connections), signed in or not, or through MCP Adapter on WP-CLI.
 * Requests outside the REST API (admin screens, the front end, cron, other
 * WP-CLI commands) are the person's own or the site's.
 *
 * Each answer is remembered once it can no longer change during the request.
 *
 * @since 1.0.0
 */
final class AiContext {

	/**
	 * Channel for this request.
	 *
	 * @var string|null
	 */
	private static ?string $channel = null;

	/**
	 * Whether this request is AI.
	 *
	 * @var bool|null
	 */
	private static ?bool $is_ai = null;

	/**
	 * Which way the request came in: mcp, rest, cli, cron, admin, or other.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function channel(): string {
		if ( null !== self::$channel ) {
			return self::$channel;
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$command = class_exists( WP_CLI::class ) ? ( WP_CLI::get_runner()->arguments[0] ?? '' ) : '';
			$channel = 'mcp-adapter' === $command ? 'mcp' : 'cli';
		} elseif ( wp_is_serving_rest_request() ) {
			$route   = ltrim( (string) ( $GLOBALS['wp']->query_vars['rest_route'] ?? '' ), '/' );
			$channel = Connections::is_ai_route( $route ) ? 'mcp' : 'rest';
		} elseif ( wp_doing_cron() ) {
			$channel = 'cron';
		} elseif ( is_admin() ) {
			$channel = 'admin';
		} else {
			$channel = 'other';
		}

		/**
		 * Filters the channel recorded for this request.
		 *
		 * @since 1.0.0
		 *
		 * @param string $channel mcp, rest, cli, cron, admin, or other.
		 */
		$channel = (string) apply_filters( 'agent_guardrails_filter_log_channel', $channel );

		// Capability checks can run before WordPress knows a request is REST, which
		// it works out while parse_request runs. Don't remember "other" until that
		// has finished, or a REST or MCP request would be stuck with it.
		if ( 'other' !== $channel || ( did_action( 'parse_request' ) && ! doing_action( 'parse_request' ) ) ) {
			self::$channel = $channel;
		}

		return $channel;
	}

	/**
	 * The Application Password used for this request, if any.
	 *
	 * @since 1.0.0
	 *
	 * @return string UUID, or empty.
	 */
	public static function app_password(): string {
		return function_exists( 'rest_get_authenticated_app_password' ) ? (string) rest_get_authenticated_app_password() : '';
	}

	/**
	 * Whether the request is a person's own browser session: signed in with
	 * WordPress's login cookie, and carrying a valid REST nonce.
	 *
	 * These are the same two things WordPress itself requires before it accepts a
	 * cookie on the REST API, checked here directly so the answer doesn't depend
	 * on how far the request has got.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_browser_session(): bool {
		global $wp_rest_auth_cookie;

		// Asking who is signed in validates the cookie, which sets the global.
		if ( ! is_user_logged_in() || true !== $wp_rest_auth_cookie ) {
			return false;
		}

		$nonce = '';

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- This is the nonce check.
		if ( isset( $_REQUEST['_wpnonce'] ) && is_string( $_REQUEST['_wpnonce'] ) ) {
			$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) );
		} elseif ( isset( $_SERVER['HTTP_X_WP_NONCE'] ) && is_string( $_SERVER['HTTP_X_WP_NONCE'] ) ) {
			$nonce = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_WP_NONCE'] ) );
		}
		// phpcs:enable

		return '' !== $nonce && false !== wp_verify_nonce( $nonce, 'wp_rest' );
	}

	/**
	 * Whether the request comes from an AI app.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_ai_request(): bool {
		if ( null !== self::$is_ai ) {
			return self::$is_ai;
		}

		$channel = self::channel();
		$is_ai   = 'mcp' === $channel || '' !== self::app_password() || ( 'rest' === $channel && is_user_logged_in() && ! self::is_browser_session() );

		/**
		 * Filters whether to treat the request as coming from an AI app.
		 *
		 * This can only add AI requests: a request already recognized as AI stays AI,
		 * because treating it as a person would loosen its restrictions.
		 *
		 * @since 1.0.0
		 *
		 * @param bool $is_ai Whether the request is AI. Always false here.
		 */
		$is_ai = $is_ai || true === apply_filters( 'agent_guardrails_filter_is_ai_request', false );

		// An AI answer is always safe to keep, because it can only narrow access.
		// "Not AI" is kept once the channel is settled (see channel()), and on the
		// REST API only once someone is signed in. WordPress signs an Application
		// Password in after the REST routes are registered, so an answer kept from
		// before that would call the whole request a person's.
		if ( $is_ai || ( null !== self::$channel && ( 'rest' !== $channel || is_user_logged_in() ) ) ) {
			self::$is_ai = $is_ai;
		}

		return $is_ai;
	}

	/**
	 * Forgets this request's answers. For tests and long-running processes.
	 *
	 * @since 1.0.0
	 */
	public static function reset(): void {
		self::$channel = null;
		self::$is_ai   = null;
	}
}
