<?php
/**
 * REST routes for setting up, disconnecting, and removing agents.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Rest;

use WebDevStudios\AgentGuardrails\Agents;
use WebDevStudios\AgentGuardrails\Discovery\Inventory;
use WebDevStudios\AgentGuardrails\Plugin;
use WebDevStudios\AgentGuardrails\Policy\Effect;
use WebDevStudios\AgentGuardrails\Policy\PolicySet;
use WebDevStudios\AgentGuardrails\Policy\Presets;
use WebDevStudios\AgentGuardrails\Policy\RolePermissions;
use WP_Application_Passwords;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Routes for setting up AI access: for a person's own account (the rules cover only
 * their AI apps) or for an existing account marked as a dedicated agent. Guardrails never
 * creates or deletes users or Application Passwords. Every route requires manage_options.
 *
 * @since 1.0.0
 */
final class AgentsController {

	/**
	 * Creates the controller.
	 *
	 * @since 1.0.0
	 *
	 * @param Plugin    $plugin    Plugin services.
	 * @param Inventory $inventory Ability inventory, for presets.
	 */
	public function __construct(
		private readonly Plugin $plugin,
		private readonly Inventory $inventory
	) {}

	/**
	 * Hooks route registration.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'routes' ] );
	}

	/**
	 * Registers the routes.
	 *
	 * @since 1.0.0
	 */
	public function routes(): void {
		$can    = [ $this->plugin->self_protection(), 'can_manage' ];
		$preset = [
			'type' => 'string',
			'enum' => array_keys( Presets::all() ),
		];

		register_rest_route(
			Controller::NAMESPACE,
			'/agents',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'create' ],
				'permission_callback' => $can,
				'args'                => [
					'user'   => [
						'type'     => 'string',
						'required' => true,
					],
					'agent'  => [
						'type'    => 'boolean',
						'default' => false,
					],
					'preset' => $preset + [ 'default' => Presets::LOOK_UP ],
				],
			]
		);

		register_rest_route(
			Controller::NAMESPACE,
			'/agents/(?P<id>\d+)',
			[
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'delete' ],
				'permission_callback' => $can,
			]
		);

		register_rest_route(
			Controller::NAMESPACE,
			'/agents/(?P<id>\d+)/preset',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'apply_preset' ],
				'permission_callback' => $can,
				'args'                => [ 'preset' => $preset + [ 'required' => true ] ],
			]
		);

		register_rest_route(
			Controller::NAMESPACE,
			'/agents/(?P<id>\d+)/connections',
			[
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => [ $this, 'disconnect' ],
				'permission_callback' => $can,
			]
		);
	}

	/**
	 * Sets up AI access for an existing user, then applies a preset. The account is
	 * never created here: a dedicated agent is an existing account marked as one.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$user = $this->find_user( (string) $request['user'] );

		if ( ! $user ) {
			return new WP_Error( 'agent_guardrails_invalid_user', __( 'No user has that username, email, or ID.', 'webdevstudios-abilities-manager-ui' ), [ 'status' => 400 ] );
		}

		// A person keeps their account as is; the rules cover only their AI apps.
		// A dedicated agent is marked, so everything the account does counts as AI.
		if ( $request['agent'] ) {
			$marked = $this->mark_agent( $user );

			if ( is_wp_error( $marked ) ) {
				return $marked;
			}
		}

		$this->set_preset( $user->ID, (string) $request['preset'] );

		return new WP_REST_Response( [ 'id' => $user->ID ], 201 );
	}

	/**
	 * Marks an existing account as a dedicated agent.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The account.
	 * @return true|WP_Error
	 */
	private function mark_agent( WP_User $user ): bool|WP_Error {
		// Your own account stays a person's: as an agent it could no longer open this screen.
		if ( get_current_user_id() === $user->ID ) {
			return new WP_Error( 'agent_guardrails_agent_self', __( 'Your own account can’t be an agent account. Choose an account used only by an AI app.', 'webdevstudios-abilities-manager-ui' ), [ 'status' => 400 ] );
		}

		// Marking changes how the account is treated everywhere, so it needs the right to edit that user.
		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			return $this->cannot_edit_user();
		}

		if ( ! $this->plugin->agents()->can_be_agent( $user ) ) {
			return new WP_Error( 'agent_guardrails_unsafe_account', __( 'An account that can manage users, plugins, themes, or settings can’t be an agent account. Choose one with a lower role.', 'webdevstudios-abilities-manager-ui' ), [ 'status' => 400 ] );
		}

		$this->plugin->agents()->add( $user->ID );

		return true;
	}

	/**
	 * The error for someone who may not edit the user.
	 *
	 * @since 1.0.0
	 *
	 * @return WP_Error
	 */
	private function cannot_edit_user(): WP_Error {
		return new WP_Error( 'agent_guardrails_cannot_edit_user', __( 'You are not allowed to edit this user.', 'webdevstudios-abilities-manager-ui' ), [ 'status' => 403 ] );
	}

	/**
	 * Removes a person's or agent's AI access rules. The account itself always stays.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$user = $this->person( $request );

		if ( is_wp_error( $user ) ) {
			return $user;
		}

		$agents   = $this->plugin->agents();
		$is_agent = '1' === get_user_meta( $user->ID, Agents::META_KEY, true );

		// Un-marking an agent loosens how the account is treated, so it needs the right to edit that user.
		if ( $is_agent && ! current_user_can( 'edit_user', $user->ID ) ) {
			return $this->cannot_edit_user();
		}

		$policies = $this->plugin->policies();
		$policies->save( $policies->load()->without_target( PolicySet::TARGET_USER, $user->ID ) );

		// A person only loses their AI access rules, so their AI apps are blocked again by default.
		// A dedicated agent also stops being one; the WordPress account is kept either way.
		if ( $is_agent ) {
			$agents->remove( $user->ID );
		}

		return new WP_REST_Response( [ 'was_agent' => $is_agent ] );
	}

	/**
	 * Replaces an agent's rules with a preset.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function apply_preset( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$user = $this->person( $request );

		if ( is_wp_error( $user ) ) {
			return $user;
		}

		$roles = array_values( (array) $user->roles );

		// "Make changes, never delete" can't apply when every one of their roles can only read.
		if ( Presets::NO_DELETE === (string) $request['preset'] && $roles && ! array_filter( $roles, static fn( $role ) => ! RolePermissions::only_reads( (string) $role ) ) ) {
			return new WP_Error(
				'agent_guardrails_role_only_reads',
				sprintf(
					/* translators: %s: Person's name. */
					__( '%s’s role can only read in WordPress, so their AI can’t make changes. To let them use one action that changes something, turn that action on for them.', 'webdevstudios-abilities-manager-ui' ),
					$user->display_name
				),
				[ 'status' => 400 ]
			);
		}

		$allowed = $this->set_preset( $user->ID, (string) $request['preset'] );

		return new WP_REST_Response( [ 'allowed' => $allowed ] );
	}

	/**
	 * Revokes every Application Password the agent has. Creating one is left to
	 * WordPress's own Application Passwords screen.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function disconnect( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$user = $this->agent( $request );

		if ( is_wp_error( $user ) ) {
			return $user;
		}

		// The same check WordPress makes before it revokes someone's Application Passwords.
		if ( ! current_user_can( 'delete_app_passwords', $user->ID ) ) {
			return $this->cannot_manage_passwords();
		}

		$revoked = WP_Application_Passwords::delete_all_application_passwords( $user->ID );

		return new WP_REST_Response( [ 'revoked' => is_wp_error( $revoked ) ? 0 : (int) $revoked ] );
	}

	/**
	 * The error for someone who may not manage the user's Application Passwords.
	 *
	 * @since 1.0.0
	 *
	 * @return WP_Error
	 */
	private function cannot_manage_passwords(): WP_Error {
		return new WP_Error( 'agent_guardrails_cannot_manage_passwords', __( 'You are not allowed to manage Application Passwords for this user.', 'webdevstudios-abilities-manager-ui' ), [ 'status' => 403 ] );
	}

	/**
	 * Replaces a user's rules with the preset's allows and blocks.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $user_id User ID.
	 * @param string $preset  Preset key.
	 * @return int Number of abilities allowed.
	 */
	private function set_preset( int $user_id, string $preset ): int {
		$policies  = $this->plugin->policies();
		$set       = $policies->load()->without_target( PolicySet::TARGET_USER, $user_id );
		$abilities = $this->inventory->abilities();
		$allowed   = Presets::abilities_for( $preset, $abilities );

		foreach ( $allowed as $ability ) {
			$set = $set->with_rule( $ability, PolicySet::TARGET_USER, $user_id, Effect::Allow );
		}

		$user  = get_userdata( $user_id );
		$roles = $user ? array_values( (array) $user->roles ) : [];
		$base  = $this->plugin->settings()->baseline_for( $roles );

		foreach ( Presets::blocks_for( $preset, $abilities, $base, $set, $roles ) as $ability ) {
			$set = $set->with_rule( $ability, PolicySet::TARGET_USER, $user_id, Effect::Block );
		}

		$policies->save( $set );

		return count( $allowed );
	}

	/**
	 * The user named by the route's ID.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_User|WP_Error
	 */
	private function person( WP_REST_Request $request ): WP_User|WP_Error {
		$user = get_userdata( (int) $request['id'] );

		if ( ! $user || ! $this->on_this_site( $user ) ) {
			return new WP_Error( 'agent_guardrails_invalid_user', __( 'That user does not exist.', 'webdevstudios-abilities-manager-ui' ), [ 'status' => 404 ] );
		}

		return $user;
	}

	/**
	 * The dedicated agent named by the route's ID.
	 *
	 * Application Passwords belong to the person they sign in as, so Guardrails only
	 * revokes them for dedicated agents. People manage their own from their profile.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_User|WP_Error
	 */
	private function agent( WP_REST_Request $request ): WP_User|WP_Error {
		$user = get_userdata( (int) $request['id'] );

		if ( ! $user || ! $this->on_this_site( $user ) ) {
			return new WP_Error( 'agent_guardrails_invalid_user', __( 'That user does not exist.', 'webdevstudios-abilities-manager-ui' ), [ 'status' => 404 ] );
		}

		if ( ! $this->plugin->agents()->is_agent( $user ) ) {
			return new WP_Error( 'agent_guardrails_not_agent', __( 'People manage their own Application Passwords from their profile.', 'webdevstudios-abilities-manager-ui' ), [ 'status' => 403 ] );
		}

		return $user;
	}

	/**
	 * Finds a user by ID, login, or email.
	 *
	 * @since 1.0.0
	 *
	 * @param string $identifier ID, login, or email.
	 * @return WP_User|null
	 */
	private function find_user( string $identifier ): ?WP_User {
		$identifier = trim( $identifier );

		if ( ctype_digit( $identifier ) ) {
			$user = get_userdata( (int) $identifier );
		} elseif ( is_email( $identifier ) ) {
			$user = get_user_by( 'email', $identifier );
		} else {
			$user = get_user_by( 'login', $identifier );
		}

		return $user instanceof WP_User && $this->on_this_site( $user ) ? $user : null;
	}

	/**
	 * Whether the user belongs to this site. On multisite, user accounts and the agent flag
	 * are shared by the whole network, so another site's users are treated as not existing here.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user The user.
	 * @return bool Always true on a single site, and for your own account.
	 */
	private function on_this_site( WP_User $user ): bool {
		return ! is_multisite() || get_current_user_id() === $user->ID || is_user_member_of_blog( $user->ID );
	}
}
