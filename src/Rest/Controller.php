<?php
/**
 * REST API for the admin screen and for developers.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Rest;

use InvalidArgumentException;
use WebDevStudios\AgentGuardrails\Audit\Logger;
use WebDevStudios\AgentGuardrails\Connections;
use WebDevStudios\AgentGuardrails\Discovery\Catalog;
use WebDevStudios\AgentGuardrails\DangerZone;
use WebDevStudios\AgentGuardrails\Discovery\Inventory;
use WebDevStudios\AgentGuardrails\Plugin;
use WebDevStudios\AgentGuardrails\Policy\Baseline;
use WebDevStudios\AgentGuardrails\Policy\Classifier;
use WebDevStudios\AgentGuardrails\Policy\RolePermissions;
use WebDevStudios\AgentGuardrails\Policy\Effect;
use WebDevStudios\AgentGuardrails\Policy\PolicySet;
use WebDevStudios\AgentGuardrails\Policy\Presets;
use WP_Application_Passwords;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Routes under agent-guardrails/v1. Every route requires manage_options; the
 * REST API's cookie nonce check covers requests from the admin screen.
 *
 * @since 1.0.0
 */
final class Controller {

	/**
	 * Route namespace.
	 */
	public const NAMESPACE = 'agent-guardrails/v1';

	/**
	 * Creates the controller.
	 *
	 * @since 1.0.0
	 *
	 * @param Plugin    $plugin    Plugin services.
	 * @param Inventory $inventory Ability inventory.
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
		$can = [ $this, 'can_manage' ];

		register_rest_route(
			self::NAMESPACE,
			'/state',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_state' ],
				'permission_callback' => $can,
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/rules',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'update_rules' ],
				'permission_callback' => $can,
				'args'                => [
					'changes'        => [
						'type'     => 'array',
						'required' => true,
						'minItems' => 1,
						'maxItems' => 500,
						'items'    => [
							'type'                 => 'object',
							'additionalProperties' => false,
							'required'             => [ 'ability', 'type', 'target', 'effect' ],
							'properties'           => [
								'ability' => [ 'type' => 'string' ],
								'type'    => [
									'type' => 'string',
									'enum' => [ PolicySet::TARGET_ROLE, PolicySet::TARGET_USER ],
								],
								'target'  => [ 'type' => [ 'string', 'integer' ] ],
								'effect'  => [
									'type' => [ 'string', 'null' ],
									'enum' => [ Effect::Allow->value, Effect::Block->value, null ],
								],
							],
						],
					],
					'confirm_danger' => [
						'description' => __( 'Confirms turning on abilities that delete, or don’t say what they do.', 'webdevstudios-abilities-manager-ui' ),
						'type'        => 'boolean',
						'default'     => false,
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/reviews',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'update_reviews' ],
				'permission_callback' => $can,
				'args'                => [
					'abilities' => [
						'type'     => 'array',
						'items'    => [ 'type' => 'string' ],
						'required' => true,
						'minItems' => 1,
						'maxItems' => 1000,
					],
					'state'     => [
						'description' => __( 'default to approve the abilities, so role and person settings apply, or off to keep them blocked by adding a block to every role.', 'webdevstudios-abilities-manager-ui' ),
						'type'        => 'string',
						'enum'        => [ Catalog::DEFAULT, Catalog::OFF ],
						'required'    => true,
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/role-defaults',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'update_role_default' ],
				'permission_callback' => $can,
				'args'                => [
					'role'     => [
						'type'     => 'string',
						'required' => true,
					],
					'baseline' => [
						'description' => __( 'The role’s own default for AI. Null or left out follows the site’s default.', 'webdevstudios-abilities-manager-ui' ),
						'type'        => [ 'string', 'null' ],
						'enum'        => [ ...array_keys( Baseline::all() ), null ],
						'default'     => null,
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/setup',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'update_setup' ],
				'permission_callback' => $can,
				'args'                => [
					'baseline' => [
						'description' => __( 'What AI may do when no rule says otherwise.', 'webdevstudios-abilities-manager-ui' ),
						'type'        => 'string',
						'enum'        => array_keys( Baseline::all() ),
						'required'    => true,
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/classifications',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'update_classification' ],
				'permission_callback' => $can,
				'args'                => [
					'ability' => [
						'type'     => 'string',
						'required' => true,
					],
					'bucket'  => [
						'description' => __( 'How to treat the ability: read, change, or delete. Null or left out goes back to Abilities Manager UI’s own judgment.', 'webdevstudios-abilities-manager-ui' ),
						'type'        => [ 'string', 'null' ],
						'enum'        => [ ...Classifier::CHOICES, null ],
						'default'     => null,
					],
					'confirm' => [
						'description' => __( 'Confirms treating the ability as read only, which turns it on for AI by default.', 'webdevstudios-abilities-manager-ui' ),
						'type'        => 'boolean',
						'default'     => false,
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/settings',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'update_settings' ],
				'permission_callback' => $can,
				'args'                => [
					'emergency_stop' => [
						'type'     => 'boolean',
						'required' => true,
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/users',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'search_users' ],
				'permission_callback' => [ $this, 'can_search_users' ],
				'args'                => [
					'search' => [
						'type'      => 'string',
						'required'  => true,
						'minLength' => 1,
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/effective',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_effective' ],
				'permission_callback' => $can,
				'args'                => [
					'user_id' => [
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/log',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_log' ],
				'permission_callback' => $can,
				'args'                => [
					'user_id'   => [
						'type'    => 'integer',
						'minimum' => 0,
					],
					'ability'   => [ 'type' => 'string' ],
					'effect'    => [
						'type' => 'string',
						'enum' => [ '', 'allow', 'block', 'require_approval' ],
					],
					'outcome'   => [
						'type' => 'string',
						'enum' => [ '', 'denied', 'allowed', 'succeeded', 'failed', 'changed' ],
					],
					'before_id' => [
						'type'    => 'integer',
						'minimum' => 0,
					],
					'limit'     => [
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 200,
						'default' => 50,
					],
				],
			]
		);
	}

	/**
	 * Whether the caller may manage Guardrails: a person who can manage options, never an AI app.
	 *
	 * @since 1.0.0
	 *
	 * @return bool|WP_Error False without the capability; an error for AI apps and agents.
	 */
	public function can_manage(): bool|WP_Error {
		return $this->plugin->self_protection()->can_manage();
	}

