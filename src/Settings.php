<?php
/**
 * Site-wide plugin settings.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails;

use WebDevStudios\AgentGuardrails\Policy\Baseline;
use WebDevStudios\AgentGuardrails\Policy\RolePermissions;

defined( 'ABSPATH' ) || exit;

/**
 * Small settings read on every ability call, so the option is autoloaded.
 *
 * @since 1.0.0
 */
final class Settings {

	/**
	 * Option name.
	 */
	public const OPTION = 'agent_guardrails_settings';

	/**
	 * Whether emergency stop is on. A malformed option counts as on.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function emergency_stop(): bool {
		$settings = get_option( self::OPTION, [] );

		if ( ! is_array( $settings ) ) {
			return true;
		}

		return ! empty( $settings['emergency_stop'] );
	}

	/**
	 * What AI may do when no rule says otherwise. Read only until a site admin chooses.
	 *
	 * @since 1.0.0
	 *
	 * @return Baseline
	 */
	public function baseline(): Baseline {
		$settings = get_option( self::OPTION, [] );

		return Baseline::tryFrom( is_array( $settings ) ? (string) ( $settings['baseline'] ?? '' ) : '' ) ?? Baseline::ReadOnly;
	}

	/**
	 * Roles' own defaults for AI, by role slug. Roles not listed follow the site's default.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, Baseline>
	 */
	public function role_baselines(): array {
		$settings = get_option( self::OPTION, [] );
		$stored   = is_array( $settings ) && is_array( $settings['role_baselines'] ?? null ) ? $settings['role_baselines'] : [];
		$out      = [];

		foreach ( $stored as $role => $value ) {
			$baseline = Baseline::tryFrom( (string) $value );

			if ( $baseline ) {
				$out[ (string) $role ] = $baseline;
			}
		}

		return $out;
	}

	/**
	 * The default for AI working for someone with these roles: each role's own
	 * default or the site's, and the strictest one when there are several.
	 * A role that can only read in WordPress never gives more than Read only
	 * (see within_role()). With other roles, its "Make changes" is left out, so
	 * it doesn't hold back what those roles allow.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $roles Role slugs.
	 * @return Baseline
	 */
	public function baseline_for( array $roles ): Baseline {
		$site = $this->baseline();

		if ( ! $roles ) {
			return $site;
		}

		$own = $this->role_baselines();

		$levels = [];

		foreach ( $roles as $role ) {
			$level = $own[ $role ] ?? $site;

			// "Make changes" can't apply to a role that only reads, so it leaves the decision to the person's other roles.
			if ( Baseline::Recommended === $level && RolePermissions::only_reads( (string) $role ) ) {
				continue;
			}

			$levels[] = $level;
		}

		return $levels ? Baseline::strictest( $levels ) : Baseline::ReadOnly;
	}

	/**
	 * A default as it applies to one role. A role that can only read in
	 * WordPress, such as Subscriber, is never above Read only, because
	 * WordPress refuses nearly every change its AI could ask for.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $role     Role slug.
	 * @param Baseline $baseline The role's own default or the site's.
	 * @return Baseline
	 */
	public static function within_role( string $role, Baseline $baseline ): Baseline {
		return Baseline::Recommended === $baseline && RolePermissions::only_reads( $role ) ? Baseline::ReadOnly : $baseline;
	}

	/**
	 * Sets a role's own default for AI, or makes it follow the site's again.
	 *
	 * @since 1.0.0
	 *
	 * @param string        $role     Role slug.
	 * @param Baseline|null $baseline The role's default, or null to follow the site's.
	 */
	public function set_role_baseline( string $role, ?Baseline $baseline ): void {
		$settings = get_option( self::OPTION, [] );

		if ( ! is_array( $settings ) ) {
			$settings = [];
		}

		$roles = is_array( $settings['role_baselines'] ?? null ) ? $settings['role_baselines'] : [];

		if ( null === $baseline ) {
			unset( $roles[ $role ] );
		} else {
			$roles[ $role ] = $baseline->value;
		}

		$settings['role_baselines'] = $roles;

		update_option( self::OPTION, $settings, true );
	}

	/**
	 * Whether a site admin has finished setup by choosing a default.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function setup_done(): bool {
		$settings = get_option( self::OPTION, [] );

		return is_array( $settings ) && ! empty( $settings['setup_done'] );
	}

	/**
	 * Saves the default for AI, which also finishes setup.
	 *
	 * @since 1.0.0
	 *
	 * @param Baseline $baseline The default.
	 */
	public function set_baseline( Baseline $baseline ): void {
		$settings = get_option( self::OPTION, [] );

		if ( ! is_array( $settings ) ) {
			$settings = [];
		}

		$settings['baseline']   = $baseline->value;
		$settings['setup_done'] = true;

		update_option( self::OPTION, $settings, true );

		/**
		 * Fires after the default for AI is chosen.
		 *
		 * @since 1.0.0
		 *
		 * @param Baseline $baseline The new default.
		 */
		do_action( 'agent_guardrails_action_baseline_changed', $baseline );
	}

	/**
	 * Turns emergency stop on or off.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $enabled Whether to block every agent.
	 */
	public function set_emergency_stop( bool $enabled ): void {
		$settings = get_option( self::OPTION, [] );

		if ( ! is_array( $settings ) ) {
			$settings = [];
		}

		$settings['emergency_stop'] = $enabled;

		update_option( self::OPTION, $settings, true );

		/**
		 * Fires after emergency stop is turned on or off.
		 *
		 * @since 1.0.0
		 *
		 * @param bool $enabled Whether emergency stop is now on.
		 */
		do_action( 'agent_guardrails_action_emergency_stop_changed', $enabled );
	}
}
