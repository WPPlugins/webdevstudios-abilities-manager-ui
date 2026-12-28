<?php
/**
 * What a rule does to an ability call.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * Rule effects, ordered from least to most restrictive.
 *
 * Free stores and acts on Allow and Block. RequireApproval is part of the model
 * so Pro can add approvals without a schema change. Without Pro, it acts as Block.
 *
 * @since 1.0.0
 */
enum Effect: string {

	case Allow           = 'allow';
	case RequireApproval = 'require_approval';
	case Block           = 'block';

	/**
	 * How restrictive the effect is. Higher is stricter.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	public function rank(): int {
		return match ( $this ) {
			self::Allow           => 0,
			self::RequireApproval => 1,
			self::Block           => 2,
		};
	}

	/**
	 * Whether this effect is stricter than another.
	 *
	 * @since 1.0.0
	 *
	 * @param Effect $other Effect to compare with.
	 * @return bool
	 */
	public function is_stricter_than( Effect $other ): bool {
		return $this->rank() > $other->rank();
	}

	/**
	 * The strictest of several effects.
	 *
	 * @since 1.0.0
	 *
	 * @param Effect[] $effects At least one effect.
	 * @return Effect
	 */
	public static function strictest( array $effects ): Effect {
		$strictest = self::Allow;

		foreach ( $effects as $effect ) {
			if ( $effect->is_stricter_than( $strictest ) ) {
				$strictest = $effect;
			}
		}

		return $strictest;
	}
}
