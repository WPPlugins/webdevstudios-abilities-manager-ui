<?php
/**
 * What kind of action an ability is: look up, change, delete, or unknown.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * Sorts abilities by what they say about themselves, so defaults can follow risk.
 *
 * The Abilities API annotations can't tell creating from updating, so both are
 * Change. An ability that doesn't say enough to sort is Unknown and is handled
 * like Delete: off for AI until a site admin turns it on. LikelyRead and
 * LikelyChange are guesses from the ability's name: shown as a look-up or a
 * change, but no default and no preset ever turns them on, because a guess
 * must never turn anything on. A site admin turns each on, or confirms what it
 * does with "Treat as".
 *
 * @since 1.0.0
 */
enum Bucket: string {

	case Read         = 'read';
	case LikelyRead   = 'likely_read';
	case Change       = 'change';
	case LikelyChange = 'likely_change';
	case Delete       = 'delete';
	case Unknown      = 'unknown';

	/**
	 * Sorts an ability by its readonly and destructive annotations.
	 *
	 * Read-only wins over destructive, because an ability that changes nothing
	 * can't delete. An ability that says it isn't destructive but not whether it
	 * is read-only is a Change, the safer of the two.
	 *
	 * @since 1.0.0
	 *
	 * @param bool|null $read_only   The readonly annotation, or null when missing.
	 * @param bool|null $destructive The destructive annotation, or null when missing.
	 * @return self
	 */
	public static function from_annotations( ?bool $read_only, ?bool $destructive ): self {
		if ( true === $read_only ) {
			return self::Read;
		}

		if ( true === $destructive ) {
			return self::Delete;
		}

		if ( false === $destructive ) {
			return self::Change;
		}

		return self::Unknown;
	}

	/**
	 * Sorts a registered ability by its required permissions, name, and
	 * annotations (see Classifier). Unregistered abilities are Unknown.
	 *
	 * @since 1.0.0
	 *
	 * @param string $ability Ability name.
	 * @return self
	 */
	public static function of( string $ability ): self {
		// wp_get_ability() raises a notice for unknown names, such as a rule left by a deactivated plugin.
		if ( ! function_exists( 'wp_has_ability' ) || ! wp_has_ability( $ability ) ) {
			return self::Unknown;
		}

		$registered = wp_get_ability( $ability );

		if ( ! $registered ) {
			return self::Unknown;
		}

		return Classifier::classify_ability( $registered, Classifier::choices()[ $ability ] ?? null )['bucket'];
	}

	/**
	 * Whether AI may use abilities in this bucket under the Read only default.
	 *
	 * Only look-ups are on by default. Guesses, Change, Delete, and Unknown stay
	 * off until a site admin turns them on for a role or a person.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function allowed_by_default(): bool {
		return Baseline::ReadOnly->allows( $this );
	}

	/**
	 * Whether this bucket is only a guess from the ability's name or required permissions.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function is_guess(): bool {
		return self::LikelyRead === $this || self::LikelyChange === $this;
	}
}
