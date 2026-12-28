<?php
/**
 * The ways AI apps connect to WordPress, and how much of each Guardrails covers.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails;

defined( 'ABSPATH' ) || exit;

/**
 * Known MCP plugins, described as adapters.
 *
 * Guardrails controls WordPress abilities. Some MCP plugins run every action as
 * an ability; others also have their own tools that never pass through
 * abilities, which Guardrails cannot see. Each adapter says how to recognize
 * the plugin's requests, which of its abilities are gateways, and how much of
 * it Guardrails covers, so the screen can say so plainly.
 *
 * Details for plugins other than MCP Adapter come from their public
 * documentation and should be re-checked as those plugins change.
 *
 * @since 1.0.0
 */
final class Connections {

	/**
	 * Every action goes through abilities.
	 */
	public const FULL = 'full';

	/**
	 * Abilities are covered; the plugin also has tools of its own.
	 */
	public const PARTIAL = 'partial';

	/**
	 * Most of the plugin's tools are its own and aren't covered.
	 */
	public const LIMITED = 'limited';

	/**
	 * Adapters for this request.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private static ?array $all = null;

	/**
	 * Every known connection, keyed by adapter key.
	 *
	 * Each adapter has: name, plugin (folder slug), routes (REST route prefixes
	 * whose requests are AI), gateways (ability names), coverage, summary, advice.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		if ( null !== self::$all ) {
			return self::$all;
		}

		$adapters = [
			'mcp-adapter'    => [
				'name'     => 'MCP Adapter',
				'plugin'   => 'mcp-adapter',
				'routes'   => [ 'mcp/' ],
				'gateways' => [ 'mcp-adapter/discover-abilities', 'mcp-adapter/get-ability-info', 'mcp-adapter/execute-ability' ],
				'coverage' => self::FULL,
				'summary'  => __( 'Every action an AI app takes goes through Abilities Manager UI.', 'webdevstudios-abilities-manager-ui' ),
				'advice'   => '',
			],
			'wpvibe'         => [
				'name'     => 'WPVibe',
				'plugin'   => 'vibe-ai',
				'routes'   => [],
				'gateways' => [],
				'coverage' => self::PARTIAL,
				'summary'  => __( 'Abilities Manager UI covers the WordPress actions WPVibe runs. WPVibe’s own tools, such as editing files and running WP-CLI, aren’t covered.', 'webdevstudios-abilities-manager-ui' ),
				'advice'   => __( 'Turn off the WPVibe tools you don’t want in WPVibe’s settings.', 'webdevstudios-abilities-manager-ui' ),
			],
			'royal-mcp'      => [
				'name'     => 'Royal MCP',
				'plugin'   => 'royal-mcp',
				'routes'   => [ 'royal-mcp/' ],
				'gateways' => [],
				'coverage' => self::PARTIAL,
				'summary'  => __( 'Abilities Manager UI covers Royal MCP tools that run as WordPress actions.', 'webdevstudios-abilities-manager-ui' ),
				'advice'   => __( 'Check Royal MCP’s settings for tools that run outside WordPress actions.', 'webdevstudios-abilities-manager-ui' ),
			],
			'easy-mcp-ai'    => [
				'name'     => 'Easy MCP AI',
				'plugin'   => 'easy-mcp-ai',
				'routes'   => [ 'easy-mcp-ai/' ],
				'gateways' => [],
				'coverage' => self::LIMITED,
				'summary'  => __( 'Abilities Manager UI only covers WordPress actions you expose through Easy MCP AI. Its built-in tools aren’t covered.', 'webdevstudios-abilities-manager-ui' ),
				'advice'   => __( 'Limit Easy MCP AI’s built-in tools in its own settings.', 'webdevstudios-abilities-manager-ui' ),
			],
			'ai-engine'      => [
				'name'     => 'AI Engine',
				'plugin'   => 'ai-engine',
				'routes'   => [ 'mcp/' ],
				'gateways' => [],
				'coverage' => self::LIMITED,
				'summary'  => __( 'AI Engine runs most of its tools itself, so Abilities Manager UI can’t control them. WordPress actions it runs are covered.', 'webdevstudios-abilities-manager-ui' ),
				'advice'   => __( 'Limit AI Engine’s MCP tools in its own settings.', 'webdevstudios-abilities-manager-ui' ),
			],
			'miniorange-mcp' => [
				'name'     => 'miniOrange Secure MCP Server',
				'plugin'   => 'miniorange-secure-mcp-server',
				'routes'   => [],
				'gateways' => [],
				'coverage' => self::LIMITED,
				'summary'  => __( 'Abilities Manager UI covers WordPress actions miniOrange runs through an Application Password. Its own tools aren’t covered.', 'webdevstudios-abilities-manager-ui' ),
				'advice'   => __( 'Limit miniOrange’s tools in its own settings.', 'webdevstudios-abilities-manager-ui' ),
			],
		];

		/**
		 * Filters the known AI connections. Add an adapter for an MCP plugin, or correct one.
		 *
		 * Each adapter needs: name, plugin (folder slug), routes (REST route prefixes
		 * whose requests are AI), gateways (ability names that only run other
		 * abilities), coverage (full, partial, or limited), summary, and advice.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, array<string, mixed>> $adapters Adapters keyed by key.
		 */
		$filtered = (array) apply_filters( 'agent_guardrails_filter_connections', $adapters );

		self::$all = [];

		foreach ( $filtered as $key => $adapter ) {
			if ( is_array( $adapter ) && ! empty( $adapter['name'] ) ) {
				self::$all[ (string) $key ] = $adapter + [
					'plugin'   => '',
					'routes'   => [],
					'gateways' => [],
					'coverage' => self::LIMITED,
					'summary'  => '',
					'advice'   => '',
				];
			}
		}

		return self::$all;
	}

	/**
	 * Connections whose plugin is active on this site.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function active(): array {
		$active = array_merge(
			(array) get_option( 'active_plugins', [] ),
			array_keys( is_multisite() ? (array) get_site_option( 'active_sitewide_plugins', [] ) : [] )
		);

		$folders = array_map( static fn( $file ) => strtok( (string) $file, '/' ), $active );

		return array_filter(
			self::all(),
			static fn( $adapter ) => '' !== $adapter['plugin'] && in_array( $adapter['plugin'], $folders, true )
		);
	}

	/**
	 * Whether a REST route belongs to a known AI connection.
	 *
	 * Case is ignored, because WordPress matches REST routes that way: a request
	 * for "MCP/..." reaches the same handler as "mcp/...".
	 *
	 * @since 1.0.0
	 *
	 * @param string $route REST route without the leading slash.
	 * @return bool
	 */
	public static function is_ai_route( string $route ): bool {
		$route = strtolower( $route );

		foreach ( self::all() as $adapter ) {
			foreach ( (array) $adapter['routes'] as $prefix ) {
				if ( '' !== $prefix && str_starts_with( $route, strtolower( (string) $prefix ) ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Gateway ability names from every known connection.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public static function gateways(): array {
		$names = [];

		foreach ( self::all() as $adapter ) {
			$names = array_merge( $names, array_map( 'strval', (array) $adapter['gateways'] ) );
		}

		return array_values( array_unique( $names ) );
	}

	/**
	 * Forgets the adapters so the filter runs again. For tests.
	 *
	 * @since 1.0.0
	 */
	public static function reset(): void {
		self::$all = null;
	}
}
