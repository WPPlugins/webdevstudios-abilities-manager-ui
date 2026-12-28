<?php
/**
 * WP-CLI commands for checking and testing Guardrails.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Cli;

use WebDevStudios\AgentGuardrails\Plugin;
use WP_CLI;
use WP_CLI\Fetchers\User as UserFetcher;

defined( 'ABSPATH' ) || exit;

/**
 * Control what AI agents can do on this site.
 *
 * @since 1.0.0
 */
final class Commands {

	/**
	 * Creates the command.
	 *
	 * @param Plugin $plugin Plugin services.
	 */
	public function __construct( private readonly Plugin $plugin ) {}

	/**
	 * Registers every Guardrails command.
	 *
	 * @since 1.0.0
	 *
	 * @param Plugin $plugin Plugin services.
	 */
	public static function register( Plugin $plugin ): void {
		WP_CLI::add_command( 'agent-guardrails', new self( $plugin ) );
		WP_CLI::add_command( 'agent-guardrails rule', new RuleCommand( $plugin ) );
		WP_CLI::add_command( 'agent-guardrails agent', new AgentCommand( $plugin ) );
		WP_CLI::add_command( 'agent-guardrails log', new LogCommand( $plugin ) );
	}

	/**
	 * Shows what Abilities Manager UI would decide for a user calling an ability.
	 *
	 * Dry run: nothing executes and nothing is logged. The ability's own permission
	 * check still applies on a real call.
	 *
	 * ## OPTIONS
	 *
	 * <ability>
	 * : Ability name, such as core/get-site-info.
	 *
	 * <user>
	 * : User ID, login, or email.
	 *
	 * [--as-ai]
	 * : Check the user's AI access: the call as if it came through an AI app. Dedicated agents are always checked this way.
	 *
	 * ## EXAMPLES
	 *
	 *     wp agent-guardrails check agent-guardrails-samples/trash-post claude-bot
	 *     wp agent-guardrails check woocommerce/product-delete ellie.editor --as-ai
	 *
	 * @since 1.0.0
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function check( array $args, array $assoc_args ): void {
		[ $ability, $user_arg ] = $args;

		if ( ! wp_has_ability( $ability ) ) {
			WP_CLI::warning( "No ability named {$ability} is registered." );
		}

		$user    = ( new UserFetcher() )->get_check( $user_arg );
		$as_ai   = ! empty( $assoc_args['as-ai'] );
		$verdict = $this->plugin->guard()->evaluate( $ability, $user, null, $as_ai );

		WP_CLI\Utils\format_items(
			'table',
			[
				[
					'ability'  => $ability,
					'user'     => $user->user_login,
					'as'       => $this->plugin->agents()->is_agent( $user ) ? 'agent' : ( $as_ai ? 'AI app' : 'person' ),
					'decision' => $verdict->effect->value,
					'reason'   => $verdict->reason,
					'detail'   => (string) $verdict->detail,
				],
			],
			[ 'ability', 'user', 'as', 'decision', 'reason', 'detail' ]
		);
	}

	/**
	 * Runs an ability as the current user, through every permission check.
	 *
	 * Set the user with WP-CLI's global --user flag.
	 *
	 * ## OPTIONS
	 *
	 * <ability>
	 * : Ability name.
	 *
	 * [--input=<json>]
	 * : Ability input as JSON.
	 *
	 * ## EXAMPLES
	 *
	 *     wp agent-guardrails run agent-guardrails-samples/create-draft --input='{"title":"Hello"}' --user=claude-bot
	 *
	 * @since 1.0.0
	 *
	 * @param string[]              $args       Positional arguments.
	 * @param array<string, string> $assoc_args Named arguments.
	 */
	public function run( array $args, array $assoc_args ): void {
		[ $name ] = $args;

		$ability = wp_has_ability( $name ) ? wp_get_ability( $name ) : null;

		if ( ! $ability ) {
			WP_CLI::error( "No ability named {$name} is registered." );
		}

		$input = null;

		if ( isset( $assoc_args['input'] ) ) {
			$input = json_decode( $assoc_args['input'], true );

			if ( JSON_ERROR_NONE !== json_last_error() ) {
				WP_CLI::error( 'The --input value is not valid JSON.' );
			}
		}

		$schema = $ability->get_input_schema();

		// An ability that takes an object accepts an empty one, so --input can be left out.
		if ( null === $input && 'object' === ( $schema['type'] ?? '' ) && ! array_key_exists( 'default', $schema ) ) {
			$input = [];
		}

		$result = $ability->execute( $input );

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_code() . ': ' . $result->get_error_message() );
		}

		WP_CLI::line( (string) wp_json_encode( $result, JSON_PRETTY_PRINT ) );
		WP_CLI::success( "Ran {$name}." );
	}

	/**
	 * Turns emergency stop on or off, or shows its status. When on, every agent user is blocked from every ability.
	 *
	 * ## OPTIONS
	 *
	 * <state>
	 * : What to do.
	 * ---
	 * options:
	 *   - on
	 *   - off
	 *   - status
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp agent-guardrails stop on
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $args Positional arguments.
	 */
	public function stop( array $args ): void {
		[ $state ] = $args;

		$settings = $this->plugin->settings();

		if ( 'status' !== $state ) {
			$settings->set_emergency_stop( 'on' === $state );
		}

		$message = $settings->emergency_stop()
			? 'Emergency stop is ON. Every agent user is blocked.'
			: 'Emergency stop is off.';

		WP_CLI::success( $message );
	}
}
