<?php
/**
 * Records agent calls and denials with minimal cost on the request path.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Audit;

use Throwable;
use WebDevStudios\AgentGuardrails\AiContext;
use WebDevStudios\AgentGuardrails\Enforcement\SelfProtection;
use WebDevStudios\AgentGuardrails\Gateways;
use WebDevStudios\AgentGuardrails\Policy\Effect;
use WebDevStudios\AgentGuardrails\Policy\PolicySet;
use WebDevStudios\AgentGuardrails\Policy\Verdict;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Buffers log entries in memory and writes them in one INSERT at shutdown.
 *
 * - Allowed calls from humans are not logged and cost nothing beyond one check.
 * - The same call checked twice in a request (REST and MCP do this) becomes one row.
 * - Allowed gateway calls are skipped; the ability they run is logged instead.
 * - Outcomes are filled in from core's execute-result filter, in memory.
 * - Nothing here reads from the database.
 *
 * @since 1.0.0
 */
final class Logger {

	/**
	 * Outcome: blocked by Guardrails or by the ability's own permission check.
	 */
	public const OUTCOME_DENIED = 'denied';

	/**
	 * Outcome: passed every permission check; no execution seen (yet).
	 */
	public const OUTCOME_ALLOWED = 'allowed';

	/**
	 * Outcome: executed and returned a result.
	 */
	public const OUTCOME_SUCCEEDED = 'succeeded';

	/**
	 * Outcome: executed and returned an error.
	 */
	public const OUTCOME_FAILED = 'failed';

	/**
	 * Outcome: a site admin turned a Danger Zone ability on or off. Not an ability call.
	 */
	public const OUTCOME_CHANGED = 'changed';

	/**
	 * Reason for a Danger Zone ability turned on.
	 */
	public const REASON_DANGER_ON = 'danger_on';

	/**
	 * Reason for a Danger Zone ability turned off.
	 */
	public const REASON_DANGER_OFF = 'danger_off';

	/**
	 * Reason for a site admin choosing how to treat an ability that doesn't describe itself.
	 */
	public const REASON_SORTED = 'sorted';

	/**
	 * Reason for a site admin choosing the site's default for AI.
	 */
	public const REASON_BASELINE = 'baseline';

	/**
	 * Reason for a site admin reviewing a new ability, or keeping one off.
	 */
	public const REASON_REVIEWED = 'reviewed';

	/**
	 * Entries buffered before an early write, for long-running WP-CLI processes.
	 */
	private const FLUSH_AT = 50;

	/**
	 * Buffered rows keyed by user, ability, and input hash.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $buffer = [];

	/**
	 * Cheap lookup of buffered ability and user pairs, so unlogged executions skip hashing.
	 *
	 * @var array<string, array<int, true>>
	 */
	private array $pending = [];

	/**
	 * Whether the shutdown write is hooked for this request.
	 *
	 * @var bool
	 */
	private bool $flush_hooked = false;

	/**
	 * Key for input hashes, read once.
	 *
	 * @var string|null
	 */
	private ?string $hash_key = null;

	/**
	 * Creates the logger.
	 *
	 * @since 1.0.0
	 *
	 * @param AuditLog            $log      Storage.
	 * @param SelfProtection|null $guard    Tells whether a change came from AI. Null records every change as a person's.
	 * @param Redactor            $redactor Input summarizer.
	 */
	public function __construct(
		private readonly AuditLog $log,
		private readonly ?SelfProtection $guard = null,
		private readonly Redactor $redactor = new Redactor()
	) {}

	/**
	 * Hooks into decisions and execution results.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'agent_guardrails_action_decided', [ $this, 'record' ], 10, 5 );
		add_filter( 'wp_ability_execute_result', [ $this, 'record_result' ], PHP_INT_MAX, 3 );
	}

	/**
	 * Removes the hooks. Used by benchmarks and tests.
	 *
	 * @since 1.0.0
	 */
	public function unregister(): void {
		remove_action( 'agent_guardrails_action_decided', [ $this, 'record' ], 10 );
		remove_filter( 'wp_ability_execute_result', [ $this, 'record_result' ], PHP_INT_MAX );
		remove_action( 'shutdown', [ $this, 'flush' ] );
		$this->flush_hooked = false;
	}

