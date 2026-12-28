<?php
/**
 * The site's rules, as an immutable value.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Policy;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Rules keyed by ability, each targeting roles or individual users.
 *
 * Stored shape (versioned so Pro and later releases can migrate it):
 *
 *     [
 *         'schema'    => 1,
 *         'abilities' => [
 *             'my-plugin/do-thing' => [
 *                 'roles' => [ 'editor' => 'allow' ],
 *                 'users' => [ 12 => 'block' ],
 *             ],
 *         ],
 *     ]
 *
 * @since 1.0.0
 */
final class PolicySet {

	/**
	 * Schema version of the stored shape.
	 */
	public const SCHEMA = 1;

	/**
	 * Target type for role rules.
	 */
	public const TARGET_ROLE = 'roles';

	/**
	 * Target type for user rules.
	 */
	public const TARGET_USER = 'users';

	/**
	 * Rules by ability name, then target type, then target.
	 *
	 * @var array<string, array{roles: array<string, Effect>, users: array<int, Effect>}>
	 */
	private array $abilities;

	/**
	 * Creates a set. Use empty() or from_array().
	 *
	 * @param array<string, array{roles: array<string, Effect>, users: array<int, Effect>}> $abilities Rules.
	 */
	private function __construct( array $abilities ) {
		$this->abilities = $abilities;
	}

	/**
	 * A set with no rules.
	 *
	 * @since 1.0.0
	 *
	 * @return self
	 */
	public static function empty(): self {
		return new self( [] );
	}

	/**
	 * Builds a set from its stored shape.
	 *
	 * Anything unexpected throws, because a policy we cannot fully read must not
	 * be partly applied.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $data Stored value.
	 * @return self
	 * @throws PolicyUnavailable When the data is malformed or from an unknown schema.
	 */
	public static function from_array( mixed $data ): self {
		if ( ! is_array( $data ) ) {
			throw new PolicyUnavailable( 'Stored policy is not an array.' );
		}

		if ( ( $data['schema'] ?? null ) !== self::SCHEMA ) {
			throw new PolicyUnavailable( 'Stored policy has an unsupported schema.' );
		}

		$abilities = $data['abilities'] ?? [];

		if ( ! is_array( $abilities ) ) {
			throw new PolicyUnavailable( 'Stored abilities are not an array.' );
		}

		$parsed = [];

		foreach ( $abilities as $ability => $targets ) {
			if ( ! is_string( $ability ) || ! self::is_valid_ability_name( $ability ) || ! is_array( $targets ) ) {
				throw new PolicyUnavailable( 'Stored policy has an invalid ability entry.' );
			}

			$parsed[ $ability ] = [
				self::TARGET_ROLE => [],
				self::TARGET_USER => [],
			];

			foreach ( [ self::TARGET_ROLE, self::TARGET_USER ] as $type ) {
				$rules = $targets[ $type ] ?? [];

				if ( ! is_array( $rules ) ) {
					throw new PolicyUnavailable( 'Stored policy has invalid targets.' );
				}

				foreach ( $rules as $target => $effect ) {
					if ( ! self::is_valid_target( $type, $target ) || ! is_string( $effect ) ) {
						throw new PolicyUnavailable( 'Stored policy has an invalid rule.' );
					}

					$parsed_effect = Effect::tryFrom( $effect );

					if ( null === $parsed_effect ) {
						throw new PolicyUnavailable( 'Stored policy has an unknown effect.' );
					}

					$parsed[ $ability ][ $type ][ $target ] = $parsed_effect;
				}
			}
		}

		return new self( $parsed );
	}

	/**
	 * The stored shape.
	 *
	 * @since 1.0.0
	 *
	 * @return array{schema: int, abilities: array<string, array{roles: array<string, string>, users: array<int, string>}>}
	 */
	public function to_array(): array {
		$abilities = [];

		foreach ( $this->abilities as $ability => $targets ) {
			foreach ( $targets as $type => $rules ) {
				$abilities[ $ability ][ $type ] = array_map( static fn( Effect $effect ) => $effect->value, $rules );
			}
		}

		return [
			'schema'    => self::SCHEMA,
			'abilities' => $abilities,
		];
	}

	/**
	 * The effect of the rule for one user, if there is one.
	 *
	 * @since 1.0.0
	 *
	 * @param string $ability Ability name.
	 * @param int    $user_id User ID.
	 * @return Effect|null
	 */
	public function user_effect( string $ability, int $user_id ): ?Effect {
		return $this->abilities[ $ability ][ self::TARGET_USER ][ $user_id ] ?? null;
	}

