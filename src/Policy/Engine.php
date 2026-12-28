<?php
/**
 * Decides whether a call may proceed. Pure logic, no WordPress calls.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * Applies the rule order agreed for the prototype. "AI" means a dedicated agent
 * account, or anyone working through an AI app.
 *
 * 0. Calls that aren't AI pass through. Guardrails never limits people's own work.
 * 1. Emergency stop blocks every AI call.
 * 2. A rule for the user's own account (their AI access) wins.
 * 3. Otherwise rules for the user's roles apply, and the strictest one wins.
 * 4. With no rule, a new ability nobody has reviewed yet, or one a site admin
 *    kept off, is blocked.
 * 5. Otherwise the default applies: the user's role's own default, or the
 *    site's (see Baseline). Gateways stay open so AI apps can connect.
 *
 * @since 1.0.0
 */
final class Engine {

	/**
	 * Evaluates one call.
	 *
	 * @since 1.0.0
	 *
	 * @param string    $ability        Ability name.
	 * @param Subject   $subject        Caller.
	 * @param PolicySet $policies       Rules.
	 * @param bool      $emergency_stop Whether emergency stop is on.
	 * @param Bucket    $bucket         What kind of action the ability is. Unknown is handled like Delete.
	 * @param bool      $gateway        Whether the ability is a gateway, the AI app's connection.
	 * @param Baseline  $baseline       What AI may do when no rule says otherwise.
	 * @param string    $review         The ability's review state: 'new', 'default', or 'off'.
	 * @return Verdict
	 */
	public function evaluate( string $ability, Subject $subject, PolicySet $policies, bool $emergency_stop, Bucket $bucket = Bucket::Unknown, bool $gateway = false, Baseline $baseline = Baseline::ReadOnly, string $review = 'default' ): Verdict {
		if ( $emergency_stop && $subject->is_ai() ) {
			return Verdict::block( Verdict::REASON_EMERGENCY_STOP );
		}

		if ( ! $subject->is_ai() ) {
			return Verdict::allow( Verdict::REASON_NO_RULE );
		}

		$user_effect = $policies->user_effect( $ability, $subject->user_id );

		if ( null !== $user_effect ) {
			return new Verdict( $user_effect, Verdict::REASON_USER_RULE );
		}

		$role_effects = $policies->role_effects( $ability, $subject->roles );

		if ( $role_effects ) {
			$effect = Effect::strictest( $role_effects );
			$role   = (string) array_search( $effect, $role_effects, true );

			return new Verdict( $effect, Verdict::REASON_ROLE_RULE, $role );
		}

		// Gateways are the connection, not an action. The ability behind one is checked on its own.
		if ( $gateway ) {
			return Verdict::allow( Verdict::REASON_READ_DEFAULT, 'gateway' );
		}

		if ( 'new' === $review ) {
			return Verdict::block( Verdict::REASON_UNREVIEWED );
		}

		if ( 'off' === $review ) {
			return Verdict::block( Verdict::REASON_KEPT_OFF );
		}

		return $baseline->allows( $bucket )
			? Verdict::allow( Verdict::REASON_READ_DEFAULT, $baseline->value )
			: Verdict::block( Verdict::REASON_AGENT_DEFAULT, $bucket->value );
	}
}
