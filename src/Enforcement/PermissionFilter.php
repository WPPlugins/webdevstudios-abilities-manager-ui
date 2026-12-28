<?php
/**
 * Applies verdicts to every ability call through the core permission filter.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Enforcement;

use WebDevStudios\AgentGuardrails\Gateways;
use WebDevStudios\AgentGuardrails\Policy\Baseline;
use WebDevStudios\AgentGuardrails\Policy\Bucket;
use WebDevStudios\AgentGuardrails\Policy\PermissionProbe;
use WebDevStudios\AgentGuardrails\Policy\Verdict;
use WP_Ability;
use WP_Error;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks wp_ability_permission_result, which runs after each ability's own
 * permission_callback on every channel: MCP, REST, and WP-CLI.
 *
 * @since 1.0.0
 */
final class PermissionFilter {

	/**
	 * Error code for calls Guardrails blocks.
	 */
	public const ERROR_CODE = 'agent_guardrails_blocked';

	/**
	 * Creates the filter.
	 *
	 * @since 1.0.0
	 *
	 * @param Guard $guard Verdict source.
	 */
	public function __construct( private readonly Guard $guard ) {}

	/**
	 * Hooks into core. Runs last so a later filter cannot undo a denial.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_filter( 'wp_ability_permission_result', [ $this, 'filter' ], PHP_INT_MAX, 3 );
	}

	/**
	 * Removes the hook. Used by benchmarks to measure a baseline.
	 *
	 * @since 1.0.0
	 */
	public function unregister(): void {
		remove_filter( 'wp_ability_permission_result', [ $this, 'filter' ], PHP_INT_MAX );
	}

	/**
	 * Narrows a permission result. Never turns a denial into an allow.
	 *
	 * A denial is a WP_Error that says Guardrails blocked the call and why, so an AI
	 * app connected through MCP or REST can tell the person instead of guessing.
	 * Inside WP_Ability::execute() it is plain false instead, because core reports
	 * any WP_Error from that permission check as a developer error and replaces it
	 * with its own message anyway.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $permission   Result so far: true, false, or a WP_Error.
	 * @param mixed $ability_name Ability name. Core passes a string.
	 * @param mixed $input        Ability input.
	 * @return mixed True, the unchanged denial, false, or a WP_Error when Guardrails denies the call.
	 */
	public function filter( mixed $permission, mixed $ability_name, mixed $input = null ): mixed {
		// A screen asking what WordPress itself allows isn't a call, so there's nothing to decide, block, or log.
		if ( PermissionProbe::is_running( (string) $ability_name ) ) {
			return $permission;
		}

		if ( true !== $permission ) {
			// Already denied. Guardrails has nothing to narrow, but agent denials still get logged.
			$this->guard->note_ability_denial( (string) $ability_name, wp_get_current_user(), $input );

			// A gateway passes on the inner ability's Guardrails error. Keep it a quiet denial inside execute().
			if ( is_wp_error( $permission ) && self::ERROR_CODE === $permission->get_error_code() && self::inside_execute() ) {
				return false;
			}

			return $permission;
		}

		$user    = wp_get_current_user();
		$verdict = $this->guard->decide( (string) $ability_name, $user, $input );

		if ( $verdict->allows() ) {
			return true;
		}

		if ( self::inside_execute() ) {
			return false;
		}

		return $this->denial( $verdict, (string) $ability_name, $user );
	}

