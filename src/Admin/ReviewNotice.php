<?php
/**
 * Finds new abilities on admin screens and asks a site admin to review them.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Admin;

use WebDevStudios\AgentGuardrails\Discovery\Catalog;
use WebDevStudios\AgentGuardrails\Discovery\Inventory;

defined( 'ABSPATH' ) || exit;

/**
 * Checks for new abilities on the Dashboard and Plugins screens, and on the first
 * admin screen after plugins change, then shows a notice on the Dashboard and
 * Plugins screens while any are waiting.
 *
 * @since 1.0.0
 */
final class ReviewNotice {

	/**
	 * Screens that always check, and show the notice.
	 */
	private const SCREENS = [ 'dashboard', 'plugins' ];

	/**
	 * Creates the notice.
	 *
	 * @since 1.0.0
	 *
	 * @param Inventory $inventory Ability lookup.
	 */
	public function __construct( private readonly Inventory $inventory ) {}

	/**
	 * Hooks in.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'current_screen', [ $this, 'scan' ] );
		add_action( 'admin_notices', [ $this, 'render' ] );
	}

	/**
	 * Checks for new abilities when this screen should.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $screen The current screen.
	 */
	public function scan( mixed $screen ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$here = $screen instanceof \WP_Screen && in_array( $screen->id, self::SCREENS, true );

		if ( Catalog::take_rescan() || $here ) {
			Catalog::scan( $this->inventory->abilities() );
		}
	}

	/**
	 * Prints the notice while abilities are waiting, unless this person dismissed it for these abilities.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || ! in_array( $screen->id, self::SCREENS, true ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$waiting = Catalog::waiting();

		if ( ! $waiting ) {
			return;
		}

		// A dismissal covers the abilities waiting at that moment, so a new one brings the notice back.
		sort( $waiting );
		$version = md5( implode( ',', $waiting ) );

		if ( NoticeDismissal::is_dismissed( 'review', $version ) ) {
			return;
		}

		$details = Catalog::details();
		$sources = array_unique( array_filter( array_map( static fn( $name ) => $details[ $name ]['source'] ?? '', $waiting ) ) );

		$message = $sources
			? sprintf(
				/* translators: 1: Number of abilities. 2: Plugin names, such as "WooCommerce, Yoast SEO". */
				_n( '%1$d new AI action from %2$s is blocked until you review it.', '%1$d new AI actions from %2$s are blocked until you review them.', count( $waiting ), 'webdevstudios-abilities-manager-ui' ),
				count( $waiting ),
				implode( ', ', $sources )
			)
			: sprintf(
				/* translators: %d: Number of abilities. */
				_n( '%d new AI action is blocked until you review it.', '%d new AI actions are blocked until you review them.', count( $waiting ), 'webdevstudios-abilities-manager-ui' ),
				count( $waiting )
			);

		printf(
			'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a> | %5$s</p></div>',
			esc_html__( 'Abilities Manager UI:', 'webdevstudios-abilities-manager-ui' ),
			esc_html( $message ),
			esc_url( Page::url( [ 'tab' => 'abilities' ] ) ),
			esc_html__( 'Review', 'webdevstudios-abilities-manager-ui' ),
			NoticeDismissal::link( 'review', $version ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in NoticeDismissal::link().
		);
	}
}
