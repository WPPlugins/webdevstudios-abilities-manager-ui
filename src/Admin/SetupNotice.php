<?php
/**
 * Reminds site admins to finish setup.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Admin;

use WebDevStudios\AgentGuardrails\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Shows a notice on the Dashboard and Plugins screens until a site admin chooses
 * the default for AI. Until then, AI is read only.
 *
 * Limited to those two screens so it informs without following people around.
 *
 * @since 1.0.0
 */
final class SetupNotice {

	/**
	 * Screens the notice appears on.
	 */
	private const SCREENS = [ 'dashboard', 'plugins' ];

	/**
	 * Creates the notice.
	 *
	 * @since 1.0.0
	 *
	 * @param Settings $settings Plugin settings.
	 */
	public function __construct( private readonly Settings $settings ) {}

	/**
	 * Hooks in.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'admin_notices', [ $this, 'render' ] );
	}

	/**
	 * Prints the notice when setup isn't done, unless this person dismissed it.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || ! in_array( $screen->id, self::SCREENS, true ) || ! current_user_can( 'manage_options' ) || $this->settings->setup_done() || NoticeDismissal::is_dismissed( 'setup' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a> | %5$s</p></div>',
			esc_html__( 'Abilities Manager UI is on.', 'webdevstudios-abilities-manager-ui' ),
			esc_html__( 'AI apps can only use abilities that read until you choose what they may use.', 'webdevstudios-abilities-manager-ui' ),
			esc_url( Page::url() ),
			esc_html__( 'Finish setup', 'webdevstudios-abilities-manager-ui' ),
			NoticeDismissal::link( 'setup' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in NoticeDismissal::link().
		);
	}
}
