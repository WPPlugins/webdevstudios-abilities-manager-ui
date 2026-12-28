<?php
/**
 * Keeps AI from changing Guardrails itself.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Enforcement;

use WebDevStudios\AgentGuardrails\Agents;
use WebDevStudios\AgentGuardrails\AiContext;
use WebDevStudios\AgentGuardrails\Discovery\Catalog;
use WebDevStudios\AgentGuardrails\Policy\Classifier;
use WebDevStudios\AgentGuardrails\Policy\PolicyRepository;
use WebDevStudios\AgentGuardrails\Settings;
use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Only a person may manage Guardrails.
 *
 * An AI app can hold an administrator's access, through an Application Password
 * or an agent account. Without this, it could loosen its own rules: through
 * Guardrails' REST API, or through any ability that writes options. It could
 * also switch the plugin off, which drops every rule at once.
 *
 * Three layers:
 *
 * - is_ai_caller() is the check both REST controllers use to refuse AI.
 * - The option hooks undo any change to Guardrails' stored rules and settings
 *   made during an AI request, whichever code made it. Guardrails' own
 *   bookkeeping, such as noting a newly seen ability, goes through own_write().
 * - The active plugin hooks keep Guardrails in WordPress's lists of active
 *   plugins during an AI request, so it can't be deactivated, whether a list
 *   is rewritten or deleted. WordPress's own plugins route is refused first,
 *   so an AI app is told why.
 *
 * @since 1.0.0
 */
final class SelfProtection {

	/**
	 * Options AI may not change, and whether each is autoloaded.
	 *
	 * @var array<string, bool>
	 */
	private const OPTIONS = [
		Settings::OPTION         => true,
		PolicyRepository::OPTION => false,
		Classifier::OPTION       => true,
		Catalog::INDEX           => true,
		Catalog::DETAILS         => false,
		Catalog::SEEDED          => true,
	];

	/**
	 * Option listing the plugins active on a site.
	 *
	 * @var string
	 */
	private const ACTIVE_PLUGINS = 'active_plugins';

	/**
	 * Network option listing the plugins active on every site, keyed by plugin.
	 *
	 * @var string
	 */
	private const NETWORK_PLUGINS = 'active_sitewide_plugins';

	/**
	 * How many own_write() calls are running.
	 *
	 * @var int
	 */
	private static int $own_writes = 0;

	/**
	 * Values of options about to be deleted, so they can be put back.
	 *
	 * @var array<string, mixed>
	 */
	private array $deleting = [];

	/**
	 * Creates the guard.
	 *
	 * @since 1.0.0
	 *
	 * @param Agents $agents Agent lookup.
	 */
	public function __construct( private readonly Agents $agents ) {}

	/**
	 * Hooks the option guards.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		foreach ( array_keys( self::OPTIONS ) as $option ) {
			add_filter( "pre_update_option_{$option}", [ $this, 'keep_stored_value' ], PHP_INT_MAX, 2 );
			add_action( "add_option_{$option}", [ $this, 'undo_add' ], PHP_INT_MAX );
			add_action( "delete_option_{$option}", [ $this, 'undo_delete' ], PHP_INT_MAX );
		}

		// WordPress has no filter that stops a delete, so remember the value first.
		add_action( 'delete_option', [ $this, 'remember_before_delete' ], PHP_INT_MAX );

		// Deactivating the plugin rewrites one of these lists.
		add_filter( 'pre_update_option_' . self::ACTIVE_PLUGINS, [ $this, 'keep_active' ], PHP_INT_MAX, 3 );
		add_filter( 'pre_update_site_option_' . self::NETWORK_PLUGINS, [ $this, 'keep_active' ], PHP_INT_MAX, 3 );

		// Deleting a whole list switches the plugin off too.
		add_action( 'delete_option', [ $this, 'remember_active' ], PHP_INT_MAX );
		add_action( 'delete_option_' . self::ACTIVE_PLUGINS, [ $this, 'undo_delete_active' ], PHP_INT_MAX );
		add_action( 'pre_delete_site_option_' . self::NETWORK_PLUGINS, [ $this, 'remember_network_active' ], PHP_INT_MAX );
		add_action( 'delete_site_option_' . self::NETWORK_PLUGINS, [ $this, 'undo_delete_active' ], PHP_INT_MAX );

		// Say no on WordPress's plugins route before it tries.
		add_filter( 'rest_request_before_callbacks', [ $this, 'refuse_switching_off' ], PHP_INT_MAX, 3 );
	}

	/**
	 * Whether the current request is AI, or the current user is an agent.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function is_ai_caller(): bool {
		return AiContext::is_ai_request() || $this->agents->is_agent( wp_get_current_user() );
	}

	/**
	 * Whether the caller may use Guardrails' REST API: a person who can manage options.
	 *
	 * @since 1.0.0
	 *
	 * @return bool|WP_Error
	 */
	public function can_manage(): bool|WP_Error {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		if ( $this->is_ai_caller() ) {
			return new WP_Error(
				'agent_guardrails_ai_forbidden',
				__( 'AI apps can\'t view or change Abilities Manager UI. Sign in to WordPress to manage it.', 'webdevstudios-abilities-manager-ui' ),
				[ 'status' => 403 ]
			);
		}

		return true;
	}

