<?php
/**
 * Works out which plugin registered each ability.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Discovery;

defined( 'ABSPATH' ) || exit;

/**
 * The Abilities API does not record who registered an ability, so this looks at
 * the call stack during registration and maps the calling file to a plugin.
 *
 * It is best effort and only runs on Guardrails' own screen and API requests,
 * so ordinary requests never pay for the stack inspection.
 *
 * @since 1.0.0
 */
final class SourceTracker {

	/**
	 * Sources by ability name.
	 *
	 * @var array<string, array{type: string, slug: string, name: string}>
	 */
	private array $sources = [];

	/**
	 * Plugin names by folder, loaded once.
	 *
	 * @var array<string, string>|null
	 */
	private ?array $plugin_names = null;

	/**
	 * Starts recording. Must run before the abilities registry initializes.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_filter( 'wp_register_ability_args', [ $this, 'capture' ], 10, 2 );
	}

	/**
	 * Records the source of an ability being registered. Returns the args unchanged.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $args Registration arguments.
	 * @param string               $name Ability name.
	 * @return array<string, mixed>
	 */
	public function capture( array $args, string $name ): array {
		$this->sources[ $name ] = $this->from_stack();

		return $args;
	}

	/**
	 * The source of an ability, from the recorded stack or, failing that, its name prefix.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Ability name.
	 * @return array{type: string, slug: string, name: string}
	 */
	public function source( string $name ): array {
		if ( isset( $this->sources[ $name ] ) ) {
			return $this->sources[ $name ];
		}

		$prefix = strtok( $name, '/' );

		if ( 'core' === $prefix ) {
			return $this->core();
		}

		$plugins = $this->plugin_names();

		if ( is_string( $prefix ) && isset( $plugins[ $prefix ] ) ) {
			return [
				'type' => 'plugin',
				'slug' => $prefix,
				'name' => $plugins[ $prefix ],
			];
		}

		return [
			'type' => 'unknown',
			'slug' => '',
			'name' => '',
		];
	}

	/**
	 * Finds the first file in the call stack outside WordPress core and this class.
	 *
	 * @since 1.0.0
	 *
	 * @return array{type: string, slug: string, name: string}
	 */
	private function from_stack(): array {
		$core = wp_normalize_path( ABSPATH . WPINC ) . '/';
		$own  = wp_normalize_path( __DIR__ ) . '/';

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Needed to identify the registering plugin; limited to Guardrails' own requests.
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 30 ) as $frame ) {
			// Frames past the registry's lazy start-up belong to whatever first asked for
			// abilities, not to whoever registered this one. Reaching it means core registered it.
			if ( 'WP_Abilities_Registry' === ( $frame['class'] ?? '' ) && 'get_instance' === $frame['function'] ) {
				break;
			}

			$file = isset( $frame['file'] ) ? wp_normalize_path( $frame['file'] ) : '';

			if ( '' === $file || str_starts_with( $file, $core ) || str_starts_with( $file, $own ) ) {
				continue;
			}

			return $this->from_file( $file );
		}

		return $this->core();
	}

	/**
	 * Maps a file path to a plugin, must-use plugin, or theme.
	 *
	 * @since 1.0.0
	 *
	 * @param string $file Normalized path.
	 * @return array{type: string, slug: string, name: string}
	 */
	private function from_file( string $file ): array {
		$plugins_dir = wp_normalize_path( WP_PLUGIN_DIR ) . '/';

		if ( str_starts_with( $file, $plugins_dir ) ) {
			$slug  = strtok( substr( $file, strlen( $plugins_dir ) ), '/' );
			$names = $this->plugin_names();

			return [
				'type' => 'plugin',
				'slug' => (string) $slug,
				'name' => $names[ $slug ] ?? (string) $slug,
			];
		}

		if ( str_starts_with( $file, wp_normalize_path( WPMU_PLUGIN_DIR ) . '/' ) ) {
			return [
				'type' => 'mu-plugin',
				'slug' => basename( $file, '.php' ),
				'name' => basename( $file ),
			];
		}

		if ( str_starts_with( $file, wp_normalize_path( get_theme_root() ) . '/' ) ) {
			return [
				'type' => 'theme',
				'slug' => get_stylesheet(),
				'name' => wp_get_theme()->get( 'Name' ),
			];
		}

		return [
			'type' => 'unknown',
			'slug' => '',
			'name' => '',
		];
	}

	/**
	 * Source for WordPress core.
	 *
	 * @since 1.0.0
	 *
	 * @return array{type: string, slug: string, name: string}
	 */
	private function core(): array {
		return [
			'type' => 'core',
			'slug' => 'wordpress',
			'name' => 'WordPress',
		];
	}

	/**
	 * Installed plugin names by folder.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	private function plugin_names(): array {
		if ( null !== $this->plugin_names ) {
			return $this->plugin_names;
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$this->plugin_names = [];

		foreach ( get_plugins() as $file => $data ) {
			$this->plugin_names[ dirname( $file ) ] = $data['Name'];
		}

		return $this->plugin_names;
	}
}
