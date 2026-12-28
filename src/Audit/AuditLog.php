<?php
/**
 * Audit log storage.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Audit;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the audit log table with prepared $wpdb queries.
 *
 * Performance rules for this class:
 * - Writes are one multi-row INSERT and never read first.
 * - Reads page by ID ("older than X"), never with OFFSET or COUNT(*).
 * - Deletes run in bounded batches by primary key.
 *
 * @since 1.0.0
 */
final class AuditLog {

	/**
	 * Table name without the site prefix.
	 */
	public const TABLE = 'agent_guardrails_audit_log';

	/**
	 * Column names and their placeholders, in insert order.
	 */
	public const COLUMNS = [
		'created_at'    => '%s',
		'user_id'       => '%d',
		'is_agent'      => '%d',
		'ability'       => '%s',
		'effect'        => '%s',
		'reason'        => '%s',
		'detail'        => '%s',
		'outcome'       => '%s',
		'channel'       => '%s',
		'connection_id' => '%s',
		'input_hash'    => '%s',
		'input_summary' => '%s',
	];

	/**
	 * Maximum lengths for string columns, so strict SQL modes never reject a row.
	 */
	private const LENGTHS = [
		'ability'       => 191,
		'effect'        => 20,
		'reason'        => 40,
		'detail'        => 191,
		'outcome'       => 20,
		'channel'       => 20,
		'connection_id' => 64,
		'input_hash'    => 64,
		'input_summary' => 512,
	];

	/**
	 * The table name for the current site.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Creates or updates the table. Safe to run repeatedly.
	 *
	 * @since 1.0.0
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		// Three secondary indexes only: every extra index slows every insert.
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				is_agent tinyint(1) unsigned NOT NULL DEFAULT 0,
				ability varchar(191) NOT NULL DEFAULT '',
				effect varchar(20) NOT NULL DEFAULT '',
				reason varchar(40) NOT NULL DEFAULT '',
				detail varchar(191) NOT NULL DEFAULT '',
				outcome varchar(20) NOT NULL DEFAULT '',
				channel varchar(20) NOT NULL DEFAULT '',
				connection_id varchar(64) NOT NULL DEFAULT '',
				input_hash char(64) NOT NULL DEFAULT '',
				input_summary varchar(512) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY created_at (created_at),
				KEY user_created (user_id,created_at),
				KEY ability_created (ability,created_at)
			) {$charset};"
		);
	}

	/**
	 * Inserts rows in one query.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $rows Rows keyed by column name.
	 * @return bool Whether the insert succeeded.
	 */
	public function insert_many( array $rows ): bool {
		global $wpdb;

		if ( ! $rows ) {
			return true;
		}

		$columns     = implode( ', ', array_keys( self::COLUMNS ) );
		$placeholder = '(' . implode( ', ', self::COLUMNS ) . ')';
		$values      = [];

		foreach ( $rows as $row ) {
			foreach ( array_keys( self::COLUMNS ) as $column ) {
				$value = $row[ $column ] ?? '';

				if ( isset( self::LENGTHS[ $column ] ) ) {
					$value = mb_substr( (string) $value, 0, self::LENGTHS[ $column ] );
				}

				$values[] = $value;
			}
		}

		array_unshift( $values, self::table() );

		// The column list and the repeated placeholder group are built only from class constants.
		$query = $wpdb->prepare( "INSERT INTO %i ({$columns}) VALUES " . implode( ', ', array_fill( 0, count( $rows ), $placeholder ) ), $values ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

		return false !== $wpdb->query( $query ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared on the line above.
	}

	/**
	 * Fetches the newest rows matching the filters.
	 *
	 * @since 1.0.0
	 *
	 * @param array{user_id?: int, ability?: string, effect?: string, outcome?: string, before_id?: int} $filters Filters.
	 * @param int                                                                                        $limit   Rows to return, 1 to 200.
	 * @return array<int, array<string, string>>
	 */
	public function query( array $filters = [], int $limit = 50 ): array {
		global $wpdb;

		$where = [];
		$args  = [];

		if ( ! empty( $filters['user_id'] ) ) {
			$where[] = 'user_id = %d';
			$args[]  = (int) $filters['user_id'];
		}

		foreach ( [ 'ability', 'effect', 'outcome' ] as $column ) {
			if ( isset( $filters[ $column ] ) && '' !== $filters[ $column ] ) {
				$where[] = "{$column} = %s";
				$args[]  = (string) $filters[ $column ];
			}
		}

		if ( ! empty( $filters['before_id'] ) ) {
			$where[] = 'id < %d';
			$args[]  = (int) $filters['before_id'];
		}

		array_unshift( $args, self::table() );
		$args[] = max( 1, min( 200, $limit ) );

		// Conditions are fixed strings with placeholders; values are passed separately.
		$query = $wpdb->prepare( 'SELECT * FROM %i' . ( $where ? ' WHERE ' . implode( ' AND ', $where ) : '' ) . ' ORDER BY id DESC LIMIT %d', $args ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		return (array) $wpdb->get_results( $query, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared on the line above.
	}

	/**
	 * The ID of the newest row created before a time, or 0.
	 *
	 * @since 1.0.0
	 *
	 * @param string $cutoff UTC datetime, Y-m-d H:i:s.
	 * @return int
	 */
	public function newest_id_before( string $cutoff ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE created_at < %s ORDER BY created_at DESC, id DESC LIMIT 1', self::table(), $cutoff ) );
	}

	/**
	 * Lowest and highest IDs. Rows are only removed from the old end, so the
	 * difference approximates the row count without a slow COUNT(*).
	 *
	 * @since 1.0.0
	 *
	 * @return array{0: int, 1: int}
	 */
	public function id_range(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$range = $wpdb->get_row( $wpdb->prepare( 'SELECT MIN(id) AS min_id, MAX(id) AS max_id FROM %i', self::table() ), ARRAY_A );

		return [ (int) ( $range['min_id'] ?? 0 ), (int) ( $range['max_id'] ?? 0 ) ];
	}

	/**
	 * When each ability last appeared in the log: an AI call, a blocked call, or a permission change.
	 *
	 * Uses the (ability, created_at) index, so it reads one index entry per ability.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string> UTC datetimes keyed by ability name.
	 */
	public function last_activity(): array {
		global $wpdb;

		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ability, MAX(created_at) AS last FROM %i WHERE ability <> '' GROUP BY ability", self::table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return is_array( $rows ) ? array_column( $rows, 'last', 'ability' ) : [];
	}

	/**
	 * The users with entries in the log, for the Activity Log's "Who" filter.
	 *
	 * Uses the (user_id, created_at) index, so it reads one index entry per user.
	 *
	 * @since 1.0.0
	 *
	 * @return int[] User IDs, lowest first.
	 */
	public function user_ids(): array {
		global $wpdb;

		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT user_id FROM %i WHERE user_id > 0 ORDER BY user_id ASC', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Deletes up to $batch of the oldest rows with an ID at or below $max_id.
	 *
	 * @since 1.0.0
	 *
	 * @param int $max_id Highest ID to delete.
	 * @param int $batch  Rows per query.
	 * @return int Rows deleted.
	 */
	public function delete_through( int $max_id, int $batch ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id <= %d ORDER BY id LIMIT %d', self::table(), $max_id, $batch ) );
	}
}