	/**
	 * Builds the error an AI app sees when Guardrails blocks a call.
	 *
	 * @since 1.0.0
	 *
	 * @param Verdict $verdict      The blocking verdict.
	 * @param string  $ability_name Ability name.
	 * @param WP_User $user         Caller.
	 * @return WP_Error|false False when the message is filtered to empty.
	 */
	private function denial( Verdict $verdict, string $ability_name, WP_User $user ): WP_Error|false {
		$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( $ability_name ) : null;
		$label   = $ability ? $ability->get_label() : $ability_name;
		$admin   = __( 'A site admin can change this on the Abilities Manager UI screen in the WordPress admin.', 'webdevstudios-abilities-manager-ui' );

		// A gateway is the AI app's connection; name that instead of the gateway's internal name.
		if ( Gateways::is_gateway( $ability_name ) && in_array( $verdict->reason, [ Verdict::REASON_USER_RULE, Verdict::REASON_ROLE_RULE ], true ) ) {
			$message = sprintf(
				/* translators: %s: Where to change it. */
				__( 'Blocked by Abilities Manager UI: a site admin has turned off AI connections for this account. %s', 'webdevstudios-abilities-manager-ui' ),
				$admin
			);

			return $this->error( $message, $verdict, $ability_name, $user );
		}

		switch ( $verdict->reason ) {
			case Verdict::REASON_EMERGENCY_STOP:
				$message = __( 'Blocked by Abilities Manager UI: a site admin has paused all AI on this site.', 'webdevstudios-abilities-manager-ui' );
				break;

			case Verdict::REASON_POLICY_UNAVAILABLE:
				$message = __( 'Blocked by Abilities Manager UI: its rules couldn’t be read, so it’s blocking AI actions to stay safe. A site admin should check the Abilities Manager UI screen in the WordPress admin.', 'webdevstudios-abilities-manager-ui' );
				break;

			case Verdict::REASON_ROLE_RULE:
				$roles   = wp_roles()->role_names;
				$role    = isset( $roles[ $verdict->detail ] ) ? translate_user_role( $roles[ $verdict->detail ] ) : $verdict->detail;
				$message = sprintf(
					/* translators: 1: Role name, such as Editor. 2: Action name. 3: Where to change it. */
					__( 'Blocked by Abilities Manager UI: the %1$s role isn’t allowed to use “%2$s”. %3$s', 'webdevstudios-abilities-manager-ui' ),
					$role,
					$label,
					$admin
				);
				break;

			case Verdict::REASON_UNREVIEWED:
				$message = sprintf(
					/* translators: 1: Action name. 2: Where to change it. */
					__( 'Blocked by Abilities Manager UI: “%1$s” is new on this site, and a site admin hasn’t reviewed it for AI yet. %2$s', 'webdevstudios-abilities-manager-ui' ),
					$label,
					$admin
				);
				break;

			case Verdict::REASON_KEPT_OFF:
				$message = sprintf(
					/* translators: 1: Action name. 2: Where to change it. */
					__( 'Blocked by Abilities Manager UI: a site admin has turned “%1$s” off for AI on this site. %2$s', 'webdevstudios-abilities-manager-ui' ),
					$label,
					$admin
				);
				break;

			case Verdict::REASON_AGENT_DEFAULT:
				if ( Bucket::Delete->value === $verdict->detail ) {
					/* translators: %s: Action name. */
					$kind = __( '“%s” can delete things', 'webdevstudios-abilities-manager-ui' );
				} elseif ( Bucket::LikelyRead->value === $verdict->detail ) {
					/* translators: %s: Action name. */
					$kind = __( '“%s” probably only reads, but its plugin doesn’t say so', 'webdevstudios-abilities-manager-ui' );
				} elseif ( Bucket::LikelyChange->value === $verdict->detail ) {
					/* translators: %s: Action name. */
					$kind = __( '“%s” probably makes changes, but its plugin doesn’t say so', 'webdevstudios-abilities-manager-ui' );
				} elseif ( Bucket::Change->value === $verdict->detail ) {
					/* translators: %s: Action name. */
					$kind = __( '“%s” makes changes', 'webdevstudios-abilities-manager-ui' );
				} else {
					/* translators: %s: Action name. */
					$kind = __( '“%s” doesn’t say whether it changes or deletes anything', 'webdevstudios-abilities-manager-ui' );
				}

				$baseline = agent_guardrails()->settings()->baseline_for( array_values( (array) $user->roles ) );

				// The default can come from the account's role, so describe the account, not the site.
				if ( Baseline::Off === $baseline ) {
					$message = sprintf(
						/* translators: 1: Action name. 2: Where to change it. */
						__( 'Blocked by Abilities Manager UI: AI is turned off for this account, so it can’t use “%1$s” until a site admin allows it. %2$s', 'webdevstudios-abilities-manager-ui' ),
						$label,
						$admin
					);
					break;
				}

				if ( Baseline::Recommended === $baseline ) {
					/* translators: 1: Why the action is off, such as "“Delete post” can delete things". 2: Where to change it. */
					$intro = __( 'Blocked by Abilities Manager UI: this account’s AI can read and make changes, but not delete, and %1$s. %2$s', 'webdevstudios-abilities-manager-ui' );
				} else {
					/* translators: 1: Why the action is off, such as "“Delete post” can delete things". 2: Where to change it. */
					$intro = __( 'Blocked by Abilities Manager UI: this account’s AI can only read until a site admin allows more, and %1$s. %2$s', 'webdevstudios-abilities-manager-ui' );
				}

				$message = sprintf( $intro, sprintf( $kind, $label ), $admin );
				break;

			case Verdict::REASON_FILTERED:
				$message = sprintf(
					/* translators: 1: Action name. 2: Where to change it. */
					__( 'Blocked by Abilities Manager UI: a site rule doesn’t allow “%1$s” right now. %2$s', 'webdevstudios-abilities-manager-ui' ),
					$label,
					$admin
				);
				break;

			default:
				$message = sprintf(
					/* translators: 1: Action name. 2: Where to change it. */
					__( 'Blocked by Abilities Manager UI: this account’s AI isn’t allowed to use “%1$s”. %2$s', 'webdevstudios-abilities-manager-ui' ),
					$label,
					$admin
				);
		}

		return $this->error( $message, $verdict, $ability_name, $user );
	}

