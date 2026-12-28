<?php
/**
 * The engine's answer for one ability call.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * An effect plus the reason it was chosen, for enforcement and the audit log.
 *
 * Allow means Guardrails has no objection. The ability's own permission check
 * still decides, so Allow never grants anything.
 *
 * @since 1.0.0
 */
final class Verdict {

	/**
	 * Emergency stop is on and the call is AI.
	 */
	public const REASON_EMERGENCY_STOP = 'emergency_stop';

	/**
	 * A rule for the caller's own AI access decided.
	 */
	public const REASON_USER_RULE = 'user_rule';

	/**
	 * A rule for one of the caller's roles decided.
	 */
	public const REASON_ROLE_RULE = 'role_rule';

	/**
	 * No rule matched and the call is AI, and the site's default doesn't allow the
	 * ability. The detail holds the ability's bucket.
	 */
	public const REASON_AGENT_DEFAULT = 'agent_default';

	/**
	 * No rule matched and the call is AI, and the site's default (see Baseline)
	 * allows the ability, or it's a gateway. The detail holds the default, or
	 * "gateway".
	 */
	public const REASON_READ_DEFAULT = 'read_default';

	/**
	 * No rule matched, the call is AI, and the ability is new: no site admin has reviewed it yet.
	 */
	public const REASON_UNREVIEWED = 'unreviewed';

	/**
	 * No rule matched, the call is AI, and a site admin kept the ability off site-wide.
	 */
	public const REASON_KEPT_OFF = 'kept_off';

	/**
	 * No rule matched and the call is not AI, so Guardrails stayed out of the way.
	 */
	public const REASON_NO_RULE = 'no_rule';

	/**
	 * The policy could not be read or evaluated, so the call was denied.
	 */
	public const REASON_POLICY_UNAVAILABLE = 'policy_unavailable';

	/**
	 * An extension narrowed the verdict through the agent_guardrails_filter_decision filter.
	 */
	public const REASON_FILTERED = 'filtered';

	/**
	 * The ability's own permission check denied an AI call. Logged, not decided, by Guardrails.
	 */
	public const REASON_ABILITY_DENIED = 'ability_denied';

	/**
	 * Creates a verdict.
	 *
	 * @since 1.0.0
	 *
	 * @param Effect      $effect The effect to apply.
	 * @param string      $reason One of the REASON_* constants, or an extension's own reason.
	 * @param string|null $detail Extra context, such as the role whose rule decided.
	 */
	public function __construct(
		public readonly Effect $effect,
		public readonly string $reason,
		public readonly ?string $detail = null
	) {}

	/**
	 * A verdict that allows the call.
	 *
	 * @since 1.0.0
	 *
	 * @param string      $reason Reason constant.
	 * @param string|null $detail Extra context.
	 * @return self
	 */
	public static function allow( string $reason, ?string $detail = null ): self {
		return new self( Effect::Allow, $reason, $detail );
	}

	/**
	 * A verdict that blocks the call.
	 *
	 * @since 1.0.0
	 *
	 * @param string      $reason Reason constant.
	 * @param string|null $detail Extra context.
	 * @return self
	 */
	public static function block( string $reason, ?string $detail = null ): self {
		return new self( Effect::Block, $reason, $detail );
	}

	/**
	 * Whether the call may proceed to the ability's own permission check.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function allows(): bool {
		return Effect::Allow === $this->effect;
	}
}
