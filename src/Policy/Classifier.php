<?php
/**
 * Works out an ability's bucket from everything Guardrails knows about it.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Policy;

use WP_Ability;

defined( 'ABSPATH' ) || exit;

/**
 * Sorts abilities into buckets. Three signals say what an ability does, and the
 * strictest one wins:
 *
 * - The WordPress permissions it requires (`required_capabilities`, WordPress
 *   7.2+), when one of them clearly means deleting or changing things.
 * - Its name: a delete word anywhere, then a change word, then a look-up word.
 * - The plugin's own annotations (readonly, destructive).
 *
 * Permissions and the name are guesses: on their own they give Delete,
 * LikelyChange, or LikelyRead, and no default or preset turns a guess on.
 * Annotations only decide when no guess is stricter. When a guess is stricter
 * than the annotations, they conflict: the guess wins and a site admin can
 * review it with "Treat as". A site admin's "Treat as" choice decides for
 * abilities whose annotations don't say, and for conflicts. With nothing to go
 * on, an ability is Unknown and handled like Delete.
 *
 * @since 1.0.0
 */
final class Classifier {

	/**
	 * Option holding admins' "Treat as" choices, keyed by ability name.
	 */
	public const OPTION = 'agent_guardrails_classifications';

	/**
	 * Where a bucket came from: the plugin's annotations.
	 */
	public const SOURCE_ANNOTATIONS = 'annotations';

	/**
	 * Where a bucket came from: a site admin's choice.
	 */
	public const SOURCE_ADMIN = 'admin';

	/**
	 * Where a bucket came from: a guess from the name.
	 */
	public const SOURCE_NAME = 'name';

	/**
	 * Where a bucket came from: a guess from the WordPress permissions it requires.
	 */
	public const SOURCE_CAPABILITIES = 'capabilities';

	/**
	 * Where a bucket came from: nothing; it's Unknown.
	 */
	public const SOURCE_NONE = 'none';

	/**
	 * Required permissions that mean an ability deletes. Prefixes end in "_".
	 */
	private const DELETE_CAPABILITIES = [
		'delete_',
		'remove_users',
	];

	/**
	 * Required permissions that mean an ability changes things. Prefixes end in "_".
	 *
	 * Permissions that also let people look at things are left out on purpose,
	 * because requiring them says nothing about whether an ability writes:
	 * edit_posts (needed to see drafts), upload_files (the media library),
	 * manage_options (reading settings), activate_plugins (the plugin list),
	 * update_* (update checks), moderate_comments, and plugin-wide ones such as
	 * manage_woocommerce.
	 */
	private const CHANGE_CAPABILITIES = [
		'publish_',
		'install_plugins',
		'install_themes',
		'create_users',
		'promote_users',
		'edit_users',
		'edit_plugins',
		'edit_themes',
		'edit_files',
		'switch_themes',
		'unfiltered_html',
		'unfiltered_upload',
		'import',
	];

	/**
	 * Name words that delete, overwrite, or reach far enough to treat like deleting.
	 * One anywhere in the name is enough.
	 */
	private const DELETE_WORDS = [
		'delete',
		'remove',
		'trash',
		'destroy',
		'purge',
		'empty',
		'erase',
		'wipe',
		'clear',
		'reset',
		'replace',
		'overwrite',
		'truncate',
		'drop',
		'cancel',
		'refund',
		'revoke',
		'deactivate',
		'uninstall',
		'install',
		'activate',
		'execute',
		'exec',
		'run',
		'eval',
		'sql',
		'import',
	];

	/**
	 * Name words that create or change things.
	 */
	private const CHANGE_WORDS = [
		'create',
		'add',
		'insert',
		'new',
		'duplicate',
		'clone',
		'copy',
		'upload',
		'update',
		'edit',
		'set',
		'save',
		'publish',
		'unpublish',
		'schedule',
		'assign',
		'unassign',
		'move',
		'rename',
		'toggle',
		'enable',
		'disable',
		'approve',
		'unapprove',
		'moderate',
		'reply',
		'send',
		'generate',
		'modify',
		'change',
		'attach',
		'detach',
		'link',
		'unlink',
		'sort',
		'reorder',
		'register',
		'write',
		'submit',
		'translate',
	];

	/**
	 * Name words that look things up.
	 */
	private const READ_WORDS = [
		'get',
		'list',
		'search',
		'find',
		'read',
		'fetch',
		'count',
		'check',
		'view',
		'show',
		'describe',
		'discover',
		'lookup',
		'analyze',
		'analyse',
		'preview',
		'retrieve',
		'inspect',
		'validate',
		'export',
		'stats',
		'info',
		'status',
		'score',
	];

	/**
	 * Admin choices that are allowed. Unknown isn't a choice; removing the choice gets it back.
	 */
	public const CHOICES = [ 'read', 'change', 'delete' ];

