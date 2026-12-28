<?php
/**
 * Lets a site admin dismiss the plugin's admin notices.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Remembers, for each person, which notices they dismissed. A notice is dismissed
 * with a plain link, so no script is loaded on the Dashboard or Plugins screens.
 *
 * @since 1.0.0
 */
final class NoticeDismissal {

	/**
	 * User meta key holding the dismissed notices.
	 */
	public const META_KEY = 'agent_guardrails_dismissed_notices';

	/**
	 * Query argument naming the notice to dismiss.
	 */
	private const ACTION = 'agent_guardrails_dismiss';

	/**
	 * Query argument naming the version of the notice that was shown.
	 */
	private const VERSION = 'agent_guardrails_notice';

	/**
	 * Notices that can be dismissed.
	 */
	private const NOTICES = [ 'setup', 'review' ];

	/**
	 * Hooks in.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'admin_init', [ $this, 'handle' ] );
	}

	/**
	 * Saves a dismissal when its link is followed, then reloads the screen without the link's arguments.
	 *
	 * @since 1.0.0
	 */
	public function handle(): void {
		if ( ! isset( $_GET[ self::ACTION ] ) ) {
			return;
		}

		$notice = sanitize_key( wp_unslash( $_GET[ self::ACTION ] ) );

		check_admin_referer( self::ACTION . '_' . $notice );

		if ( current_user_can( 'manage_options' ) ) {
			self::dismiss( $notice, isset( $_GET[ self::VERSION ] ) ? sanitize_key( wp_unslash( $_GET[ self::VERSION ] ) ) : '' );
		}

		wp_safe_redirect( remove_query_arg( [ self::ACTION, self::VERSION, '_wpnonce' ] ) );
		exit;
	}

	/**
	 * Dismisses a notice for the current user.
	 *
	 * @since 1.0.0
	 *
	 * @param string $notice  Notice key.
	 * @param string $version What the notice was about. It shows again when this changes.
	 */
	public static function dismiss( string $notice, string $version = '' ): void {
		if ( ! in_array( $notice, self::NOTICES, true ) ) {
			return;
		}

		$dismissed            = self::dismissed();
		$dismissed[ $notice ] = $version;

		update_user_meta( get_current_user_id(), self::META_KEY, $dismissed );
	}

	/**
	 * Whether the current user dismissed this version of a notice.
	 *
	 * @since 1.0.0
	 *
	 * @param string $notice  Notice key.
	 * @param string $version What the notice is about now.
	 * @return bool
	 */
	public static function is_dismissed( string $notice, string $version = '' ): bool {
		$dismissed = self::dismissed();

		return isset( $dismissed[ $notice ] ) && $version === $dismissed[ $notice ];
	}

	/**
	 * The link that dismisses a notice, ready to print.
	 *
	 * @since 1.0.0
	 *
	 * @param string $notice  Notice key.
	 * @param string $version What the notice is about now.
	 * @return string Escaped HTML.
	 */
	public static function link( string $notice, string $version = '' ): string {
		$url = wp_nonce_url(
			add_query_arg(
				[
					self::ACTION  => $notice,
					self::VERSION => $version,
				]
			),
			self::ACTION . '_' . $notice
		);

		return sprintf( '<a href="%1$s">%2$s</a>', esc_url( $url ), esc_html__( 'Dismiss', 'webdevstudios-abilities-manager-ui' ) );
	}

	/**
	 * The current user's dismissed notices.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string> Dismissed versions keyed by notice.
	 */
	private static function dismissed(): array {
		$dismissed = get_user_meta( get_current_user_id(), self::META_KEY, true );

		return is_array( $dismissed ) ? $dismissed : [];
	}
}