	/**
	 * Refuses an AI request to deactivate or delete Guardrails through WordPress's plugins route.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed           $response Result so far: an error, a response, or null.
	 * @param mixed           $handler  Route handler. Not used.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function refuse_switching_off( mixed $response, mixed $handler, WP_REST_Request $request ): mixed {
		// WordPress matches routes whatever their letter case.
		if ( is_wp_error( $response ) || 0 !== stripos( $request->get_route(), '/wp/v2/plugins/' ) ) {
			return $response;
		}

		// WordPress adds ".php" when it cleans the parameter up.
		$plugin = (string) $request['plugin'];
		$plugin = str_ends_with( $plugin, '.php' ) ? $plugin : $plugin . '.php';

		if ( AGENT_GUARDRAILS_BASENAME !== $plugin ) {
			return $response;
		}

		$switches_off = 'DELETE' === $request->get_method() || ( 'GET' !== $request->get_method() && 'inactive' === $request['status'] );

		if ( ! $switches_off || ! $this->is_ai_caller() ) {
			return $response;
		}

		return new WP_Error(
			'agent_guardrails_ai_forbidden',
			__( 'AI apps can\'t deactivate or delete Abilities Manager UI. Sign in to WordPress to manage it.', 'webdevstudios-abilities-manager-ui' ),
			[ 'status' => 403 ]
		);
	}

	/**
	 * Runs Guardrails' own bookkeeping, which may write during an AI request.
	 *
	 * Only for writes that never loosen anything on the caller's say-so.
	 *
	 * @since 1.0.0
	 *
	 * @param callable $write The write.
	 * @return mixed What the write returned.
	 */
	public static function own_write( callable $write ): mixed {
		++self::$own_writes;

		try {
			return $write();
		} finally {
			--self::$own_writes;
		}
	}

	/**
	 * Refuses an update during an AI request by handing back the stored value.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value     The new value.
	 * @param mixed $old_value The stored value.
	 * @return mixed
	 */
	public function keep_stored_value( mixed $value, mixed $old_value ): mixed {
		return $this->blocks() ? $old_value : $value;
	}

	/**
	 * Removes an option that was added during an AI request.
	 *
	 * @since 1.0.0
	 *
	 * @param string $option Option name.
	 */
	public function undo_add( string $option ): void {
		if ( $this->blocks() ) {
			self::own_write( static fn() => delete_option( $option ) );
		}
	}

	/**
	 * Remembers a protected option's value just before it is deleted.
	 *
	 * @since 1.0.0
	 *
	 * @param string $option Option name.
	 */
	public function remember_before_delete( string $option ): void {
		if ( isset( self::OPTIONS[ $option ] ) && $this->blocks() ) {
			$this->deleting[ $option ] = get_option( $option, null );
		}
	}