	/**
	 * Sorts an ability: the strictest of its required permissions, its name, and
	 * its annotations. See the class description.
	 *
	 * @since 1.0.0
	 *
	 * @param string      $name         Ability name.
	 * @param bool|null   $read_only    The readonly annotation, or null when missing.
	 * @param bool|null   $destructive  The destructive annotation, or null when missing.
	 * @param string|null $choice       A site admin's "Treat as" choice, if any.
	 * @param string[]    $capabilities WordPress permissions the ability requires.
	 * @return array{bucket: Bucket, source: string, conflict: bool} Conflict is true
	 *     when the annotations say something safer than its permissions or name.
	 */
	public static function classify( string $name, ?bool $read_only, ?bool $destructive, ?string $choice = null, array $capabilities = [] ): array {
		$annotated = Bucket::from_annotations( $read_only, $destructive );
		$guess     = self::guess( $name, $capabilities, $read_only );
		$chosen    = null !== $choice && in_array( $choice, self::CHOICES, true ) ? Bucket::from( $choice ) : null;

		if ( Bucket::Unknown !== $annotated ) {
			if ( self::rank( $guess['bucket'] ) <= self::rank( $annotated ) ) {
				return [
					'bucket'   => $annotated,
					'source'   => self::SOURCE_ANNOTATIONS,
					'conflict' => false,
				];
			}

			// The annotations say it's safer than its permissions or name do: trust the stricter one, unless an admin reviewed it.
			return $chosen
				? [
					'bucket'   => $chosen,
					'source'   => self::SOURCE_ADMIN,
					'conflict' => true,
				]
				: $guess + [ 'conflict' => true ];
		}

		if ( $chosen ) {
			return [
				'bucket'   => $chosen,
				'source'   => self::SOURCE_ADMIN,
				'conflict' => false,
			];
		}

		return $guess + [ 'conflict' => false ];
	}

	/**
	 * Sorts a registered ability, reading its annotations and required permissions.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Ability  $ability Ability.
	 * @param string|null $choice  A site admin's "Treat as" choice, if any.
	 * @return array{bucket: Bucket, source: string, conflict: bool}
	 */
	public static function classify_ability( WP_Ability $ability, ?string $choice = null ): array {
		$annotations = (array) $ability->get_meta_item( 'annotations', [] );

		return self::classify(
			$ability->get_name(),
			self::flag( $annotations['readonly'] ?? null ),
			self::flag( $annotations['destructive'] ?? null ),
			$choice,
			self::required_capabilities( $ability )
		);
	}

	/**
	 * The WordPress permissions an ability requires for every call, when it says
	 * (WordPress 7.2+). Empty on older WordPress or when it doesn't say.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Ability $ability Ability.
	 * @return string[]
	 */
	public static function required_capabilities( WP_Ability $ability ): array {
		if ( ! method_exists( $ability, 'get_required_capabilities' ) ) {
			return [];
		}

		return array_values( array_filter( (array) $ability->get_required_capabilities(), 'is_string' ) );
	}

	/**
	 * Whether a site admin may choose "Treat as" for an ability: its annotations
	 * don't say what it does, or they conflict with a stricter guess.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Ability $ability Ability.
	 * @return bool
	 */
	public static function can_sort( WP_Ability $ability ): bool {
		$annotations = (array) $ability->get_meta_item( 'annotations', [] );

		if ( Bucket::Unknown === Bucket::from_annotations( self::flag( $annotations['readonly'] ?? null ), self::flag( $annotations['destructive'] ?? null ) ) ) {
			return true;
		}

		return self::classify_ability( $ability )['conflict'];
	}

	/**
	 * Guesses a bucket from an ability's required permissions, strictest first:
	 * a permission that deletes gives Delete, one that changes things gives
	 * LikelyChange. Anything else says nothing, so Unknown.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $capabilities Required permissions.
	 * @return Bucket
	 */
	public static function from_capabilities( array $capabilities ): Bucket {
		$matches = static function ( string $capability, array $known ): bool {
			foreach ( $known as $item ) {
				if ( str_ends_with( $item, '_' ) ? str_starts_with( $capability, $item ) : $capability === $item ) {
					return true;
				}
			}

			return false;
		};

		$capabilities = array_map( 'strtolower', $capabilities );

		foreach ( $capabilities as $capability ) {
			if ( $matches( $capability, self::DELETE_CAPABILITIES ) ) {
				return Bucket::Delete;
			}
		}

		foreach ( $capabilities as $capability ) {
			if ( $matches( $capability, self::CHANGE_CAPABILITIES ) ) {
				return Bucket::LikelyChange;
			}
		}

		return Bucket::Unknown;
	}