	/**
	 * Buffers a decision.
	 *
	 * @since 1.0.0
	 *
	 * @param Verdict $verdict  Final verdict.
	 * @param string  $ability  Ability name.
	 * @param WP_User $user     Caller.
	 * @param mixed   $input    Ability input.
	 * @param bool    $is_ai    Whether the call is AI: a dedicated agent, or through an AI app.
	 */
	public function record( Verdict $verdict, string $ability, WP_User $user, mixed $input = null, bool $is_ai = false ): void {
		// The common case for people's own work: allowed, not logged, nothing else to do.
		if ( ! $is_ai && $verdict->allows() ) {
			return;
		}

		// A gateway only passes calls through, and the ability it runs gets its own row. Skip it
		// when allowed, or when it failed only because that ability was denied. A gateway that
		// Guardrails itself blocked (the agent's connection is off) is still logged.
		if ( Gateways::is_gateway( $ability ) && ( $verdict->allows() || Verdict::REASON_ABILITY_DENIED === $verdict->reason ) ) {
			return;
		}

		$hash = $this->hash( $input );
		$key  = $user->ID . '|' . $ability . '|' . $hash;

		// A repeat check of the same call keeps the first entry unless the new verdict is stricter.
		if ( isset( $this->buffer[ $key ] ) && ! $verdict->effect->is_stricter_than( Effect::from( $this->buffer[ $key ]['effect'] ) ) ) {
			return;
		}

		$this->buffer[ $key ] = [
			'created_at'    => gmdate( 'Y-m-d H:i:s' ),
			'user_id'       => (int) $user->ID,
			'is_agent'      => $is_ai ? 1 : 0,
			'ability'       => $ability,
			'effect'        => $verdict->effect->value,
			'reason'        => $verdict->reason,
			'detail'        => (string) $verdict->detail,
			'outcome'       => $verdict->allows() ? self::OUTCOME_ALLOWED : self::OUTCOME_DENIED,
			'channel'       => $this->channel(),
			'connection_id' => $this->connection_id(),
			'input_hash'    => $hash,
			'input_summary' => $this->redactor->summarize( $input ),
		];

		$this->pending[ $ability ][ (int) $user->ID ] = true;

		if ( ! $this->flush_hooked ) {
			add_action( 'shutdown', [ $this, 'flush' ] );
			$this->flush_hooked = true;
		}

		if ( count( $this->buffer ) >= self::FLUSH_AT ) {
			$this->flush();
		}
	}

	/**
	 * Fills in the outcome of a buffered call. Returns the result unchanged.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $result       Execution result.
	 * @param mixed $ability_name Ability name. Core passes a string.
	 * @param mixed $input        Ability input.
	 * @return mixed
	 */
	public function record_result( mixed $result, mixed $ability_name, mixed $input = null ): mixed {
		$user_id = get_current_user_id();

		// Most executions were never buffered; skip hashing for them.
		if ( ! isset( $this->pending[ $ability_name ][ $user_id ] ) ) {
			return $result;
		}

		$key = $user_id . '|' . $ability_name . '|' . $this->hash( $input );

		if ( isset( $this->buffer[ $key ] ) ) {
			$this->buffer[ $key ]['outcome'] = is_wp_error( $result ) ? self::OUTCOME_FAILED : self::OUTCOME_SUCCEEDED;
		}

		return $result;
	}

	/**
	 * Records that someone turned a Danger Zone ability on or off. Written right away.
	 *
	 * The row's user is the person who made the change. The detail says who it
	 * applies to, such as "role:editor" or "user:12".
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User    $by      Who made the change.
	 * @param string     $ability Ability name.
	 * @param string     $type    'roles' or 'users'.
	 * @param string|int $target  Role slug or user ID.
	 * @param bool       $on      Whether it was turned on.
	 */
	public function record_rule_change( WP_User $by, string $ability, string $type, string|int $target, bool $on ): void {
		$row = [
			'created_at'    => gmdate( 'Y-m-d H:i:s' ),
			'user_id'       => (int) $by->ID,
			'is_agent'      => $this->changed_by_ai(),
			'ability'       => $ability,
			'effect'        => $on ? Effect::Allow->value : Effect::Block->value,
			'reason'        => $on ? self::REASON_DANGER_ON : self::REASON_DANGER_OFF,
			'detail'        => ( PolicySet::TARGET_USER === $type ? 'user:' : 'role:' ) . $target,
			'outcome'       => self::OUTCOME_CHANGED,
			'channel'       => $this->change_channel(),
			'connection_id' => $this->connection_id(),
			'input_hash'    => '',
			'input_summary' => '',
		];

		$this->write_now( $row );
	}

	/**
	 * Records a site admin's "Treat as" choice for an ability. Written right away.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User     $by      Who made the choice.
	 * @param string      $ability Ability name.
	 * @param string|null $choice  'read', 'change', 'delete', or null when the choice was removed.
	 */
	public function record_sorting( WP_User $by, string $ability, ?string $choice ): void {
		$this->write_now(
			[
				'created_at'    => gmdate( 'Y-m-d H:i:s' ),
				'user_id'       => (int) $by->ID,
				'is_agent'      => $this->changed_by_ai(),
				'ability'       => $ability,
				'effect'        => '',
				'reason'        => self::REASON_SORTED,
				'detail'        => 'as:' . ( $choice ?? 'default' ),
				'outcome'       => self::OUTCOME_CHANGED,
				'channel'       => $this->change_channel(),
				'connection_id' => $this->connection_id(),
				'input_hash'    => '',
				'input_summary' => '',
			]
		);
	}

