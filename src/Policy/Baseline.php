<?php
/**
 * What AI may do on the site when no rule says otherwise.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * The site-wide default for AI, chosen in setup.
 *
 * No default ever allows Delete or Unknown abilities. Those only come on through
 * the Danger Zone, for a role or a person. No default allows an ability sorted
 * by a guess from its name either: a site admin turns each of those on.
 *
 * @since 1.0.0
 */
enum Baseline: string {

	/**
	 * Look-ups only. The default until a site admin chooses.
	 */
	case ReadOnly = 'read-only';

	/**
	 * WDS recommended: look things up and make changes, never delete.
	 */
	case Recommended = 'recommended';

	/**
	 * Nothing, until allowed for a role or a person.
	 */
	case Off = 'off';

	/**
	 * Whether this default allows an ability in a bucket.
	 *
	 * Only what an ability's plugin says, or a site admin confirmed, counts.
	 * LikelyRead and LikelyChange are guesses from a name, and a guess must never
	 * turn anything on by itself, under any default.
	 *
	 * @since 1.0.0
	 *
	 * @param Bucket $bucket The ability's bucket.
	 * @return bool
	 */
	public function allows( Bucket $bucket ): bool {
		return match ( $this ) {
			self::ReadOnly    => Bucket::Read === $bucket,
			self::Recommended => Bucket::Read === $bucket || Bucket::Change === $bucket,
			self::Off         => false,
		};
	}

	/**
	 * How strict this default is. Higher is stricter.
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	public function rank(): int {
		return match ( $this ) {
			self::Recommended => 0,
			self::ReadOnly    => 1,
			self::Off         => 2,
		};
	}

	/**
	 * The strictest of several defaults.
	 *
	 * @since 1.0.0
	 *
	 * @param Baseline[] $baselines At least one default.
	 * @return Baseline
	 */
	public static function strictest( array $baselines ): Baseline {
		$strictest = self::Recommended;

		foreach ( $baselines as $baseline ) {
			if ( $baseline->rank() > $strictest->rank() ) {
				$strictest = $baseline;
			}
		}

		return $strictest;
	}

	/**
	 * Every default with its label and description, in display order.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{label: string, short: string, description: string}>
	 */
	public static function all(): array {
		return [
			self::ReadOnly->value    => [
				'label'       => __( 'Read only', 'webdevstudios-abilities-manager-ui' ),
				'short'       => __( 'Read only', 'webdevstudios-abilities-manager-ui' ),
				'description' => __( 'AI can view and search content, like listing posts or opening an order. It can’t create, change, or delete anything.', 'webdevstudios-abilities-manager-ui' ),
			],
			self::Recommended->value => [
				'label'       => __( 'Make changes, never delete', 'webdevstudios-abilities-manager-ui' ),
				'short'       => __( 'Make changes, never delete', 'webdevstudios-abilities-manager-ui' ),
				'description' => __( 'AI can view, create, and edit content, within what each person can already do in WordPress. Deleting stays off.', 'webdevstudios-abilities-manager-ui' ),
			],
			self::Off->value         => [
				'label'       => __( 'All off', 'webdevstudios-abilities-manager-ui' ),
				'short'       => __( 'All off', 'webdevstudios-abilities-manager-ui' ),
				'description' => __( 'AI can’t use any ability until you allow it for a role or a person.', 'webdevstudios-abilities-manager-ui' ),
			],
		];
	}

	/**
	 * The label for this default.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function label(): string {
		return self::all()[ $this->value ]['label'];
	}
}
