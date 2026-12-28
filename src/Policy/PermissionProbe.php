<?php
/**
 * Asks an ability's own permission check which roles it lets in.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Policy;

use Throwable;
use WebDevStudios\AgentGuardrails\AiContext;
use WP_Ability;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Many abilities don't list the WordPress permissions they need. They decide
 * inside their permission check instead, so the screens can't tell in advance
 * that WordPress will refuse a role.
 *
 * This runs that check as someone with every permission, then once for each
 * role, and reports the roles it lets in. It only swaps permissions while the
 * check runs: nobody is signed in or out, nothing is executed, and Guardrails
 * neither decides nor logs it. When the check needs more than permissions to
 * pass, such as a post ID, it makes no claim.
 *
 * @since 1.0.0
 */
final class PermissionProbe {

	/**
	 * The ability whose permission check is being asked right now, or ''.
	 *
	 * @var string
	 */
	private static string $running = '';

	/**
	 * Answers already worked out this request, keyed by ability name.
	 *
	 * @var array<string, array{roles: string[], needs: string[]}|null>
	 */
	private static array $cache = [];

	/**
	 * Whether this ability's permission check is being asked right now, so the
	 * permission filter can stand aside: it isn't a call.
	 *
	 * @since 1.0.0
	 *
	 * @param string $ability Ability name.
	 * @return bool
	 */
	public static function is_running( string $ability ): bool {
		return '' !== self::$running && self::$running === $ability;
	}

	/**
	 * The roles an ability's own permission check lets in, and the permissions
	 * it asks about. Null when there is nothing to tell: every role gets in, or
	 * the check depends on more than permissions.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Ability $ability Ability.
	 * @return array{roles: string[], needs: string[]}|null
	 */
	public static function roles( WP_Ability $ability ): ?array {
		$name = $ability->get_name();

		if ( ! array_key_exists( $name, self::$cache ) ) {
			self::$cache[ $name ] = self::available() ? self::ask( $ability ) : null;
		}

		return self::$cache[ $name ];
	}

	/**
	 * Whether an ability's own permission check refuses one person, going by
	 * their permissions. False when there is nothing to tell.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Ability $ability Ability.
	 * @param WP_User    $user    Person.
	 * @return bool
	 */
	public static function refuses_user( WP_Ability $ability, WP_User $user ): bool {
		// WordPress lets a super admin through without asking, so there's nothing to check.
		if ( ! self::available() || ( is_multisite() && is_super_admin( $user->ID ) ) ) {
			return false;
		}

		[ $passes, $needs ] = self::check( $ability, null );

		if ( ! $passes || ! $needs ) {
			return false;
		}

		return ! self::check( $ability, (array) $user->allcaps )[0];
	}

	/**
	 * Forgets cached answers, for when roles change mid-request (tests).
	 *
	 * @since 1.0.0
	 */
	public static function flush(): void {
		self::$cache = [];
	}

	/**
	 * Whether the check can be asked on this request.
	 *
	 * Never for AI: Guardrails stands aside while the check runs, and it must
	 * never stand aside for an AI app or a dedicated agent.
	 *
	 * @return bool
	 */
	private static function available(): bool {
		try {
			if ( AiContext::is_ai_request() || agent_guardrails()->agents()->is_agent( wp_get_current_user() ) ) {
				return false;
			}
		} catch ( Throwable $error ) {
			return false;
		}

		// WordPress lets a super admin through without asking, so every role would look allowed.
		return ! ( is_multisite() && is_super_admin() );
	}

	/**
	 * Works out which roles an ability's permission check lets in.
	 *
	 * @param WP_Ability $ability Ability.
	 * @return array{roles: string[], needs: string[]}|null
	 */
	private static function ask( WP_Ability $ability ): ?array {
		[ $passes, $needs ] = self::check( $ability, null );

		// Every permission isn't enough, so it depends on something else, such as its input.
		// And a check that asks about no permission can't tell one role from another.
		if ( ! $passes || ! $needs ) {
			return null;
		}

		$all   = wp_roles()->roles;
		$roles = [];

		foreach ( $all as $slug => $role ) {
			$capabilities = array_merge( (array) ( $role['capabilities'] ?? [] ), [ (string) $slug => true ] );

			if ( self::check( $ability, $capabilities )[0] ) {
				$roles[] = (string) $slug;
			}
		}

		if ( count( $roles ) === count( $all ) ) {
			return null;
		}

		return [
			'roles' => $roles,
			'needs' => $needs,
		];
	}

	/**
	 * Runs an ability's permission check with a given set of permissions.
	 *
	 * @param WP_Ability                $ability      Ability.
	 * @param array<string, mixed>|null $capabilities Permissions to check with, or null for every permission.
	 * @return array{0: bool, 1: string[]} Whether it passed, and the permissions it asked about.
	 */
	private static function check( WP_Ability $ability, ?array $capabilities ): array {
		$asked = [];
		$swap  = static function ( $allcaps, $caps, $args ) use ( $capabilities, &$asked ) {
			$asked[] = (string) ( $args[0] ?? '' );

			return null === $capabilities ? array_fill_keys( (array) $caps, true ) + (array) $allcaps : $capabilities;
		};

		$previous      = self::$running;
		self::$running = $ability->get_name();

		// First in line, so other plugins' permission filters still have their say, as they would for a real person.
		add_filter( 'user_has_cap', $swap, PHP_INT_MIN, 3 );

		try {
			$input = $ability->normalize_input();

			// Checks for abilities that take an object expect an array, even an empty one.
			if ( null === $input && 'object' === ( $ability->get_input_schema()['type'] ?? '' ) ) {
				$input = [];
			}

			$passed = ! is_wp_error( $input ) && true === $ability->check_permissions( $input );
		} catch ( Throwable $error ) {
			$passed = false;
		} finally {
			remove_filter( 'user_has_cap', $swap, PHP_INT_MIN );
			self::$running = $previous;
		}

		return [ $passed, array_values( array_unique( array_filter( $asked ) ) ) ];
	}
}
