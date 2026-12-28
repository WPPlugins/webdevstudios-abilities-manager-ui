<?php
/**
 * The Danger Zone: abilities that delete or overwrite, or don't say what they do.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails;

use WebDevStudios\AgentGuardrails\Audit\Logger;
use WebDevStudios\AgentGuardrails\Policy\Bucket;
use WebDevStudios\AgentGuardrails\Policy\Effect;
use WebDevStudios\AgentGuardrails\Policy\PolicySet;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps risky abilities off unless someone deliberately turns them on, and records who did.
 *
 * Delete and Unknown abilities are off for AI by default, for every role. Turning
 * one on takes an explicit confirmation (the REST API and WP-CLI both ask), and
 * every time one is turned on or off, the change goes in the Activity Log.
 *
 * @since 1.0.0
 */
final class DangerZone {

	/**
	 * Creates the Danger Zone.
	 *
	 * @since 1.0.0
	 *
	 * @param Logger $logger Activity Log writer.
	 */
	public function __construct( private readonly Logger $logger ) {}

	/**
	 * Hooks in.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'agent_guardrails_action_policies_saved', [ $this, 'record_changes' ], 10, 2 );
	}

	/**
	 * Whether an ability belongs in the Danger Zone: it deletes, or doesn't say what it does.
	 *
	 * Destructive abilities that only update something are in it too. They're labeled
	 * "Updates" (see Classifier::is_update()), but they're kept off the same way.
	 *
	 * Gateways never do. They're the AI app's connection, and the ability behind one
	 * is checked on its own.
	 *
	 * @since 1.0.0
	 *
	 * @param string $ability Ability name.
	 * @return bool
	 */
	public static function is_risky( string $ability ): bool {
		if ( Gateways::is_gateway( $ability ) ) {
			return false;
		}

		return in_array( Bucket::of( $ability ), [ Bucket::Delete, Bucket::Unknown ], true );
	}

	/**
	 * Names of the risky abilities that a set of changes would allow.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array{ability: string, effect: Effect|null}> $changes Rule changes.
	 * @return string[]
	 */
	public static function needs_confirmation( array $changes ): array {
		$names = [];

		foreach ( $changes as $change ) {
			if ( Effect::Allow === $change['effect'] && self::is_risky( $change['ability'] ) ) {
				$names[ $change['ability'] ] = true;
			}
		}

		return array_keys( $names );
	}

	/**
	 * Risky abilities turned on or off between two policy sets, one entry per rule.
	 *
	 * @since 1.0.0
	 *
	 * @param PolicySet $before Rules before the save.
	 * @param PolicySet $after  Rules after the save.
	 * @return array<int, array{ability: string, type: string, target: string|int, on: bool}>
	 */
	public static function toggles( PolicySet $before, PolicySet $after ): array {
		$was = self::allows( $before );
		$now = self::allows( $after );
		$out = [];

		foreach ( array_keys( $was + $now ) as $key ) {
			$on = isset( $now[ $key ] );

			if ( isset( $was[ $key ] ) === $on ) {
				continue;
			}

			$rule = $was[ $key ] ?? $now[ $key ];

			if ( self::is_risky( $rule['ability'] ) ) {
				$out[] = [
					'ability' => $rule['ability'],
					'type'    => $rule['type'],
					'target'  => $rule['target'],
					'on'      => $on,
				];
			}
		}

		return $out;
	}

	/**
	 * Logs every risky ability a save turned on or off, and tells add-ons.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $after  Rules after the save.
	 * @param mixed $before Rules before the save.
	 */
	public function record_changes( mixed $after, mixed $before = null ): void {
		if ( ! $after instanceof PolicySet || ! $before instanceof PolicySet ) {
			return;
		}

		$by = wp_get_current_user();

		foreach ( self::toggles( $before, $after ) as $toggle ) {
			$this->logger->record_rule_change( $by, $toggle['ability'], $toggle['type'], $toggle['target'], $toggle['on'] );

			/**
			 * Fires when a risky ability (one that deletes, or doesn't say what it does) is
			 * turned on or off for a role or a person.
			 *
			 * @since 1.0.0
			 *
			 * @param string     $ability Ability name.
			 * @param string     $type    'roles' or 'users'.
			 * @param string|int $target  Role slug or user ID.
			 * @param bool       $on      Whether it was turned on.
			 * @param \WP_User   $by      Who changed it.
			 */
			do_action( 'agent_guardrails_action_danger_zone_changed', $toggle['ability'], $toggle['type'], $toggle['target'], $toggle['on'], $by );
		}
	}

	/**
	 * Allow rules keyed by target and ability.
	 *
	 * @param PolicySet $set Rules.
	 * @return array<string, array{ability: string, type: string, target: string|int}>
	 */
	private static function allows( PolicySet $set ): array {
		$allows = [];

		foreach ( $set->rules() as $rule ) {
			if ( Effect::Allow === $rule['effect'] ) {
				$allows[ $rule['type'] . '|' . $rule['target'] . '|' . $rule['ability'] ] = $rule;
			}
		}

		return $allows;
	}
}
