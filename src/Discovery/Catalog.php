<?php
/**
 * Remembers every ability the site has registered and whether it's been reviewed.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Discovery;

use WebDevStudios\AgentGuardrails\Enforcement\SelfProtection;
use WebDevStudios\AgentGuardrails\Gateways;
use WebDevStudios\AgentGuardrails\Policy\Bucket;
use WebDevStudios\AgentGuardrails\Policy\Effect;
use WebDevStudios\AgentGuardrails\Policy\PolicyRepository;
use WebDevStudios\AgentGuardrails\Policy\PolicySet;
use WebDevStudios\AgentGuardrails\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps two options instead of a table, because a site has at most a few hundred
 * abilities and they're always read as a whole:
 *
 * - The index (autoloaded, small): ability name → review state. Enforcement reads
 *   it on every AI call, so it must cost no extra query.
 * - The details (not autoloaded): plugin, bucket, and when each was first seen.
 *   Only admin screens read it.
 *
 * Abilities found before setup is done count as reviewed: setup is the review.
 * So does everything found by the first scan in each context (admin screens, and
 * REST and MCP requests), because some abilities only register in one of them.
 * After that, a new ability is held until a site admin reviews it. An ability
 * that isn't seen on a request is never forgotten, because some only register in
 * admin or only during REST requests, and a reactivated plugin shouldn't need
 * review again.
 *
 * @since 1.0.0
 */
final class Catalog {

	/**
	 * Autoloaded option: review state by ability name.
	 */
	public const INDEX = 'agent_guardrails_ability_index';

	/**
	 * Option: details by ability name.
	 */
	public const DETAILS = 'agent_guardrails_abilities_seen';

	/**
	 * Autoloaded option: set when plugins change, so the next admin screen checks.
	 */
	public const RESCAN = 'agent_guardrails_rescan';

	/**
	 * Autoloaded option: contexts that have had their first scan.
	 */
	public const SEEDED = 'agent_guardrails_catalog_seeded';

	/**
	 * Review state: new, held until a site admin reviews it.
	 */
	public const NEW = 'new';

	/**
	 * Review state: reviewed; the site's default applies.
	 */
	public const DEFAULT = 'default';

	/**
	 * Review state: kept off for AI site-wide. No longer set: keeping an ability
	 * blocked now writes a block onto every role (see keep_blocked()), and
	 * stored ones are migrated the same way. The engine still honors it.
	 */
	public const OFF = 'off';

	/**
	 * How risky each bucket is, to notice an update making an ability riskier.
	 */
	private const RISK = [
		'read'          => 0,
		'likely_read'   => 1,
		'change'        => 2,
		'likely_change' => 2,
		'unknown'       => 3,
		'delete'        => 3,
	];

	/**
	 * The review state of an ability.
	 *
	 * Before the first scan, everything counts as reviewed. After that, an ability
	 * the catalog has never seen is recorded on the spot, so an ability that only
	 * registers during REST or MCP requests is held and shows up for review.
	 *
	 * @since 1.0.0
	 *
	 * @param string $ability Ability name.
	 * @return string One of NEW, DEFAULT, or OFF.
	 */
	public static function state( string $ability ): string {
		$index = get_option( self::INDEX, null );

		if ( ! is_array( $index ) || Gateways::is_gateway( $ability ) ) {
			return self::DEFAULT;
		}

		if ( isset( $index[ $ability ] ) ) {
			return (string) $index[ $ability ];
		}

		return self::note_unseen( $ability );
	}

	/**
	 * Review states by ability name.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public static function index(): array {
		$index = get_option( self::INDEX, [] );

		return is_array( $index ) ? $index : [];
	}

	/**
	 * Details by ability name.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{source: string, bucket: string, first_seen: int}>
	 */
	public static function details(): array {
		$details = get_option( self::DETAILS, [] );

		return is_array( $details ) ? $details : [];
	}