	/**
	 * Records a site admin choosing the site's default for AI. Written right away.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $by       Who chose it.
	 * @param string  $baseline The default chosen.
	 */
	public function record_baseline( WP_User $by, string $baseline ): void {
		$this->write_now(
			[
				'created_at'    => gmdate( 'Y-m-d H:i:s' ),
				'user_id'       => (int) $by->ID,
				'is_agent'      => $this->changed_by_ai(),
				'ability'       => '',
				'effect'        => '',
				'reason'        => self::REASON_BASELINE,
				'detail'        => 'baseline:' . $baseline,
				'outcome'       => self::OUTCOME_CHANGED,
				'channel'       => $this->change_channel(),
				'connection_id' => $this->connection_id(),
				'input_hash'    => '',
				'input_summary' => '',
			]
		);
	}

	/**
	 * Records a site admin reviewing an ability. Written right away.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $by      Who reviewed it.
	 * @param string  $ability Ability name.
	 * @param string  $state   'default' or 'off'.
	 */
	public function record_review( WP_User $by, string $ability, string $state ): void {
		$this->write_now(
			[
				'created_at'    => gmdate( 'Y-m-d H:i:s' ),
				'user_id'       => (int) $by->ID,
				'is_agent'      => $this->changed_by_ai(),
				'ability'       => $ability,
				'effect'        => 'off' === $state ? 'block' : '',
				'reason'        => self::REASON_REVIEWED,
				'detail'        => 'review:' . $state,
				'outcome'       => self::OUTCOME_CHANGED,
				'channel'       => $this->change_channel(),
				'connection_id' => $this->connection_id(),
				'input_hash'    => '',
				'input_summary' => '',
			]
		);
	}

	/**
	 * Writes one row right away. Never throws.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, mixed> $row Row.
	 */
	private function write_now( array $row ): void {
		try {
			$written = $this->log->insert_many( [ $row ] );
		} catch ( Throwable $error ) {
			$written = false;
		}

		if ( ! $written ) {
			/** This action is documented in src/Audit/Logger.php */
			do_action( 'agent_guardrails_action_log_write_failed', [ $row ] );
		}
	}

	/**
	 * Writes buffered entries in one query. Never throws.
	 *
	 * @since 1.0.0
	 */
	public function flush(): void {
		if ( ! $this->buffer ) {
			return;
		}

		$rows          = array_values( $this->buffer );
		$this->buffer  = [];
		$this->pending = [];

		try {
			$written = $this->log->insert_many( $rows );
		} catch ( Throwable $error ) {
			$written = false;
		}

		if ( ! $written ) {
			/**
			 * Fires when audit log entries could not be written.
			 *
			 * @since 1.0.0
			 *
			 * @param array<int, array<string, mixed>> $rows The rows that were lost.
			 */
			do_action( 'agent_guardrails_action_log_write_failed', $rows );
		}
	}

	/**
	 * Entries waiting to be written.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	public function buffered(): int {
		return count( $this->buffer );
	}

	/**
	 * Keyed hash of the input, so equal inputs match without storing them.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $input Ability input.
	 * @return string 64 hex characters, or empty for no input.
	 */
	private function hash( mixed $input ): string {
		if ( null === $input ) {
			return '';
		}

		$this->hash_key ??= wp_salt( 'auth' );

		$json = json_encode( $input, JSON_PARTIAL_OUTPUT_ON_ERROR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Hot path; only hashed.

		return hash_hmac( 'sha256', (string) $json, $this->hash_key );
	}

	/**
	 * Which way the call came in.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private function channel(): string {
		return AiContext::channel();
	}

	/**
	 * Where a rule change was made: WP-CLI, or the Guardrails screen (which saves through its own REST API).
	 *
	 * A change made by AI keeps its real channel, so the log never shows it as the screen.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private function change_channel(): string {
		$channel = $this->channel();
		$route   = strtolower( ltrim( (string) ( $GLOBALS['wp']->query_vars['rest_route'] ?? '' ), '/' ) );

		return 'rest' === $channel && ! $this->changed_by_ai() && str_starts_with( $route, 'agent-guardrails/v1' ) ? 'admin' : $channel;
	}

	/**
	 * Whether the change being recorded was made by an AI app or agent rather than a person.
	 *
	 * @since 1.0.0
	 *
	 * @return int 1 or 0, as the log stores it.
	 */
	private function changed_by_ai(): int {
		return $this->guard?->is_ai_caller() ? 1 : 0;
	}

	/**
	 * The Application Password used for this request, if any.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private function connection_id(): string {
		return AiContext::app_password();
	}
}