	/**
	 * The strictest guess from required permissions and the name. Permissions
	 * come first, so they're named as the source when both agree.
	 *
	 * @param string    $name         Ability name.
	 * @param string[]  $capabilities Required permissions.
	 * @param bool|null $read_only    The readonly annotation, or null when missing.
	 * @return array{bucket: Bucket, source: string}
	 */
	private static function guess( string $name, array $capabilities, ?bool $read_only ): array {
		$from_name = self::from_name( $name );

		// The plugin says it changes things, so a name that sounds like a look-up can't be trusted.
		if ( Bucket::LikelyRead === $from_name && false === $read_only ) {
			$from_name = Bucket::Unknown;
		}

		$guess = [
			'bucket' => self::from_capabilities( $capabilities ),
			'source' => self::SOURCE_CAPABILITIES,
		];

		if ( self::rank( $from_name ) > self::rank( $guess['bucket'] ) ) {
			$guess = [
				'bucket' => $from_name,
				'source' => self::SOURCE_NAME,
			];
		}

		if ( Bucket::Unknown === $guess['bucket'] ) {
			$guess['source'] = self::SOURCE_NONE;
		}

		return $guess;
	}

	/**
	 * How strict a signal is, for picking the strictest. Unknown says nothing, so 0.
	 *
	 * @param Bucket $bucket Bucket.
	 * @return int
	 */
	private static function rank( Bucket $bucket ): int {
		return match ( $bucket ) {
			Bucket::Unknown                      => 0,
			Bucket::Read, Bucket::LikelyRead     => 1,
			Bucket::Change, Bucket::LikelyChange => 2,
			Bucket::Delete                       => 3,
		};
	}

	/**
	 * An annotation value as a bool, or null when it's missing.
	 *
	 * @param mixed $value Annotation value.
	 * @return bool|null
	 */
	private static function flag( mixed $value ): ?bool {
		return null === $value ? null : (bool) $value;
	}

	/**
	 * Guesses a bucket from an ability's name, strictest match first.
	 *
	 * Only the part after the namespace counts, so "ewpa/delete-post" is judged by
	 * "delete-post". A delete word anywhere wins; then any change word, which
	 * only ever gives LikelyChange; then a look-up word, which only ever gives
	 * LikelyRead.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Ability name.
	 * @return Bucket
	 */
	public static function from_name( string $name ): Bucket {
		$words = self::words( $name );

		if ( array_intersect( $words, self::DELETE_WORDS ) ) {
			return Bucket::Delete;
		}

		if ( array_intersect( $words, self::CHANGE_WORDS ) ) {
			return Bucket::LikelyChange;
		}

		if ( array_intersect( $words, self::READ_WORDS ) ) {
			return Bucket::LikelyRead;
		}

		return Bucket::Unknown;
	}

	/**
	 * Whether a Danger Zone ability updates things rather than deleting them.
	 *
	 * The destructive annotation means an ability may overwrite or remove what's
	 * there, so plugins mark updates destructive too: "Update FSE Template", for
	 * example. Those stay in the Danger Zone, and this only changes how they're
	 * labeled. It needs the plugin's own destructive annotation and a name that
	 * says it creates or changes something, with no delete word in it.
	 *
	 * @since 1.0.0
	 *
	 * @param string    $name        Ability name.
	 * @param bool|null $read_only   The readonly annotation, or null when missing.
	 * @param bool|null $destructive The destructive annotation, or null when missing.
	 * @return bool
	 */
	public static function is_update( string $name, ?bool $read_only, ?bool $destructive ): bool {
		if ( Bucket::Delete !== Bucket::from_annotations( $read_only, $destructive ) ) {
			return false;
		}

		$words = self::words( $name );

		return ! array_intersect( $words, self::DELETE_WORDS ) && (bool) array_intersect( $words, self::CHANGE_WORDS );
	}

	/**
	 * The lowercase words of an ability's name, after its namespace.
	 *
	 * @param string $name Ability name.
	 * @return string[]
	 */
	private static function words( string $name ): array {
		$slash = strrpos( $name, '/' );

		return preg_split( '/[^a-z0-9]+/', strtolower( false === $slash ? $name : substr( $name, $slash + 1 ) ), -1, PREG_SPLIT_NO_EMPTY );
	}

	/**
	 * Admins' "Treat as" choices.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string> Choices keyed by ability name.
	 */
	public static function choices(): array {
		$choices = get_option( self::OPTION, [] );

		return is_array( $choices ) ? array_filter( $choices, static fn( $choice ) => in_array( $choice, self::CHOICES, true ) ) : [];
	}

	/**
	 * Saves or removes an admin's "Treat as" choice.
	 *
	 * @since 1.0.0
	 *
	 * @param string      $ability Ability name.
	 * @param string|null $choice  'read', 'change', 'delete', or null to remove.
	 */
	public static function set_choice( string $ability, ?string $choice ): void {
		$choices = self::choices();

		if ( null === $choice ) {
			unset( $choices[ $ability ] );
		} else {
			$choices[ $ability ] = $choice;
		}

		update_option( self::OPTION, $choices, true );
	}
}
