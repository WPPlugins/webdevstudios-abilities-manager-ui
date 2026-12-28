<?php
/**
 * Activation, deactivation, and schema upgrades.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails;

use WebDevStudios\AgentGuardrails\Audit\AuditLog;
use WebDevStudios\AgentGuardrails\Audit\Pruner;
use WebDevStudios\AgentGuardrails\Discovery\Catalog;
use WebDevStudios\AgentGuardrails\Enforcement\SelfProtection;
use WebDevStudios\AgentGuardrails\Policy\PolicyRepository;
use WebDevStudios\AgentGuardrails\Policy\PolicySet;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps each site's stored data in step with the plugin version.
 *
 * Upgrades run lazily on plugins_loaded, so plugin updates (which skip the
 * activation hook) and every site in a network get upgraded on their next load.
 *
 * @since 1.0.0
 */
final class Installer {

	/**
	 * Current schema version. Bump it when a migration is added to upgrade().
	 *
	 * @var int
	 */
	public const SCHEMA_VERSION = 4;

	/**
	 * Option that stores the installed schema version.
	 *
	 * @var string
	 */
	public const VERSION_OPTION = 'agent_guardrails_db_version';

	/**
	 * Cron hook that prunes old audit log rows.
	 *
	 * @var string
	 */
	public const PRUNE_HOOK = Pruner::HOOK;

	/**
	 * Activation callback.
	 *
	 * @since 1.0.0
	 */
	public static function activate(): void {
		self::maybe_upgrade();
	}

	/**
	 * Deactivation callback. Clears scheduled events and keeps all data.
	 *
	 * @since 1.0.0
	 */
	public static function deactivate(): void {
		// An AI request can't switch Guardrails off (see SelfProtection), so nothing is cleared.
		if ( agent_guardrails()->self_protection()->is_ai_caller() ) {
			return;
		}

		wp_clear_scheduled_hook( self::PRUNE_HOOK );
	}

	/**
	 * Whether a stored schema version needs upgrading.
	 *
	 * @since 1.0.0
	 *
	 * @param int $installed_version Stored schema version, 0 when none.
	 * @return bool
	 */
	public static function needs_upgrade( int $installed_version ): bool {
		return $installed_version < self::SCHEMA_VERSION;
	}

	/**
	 * Runs the upgrade when the stored schema is behind.
	 *
	 * @since 1.0.0
	 */
	public static function maybe_upgrade(): void {
		$installed_version = (int) get_option( self::VERSION_OPTION, 0 );

		if ( ! self::needs_upgrade( $installed_version ) ) {
			return;
		}

		// An upgrade can land on any request, including an AI app's.
		SelfProtection::own_write( static fn() => self::upgrade( $installed_version ) );
	}

	/**
	 * Brings the schema up to date. Each step must be safe to run twice.
	 *
	 * @since 1.0.0
	 *
	 * @param int $from_version Stored schema version.
	 */
	private static function upgrade( int $from_version ): void {
		if ( $from_version < 2 ) {
			// Create the policy option up front so it is stored as non-autoloaded.
			add_option( PolicyRepository::OPTION, PolicySet::empty()->to_array(), '', false );
		}

		if ( $from_version < 3 ) {
			AuditLog::install();
			Pruner::schedule();
		}

		if ( $from_version < 4 ) {
			// Abilities are no longer kept off from the Abilities screen; move them onto role rules.
			try {
				Catalog::migrate_kept_off( new PolicyRepository() );
			} catch ( \Throwable $error ) {
				// Unreadable rules: leave them kept off, which the engine still enforces.
				unset( $error );
			}
		}

		/**
		 * Fires before the schema version is recorded. Migrations run here.
		 *
		 * @since 1.0.0
		 *
		 * @param int $from_version Stored schema version.
		 * @param int $to_version   Target schema version.
		 */
		do_action( 'agent_guardrails_action_upgrade', $from_version, self::SCHEMA_VERSION );

		update_option( self::VERSION_OPTION, self::SCHEMA_VERSION, true );
	}
}
