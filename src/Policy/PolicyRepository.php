<?php
/**
 * Loads and saves the site's rules.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * Stores the policy set in one non-autoloaded option.
 *
 * Core caches non-autoloaded options in the object cache and clears that cache
 * on update_option(), so reads are safe on Redis and Memcached hosts. The parsed
 * set is also kept for the rest of the request, per site, and dropped whenever
 * the option changes.
 *
 * @since 1.0.0
 */
final class PolicyRepository {

	/**
	 * Option name.
	 */
	public const OPTION = 'agent_guardrails_policies';

	/**
	 * Parsed sets for this request, keyed by site ID.
	 *
	 * @var array<int, PolicySet>
	 */
	private array $loaded = [];

	/**
	 * Creates the repository and watches the option for changes from any source.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		foreach ( [ 'add_option_', 'update_option_', 'delete_option_' ] as $hook ) {
			add_action( $hook . self::OPTION, [ $this, 'forget' ] );
		}
	}

	/**
	 * Loads the rules. A missing option means no rules yet.
	 *
	 * @since 1.0.0
	 *
	 * @return PolicySet
	 * @throws PolicyUnavailable When the stored value is malformed.
	 */
	public function load(): PolicySet {
		$site = get_current_blog_id();

		if ( isset( $this->loaded[ $site ] ) ) {
			return $this->loaded[ $site ];
		}

		$stored   = get_option( self::OPTION, null );
		$policies = null === $stored ? PolicySet::empty() : PolicySet::from_array( $stored );

		$this->loaded[ $site ] = $policies;

		return $policies;
	}

	/**
	 * Saves the rules.
	 *
	 * @since 1.0.0
	 *
	 * @param PolicySet $policies Rules to save.
	 */
	public function save( PolicySet $policies ): void {
		try {
			$before = $this->load();
		} catch ( \Throwable $error ) {
			// Unreadable rules are being replaced. Compare against nothing.
			$before = PolicySet::empty();
		}

		update_option( self::OPTION, $policies->to_array(), false );
		$this->forget();

		/**
		 * Fires after the rules are saved.
		 *
		 * @since 1.0.0
		 *
		 * @param PolicySet $policies The saved rules.
		 * @param PolicySet $before   The rules before this save.
		 */
		do_action( 'agent_guardrails_action_policies_saved', $policies, $before );
	}

	/**
	 * Drops the parsed copy for the current site.
	 *
	 * @since 1.0.0
	 */
	public function forget(): void {
		unset( $this->loaded[ get_current_blog_id() ] );
	}
}
