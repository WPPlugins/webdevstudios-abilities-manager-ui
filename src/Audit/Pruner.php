<?php
/**
 * Removes old audit log rows in bounded batches.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Audit;

defined( 'ABSPATH' ) || exit;

/**
 * Enforces retention (30 days) and a row cap (1 million) without long locks.
 *
 * Each run deletes in batches by primary key, stops after a time budget, and
 * schedules a follow-up run when work remains.
 *
 * @since 1.0.0
 */
final class Pruner {

	/**
	 * Cron hook for the daily run and follow-ups.
	 */
	public const HOOK = 'agent_guardrails_prune_audit_log';

	/**
	 * Default retention in days.
	 */
	public const RETENTION_DAYS = 30;

	/**
	 * Default maximum rows.
	 */
	public const MAX_ROWS = 1000000;

	/**
	 * Default rows per delete.
	 */
	public const BATCH = 5000;

	/**
	 * Default time budget per run, in seconds.
	 */
	public const TIME_BUDGET = 20;

	/**
	 * Creates the pruner.
	 *
	 * @since 1.0.0
	 *
	 * @param AuditLog $log Storage.
	 */
	public function __construct( private readonly AuditLog $log ) {}

	/**
	 * Hooks the cron callback and keeps the daily event scheduled.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( self::HOOK, [ $this, 'run' ] );
		add_action( 'admin_init', [ self::class, 'schedule' ] );
	}

	/**
	 * Schedules the daily run if it is missing.
	 *
	 * @since 1.0.0
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Deletes rows past retention, then rows over the cap.
	 *
	 * @since 1.0.0
	 *
	 * @return array{deleted: int, complete: bool}
	 */
	public function run(): array {
		/**
		 * Filters how many days of audit log rows to keep.
		 *
		 * @since 1.0.0
		 *
		 * @param int $days Days to keep.
		 */
		$days = max( 1, (int) apply_filters( 'agent_guardrails_filter_log_retention_days', self::RETENTION_DAYS ) );

		/**
		 * Filters the most rows the audit log keeps. The oldest rows go first.
		 *
		 * @since 1.0.0
		 *
		 * @param int $max_rows Maximum rows.
		 */
		$max_rows = max( 1, (int) apply_filters( 'agent_guardrails_filter_log_max_rows', self::MAX_ROWS ) );

		/**
		 * Filters how many rows each delete query removes.
		 *
		 * @since 1.0.0
		 *
		 * @param int $batch Rows per delete.
		 */
		$batch = max( 1, (int) apply_filters( 'agent_guardrails_filter_log_prune_batch', self::BATCH ) );

		$deadline = microtime( true ) + self::TIME_BUDGET;
		$deleted  = 0;

		$cutoff  = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$through = $this->log->newest_id_before( $cutoff );

		[ $min_id, $max_id ] = $this->log->id_range();

		if ( $max_id > 0 && ( $max_id - $min_id + 1 ) > $max_rows ) {
			$through = max( $through, $max_id - $max_rows );
		}

		$complete = true;

		if ( $through > 0 ) {
			do {
				$removed  = $this->log->delete_through( $through, $batch );
				$deleted += $removed;
			} while ( $removed === $batch && microtime( true ) < $deadline );

			$complete = $removed < $batch;
		}

		if ( ! $complete ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::HOOK );
		}

		return [
			'deleted'  => $deleted,
			'complete' => $complete,
		];
	}
}