	/**
	 * Lets sites change the message, then builds the error an AI app sees.
	 *
	 * @since 1.0.0
	 *
	 * @param string  $message      Message.
	 * @param Verdict $verdict      The blocking verdict.
	 * @param string  $ability_name Ability name.
	 * @param WP_User $user         Caller.
	 * @return WP_Error|false False when the message is filtered to empty.
	 */
	private function error( string $message, Verdict $verdict, string $ability_name, WP_User $user ): WP_Error|false {
		/**
		 * Filters the message an AI app gets when Guardrails blocks a call.
		 *
		 * Return an empty string to send a plain denial with no message.
		 *
		 * @since 1.0.0
		 *
		 * @param string  $message      Message.
		 * @param Verdict $verdict      The blocking verdict.
		 * @param string  $ability_name Ability name.
		 * @param WP_User $user         Caller.
		 */
		$message = (string) apply_filters( 'agent_guardrails_filter_denial_message', $message, $verdict, $ability_name, $user );

		if ( '' === $message ) {
			return false;
		}

		return new WP_Error(
			self::ERROR_CODE,
			$message,
			[
				'status' => 403,
				'reason' => $verdict->reason,
			]
		);
	}

	/**
	 * Whether this permission check was made by WP_Ability::execute() itself.
	 *
	 * Only runs on denials, so the backtrace costs nothing on allowed calls.
	 *
	 * @return bool
	 */
	private static function inside_execute(): bool {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Needed to tell execute() apart from a pre-check.
		$frames = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 12 );

		foreach ( $frames as $index => $frame ) {
			if ( 'check_permissions' === ( $frame['function'] ?? '' ) && isset( $frame['class'] ) && is_a( $frame['class'], WP_Ability::class, true ) ) {
				$caller = $frames[ $index + 1 ] ?? [];

				return 'execute' === ( $caller['function'] ?? '' ) && isset( $caller['class'] ) && is_a( $caller['class'], WP_Ability::class, true );
			}
		}

		return false;
	}
}