	/**
	 * Whether the caller may search the site's users: someone who may manage Guardrails and list users.
	 *
	 * @since 1.0.0
	 *
	 * @return bool|WP_Error False without the capabilities; an error for AI apps and agents.
	 */
	public function can_search_users(): bool|WP_Error {
		$can = $this->can_manage();

		return true === $can ? current_user_can( 'list_users' ) : $can;
	}

	/**
	 * Everything the admin screen needs in one response.
	 *
	 * Discovery runs here, inside a REST request, so abilities that only register
	 * for REST are included. The screen merges in abilities seen on the admin page.
	 *
	 * @since 1.0.0
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_state(): WP_REST_Response|WP_Error {
		try {
			$rules = $this->plugin->policies()->load()->to_array()['abilities'];
		} catch ( \Throwable $error ) {
			return new WP_Error( 'agent_guardrails_policy_unavailable', __( 'The saved rules could not be read, so every ability call is being denied.', 'webdevstudios-abilities-manager-ui' ), [ 'status' => 500 ] );
		}

		$abilities = $this->inventory->abilities( true );
		Catalog::scan( $abilities );

		return new WP_REST_Response(
			[
				'abilities'      => Catalog::annotate( $abilities ),
				'last_activity'  => (object) $this->last_activity(),
				'categories'     => $this->inventory->categories(),
				'roles'          => $this->roles(),
				'agents'         => $this->agents(),
				'people'         => $this->people(),
				'rules'          => (object) $rules,
				'emergency_stop' => $this->plugin->settings()->emergency_stop(),
				'baseline'       => $this->plugin->settings()->baseline()->value,
				'setup_done'     => $this->plugin->settings()->setup_done(),
				'baselines'      => $this->baselines(),
				'role_baselines' => (object) array_map( static fn( Baseline $baseline ) => $baseline->value, $this->plugin->settings()->role_baselines() ),
				'add_user_url'   => current_user_can( 'create_users' ) ? admin_url( 'user-new.php' ) : '',
				'presets'        => $this->presets(),
				'connection'     => $this->connection(),
			]
		);
	}

	/**
	 * Applies rule changes atomically: all are validated before any is saved.
	 *
	 * Turning on a Danger Zone ability (one that deletes, or doesn't say what it
	 * does) needs confirm_danger, so the screen's confirmation can't be skipped.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_rules( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$policies = $this->plugin->policies();

		try {
			$set = $policies->load();
		} catch ( \Throwable $error ) {
			return new WP_Error( 'agent_guardrails_policy_unavailable', __( 'The saved rules could not be read.', 'webdevstudios-abilities-manager-ui' ), [ 'status' => 500 ] );
		}

		$changes = array_map(
			static fn( $change ) => [
				'ability' => (string) $change['ability'],
				'effect'  => null === $change['effect'] ? null : Effect::from( $change['effect'] ),
			],
			(array) $request['changes']
		);
		$risky   = DangerZone::needs_confirmation( $changes );

		if ( $risky && true !== $request['confirm_danger'] ) {
			return new WP_Error(
				'agent_guardrails_confirm_danger',
				__( 'Turning on actions that delete, or don’t say what they do, needs confirmation.', 'webdevstudios-abilities-manager-ui' ),
				[
					'status'    => 400,
					'abilities' => $risky,
				]
			);
		}

		foreach ( (array) $request['changes'] as $change ) {
			$target = $change['target'];

			if ( PolicySet::TARGET_ROLE === $change['type'] && ! wp_roles()->is_role( (string) $target ) ) {
				/* translators: %s: Role slug. */
				return new WP_Error( 'agent_guardrails_invalid_role', sprintf( __( 'No role named %s exists.', 'webdevstudios-abilities-manager-ui' ), (string) $target ), [ 'status' => 400 ] );
			}

			if ( PolicySet::TARGET_USER === $change['type'] ) {
				$target = (int) $target;

				if ( ! get_userdata( $target ) ) {
					return new WP_Error( 'agent_guardrails_invalid_user', __( 'That user does not exist.', 'webdevstudios-abilities-manager-ui' ), [ 'status' => 400 ] );
				}
			}

			// Don't save an allow WordPress would refuse anyway; the screens lock these switches too.
			if ( 'allow' === $change['effect'] ) {
				$locked = PolicySet::TARGET_ROLE === $change['type']
					? RolePermissions::locked_for_role( (string) $change['ability'], (string) $target )
					: RolePermissions::locked_for_user( (string) $change['ability'], get_userdata( (int) $target ) );

				if ( $locked ) {
					return new WP_Error(
						'agent_guardrails_locked',
						/* translators: %s: Ability name. */
						sprintf( __( 'WordPress won’t let them use %s, so it can’t be turned on for AI. It needs a permission they don’t have, or it deletes and they can only read.', 'webdevstudios-abilities-manager-ui' ), (string) $change['ability'] ),
						[
							'status'  => 400,
							'ability' => (string) $change['ability'],
						]
					);
				}
			}

			try {
				$set = $set->with_rule( (string) $change['ability'], $change['type'], $target, null === $change['effect'] ? null : Effect::from( $change['effect'] ) );
			} catch ( InvalidArgumentException $error ) {
				return new WP_Error( 'agent_guardrails_invalid_rule', $error->getMessage(), [ 'status' => 400 ] );
			}
		}

		$policies->save( $set );

		return new WP_REST_Response( [ 'rules' => (object) $set->to_array()['abilities'] ] );
	}

	/**
	 * Reviews abilities: approve them, so role and person settings apply, or keep
	 * them blocked by adding a block to every role. Logged.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_reviews( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$state     = (string) $request['state'];
		$abilities = array_map( 'strval', (array) $request['abilities'] );

		if ( Catalog::OFF === $state ) {
			try {
				$changed = Catalog::keep_blocked( $abilities, $this->plugin->policies() );
			} catch ( \Throwable $error ) {
				return new WP_Error( 'agent_guardrails_policy_unavailable', __( 'The saved rules could not be read.', 'webdevstudios-abilities-manager-ui' ), [ 'status' => 500 ] );
			}
		} else {
			$changed = Catalog::review( $abilities, $state );
		}

		$by = wp_get_current_user();

		foreach ( $changed as $ability ) {
			$this->plugin->logger()->record_review( $by, $ability, $state );
		}

		if ( $changed ) {
			/**
			 * Fires after a site admin reviews abilities.
			 *
			 * @since 1.0.0
			 *
			 * @param string[] $abilities Ability names that changed.
			 * @param string   $state     'default' or 'off'.
			 */
			do_action( 'agent_guardrails_action_abilities_reviewed', $changed, $state );
		}

		return new WP_REST_Response(
			[
				'review'  => (object) Catalog::index(),
				'rules'   => (object) $this->plugin->policies()->load()->to_array()['abilities'],
				'changed' => $changed,
			]
		);
	}

	/**
	 * Last log activity per ability, as ISO 8601 dates. Empty if the log can't be read.
	 *
	 * @return array<string, string>
	 */
	private function last_activity(): array {
		try {
			$rows = $this->plugin->audit_log()->last_activity();
		} catch ( \Throwable $error ) {
			return [];
		}

		return array_map( static fn( $when ) => gmdate( 'c', (int) strtotime( $when . ' UTC' ) ), $rows );
	}

	/**
	 * Sets a role's own default for AI, or makes it follow the site's again. Logged.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_role_default( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$role = (string) $request['role'];

		if ( ! wp_roles()->is_role( $role ) ) {
			/* translators: %s: Role slug. */
			return new WP_Error( 'agent_guardrails_invalid_role', sprintf( __( 'No role named %s exists.', 'webdevstudios-abilities-manager-ui' ), $role ), [ 'status' => 400 ] );
		}

		$settings = $this->plugin->settings();
		$baseline = null === $request['baseline'] ? null : Baseline::from( (string) $request['baseline'] );
		$before   = $settings->role_baselines()[ $role ] ?? null;

		if ( Baseline::Recommended === $baseline && RolePermissions::only_reads( $role ) ) {
			return new WP_Error(
				'agent_guardrails_role_only_reads',
				sprintf(
					/* translators: %s: Role name. */
					__( 'The %s role can only read in WordPress, so its AI can’t make changes. To let it use one action that changes something, turn that action on for the role.', 'webdevstudios-abilities-manager-ui' ),
					translate_user_role( wp_roles()->role_names[ $role ] ?? $role )
				),
				[ 'status' => 400 ]
			);
		}

		if ( $before !== $baseline ) {
			$settings->set_role_baseline( $role, $baseline );
			$this->plugin->logger()->record_baseline( wp_get_current_user(), ( $baseline ? $baseline->value : 'site' ) . ':' . $role );
		}

		return new WP_REST_Response(
			[
				'role_baselines' => (object) array_map( static fn( Baseline $item ) => $item->value, $settings->role_baselines() ),
			]
		);
	}

	/**
	 * Saves the site's default for AI, which finishes setup. Logged.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function update_setup( WP_REST_Request $request ): WP_REST_Response {
		$settings = $this->plugin->settings();
		$baseline = Baseline::from( (string) $request['baseline'] );
		$changed  = ! $settings->setup_done() || $settings->baseline() !== $baseline;

		$settings->set_baseline( $baseline );

		if ( $changed ) {
			$this->plugin->logger()->record_baseline( wp_get_current_user(), $baseline->value );
		}

		return new WP_REST_Response(
			[
				'baseline'   => $settings->baseline()->value,
				'setup_done' => $settings->setup_done(),
			]
		);
	}

	/**
	 * Saves a site admin's "Treat as" choice for an ability whose plugin doesn't say what it does,
	 * or says something safer than its required permissions or name suggest.
	 *
	 * Treating one as a look-up turns it on for AI by default, so that needs confirm.
	 * Every choice is logged.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_classification( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$name   = (string) $request['ability'];
		$choice = null === $request['bucket'] ? null : (string) $request['bucket'];

		if ( ! wp_has_ability( $name ) ) {
			return new WP_Error( 'agent_guardrails_invalid_ability', __( 'No ability with that name is registered.', 'webdevstudios-abilities-manager-ui' ), [ 'status' => 400 ] );
		}

		$ability = wp_get_ability( $name );

		if ( ! Classifier::can_sort( $ability ) ) {
			return new WP_Error( 'agent_guardrails_already_described', __( 'This ability’s plugin already says what it does, and nothing about it suggests otherwise, so Guardrails follows that.', 'webdevstudios-abilities-manager-ui' ), [ 'status' => 400 ] );
		}

		if ( 'read' === $choice && true !== $request['confirm'] ) {
			return new WP_Error( 'agent_guardrails_confirm_read', __( 'Treating an action as read only turns it on for AI by default, so it needs confirmation.', 'webdevstudios-abilities-manager-ui' ), [ 'status' => 400 ] );
		}

		if ( ( Classifier::choices()[ $name ] ?? null ) !== $choice ) {
			Classifier::set_choice( $name, $choice );
			$this->plugin->logger()->record_sorting( wp_get_current_user(), $name, $choice );

			/**
			 * Fires when a site admin chooses how to treat an ability that doesn't describe itself.
			 *
			 * @since 1.0.0
			 *
			 * @param string      $ability Ability name.
			 * @param string|null $choice  'read', 'change', 'delete', or null when removed.
			 */
			do_action( 'agent_guardrails_action_ability_sorted', $name, $choice );
		}

		$sorted = Classifier::classify_ability( $ability, $choice );

		return new WP_REST_Response(
			[
				'ability'   => $name,
				'bucket'    => $sorted['bucket']->value,
				'sorted_by' => $sorted['source'],
				'conflict'  => $sorted['conflict'],
			]
		);
	}

	/**
	 * Turns emergency stop on or off.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function update_settings( WP_REST_Request $request ): WP_REST_Response {
		$settings = $this->plugin->settings();
		$settings->set_emergency_stop( (bool) $request['emergency_stop'] );

		return new WP_REST_Response( [ 'emergency_stop' => $settings->emergency_stop() ] );
	}

	/**
	 * Guardrails' decision for one user's AI calls on every ability. A dry run: nothing is logged.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_effective( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$user = get_userdata( (int) $request['user_id'] );

		if ( ! $user ) {
			return new WP_Error( 'agent_guardrails_invalid_user', __( 'That user does not exist.', 'webdevstudios-abilities-manager-ui' ), [ 'status' => 404 ] );
		}

		$decisions = [];

		foreach ( wp_get_abilities() as $ability ) {
			$verdict = $this->plugin->guard()->evaluate( $ability->get_name(), $user, null, true );

			$decisions[ $ability->get_name() ] = [
				'effect' => $verdict->effect->value,
				'reason' => $verdict->reason,
				'detail' => (string) $verdict->detail,
			];
		}

		return new WP_REST_Response(
			[
				'user_id'   => $user->ID,
				'is_agent'  => $this->plugin->agents()->is_agent( $user ),
				'decisions' => (object) $decisions,
			]
		);
	}

	/**
	 * Up to 20 users matching a search, for setting up someone's AI access.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function search_users( WP_REST_Request $request ): WP_REST_Response {
		$users = get_users(
			[
				'search'         => '*' . sanitize_text_field( (string) $request['search'] ) . '*',
				'search_columns' => [ 'user_login', 'user_email', 'display_name' ],
				'number'         => 20,
				'orderby'        => 'display_name',
			]
		);

		return new WP_REST_Response(
			array_map(
				static function ( WP_User $user ) {
					$role = (string) ( $user->roles ? reset( $user->roles ) : '' );

					return [
						'id'        => $user->ID,
						'login'     => $user->user_login,
						'name'      => $user->display_name,
						'role_name' => $role ? translate_user_role( wp_roles()->role_names[ $role ] ?? $role ) : '',
					];
				},
				$users
			)
		);
	}

	/**
	 * A page of log entries, newest first, and everyone who has entries. Pass the last ID as before_id for the next page.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_log( WP_REST_Request $request ): WP_REST_Response {
		$limit = (int) $request['limit'];
		$rows  = $this->plugin->audit_log()->query(
			[
				'user_id'   => (int) $request['user_id'],
				'ability'   => (string) $request['ability'],
				'effect'    => (string) $request['effect'],
				'outcome'   => (string) $request['outcome'],
				'before_id' => (int) $request['before_id'],
			],
			$limit
		);

		$names   = [];
		$entries = [];

		foreach ( $rows as $row ) {
			$user_id = (int) $row['user_id'];

			if ( ! isset( $names[ $user_id ] ) ) {
				$user              = $user_id ? get_userdata( $user_id ) : false;
				$names[ $user_id ] = $user ? $user->display_name : '';
			}

			$entries[] = [
				'id'            => (int) $row['id'],
				'created_at'    => gmdate( 'c', (int) strtotime( $row['created_at'] . ' UTC' ) ),
				'user_id'       => $user_id,
				'user_name'     => $names[ $user_id ],
				'is_agent'      => (bool) $row['is_agent'],
				'ability'       => $row['ability'],
				'effect'        => $row['effect'],
				'reason'        => $row['reason'],
				'detail'        => $row['detail'],
				'outcome'       => $row['outcome'],
				'channel'       => $row['channel'],
				'input_summary' => $row['input_summary'],
				'target_label'  => Logger::OUTCOME_CHANGED === $row['outcome'] ? $this->target_label( (string) $row['detail'] ) : '',
			];
		}

		$users = [];

		// Everyone with entries, so the "Who" filter isn't limited to the people listed on Roles & People.
		foreach ( $this->plugin->audit_log()->user_ids() as $user_id ) {
			$user    = get_userdata( $user_id );
			$users[] = [
				'id'   => $user_id,
				'name' => $user ? $user->display_name : '',
			];
		}

		return new WP_REST_Response(
			[
				'entries'   => $entries,
				'before_id' => count( $rows ) === $limit ? (int) end( $rows )['id'] : null,
				'users'     => $users,
			]
		);
	}

	/**
	 * Who a Danger Zone change applied to, such as "Editor role" or a person's name.
	 *
	 * @since 1.0.0
	 *
	 * @param string $detail Detail stored with the change: "role:<slug>" or "user:<id>".
	 * @return string
	 */
	private function target_label( string $detail ): string {
		[ $kind, $target ] = array_pad( explode( ':', $detail, 2 ), 2, '' );

		if ( 'review' === $kind ) {
			return 'off' === $target ? __( 'kept blocked for every role', 'webdevstudios-abilities-manager-ui' ) : __( 'approved', 'webdevstudios-abilities-manager-ui' );
		}

		if ( 'baseline' === $kind ) {
			[ $target, $role ] = array_pad( explode( ':', $target, 2 ), 2, '' );
			$baseline          = Baseline::tryFrom( $target );

			if ( '' !== $role ) {
				$names = wp_roles()->role_names;
				$name  = isset( $names[ $role ] ) ? translate_user_role( $names[ $role ] ) : $role;

				return $baseline
					/* translators: 1: Role name. 2: The default, such as "Read only". */
					? sprintf( __( '%1$s role default: %2$s', 'webdevstudios-abilities-manager-ui' ), $name, $baseline->label() )
					/* translators: %s: Role name. */
					: sprintf( __( '%s role follows the site’s default', 'webdevstudios-abilities-manager-ui' ), $name );
			}

			/* translators: %s: The default, such as "Read only". */
			return sprintf( __( 'default for AI: %s', 'webdevstudios-abilities-manager-ui' ), $baseline ? $baseline->label() : $target );
		}

		if ( 'as' === $kind ) {
			$labels = [
				'read'    => __( 'treated as read only', 'webdevstudios-abilities-manager-ui' ),
				'change'  => __( 'treated as making changes', 'webdevstudios-abilities-manager-ui' ),
				'delete'  => __( 'treated like delete', 'webdevstudios-abilities-manager-ui' ),
				'default' => __( 'back to Abilities Manager UI’s own judgment', 'webdevstudios-abilities-manager-ui' ),
			];

			return $labels[ $target ] ?? $target;
		}

		if ( 'user' === $kind ) {
			$user = get_userdata( (int) $target );

			/* translators: %d: User ID. */
			return $user ? $user->display_name : sprintf( __( 'Deleted user #%d', 'webdevstudios-abilities-manager-ui' ), (int) $target );
		}

		$roles = wp_roles()->role_names;

		return sprintf(
			/* translators: %s: Role name, such as Editor. */
			__( '%s role', 'webdevstudios-abilities-manager-ui' ),
			isset( $roles[ $target ] ) ? translate_user_role( $roles[ $target ] ) : $target
		);
	}

	/**
	 * The defaults for AI, for the setup screen.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, array{key: string, label: string, description: string}>
	 */
	private function baselines(): array {
		$out = [];

		foreach ( Baseline::all() as $key => $baseline ) {
			$out[] = [ 'key' => $key ] + $baseline;
		}

		return $out;
	}

	/**
	 * Roles, with display names.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, array{slug: string, name: string, users: int, only_reads: bool}>
	 */
	private function roles(): array {
		$roles  = [];
		$counts = count_users()['avail_roles'] ?? [];

		foreach ( wp_roles()->get_names() as $slug => $name ) {
			$roles[] = [
				'slug'       => $slug,
				'name'       => translate_user_role( $name ),
				'users'      => (int) ( $counts[ $slug ] ?? 0 ),
				// No WordPress permission beyond reading, so its AI is never above Read only.
				'only_reads' => RolePermissions::only_reads( $slug ),
			];
		}

		return $roles;
	}

	/**
	 * Everyone the AI access screen lists: you, dedicated agents, people with AI
	 * access rules, and people with Application Passwords (their AI apps are
	 * blocked until set up). Others are found with the user search.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function people(): array {
		$current    = get_current_user_id();
		$configured = [];

		try {
			foreach ( $this->plugin->policies()->load()->rules() as $rule ) {
				if ( PolicySet::TARGET_USER === $rule['type'] ) {
					$configured[ (int) $rule['target'] ] = true;
				}
			}
		} catch ( \Throwable $error ) {
			unset( $error );
		}

		$with_passwords = get_users(
			[
				'meta_key'     => WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin screen only, capped.
				'meta_compare' => 'EXISTS',
				'fields'       => 'ID',
				'number'       => 200,
			]
		);

		$ids = array_unique(
			array_merge(
				[ $current ],
				array_keys( $configured ),
				$this->plugin->agents()->ids(),
				array_map( 'intval', $with_passwords )
			)
		);

		$people = [];

		foreach ( $ids as $id ) {
			$user = get_userdata( $id );

			if ( $user instanceof WP_User ) {
				$people[] = $this->describe_person( $user, isset( $configured[ $user->ID ] ), $current );
			}
		}

		// You first, then dedicated agents, then everyone else by name.
		usort(
			$people,
			static fn( $a, $b ) => [ ! $a['is_current'], ! $a['is_agent'], strtolower( $a['name'] ) ] <=> [ ! $b['is_current'], ! $b['is_agent'], strtolower( $b['name'] ) ]
		);

		return $people;
	}

	/**
	 * One person as the screen shows them.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_User $user       User.
	 * @param bool    $configured Whether they have AI access rules.
	 * @param int     $current    Current user ID.
	 * @return array<string, mixed>
	 */
	private function describe_person( WP_User $user, bool $configured, int $current ): array {
		$passwords = WP_Application_Passwords::get_user_application_passwords( $user->ID );
		$last_used = max( array_merge( [ 0 ], array_map( static fn( $item ) => (int) $item['last_used'], $passwords ) ) );
		$role      = (string) ( $user->roles ? reset( $user->roles ) : '' );
		$is_agent  = $this->plugin->agents()->is_agent( $user );
		$edit_link = (string) get_edit_user_link( $user->ID );

		return [
			'id'          => $user->ID,
			'login'       => $user->user_login,
			'name'        => $user->display_name,
			'roles'       => array_values( $user->roles ),
			'role_name'   => $role ? translate_user_role( wp_roles()->role_names[ $role ] ?? $role ) : '',
			'is_agent'    => $is_agent,
			'is_current'  => $current === $user->ID,
			'configured'  => $configured,
			'connections' => count( $passwords ),
			'last_used'   => $last_used ? gmdate( 'c', $last_used ) : null,
			'profile_url' => $edit_link ? $edit_link . '#application-passwords-section' : '',
		];
	}

	/**
	 * Presets in display order.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, array{key: string, label: string, description: string}>
	 */
	private function presets(): array {
		$presets = [];

		foreach ( Presets::all() as $key => $preset ) {
			$presets[] = [ 'key' => $key ] + $preset;
		}

		return $presets;
	}

	/**
	 * What the screen needs to explain how to connect an AI app.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, mixed>
	 */
	private function connection(): array {
		$local = 'local' === wp_get_environment_type();

		$connections = [];

		foreach ( Connections::active() as $key => $adapter ) {
			$connections[] = [
				'key'      => $key,
				'name'     => (string) $adapter['name'],
				'coverage' => (string) $adapter['coverage'],
				'summary'  => (string) $adapter['summary'],
				'advice'   => (string) $adapter['advice'],
			];
		}

		return [
			'detected'      => $connections,
			'install_url'   => current_user_can( 'install_plugins' ) ? admin_url( 'plugin-install.php?s=mcp-adapter&tab=search&type=term' ) : '',
			'app_passwords' => wp_is_application_passwords_available(),
			'mcp_adapter'   => class_exists( 'WP\MCP\Plugin' ),
			'endpoint'      => rest_url( 'mcp/mcp-adapter-default-server' ),
			'is_local'      => $local,
			'wp_path'       => $local ? untrailingslashit( ABSPATH ) : '',
		];
	}

	/**
	 * Agent users.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, array{id: int, login: string, name: string, roles: string[]}>
	 */
	private function agents(): array {
		$agents = [];

		foreach ( $this->plugin->agents()->ids() as $id ) {
			$user = get_userdata( $id );

			if ( $user instanceof WP_User ) {
				$passwords = WP_Application_Passwords::get_user_application_passwords( $user->ID );
				$last_used = max( array_merge( [ 0 ], array_map( static fn( $item ) => (int) $item['last_used'], $passwords ) ) );
				$role      = (string) ( $user->roles ? reset( $user->roles ) : '' );

				$agents[] = [
					'id'          => $user->ID,
					'login'       => $user->user_login,
					'name'        => $user->display_name,
					'roles'       => array_values( $user->roles ),
					'role_name'   => $role ? translate_user_role( wp_roles()->role_names[ $role ] ?? $role ) : '',
					'connections' => count( $passwords ),
					'last_used'   => $last_used ? gmdate( 'c', $last_used ) : null,
				];
			}
		}

		return $agents;
	}
}
