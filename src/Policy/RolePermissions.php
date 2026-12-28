<?php
/**
 * What a role is allowed to do in WordPress itself.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Policy;

use WebDevStudios\AgentGuardrails\Gateways;
use WP_Ability;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Answers questions about a role's WordPress permissions, so the screens never
 * offer AI access that WordPress will refuse anyway.
 *
 * Guardrails only ever narrows what WordPress allows. These checks keep the
 * screens and the defaults honest about that; they never grant anything.
 *
 * @since 1.0.0
 */
final class RolePermissions {

	/**
	 * Answers already worked out this request, keyed by role then permission.
	 *
	 * @var array<string, array<string, bool>>
	 */
	private static array $cache = [];

	/**
	 * Whether a role can only read: it has no WordPress permission beyond `read`
	 * (and the old `level_0`). Subscriber is one, and so is WooCommerce's
	 * Customer. AI working for such a role is never above Read only, because
	 * WordPress refuses nearly every change it could ask for.
	 *
	 * Unknown roles count as able to do more, so this never hides a real role's
	 * options by mistake.
	 *
	 * @since 1.0.0
	 *
	 * @param string $role Role slug.
	 * @return bool
	 */
	public static function only_reads( string $role ): bool {
		$object = wp_roles()->get_role( $role );

		if ( ! $object ) {
			return false;
		}

		foreach ( $object->capabilities as $capability => $granted ) {
			if ( $granted && 'read' !== $capability && ! str_starts_with( (string) $capability, 'level_' ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a role has every one of these WordPress permissions.
	 *
	 * Checked the way WordPress checks a person in that role, so meta
	 * permissions and ones granted on the fly, such as view_site_health_checks,
	 * work. Permissions given to one person, rather than their role, aren't
	 * counted here.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $role         Role slug.
	 * @param string[] $capabilities Permissions.
	 * @return bool
	 */
	public static function role_has( string $role, array $capabilities ): bool {
		$object = wp_roles()->get_role( $role );

		if ( ! $object ) {
			return false;
		}

		foreach ( $capabilities as $capability ) {
			if ( ! isset( self::$cache[ $role ][ $capability ] ) ) {
				// A stand-in person with only this role's permissions, so the check runs through WordPress's own filters.
				$stand_in          = new WP_User();
				$stand_in->roles   = [ $role ];
				$stand_in->caps    = [ $role => true ];
				$stand_in->allcaps = array_merge( $object->capabilities, [ $role => true ] );

				self::$cache[ $role ][ $capability ] = $stand_in->has_cap( $capability );
			}

			if ( ! self::$cache[ $role ][ $capability ] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The roles that have every one of these permissions.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $capabilities Permissions.
	 * @return string[] Role slugs.
	 */
	public static function roles_with( array $capabilities ): array {
		return array_values(
			array_filter(
				array_keys( wp_roles()->get_names() ),
				static fn( $role ) => self::role_has( (string) $role, $capabilities )
			)
		);
	}

	/**
	 * Whether turning an action on for a role is locked, because WordPress would
	 * refuse it anyway: the action lists permissions the role doesn't have, its
	 * own permission check refuses the role, or it deletes and the role can only
	 * read. Actions that let any signed-in person in are never locked.
	 *
	 * @since 1.0.0
	 *
	 * @param string $ability Ability name.
	 * @param string $role    Role slug.
	 * @return bool
	 */
	public static function locked_for_role( string $ability, string $role ): bool {
		$registered = self::registered( $ability );

		if ( ! $registered ) {
			return false;
		}

		$capabilities = Classifier::required_capabilities( $registered );

		if ( $capabilities && ! self::role_has( $role, $capabilities ) ) {
			return true;
		}

		// Nothing listed, so go by the action's own permission check.
		$checked = $capabilities ? null : PermissionProbe::roles( $registered );

		if ( $checked && ! in_array( $role, $checked['roles'], true ) ) {
			return true;
		}

		return Bucket::Delete === Bucket::of( $ability ) && self::only_reads( $role );
	}

	/**
	 * Whether turning an action on for one person is locked: the action lists
	 * permissions they don't have, its own permission check refuses them, or it
	 * deletes and they can only read. Checks the person's own permissions, so
	 * ones given to them rather than their role count.
	 *
	 * @since 1.0.0
	 *
	 * @param string  $ability Ability name.
	 * @param WP_User $user    Person.
	 * @return bool
	 */
	public static function locked_for_user( string $ability, WP_User $user ): bool {
		$registered = self::registered( $ability );

		if ( ! $registered ) {
			return false;
		}

		$capabilities = Classifier::required_capabilities( $registered );

		foreach ( $capabilities as $capability ) {
			if ( ! $user->has_cap( $capability ) ) {
				return true;
			}
		}

		// Nothing listed, so go by the action's own permission check.
		if ( ! $capabilities && PermissionProbe::refuses_user( $registered, $user ) ) {
			return true;
		}

		return Bucket::Delete === Bucket::of( $ability ) && self::user_only_reads( $user );
	}

	/**
	 * Whether a person can only read: none of their permissions, from their roles
	 * or given to them directly, goes beyond `read`.
	 *
	 * @param WP_User $user Person.
	 * @return bool
	 */
	private static function user_only_reads( WP_User $user ): bool {
		if ( ! $user->roles ) {
			return false;
		}

		$roles = wp_roles()->get_names();

		foreach ( $user->allcaps as $capability => $granted ) {
			$capability = (string) $capability;

			// allcaps also lists the person's role names; those aren't permissions.
			if ( $granted && 'read' !== $capability && ! str_starts_with( $capability, 'level_' ) && ! isset( $roles[ $capability ] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * A registered ability that locks can apply to, or null. Gateways never lock.
	 *
	 * @param string $ability Ability name.
	 * @return WP_Ability|null
	 */
	private static function registered( string $ability ): ?WP_Ability {
		if ( Gateways::is_gateway( $ability ) || ! function_exists( 'wp_has_ability' ) || ! wp_has_ability( $ability ) ) {
			return null;
		}

		$found = wp_get_ability( $ability );

		return $found instanceof WP_Ability ? $found : null;
	}

	/**
	 * Forgets cached answers, for when roles change mid-request (tests).
	 *
	 * @since 1.0.0
	 */
	public static function flush(): void {
		self::$cache = [];
		PermissionProbe::flush();
	}
}
