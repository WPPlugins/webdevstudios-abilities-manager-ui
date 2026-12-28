<?php
/**
 * The Abilities Manager UI screen, a top-level admin menu.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Admin;

use WebDevStudios\AgentGuardrails\Discovery\Catalog;
use WebDevStudios\AgentGuardrails\Discovery\Inventory;
use WebDevStudios\AgentGuardrails\Rest\Controller;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the screen and loads the React app on it, and only on it.
 *
 * @since 1.0.0
 */
final class Page {

	/**
	 * Page slug.
	 */
	public const SLUG = 'agent-guardrails';

	/**
	 * Script and style handle.
	 */
	private const HANDLE = 'agent-guardrails-admin';

	/**
	 * The screen's tabs, keyed by their ?tab= value. The first is the default and
	 * needs no ?tab=. Keep in step with TAB_NAMES in assets/src/admin/App.js.
	 */
	private const TABS = [ 'agents', 'abilities', 'log' ];

	/**
	 * Menu icon: the shield mark in one color, with the # cut out (even-odd fill)
	 * so WordPress can recolor it to match the admin color scheme.
	 */
	private const ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAzMiAzMiI+PHBhdGggZmlsbD0iYmxhY2siIGZpbGwtcnVsZT0iZXZlbm9kZCIgZD0iTTE2IDIuNSA0LjUgNi44djguNGMwIDcuMiA0LjkgMTIuNCAxMS41IDE0LjMgNi42LTEuOSAxMS41LTcuMSAxMS41LTE0LjNWNi44TDE2IDIuNVpNMTAuOSAxMmgyLjJ2MS40aDUuOFYxMmgyLjJ2MS40aDEuNHYyLjJoLTEuNHYyLjNoMS40djIuMmgtMS40djEuNGgtMi4ydi0xLjRoLTUuOHYxLjRoLTIuMnYtMS40SDkuNXYtMi4yaDEuNHYtMi4zSDkuNXYtMi4yaDEuNFpNMTMuMSAxNS42aDUuOHYyLjNoLTUuOFoiLz48L3N2Zz4=';

	/**
	 * Hook suffix of the screen, set when the menu registers.
	 *
	 * @var string
	 */
	private string $hook_suffix = '';

	/**
	 * Creates the page.
	 *
	 * @since 1.0.0
	 *
	 * @param Inventory $inventory Ability inventory.
	 */
	public function __construct( private readonly Inventory $inventory ) {}

	/**
	 * Hooks the menu, assets, and Plugins screen link.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'admin_menu', [ $this, 'redirect_old_url' ], 0 );
		add_action( 'admin_menu', [ $this, 'menu' ] );
		add_filter( 'submenu_file', [ $this, 'submenu_file' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
		add_filter( 'plugin_action_links_' . AGENT_GUARDRAILS_BASENAME, [ $this, 'action_links' ] );
	}

	/**
	 * Whether the current admin request is for this screen. Safe to call before admin_menu.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_current(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which screen is loading.
		return is_admin() && isset( $_GET['page'] ) && self::SLUG === sanitize_key( wp_unslash( $_GET['page'] ) );
	}

	/**
	 * Adds the screen under Tools.
	 *
	 * @since 1.0.0
	 */
	public function menu(): void {
		$waiting = count( Catalog::waiting() );
		$title   = __( 'Abilities Manager UI', 'webdevstudios-abilities-manager-ui' );

		$menu_title = self::with_count( $title, $waiting );

		// Top level, so the review count shows without opening a parent menu, and
		// "Pause all AI" is easy to find in a hurry. Just after Settings (80).
		$this->hook_suffix = (string) add_menu_page(
			$title,
			$menu_title,
			'manage_options',
			self::SLUG,
			[ $this, 'render' ],
			self::ICON,
			81
		);

		// One submenu item per tab. The first reuses the top-level slug, so it
		// replaces the duplicate WordPress would add and needs no ?tab=.
		$tabs = [
			'agents'    => __( 'Roles & People', 'webdevstudios-abilities-manager-ui' ),
			'abilities' => __( 'Abilities', 'webdevstudios-abilities-manager-ui' ),
			'log'       => __( 'Activity Log', 'webdevstudios-abilities-manager-ui' ),
		];

		foreach ( $tabs as $tab => $label ) {
			add_submenu_page(
				self::SLUG,
				$label,
				'abilities' === $tab ? self::with_count( $label, $waiting ) : $label,
				'manage_options',
				self::submenu_slug( $tab ),
				self::TABS[0] === $tab ? [ $this, 'render' ] : ''
			);
		}
	}

