<?php
/**
 * WP-CLI commands for managing rules.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Cli;

use InvalidArgumentException;
use WebDevStudios\AgentGuardrails\DangerZone;
use WebDevStudios\AgentGuardrails\Plugin;
use WebDevStudios\AgentGuardrails\Policy\Effect;
use WebDevStudios\AgentGuardrails\Policy\PolicySet;
use WP_CLI;
use WP_CLI\Fetchers\User as UserFetcher;

defined( 'ABSPATH' ) || exit;

/**
 * Manage Allow and Block rules for abilities.
 *
 * @since 1.0.0
 */
final class RuleCommand {

	/**
	 * Creates the command.
	 *
	 * @param Plugin $plugin Plugin services.
	 */
	public function __construct( private readonly Plugin $plugin ) {}

	/**
	 * Allows or blocks an ability for a role or a user.
	 *
	 * ## OPTIONS
	 *
	 * <ability>
	 * : Ability name.
	 *
	 * <effect>
	 * : What the rule does.
	 * ---
	 * options:
	 *   - allow
	 *   - block
	 * ---
	 *
	 * [--role=<role>]
	 * : Role slug the rule applies to.
	 *
	 * [--for-user=<user>]
	 * : User ID, login, or email the rule applies to.
	 *
	 * [--yes]
	 * : Skip the confirmation for abilities that delete, or don't say what they do.
	 *
	 * ## EXAMPLES
	 *
	 *     wp agent-guardrails rule set agent-guardrails-samples/list-drafts allow --for-user=claude-bot
	 *     wp agent-guardrails rule set agent-guardrails-samples/trash-post block --role=editor
	 *
	 * @since 1.0.0
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function set( array $args, array $assoc_args ): void {
		[ $ability, $effect ] = $args;

		if ( ! wp_has_ability( $ability ) ) {
			WP_CLI::warning( "No ability named {$ability} is registered. Saving the rule anyway." );
		}

		if ( Effect::Allow->value === $effect && DangerZone::is_risky( $ability ) ) {
			WP_CLI::confirm( "{$ability} can delete things, or doesn't say what it does. Allowing it lets AI use it. Continue?", $assoc_args );
		}

		$this->save( $ability, $assoc_args, Effect::from( $effect ) );

		WP_CLI::success( "Rule saved: {$effect} {$ability}." );
	}

	/**
	 * Removes a rule.
	 *
	 * ## OPTIONS
	 *
	 * <ability>
	 * : Ability name.
	 *
	 * [--role=<role>]
	 * : Role slug of the rule to remove.
	 *
	 * [--for-user=<user>]
	 * : User ID, login, or email of the rule to remove.
	 *
	 * ## EXAMPLES
	 *
	 *     wp agent-guardrails rule delete agent-guardrails-samples/trash-post --role=editor
	 *
	 * @since 1.0.0
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function delete( array $args, array $assoc_args ): void {
		[ $ability ] = $args;

		$this->save( $ability, $assoc_args, null );

		WP_CLI::success( "Rule removed for {$ability}." );
	}

	/**
	 * Lists every rule.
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

		foreach ( $this->plugin->policies()->load()->rules() as $rule ) {
			$target = $rule['target'];

			if ( PolicySet::TARGET_USER === $rule['type'] ) {
				$user   = get_userdata( (int) $target );
				$target = $user ? $user->user_login . " (#{$target})" : "#{$target}";
			}

			$rows[] = [
				'ability' => $rule['ability'],
				'applies' => PolicySet::TARGET_USER === $rule['type'] ? 'user' : 'role',
				'target'  => (string) $target,
				'effect'  => $rule['effect']->value,
			];
		}

		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, [ 'ability', 'applies', 'target', 'effect' ] );
	}

	/**
	 * Applies one rule change and saves.
	 *
	 * @since 1.0.0
	 *
	 * @param string                $ability    Ability name.
	 * @param array<string, string> $assoc_args Named arguments with the target.
	 * @param Effect|null           $effect     Effect to set, or null to remove.
	 */
	private function save( string $ability, array $assoc_args, ?Effect $effect ): void {
		$has_role = isset( $assoc_args['role'] );
		$has_user = isset( $assoc_args['for-user'] );

		if ( $has_role === $has_user ) {
			WP_CLI::error( 'Pass exactly one of --role or --for-user.' );
		}

		if ( $has_role ) {
			$type   = PolicySet::TARGET_ROLE;
			$target = $assoc_args['role'];

			if ( ! wp_roles()->is_role( $target ) ) {
				WP_CLI::error( "No role named {$target} exists." );
			}
		} else {
			$type   = PolicySet::TARGET_USER;
			$target = ( new UserFetcher() )->get_check( $assoc_args['for-user'] )->ID;
		}

		$policies = $this->plugin->policies();

		try {
			$policies->save( $policies->load()->with_rule( $ability, $type, $target, $effect ) );
		} catch ( InvalidArgumentException $error ) {
			WP_CLI::error( $error->getMessage() );
		}
	}
}