	/**
	 * The effects of rules for any of the given roles, keyed by role.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $ability Ability name.
	 * @param string[] $roles   Role slugs.
	 * @return array<string, Effect>
	 */
	public function role_effects( string $ability, array $roles ): array {
		$rules = $this->abilities[ $ability ][ self::TARGET_ROLE ] ?? [];

		return array_intersect_key( $rules, array_flip( $roles ) );
	}

	/**
	 * A copy with one rule set, or removed when $effect is null.
	 *
	 * @since 1.0.0
	 *
	 * @param string      $ability Ability name.
	 * @param string      $type    TARGET_ROLE or TARGET_USER.
	 * @param string|int  $target  Role slug or user ID.
	 * @param Effect|null $effect  Effect to set, or null to remove the rule.
	 * @return self
	 * @throws InvalidArgumentException When the ability, type, or target is invalid.
	 */
	public function with_rule( string $ability, string $type, string|int $target, ?Effect $effect ): self {
		if ( ! self::is_valid_ability_name( $ability ) ) {
			throw new InvalidArgumentException( 'Invalid ability name.' );
		}

		if ( self::TARGET_USER === $type && is_string( $target ) && ctype_digit( $target ) ) {
			$target = (int) $target;
		}

		if ( ! self::is_valid_target( $type, $target ) ) {
			throw new InvalidArgumentException( 'Invalid rule target.' );
		}

		$abilities = $this->abilities;

		if ( null === $effect ) {
			unset( $abilities[ $ability ][ $type ][ $target ] );

			if ( isset( $abilities[ $ability ] ) && ! $abilities[ $ability ][ self::TARGET_ROLE ] && ! $abilities[ $ability ][ self::TARGET_USER ] ) {
				unset( $abilities[ $ability ] );
			}
		} else {
			$abilities[ $ability ] ??= [
				self::TARGET_ROLE => [],
				self::TARGET_USER => [],
			];

			$abilities[ $ability ][ $type ][ $target ] = $effect;
		}

		return new self( $abilities );
	}

	/**
	 * A copy with every rule for one role or user removed.
	 *
	 * @since 1.0.0
	 *
	 * @param string     $type   TARGET_ROLE or TARGET_USER.
	 * @param string|int $target Role slug or user ID.
	 * @return self
	 */
	public function without_target( string $type, string|int $target ): self {
		$set = $this;

		foreach ( $this->rules() as $rule ) {
			if ( $rule['type'] === $type && $rule['target'] === $target ) {
				$set = $set->with_rule( $rule['ability'], $type, $target, null );
			}
		}

		return $set;
	}

	/**
	 * Every rule as a flat list, sorted by ability.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, array{ability: string, type: string, target: string|int, effect: Effect}>
	 */
	public function rules(): array {
		$list      = [];
		$abilities = $this->abilities;

		ksort( $abilities );

		foreach ( $abilities as $ability => $targets ) {
			foreach ( $targets as $type => $rules ) {
				foreach ( $rules as $target => $effect ) {
					$list[] = [
						'ability' => $ability,
						'type'    => $type,
						'target'  => $target,
						'effect'  => $effect,
					];
				}
			}
		}

		return $list;
	}

	/**
	 * Whether a string looks like an ability name: "namespace/name", lowercase.
	 *
	 * @since 1.0.0
	 *
	 * @param string $ability Ability name.
	 * @return bool
	 */
	private static function is_valid_ability_name( string $ability ): bool {
		return 1 === preg_match( '#^[a-z0-9-]+(?:/[a-z0-9-]+)+$#', $ability );
	}

	/**
	 * Whether a target is valid for its type.
	 *
	 * @since 1.0.0
	 *
	 * @param string $type   TARGET_ROLE or TARGET_USER.
	 * @param mixed  $target Role slug or user ID.
	 * @return bool
	 */
	private static function is_valid_target( string $type, mixed $target ): bool {
		if ( self::TARGET_ROLE === $type ) {
			return is_string( $target ) && 1 === preg_match( '/^[a-z0-9_-]+$/', $target );
		}

		if ( self::TARGET_USER === $type ) {
			return is_int( $target ) && $target > 0;
		}

		return false;
	}
}