	/**
	 * Names of the abilities waiting for review.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public static function waiting(): array {
		return array_keys( array_filter( self::index(), static fn( $state ) => self::NEW === $state ) );
	}

	/**
	 * Records the abilities registered on this request, and finds new and riskier ones.
	 *
	 * Writes only when something changed.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $abilities Abilities as Inventory describes them.
	 * @param string|null                      $context   'admin' or 'rest'. Null works it out.
	 * @return string[] Names of abilities newly held for review.
	 */
	public static function scan( array $abilities, ?string $context = null ): array {
		$context = $context ?? self::context();
		$stored  = get_option( self::INDEX, null );
		$first   = ! is_array( $stored );
		$index   = $first ? [] : $stored;
		$details = self::details();
		$hold    = self::seeded( $context ) && ( new Settings() )->setup_done();
		$held    = [];
		$changed = $first;

		foreach ( $abilities as $ability ) {
			$name    = (string) $ability['name'];
			$bucket  = (string) ( $ability['bucket'] ?? 'unknown' );
			$gateway = ! empty( $ability['gateway'] );
			$known   = $details[ $name ] ?? null;
			$source  = (string) ( $ability['source']['name'] ?? '' );

			if ( ! isset( $index[ $name ] ) ) {
				$index[ $name ] = $hold && ! $gateway ? self::NEW : self::DEFAULT;
				$changed        = true;

				if ( self::NEW === $index[ $name ] ) {
					$held[] = $name;
				}
			} elseif ( self::DEFAULT === $index[ $name ] && $hold && ! $gateway && $known && 'admin' !== ( $ability['sorted_by'] ?? '' ) && self::riskier( $bucket, (string) $known['bucket'] ) ) {
				// An update made it riskier, for example a look-up that now deletes. Review it again.
				$index[ $name ] = self::NEW;
				$held[]         = $name;
				$changed        = true;
			}

			$entry = [
				'source'     => '' !== $source ? $source : (string) ( $known['source'] ?? '' ),
				'bucket'     => 'admin' === ( $ability['sorted_by'] ?? '' ) && $known ? (string) $known['bucket'] : $bucket,
				'first_seen' => (int) ( $known['first_seen'] ?? time() ),
			];

			if ( $entry !== $known ) {
				$details[ $name ] = $entry;
				$changed          = true;
			}
		}

		// Bookkeeping about what is registered, so it may run during an AI request.
		SelfProtection::own_write(
			static function () use ( $changed, $index, $details, $context ): void {
				if ( $changed ) {
					update_option( self::INDEX, $index, true );
					update_option( self::DETAILS, $details, false );
				}

				if ( ! self::seeded( $context ) ) {
					update_option( self::SEEDED, array_merge( self::seeded_contexts(), [ $context ] ), true );
				}
			}
		);

		if ( $held ) {
			self::announce( $held );
		}

		return $held;
	}

	/**
	 * Sets the review state of abilities the catalog knows.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $abilities Ability names.
	 * @param string   $state     DEFAULT or OFF.
	 * @return string[] Names whose state changed.
	 */
	public static function review( array $abilities, string $state ): array {
		$index   = self::index();
		$changed = [];

		foreach ( $abilities as $ability ) {
			if ( isset( $index[ $ability ] ) && $index[ $ability ] !== $state && ! Gateways::is_gateway( $ability ) ) {
				$index[ $ability ] = $state;
				$changed[]         = $ability;
			}
		}

		if ( $changed ) {
			update_option( self::INDEX, $index, true );
		}

		return $changed;
	}

	/**
	 * Keeps abilities blocked by writing a block onto every role that has no rule
	 * of its own for them, then marks them reviewed. Permissions then live only on
	 * roles and people, where admins see and change them. Existing role and
	 * person rules are left alone, so nobody's access widens.
	 *
	 * @since 1.0.0
	 *
	 * @param string[]         $abilities Ability names.
	 * @param PolicyRepository $policies  Rules store.
	 * @return string[] Names now blocked by role rules.
	 */
	public static function keep_blocked( array $abilities, PolicyRepository $policies ): array {
		$index = self::index();
		$names = array_values(
			array_filter(
				array_unique( array_map( 'strval', $abilities ) ),
				static fn( string $ability ) => isset( $index[ $ability ] ) && ! Gateways::is_gateway( $ability )
			)
		);

		if ( ! $names ) {
			return [];
		}

		$set   = $policies->load();
		$roles = array_keys( wp_roles()->get_names() );

		foreach ( $names as $ability ) {
			$existing = $set->role_effects( $ability, $roles );

			foreach ( $roles as $role ) {
				if ( ! isset( $existing[ $role ] ) ) {
					$set = $set->with_rule( $ability, PolicySet::TARGET_ROLE, $role, Effect::Block );
				}
			}
		}

		$policies->save( $set );
		self::review( $names, self::DEFAULT );

		return $names;
	}

