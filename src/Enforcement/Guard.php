<?php
/**
 * Connects the engine to WordPress and enforces the narrowing guarantee.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Enforcement;

use Throwable;
use WebDevStudios\AgentGuardrails\Agents;
use WebDevStudios\AgentGuardrails\AiContext;
use WebDevStudios\AgentGuardrails\Discovery\Catalog;
use WebDevStudios\AgentGuardrails\Gateways;
use WebDevStudios\AgentGuardrails\Policy\Bucket;
use WebDevStudios\AgentGuardrails\Policy\Engine;
use WebDevStudios\AgentGuardrails\Policy\PolicyRepository;
use WebDevStudios\AgentGuardrails\Policy\Subject;
use WebDevStudios\AgentGuardrails\Policy\Verdict;
use WebDevStudios\AgentGuardrails\Settings;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Produces the verdict for a user calling an ability.
 *
 * Two guarantees live here so every rule type, including Pro's, inherits them:
 * extensions can only make a verdict stricter, and any error denies the call.
 *
 * @since 1.0.0
 */
final class Guard {

	/**
	 * Creates the guard.
	 *
	 * @since 1.0.0
	 *
	 * @param PolicyRepository $policies Rule storage.
	 * @param Settings         $settings Plugin settings.
	 * @param Agents           $agents   Agent lookup.
	 * @param Engine           $engine   Rule engine.
	 */
	public function __construct(
		private readonly PolicyRepository $policies,
		private readonly Settings $settings,
		private readonly Agents $agents,
		private readonly Engine $engine = new Engine()
	) {}

	/**
	 * Decides on a real ability call and announces the verdict.
	 *
	 * @since 1.0.0
	 *
	 * @param string  $ability Ability name.
	 * @param WP_User $user    Caller.
	 * @param mixed   $input   Ability input, for extensions that inspect it.
	 * @return Verdict
	 */
	public function decide( string $ability, WP_User $user, mixed $input = null ): Verdict {
		[ $verdict, $is_ai ] = $this->resolve( $ability, $user, $input, AiContext::is_ai_request() );

		$this->announce( $verdict, $ability, $user, $input, $is_ai );

		return $verdict;
	}

	/**
	 * Works out the verdict without announcing it. Used for previews and checks.
	 *
	 * @since 1.0.0
	 *
	 * @param string    $ability Ability name.
	 * @param WP_User   $user    Caller.
	 * @param mixed     $input   Ability input, for extensions that inspect it.
	 * @param bool|null $as_ai   Preview the call as coming through an AI app. Null uses the current request.
	 * @return Verdict
	 */
	public function evaluate( string $ability, WP_User $user, mixed $input = null, ?bool $as_ai = null ): Verdict {
		return $this->resolve( $ability, $user, $input, $as_ai ?? AiContext::is_ai_request() )[0];
	}

	/**
	 * Announces that an ability's own permission check denied an AI call, so the denial is logged.
	 *
	 * Guardrails did not decide this call. Denials of people's own work are not announced.
	 *
	 * @since 1.0.0
	 *
	 * @param string  $ability Ability name.
	 * @param WP_User $user    Caller.
	 * @param mixed   $input   Ability input.
	 */
	public function note_ability_denial( string $ability, WP_User $user, mixed $input = null ): void {
		try {
			$is_ai = AiContext::is_ai_request() || $this->agents->is_agent( $user );
		} catch ( Throwable $error ) {
			$is_ai = true;
		}

		if ( $is_ai ) {
			$this->announce( Verdict::block( Verdict::REASON_ABILITY_DENIED ), $ability, $user, $input, true );
		}
	}

	/**
	 * Fires the decided action.
	 *
	 * @since 1.0.0
	 *
	 * @param Verdict $verdict  Final verdict.
	 * @param string  $ability  Ability name.
	 * @param WP_User $user     Caller.
	 * @param mixed   $input    Ability input.
	 * @param bool    $is_ai    Whether the call is AI: a dedicated agent, or through an AI app.
	 */
	private function announce( Verdict $verdict, string $ability, WP_User $user, mixed $input, bool $is_ai ): void {
		/**
		 * Fires after a decision on a real ability call. The audit log hooks in here.
		 *
		 * Not fired for dry runs such as `wp agent-guardrails check`. May fire twice for
		 * one call, because REST and MCP check permissions before executing.
		 *
		 * @since 1.0.0
		 *
		 * @param Verdict $verdict  The final verdict.
		 * @param string  $ability  Ability name.
		 * @param WP_User $user     Caller.
		 * @param mixed   $input    Ability input.
		 * @param bool    $is_ai    Whether the call is AI: a dedicated agent, or through an AI app.
		 */
		do_action( 'agent_guardrails_action_decided', $verdict, $ability, $user, $input, $is_ai );
	}

	/**
	 * Works out the verdict and whether the call is AI.
	 *
	 * If the agent lookup itself fails, the call is treated as AI so the denial is logged.
	 *
	 * @param string  $ability Ability name.
	 * @param WP_User $user    Caller.
	 * @param mixed   $input   Ability input.
	 * @param bool    $via_ai  Whether the call comes through an AI app.
	 * @return array{0: Verdict, 1: bool}
	 */
	private function resolve( string $ability, WP_User $user, mixed $input, bool $via_ai ): array {
		$is_ai = true;

		try {
			$subject = new Subject( (int) $user->ID, array_values( (array) $user->roles ), $this->agents->is_agent( $user ), $via_ai );
			$is_ai   = $subject->is_ai();
			$verdict = $this->engine->evaluate(
				$ability,
				$subject,
				$this->policies->load(),
				$this->settings->emergency_stop(),
				Bucket::of( $ability ),
				Gateways::is_gateway( $ability ),
				$this->settings->baseline_for( $subject->roles ),
				Catalog::state( $ability )
			);

			/**
			 * Filters the verdict for an ability call. Rule types from add-ons hook in here.
			 *
			 * The result can only be stricter than the verdict passed in. A looser or
			 * invalid return value is ignored.
			 *
			 * @since 1.0.0
			 *
			 * @param Verdict $verdict The verdict so far.
			 * @param string  $ability Ability name.
			 * @param WP_User $user    Caller.
			 * @param mixed   $input   Ability input.
			 */
			$filtered = apply_filters( 'agent_guardrails_filter_decision', $verdict, $ability, $user, $input );

			if ( $filtered instanceof Verdict && $filtered->effect->is_stricter_than( $verdict->effect ) ) {
				$verdict = $filtered;
			}
		} catch ( Throwable $error ) {
			$verdict = Verdict::block( Verdict::REASON_POLICY_UNAVAILABLE, $error->getMessage() );
		}

		return [ $verdict, $is_ai ];
	}
}
