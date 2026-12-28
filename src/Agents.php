<?php
/**
 * Which users are AI agents.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails;

use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Agent users are normal WordPress users with a flag in user meta, so their
 * regular role and capability checks still apply on top of Guardrails.
 *
 * @since 1.0.0
 */
final class Agents {

	/**
	 * User meta key that marks an agent.
	 */
	public const META_KEY = 'agent_guardrails_agent';

	/**
	 * Hooks capability narrowing for agents.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_filter( 'user_has_cap', [ $this, 'remove_unfiltered_html' ], 10, 4 );
	}

	/**
	 * AI never gets unfiltered_html: neither dedicated agents nor anyone working
	 * through an AI app can publish scripts, even with a role such as Editor.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string, bool> $allcaps All capabilities of the user.
	 * @param string[]            $caps    Primitive capabilities being checked.
	 * @param array<int, mixed>   $args    Arguments to the check.
	 * @param WP_User             $user    The user.
	 * @return array<string, bool>
	 */
	public function remove_unfiltered_html( array $allcaps, array $caps, array $args, WP_User $user ): array {
		if ( ! empty( $allcaps['unfiltered_html'] ) && in_array( 'unfiltered_html', $caps, true ) && ( AiContext::is_ai_request() || $this->is_agent( $user ) ) ) {
			$allcaps['unfiltered_html'] = false;
		}

		return $allcaps;
	}

	/**
	 * Whether a user is an agent.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user User to check.
	 * @return bool
	 */
	public function is_agent( WP_User $user ): bool {
		if ( ! $user->exists() ) {
			return false;
		}

		if ( '1' === get_user_meta( $user->ID, self::META_KEY, true ) ) {
			return true;
		}

		/**
		 * Filters whether to treat a user as an agent, for agents identified some other way.
		 *
		 * This can only add agents. Flagged agents stay agents whatever the filter returns,
		 * because un-flagging one would loosen its restrictions.
		 *
		 * @since 1.0.0
		 *
		 * @param bool    $is_agent Whether the user is an agent. Always false here.
		 * @param WP_User $user     The user.
		 */
		return true === apply_filters( 'agent_guardrails_filter_is_agent', false, $user );
	}

	/**
	 * Capabilities that make an account unsuitable for an agent. An agent with these
	 * could manage users, plugins, themes, settings, or the network outside of abilities.
	 */
	private const UNSAFE_CAPS = [
		// Settings, files, and WordPress itself.
		'manage_options',
		'update_core',
		'edit_files',
		'unfiltered_upload',
		// Users.
		'create_users',
		'edit_users',
		'promote_users',
		'delete_users',
		'remove_users',
		// Plugins.
		'activate_plugins',
		'install_plugins',
		'update_plugins',
		'edit_plugins',
		'delete_plugins',
		// Themes.
		'switch_themes',
		'install_themes',
		'update_themes',
		'edit_themes',
		'delete_themes',
		// Multisite network.
		'manage_network',
		'manage_sites',
		'manage_network_users',
		'manage_network_plugins',
		'manage_network_themes',
		'manage_network_options',
		'create_sites',
		'delete_sites',
	];

	/**
	 * Whether an account may be turned into a dedicated agent: its roles and its own
	 * capabilities include none of the admin-level ones, and it is not a network
	 * administrator. Guardrails never creates the account itself.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account.
	 * @return bool
	 */
	public function can_be_agent( WP_User $user ): bool {
		if ( is_multisite() && is_super_admin( $user->ID ) ) {
			return false;
		}

		return ! array_intersect( self::UNSAFE_CAPS, array_keys( array_filter( $user->allcaps ) ) );
	}

	/**
	 * Marks a user as an agent.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 */
	public function add( int $user_id ): void {
		update_user_meta( $user_id, self::META_KEY, '1' );
	}

	/**
	 * Removes the agent flag from a user.
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id User ID.
	 */
	public function remove( int $user_id ): void {
		delete_user_meta( $user_id, self::META_KEY );
	}

	/**
	 * IDs of flagged agent users.
	 *
	 * @since 1.0.0
	 *
	 * @return int[]
	 */
	public function ids(): array {
		$ids = get_users(
			[
				'meta_key'   => self::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Small, admin-only lookup.
				'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Small, admin-only lookup.
				'fields'     => 'ID',
			]
		);

		return array_map( 'intval', $ids );
	}
}
