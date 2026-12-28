<?php
/**
 * Starting points for an agent's permissions.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a preset into the abilities to allow, based on what each ability says about itself.
 *
 * Presets apply to the abilities registered when they are applied. Abilities added
 * later follow the read-only default, and abilities that don't say whether they
 * change things (Unknown), that delete, or that are only sorted by a guess from
 * their name are never included. Every preset includes gateways, so the agent
 * can connect; what it can run is still up to its rules.
 *
 * @since 1.0.0
 */
final class Presets {

	/**
	 * Allow abilities that only look things up.
	 */
	public const LOOK_UP = 'look-up';

	/**
	 * Allow look-ups and changes that the ability says are not destructive.
	 */
	public const NO_DELETE = 'no-delete';

	/**
	 * Allow nothing.
	 */
	public const NOTHING = 'nothing';

	/**
	 * Preset keys with labels and descriptions, in display order.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{label: string, description: string}>
	 */
	public static function all(): array {
		return [
			self::LOOK_UP   => [
				'label'       => __( 'Read only', 'webdevstudios-abilities-manager-ui' ),
				'description' => __( 'Read content, orders, and settings. Changes nothing.', 'webdevstudios-abilities-manager-ui' ),
			],
			self::NO_DELETE => [
				'label'       => __( 'Make changes, never delete', 'webdevstudios-abilities-manager-ui' ),
				'description' => __( 'Read, create, and edit. Never deletes.', 'webdevstudios-abilities-manager-ui' ),
			],
			self::NOTHING   => [
				'label'       => __( 'All off', 'webdevstudios-abilities-manager-ui' ),
				'description' => __( 'AI can’t use any ability, not even ones that read. Choose each action yourself.', 'webdevstudios-abilities-manager-ui' ),
			],
		];
	}

	/**
	 * Whether a preset key exists.
	 *
	 * @since 1.0.0
	 *
	 * @param string $preset Preset key.
	 * @return bool
	 */
	public static function exists( string $preset ): bool {
		return isset( self::all()[ $preset ] );
	}

	/**
	 * Names of the abilities a preset allows.
	 *
	 * @since 1.0.0
	 *
	 * @param string                           $preset    Preset key.
	 * @param array<int, array<string, mixed>> $abilities Abilities as Inventory describes them.
	 * @return string[]
	 */
	public static function abilities_for( string $preset, array $abilities ): array {
		$allowed = [];

		foreach ( $abilities as $ability ) {
			$bucket = self::bucket( $ability );

			// A guess from a name (LikelyRead, LikelyChange) never counts: a preset must not turn one on.
			$looks_up = Bucket::Read === $bucket;

			// Gateways are the agent's connection, not a permission, so every preset includes them.
			if ( ! empty( $ability['gateway'] ) || ( self::LOOK_UP === $preset && $looks_up ) || ( self::NO_DELETE === $preset && ( $looks_up || Bucket::Change === $bucket ) ) ) {
				$allowed[] = $ability['name'];
			}
		}

		return $allowed;
	}

	/**
	 * Names of the abilities a preset must block outright.
	 *
	 * The site's default allows some abilities with no rule at all, and role rules can
	 * allow more, so a preset that leaves one of those out has to block it. A role
	 * rule decides over the default, as in the engine.
	 *
	 * @since 1.0.0
	 *
	 * @param string                           $preset    Preset key.
	 * @param array<int, array<string, mixed>> $abilities Abilities as Inventory describes them.
	 * @param Baseline                         $baseline  The site's default for AI.
	 * @param PolicySet|null                   $policies  Rules, for the roles' own rules.
	 * @param string[]                         $roles     The person's role slugs.
	 * @return string[]
	 */
	public static function blocks_for( string $preset, array $abilities, Baseline $baseline = Baseline::ReadOnly, ?PolicySet $policies = null, array $roles = [] ): array {
		$allowed = array_flip( self::abilities_for( $preset, $abilities ) );
		$blocked = [];

		foreach ( $abilities as $ability ) {
			if ( ! empty( $ability['gateway'] ) || isset( $allowed[ $ability['name'] ] ) ) {
				continue;
			}

			$role_effects = $policies && $roles ? $policies->role_effects( $ability['name'], $roles ) : [];
			$on           = $role_effects
				? Effect::Allow === Effect::strictest( $role_effects )
				: $baseline->allows( self::bucket( $ability ) );

			if ( $on ) {
				$blocked[] = $ability['name'];
			}
		}

		return $blocked;
	}

	/**
	 * The bucket of an ability as Inventory describes it.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $ability Ability.
	 * @return Bucket
	 */
	private static function bucket( array $ability ): Bucket {
		if ( isset( $ability['bucket'] ) && Bucket::tryFrom( (string) $ability['bucket'] ) ) {
			return Bucket::from( (string) $ability['bucket'] );
		}

		return Bucket::from_annotations( $ability['readonly'] ?? null, $ability['destructive'] ?? null );
	}
}