	/**
	 * Puts back an option that was deleted during an AI request.
	 *
	 * @since 1.0.0
	 *
	 * @param string $option Option name.
	 */
	public function undo_delete( string $option ): void {
		if ( ! array_key_exists( $option, $this->deleting ) ) {
			return;
		}

		$value = $this->deleting[ $option ];
		unset( $this->deleting[ $option ] );

		if ( null !== $value ) {
			self::own_write( static fn() => add_option( $option, $value, '', self::OPTIONS[ $option ] ) );
		}
	}

	/**
	 * Keeps Guardrails in a list of active plugins during an AI request.
	 *
	 * Only Guardrails is put back, so the rest of the new list is saved as it is.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed  $value     The new list.
	 * @param mixed  $old_value The stored list.
	 * @param string $option    Option name.
	 * @return mixed
	 */
	public function keep_active( mixed $value, mixed $old_value, string $option ): mixed {
		// Check the lists first, so other plugins coming and going cost nothing.
		if ( ! self::lists_guardrails( $old_value, $option ) || self::lists_guardrails( $value, $option ) || ! $this->blocks() ) {
			return $value;
		}

		if ( ! is_array( $value ) ) {
			return $old_value;
		}

		if ( self::NETWORK_PLUGINS === $option ) {
			$value[ AGENT_GUARDRAILS_BASENAME ] = $old_value[ AGENT_GUARDRAILS_BASENAME ];

			return $value;
		}

		$value[] = AGENT_GUARDRAILS_BASENAME;

		// WordPress keeps this list sorted.
		sort( $value );

		return $value;
	}

	/**
	 * Remembers Guardrails' place in a site's list of active plugins just before the list is deleted.
	 *
	 * @since 1.0.0
	 *
	 * @param string $option Option name.
	 */
	public function remember_active( string $option ): void {
		if ( self::ACTIVE_PLUGINS === $option ) {
			$this->remember_listed( $option, get_option( $option ) );
		}
	}

	/**
	 * Remembers Guardrails' place in the network's list of active plugins just before the list is deleted.
	 *
	 * @since 1.0.0
	 *
	 * @param string $option Option name.
	 */
	public function remember_network_active( string $option ): void {
		$this->remember_listed( $option, get_site_option( $option ) );
	}

	/**
	 * Puts Guardrails back after a list of active plugins was deleted during an AI request.
	 *
	 * @since 1.0.0
	 *
	 * @param string $option Option name.
	 */
	public function undo_delete_active( string $option ): void {
		if ( ! isset( $this->deleting[ $option ] ) ) {
			return;
		}

		$plugins = $this->deleting[ $option ];
		unset( $this->deleting[ $option ] );

		if ( self::NETWORK_PLUGINS === $option ) {
			add_site_option( $option, $plugins );
		} else {
			add_option( $option, $plugins, '', true );
		}
	}

	/**
	 * Remembers a list holding only Guardrails, when the list about to be deleted includes it.
	 *
	 * @param string $option  Option name the list is stored under.
	 * @param mixed  $plugins The list about to be deleted.
	 */
	private function remember_listed( string $option, mixed $plugins ): void {
		if ( ! self::lists_guardrails( $plugins, $option ) || ! $this->blocks() ) {
			return;
		}

		$this->deleting[ $option ] = self::NETWORK_PLUGINS === $option
			? [ AGENT_GUARDRAILS_BASENAME => $plugins[ AGENT_GUARDRAILS_BASENAME ] ]
			: [ AGENT_GUARDRAILS_BASENAME ];
	}

	/**
	 * Whether a list of active plugins includes Guardrails.
	 *
	 * @param mixed  $plugins The list.
	 * @param string $option  Option name the list is stored under.
	 * @return bool
	 */
	private static function lists_guardrails( mixed $plugins, string $option ): bool {
		if ( ! is_array( $plugins ) ) {
			return false;
		}

		return self::NETWORK_PLUGINS === $option
			? isset( $plugins[ AGENT_GUARDRAILS_BASENAME ] )
			: in_array( AGENT_GUARDRAILS_BASENAME, $plugins, true );
	}

	/**
	 * Whether a write happening now must be refused.
	 *
	 * @return bool
	 */
	private function blocks(): bool {
		return 0 === self::$own_writes && $this->is_ai_caller();
	}
}