	/**
	 * Marks the open tab's submenu item as current.
	 *
	 * @since 1.0.0
	 *
	 * @param string|null $submenu_file Submenu item WordPress would mark current.
	 * @return string|null
	 */
	public function submenu_file( $submenu_file ) {
		return self::is_current() ? self::submenu_slug( self::current_tab() ) : $submenu_file;
	}

	/**
	 * The tab the request asks for, or the default tab.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function current_tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which tab is open.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';

		return in_array( $tab, self::TABS, true ) ? $tab : self::TABS[0];
	}

	/**
	 * A tab's submenu slug. WordPress links a slug holding a query string as is.
	 *
	 * @param string $tab Tab name.
	 * @return string
	 */
	private static function submenu_slug( string $tab ): string {
		return self::TABS[0] === $tab ? self::SLUG : 'admin.php?page=' . self::SLUG . '&tab=' . $tab;
	}

	/**
	 * A menu title with the count bubble WordPress uses for updates and comments.
	 *
	 * @param string $title   Plain menu title.
	 * @param int    $waiting Abilities waiting for review.
	 * @return string
	 */
	private static function with_count( string $title, int $waiting ): string {
		if ( ! $waiting ) {
			return $title;
		}

		return sprintf(
			'%1$s <span class="awaiting-mod count-%2$d"><span class="pending-count" aria-hidden="true">%2$d</span><span class="screen-reader-text">%3$s</span></span>',
			esc_html( $title ),
			$waiting,
			esc_html(
				sprintf(
					/* translators: %d: Number of abilities waiting for review. */
					_n( '%d new ability to review', '%d new abilities to review', $waiting, 'webdevstudios-abilities-manager-ui' ),
					$waiting
				)
			)
		);
	}

	/**
	 * The screen's URL.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, string> $args Extra query arguments, such as a tab.
	 * @return string
	 */
	public static function url( array $args = [] ): string {
		return add_query_arg( array_merge( [ 'page' => self::SLUG ], $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Sends the screen's old address under Tools to its new one, keeping the tab.
	 * Runs on admin_menu because WordPress refuses unknown screens before admin_init.
	 *
	 * @since 1.0.0
	 */
	public function redirect_old_url(): void {
		global $pagenow;

		if ( 'tools.php' !== $pagenow || ! self::is_current() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only carries the tab over.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';

		wp_safe_redirect( self::url( '' === $tab ? [] : [ 'tab' => $tab ] ), 301 );
		exit;
	}

	/**
	 * Adds a link to the screen on the Plugins list.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $links Action links.
	 * @return string[]
	 */
	public function action_links( array $links ): array {
		if ( current_user_can( 'manage_options' ) ) {
			array_unshift(
				$links,
				sprintf(
					'<a href="%s">%s</a>',
					esc_url( self::url() ),
					esc_html__( 'Manage', 'webdevstudios-abilities-manager-ui' )
				)
			);
		}

		return $links;
	}

	/**
	 * Loads the app's script and styles on this screen only.
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook_suffix Current screen's hook suffix.
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix ) {
			return;
		}

		$asset_file = AGENT_GUARDRAILS_PATH . 'build/admin.asset.php';

		if ( ! is_readable( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_enqueue_script( self::HANDLE, AGENT_GUARDRAILS_URL . 'build/admin.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( self::HANDLE, 'webdevstudios-abilities-manager-ui' );

		wp_enqueue_style( 'wp-components' );

		if ( is_readable( AGENT_GUARDRAILS_PATH . 'build/style-admin.css' ) ) {
			wp_enqueue_style( self::HANDLE, AGENT_GUARDRAILS_URL . 'build/style-admin.css', [ 'wp-components' ], $asset['version'] );
			wp_style_add_data( self::HANDLE, 'rtl', 'replace' );
		}

		// Abilities registered only on admin requests are found here; the app merges them with the REST list.
		wp_add_inline_script(
			self::HANDLE,
			'window.agentGuardrailsAdmin = ' . wp_json_encode(
				[
					'restNamespace'  => Controller::NAMESPACE,
					'adminAbilities' => $this->admin_abilities(),
					'currentUserId'  => get_current_user_id(),
					'branding'       => Branding::app_config(),
				]
			) . ';',
			'before'
		);
	}

	/**
	 * Prints the app's mount point.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		echo '<div class="wrap"><div id="agent-guardrails-root">';

		if ( ! is_readable( AGENT_GUARDRAILS_PATH . 'build/admin.js' ) ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'The Abilities Manager UI screen has not been built. Run npm run build in the plugin folder.', 'webdevstudios-abilities-manager-ui' )
			);
		}

		echo '</div></div>';
	}

	/**
	 * Abilities registered on admin requests, recorded in the catalog first.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function admin_abilities(): array {
		$abilities = $this->inventory->abilities( true );
		Catalog::scan( $abilities );

		return Catalog::annotate( $abilities );
	}
}
