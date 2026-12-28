<?php
/**
 * WP-CLI commands for managing agent users.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Cli;

use WebDevStudios\AgentGuardrails\Plugin;
use WP_CLI;
use WP_CLI\Fetchers\User as UserFetcher;

defined( 'ABSPATH' ) || exit;

/**
 * Mark which users are AI agents. Agents start blocked from every ability.
 *
 * @since 1.0.0
 */
final class AgentCommand {

	/**
	 * Creates the command.
	 *
	 * @param Plugin $plugin Plugin services.
	 */
	public function __construct( private readonly Plugin $plugin ) {}

	/**
	 * Marks a user as an agent.
	 *
	 * ## OPTIONS
	 *
	 * <user>
	 * : User ID, login, or email.
	 *
	 * ## EXAMPLES
	 *
	 *     wp agent-guardrails agent add claude-bot
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $args Positional arguments.
	 */
	public function add( array $args ): void {
		$user = ( new UserFetcher() )->get_check( $args[0] );

		$this->plugin->agents()->add( $user->ID );

		WP_CLI::success( "{$user->user_login} is now an agent. It is blocked from every ability until you allow one." );
	}

	/**
	 * Removes the agent flag from a user.
	 *
	 * ## OPTIONS
	 *
	 * <user>
	 * : User ID, login, or email.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $args Positional arguments.
	 */
	public function remove( array $args ): void {
		$user = ( new UserFetcher() )->get_check( $args[0] );

		$this->plugin->agents()->remove( $user->ID );

		WP_CLI::success( "{$user->user_login} is no longer an agent." );
	}

	/**
	 * Lists agent users.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 * ---
	 *
	 * @since 1.0.0
	 *
	 * @subcommand list
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function list_( array $args, array $assoc_args ): void {
		$rows = [];

		foreach ( $this->plugin->agents()->ids() as $id ) {
			$user = get_userdata( $id );

			$rows[] = [
				'ID'    => $id,
				'login' => $user ? $user->user_login : '',
				'roles' => $user ? implode( ', ', $user->roles ) : '',
			];
		}

		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, [ 'ID', 'login', 'roles' ] );
	}
}