	/**
	 * Moves abilities stored as kept off onto role rules. Safe to run twice.
	 *
	 * @since 1.0.0
	 *
	 * @param PolicyRepository $policies Rules store.
	 * @return string[] Names migrated.
	 */
	public static function migrate_kept_off( PolicyRepository $policies ): array {
		$off = array_keys( array_filter( self::index(), static fn( $state ) => self::OFF === $state ) );

		return $off ? self::keep_blocked( $off, $policies ) : [];
	}

	/**
	 * Adds review state and first-seen time to abilities as Inventory describes them.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, array<string, mixed>> $abilities Abilities.
	 * @return array<int, array<string, mixed>>
	 */
	public static function annotate( array $abilities ): array {
		$index   = self::index();
		$details = self::details();

		return array_map(
			static fn( array $ability ) => $ability + [
				'review'     => ! empty( $ability['gateway'] ) ? self::DEFAULT : ( $index[ $ability['name'] ] ?? self::DEFAULT ),
				'first_seen' => isset( $details[ $ability['name'] ]['first_seen'] ) ? gmdate( 'c', (int) $details[ $ability['name'] ]['first_seen'] ) : null,
			],
			$abilities
		);
	}

	/**
	 * Asks for a check on the next admin screen, after plugins change.
	 *
	 * @since 1.0.0
	 */
	public static function request_rescan(): void {
		update_option( self::RESCAN, 1, true );
	}

	/**
	 * Whether a check was requested, clearing the request.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function take_rescan(): bool {
		if ( ! get_option( self::RESCAN ) ) {
			return false;
		}

		delete_option( self::RESCAN );

		return true;
	}

	/**
	 * Records an ability first seen during a call, and returns its state.
	 *
	 * @since 1.0.0
	 *
	 * @param string $ability Ability name.
	 * @return string
	 */
	private static function note_unseen( string $ability ): string {
		// Hold names nobody registered, without storing them.
		if ( ! function_exists( 'wp_has_ability' ) || ! wp_has_ability( $ability ) ) {
			return self::NEW;
		}

		$state = self::seeded( self::context() ) && ( new Settings() )->setup_done() ? self::NEW : self::DEFAULT;
		$index = self::index();

		$index[ $ability ] = $state;

		$details = self::details();

		$details[ $ability ] = [
			'source'     => '',
			'bucket'     => Bucket::of( $ability )->value,
			'first_seen' => time(),
		];

		// Bookkeeping about what was seen, so it may run during an AI request.
		SelfProtection::own_write(
			static function () use ( $index, $details ): void {
				update_option( self::INDEX, $index, true );
				update_option( self::DETAILS, $details, false );
			}
		);

		if ( self::NEW === $state ) {
			self::announce( [ $ability ] );
		}

		return $state;
	}

	/**
	 * Where this request registers abilities: admin screens, or everything else
	 * (REST, MCP, WP-CLI), which registers what REST requests do.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	private static function context(): string {
		return is_admin() && ! wp_doing_ajax() ? 'admin' : 'rest';
	}

	/**
	 * Contexts that have had their first scan.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	private static function seeded_contexts(): array {
		$seeded = get_option( self::SEEDED, [] );

		return is_array( $seeded ) ? $seeded : [];
	}

	/**
	 * Whether a context has had its first scan.
	 *
	 * @since 1.0.0
	 *
	 * @param string $context Context.
	 * @return bool
	 */
	private static function seeded( string $context ): bool {
		return in_array( $context, self::seeded_contexts(), true );
	}

	/**
	 * Whether one bucket is riskier than another.
	 *
	 * @since 1.0.0
	 *
	 * @param string $now    Bucket now.
	 * @param string $before Bucket before.
	 * @return bool
	 */
	private static function riskier( string $now, string $before ): bool {
		return ( self::RISK[ $now ] ?? 3 ) > ( self::RISK[ $before ] ?? 3 );
	}

	/**
	 * Tells add-ons that abilities are waiting for review.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $abilities Ability names.
	 */
	private static function announce( array $abilities ): void {
		/**
		 * Fires when new abilities are found and held until a site admin reviews them.
		 * Pro's alerts hook in here.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $abilities Ability names.
		 */
		do_action( 'agent_guardrails_action_abilities_discovered', $abilities );
	}
}
