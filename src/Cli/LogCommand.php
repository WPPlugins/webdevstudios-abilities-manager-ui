<?php
/**
 * WP-CLI commands for the audit log.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Cli;

use WebDevStudios\AgentGuardrails\Plugin;
use WP_CLI;
use WP_CLI\Fetchers\User as UserFetcher;

defined( 'ABSPATH' ) || exit;

/**
 * Read and prune the audit log.
 *
 * @since 1.0.0
 */
final class LogCommand {

	/**
	 * Creates the command.
	 *
	 * @param Plugin $plugin Plugin services.
	 */
	public function __construct( private readonly Plugin $plugin ) {}

	/**
	 * Lists log entries, newest first.
	 *
	 * Page through older entries with --before set to the lowest ID shown.
	 *
	 * ## OPTIONS
	 *
	 * [--for-user=<user>]
	 * : Only entries for this user ID, login, or email.
	 *
	 * [--ability=<ability>]
	 * : Only entries for this ability.
	 *
	 * [--effect=<effect>]
	 * : Only entries with this effect.
	 * ---
	 * options:
	 *   - allow
	 *   - block
	 *   - require_approval
	 * ---
	 *
	 * [--outcome=<outcome>]
	 * : Only entries with this outcome.
	 * ---
	 * options:
	 *   - denied
	 *   - allowed
	 *   - succeeded
	 *   - failed
	 * ---
	 *
	 * [--before=<id>]
	 * : Only entries older than this ID.
	 *
	 * [--limit=<number>]
	 * : Entries to show, up to 200.
	 * ---
	 * default: 20
	 * ---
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
	 * ## EXAMPLES
	 *
	 *     wp agent-guardrails log list --outcome=denied
	 *     wp agent-guardrails log list --for-user=claude-bot --before=1200
	 *
	 * @since 1.0.0
	 *
	 * @subcommand list
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function list_( array $args, array $assoc_args ): void {
		$filters = [
			'ability'   => $assoc_args['ability'] ?? '',
			'effect'    => $assoc_args['effect'] ?? '',
			'outcome'   => $assoc_args['outcome'] ?? '',
			'before_id' => (int) ( $assoc_args['before'] ?? 0 ),
		];

		if ( isset( $assoc_args['for-user'] ) ) {
			$filters['user_id'] = ( new UserFetcher() )->get_check( $assoc_args['for-user'] )->ID;
		}

		$rows   = $this->plugin->audit_log()->query( $filters, (int) ( $assoc_args['limit'] ?? 20 ) );
		$logins = [];

		foreach ( $rows as &$row ) {
			$user_id = (int) $row['user_id'];

			if ( ! isset( $logins[ $user_id ] ) ) {
				$user               = $user_id ? get_userdata( $user_id ) : false;
				$logins[ $user_id ] = $user ? $user->user_login : ( $user_id ? "#{$user_id}" : '(logged out)' );
			}

			$row['user']  = $logins[ $user_id ];
			$row['agent'] = $row['is_agent'] ? 'yes' : 'no';
		}
		unset( $row );

		WP_CLI\Utils\format_items(
			$assoc_args['format'] ?? 'table',
			$rows,
			[ 'id', 'created_at', 'user', 'agent', 'ability', 'effect', 'reason', 'outcome', 'channel', 'input_summary' ]
		);
	}

	/**
	 * Deletes entries past retention or over the row cap now, instead of waiting for the daily run.
	 *
	 * ## EXAMPLES
	 *
	 *     wp agent-guardrails log prune
	 *
	 * @since 1.0.0
	 */
	public function prune(): void {
		$started = microtime( true );
		$result  = $this->plugin->pruner()->run();
		$seconds = round( microtime( true ) - $started, 2 );

		$message = "Deleted {$result['deleted']} entries in {$seconds}s.";

		if ( ! $result['complete'] ) {
			$message .= ' More remain; a follow-up run is scheduled.';
		}

		WP_CLI::success( $message );
	}
}
