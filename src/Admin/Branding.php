<?php
/**
 * WebDevStudios branding: the admin footer on our screen, Plugins list links,
 * and the links the app's footer and services card use.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps every outbound link in one place.
 * Nothing here loads remote assets or sends data anywhere; these are plain links.
 *
 * @since 1.0.0
 */
final class Branding {

	/**
	 * User meta set when someone hides the services card.
	 */
	public const HIDE_SERVICES_META = 'agent_guardrails_hide_services';

	/**
	 * Destinations.
	 */
	private const URLS = [
		'wds'      => 'https://webdevstudios.com/',
		'services' => 'https://webdevstudios.com/contact/',
		'docs'     => 'https://pluginize.com/plugins/webdevstudios-abilities-manager-ui/',
		'support'  => 'https://wordpress.org/support/plugin/webdevstudios-abilities-manager-ui/',
		'review'   => 'https://wordpress.org/support/plugin/webdevstudios-abilities-manager-ui/reviews/#new-post',
	];

	/**
	 * Hooks in. The user meta registers everywhere so the REST API can save it;
	 * the rest only matters in the admin.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'init', [ $this, 'register_meta' ] );

		if ( ! is_admin() ) {
			return;
		}

		add_filter( 'plugin_row_meta', [ $this, 'row_meta' ], 10, 2 );

		if ( Page::is_current() ) {
			add_filter( 'admin_footer_text', [ $this, 'footer_text' ] );
			add_filter( 'update_footer', [ $this, 'footer_version' ], 20 );
		}
	}

	/**
	 * Lets each person hide the services card for themselves.
	 *
	 * @since 1.0.0
	 */
	public function register_meta(): void {
		register_meta(
			'user',
			self::HIDE_SERVICES_META,
			[
				'type'          => 'boolean',
				'single'        => true,
				'default'       => false,
				'show_in_rest'  => true,
				'auth_callback' => static fn( $allowed, $key, $user_id ) => current_user_can( 'edit_user', $user_id ),
			]
		);
	}

	/**
	 * A link.
	 *
	 * @since 1.0.0
	 *
	 * @param string $key One of the URLS keys.
	 * @return string
	 */
	public static function url( string $key ): string {
		return self::URLS[ $key ] ?? self::URLS['wds'];
	}

	/**
	 * Links and settings for the app.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	public static function app_config(): array {
		return [
			'version'      => AGENT_GUARDRAILS_VERSION,
			'logo'         => AGENT_GUARDRAILS_URL . 'assets/images/webdev-logo.png',
			'hideServices' => (bool) get_user_meta( get_current_user_id(), self::HIDE_SERVICES_META, true ),
			'links'        => [
				'wds'          => self::url( 'wds' ),
				'footerHelp'   => self::url( 'services' ),
				'docs'         => self::url( 'docs' ),
				'support'      => self::url( 'support' ),
				'review'       => self::url( 'review' ),
				'cardServices' => self::url( 'services' ),
				'cardWds'      => self::url( 'wds' ),
			],
		];
	}

	/**
	 * Replaces "Thank you for creating with WordPress" on our screen.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function footer_text(): string {
		// The app's own footer already credits WebDevStudios, so this line only asks for a review.
		return sprintf(
			/* translators: %s: Link to leave a review. */
			esc_html__( 'Find Abilities Manager UI useful? %s', 'webdevstudios-abilities-manager-ui' ),
			sprintf( '<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( self::url( 'review' ) ), esc_html__( 'Leave a review', 'webdevstudios-abilities-manager-ui' ) )
		);
	}

	/**
	 * Shows the plugin version in place of the WordPress version on our screen.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function footer_version(): string {
		return esc_html(
			sprintf(
				/* translators: %s: Plugin version. */
				__( 'Abilities Manager UI %s', 'webdevstudios-abilities-manager-ui' ),
				AGENT_GUARDRAILS_VERSION
			)
		);
	}

	/**
	 * Adds Support and services links under the plugin's description.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $meta Row meta links.
	 * @param string   $file Plugin basename.
	 * @return string[]
	 */
	public function row_meta( array $meta, string $file ): array {
		if ( AGENT_GUARDRAILS_BASENAME !== $file ) {
			return $meta;
		}

		// No Docs link: WordPress already adds "Visit plugin site" for the same page.
		$links = [
			'support'  => __( 'Support', 'webdevstudios-abilities-manager-ui' ),
			'services' => __( 'AI development by WebDevStudios', 'webdevstudios-abilities-manager-ui' ),
		];

		foreach ( $links as $key => $label ) {
			$meta[] = sprintf(
				'<a href="%s" target="_blank" rel="noopener">%s</a>',
				esc_url( self::url( $key ) ),
				esc_html( $label )
			);
		}

		return $meta;
	}
}
