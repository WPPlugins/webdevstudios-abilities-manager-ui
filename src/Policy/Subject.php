<?php
/**
 * The caller a verdict is for.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * The parts of a user the engine needs, so the engine itself never touches WordPress.
 *
 * @since 1.0.0
 */
final class Subject {

	/**
	 * Creates a subject.
	 *
	 * @since 1.0.0
	 *
	 * @param int      $user_id  User ID, 0 when logged out.
	 * @param string[] $roles    The user's role slugs.
	 * @param bool     $is_agent Whether the user is a dedicated agent account.
	 * @param bool     $via_ai   Whether this call comes through an AI app.
	 */
	public function __construct(
		public readonly int $user_id,
		public readonly array $roles,
		public readonly bool $is_agent,
		public readonly bool $via_ai = false
	) {}

	/**
	 * Whether AI rules apply: a dedicated agent account, or anyone working through an AI app.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function is_ai(): bool {
		return $this->is_agent || $this->via_ai;
	}
}
