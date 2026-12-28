<?php
/**
 * Plugin bootstrap.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails;

use WebDevStudios\AgentGuardrails\Admin\Page;
use WebDevStudios\AgentGuardrails\Audit\AuditLog;
use WebDevStudios\AgentGuardrails\Audit\Logger;
use WebDevStudios\AgentGuardrails\Audit\Pruner;
use WebDevStudios\AgentGuardrails\Discovery\Inventory;
use WebDevStudios\AgentGuardrails\Discovery\SourceTracker;
use WebDevStudios\AgentGuardrails\Enforcement\Guard;
use WebDevStudios\AgentGuardrails\Enforcement\PermissionFilter;
use WebDevStudios\AgentGuardrails\Enforcement\SelfProtection;
use WebDevStudios\AgentGuardrails\Policy\PolicyRepository;
use WebDevStudios\AgentGuardrails\Rest\Controller;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the plugin's services and wires them into WordPress.
 *
 * Enforcement services must load on every request (REST, WP-CLI, cron, front end),
 * never only inside is_admin(). Only admin screens belong behind is_admin().
 *
 * @since 1.0.0
 */
final class Plugin {

	/**
	 * Whether boot() has already run.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Rule storage.
	 *
	 * @var PolicyRepository
	 */
	private PolicyRepository $policies;

	/**
	 * Plugin settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Agent lookup.
	 *
	 * @var Agents
	 */
	private Agents $agents;

	/**
	 * Verdict source.
	 *
	 * @var Guard
	 */
	private Guard $guard;

	/**
	 * Enforcement hook.
	 *
	 * @var PermissionFilter
	 */
	private PermissionFilter $permission_filter;

	/**
	 * Keeps AI from changing Guardrails itself.
	 *
	 * @var SelfProtection
	 */
	private SelfProtection $self_protection;

	/**
	 * Audit log storage.
	 *
	 * @var AuditLog
	 */
	private AuditLog $audit_log;

	/**
	 * Audit logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Audit log pruner.
	 *
	 * @var Pruner
	 */
	private Pruner $pruner;

	/**
	 * Builds the services. Hooks are added in boot().
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->policies = new PolicyRepository();
		$this->settings = new Settings();
		$this->agents   = new Agents();
		$this->guard    = new Guard( $this->policies, $this->settings, $this->agents );

		$this->permission_filter = new PermissionFilter( $this->guard );
		$this->self_protection   = new SelfProtection( $this->agents );
		$this->audit_log         = new AuditLog();
		$this->logger            = new Logger( $this->audit_log, $this->self_protection );
		$this->pruner            = new Pruner( $this->audit_log );
	}

	/**
	 * Registers hooks. Runs on plugins_loaded.
	 *
	 * @since 1.0.0
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		// Before anything else can write: only a person may change Guardrails.
		$this->self_protection->register();

		// Activation does not run on updates, so check the schema on every load.
		Installer::maybe_upgrade();

		$this->agents->register();
		$this->permission_filter->register();
		$this->logger->register();

		// Plugins coming and going can add abilities. Check on the next admin screen,
		// including after automatic updates that run in cron.
		foreach ( [ 'activated_plugin', 'deactivated_plugin', 'upgrader_process_complete' ] as $hook ) {
			add_action( $hook, [ Discovery\Catalog::class, 'request_rescan' ] );
		}
		( new DangerZone( $this->logger ) )->register();
		$this->pruner->register();

		// Source detection inspects the call stack, so it runs only for Guardrails' own screen and API.
		$sources = new SourceTracker();

		if ( Page::is_current() || self::is_own_rest_request() ) {
			$sources->register();
		}

		$inventory = new Inventory( $sources );

		( new Controller( $this, $inventory ) )->register();
		( new Rest\AgentsController( $this, $inventory ) )->register();
		( new Admin\Branding() )->register();

		if ( is_admin() ) {
			( new Page( $inventory ) )->register();
			( new Admin\NoticeDismissal() )->register();
			( new Admin\SetupNotice( $this->settings ) )->register();
			( new Admin\ReviewNotice( $inventory ) )->register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Cli\Commands::register( $this );
		}

		/**
		 * Fires after Abilities Manager UI has loaded. Add-ons register here.
		 *
		 * @since 1.0.0
		 *
		 * @param Plugin $plugin The plugin instance.
		 */
		do_action( 'agent_guardrails_action_loaded', $this );
	}

	/**
	 * Whether this request is for Guardrails' REST API. Works before the REST server parses the route.
	 *
	 * @return bool
	 */
	private static function is_own_rest_request(): bool {
		$route = '/' . Controller::NAMESPACE . '/';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which route is requested.
		if ( isset( $_GET['rest_route'] ) && str_starts_with( sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ), $route ) ) {
			return true;
		}

		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		return str_contains( $uri, '/' . rest_get_url_prefix() . $route );
	}

	/**
	 * Whether the plugin has booted.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function is_booted(): bool {
		return $this->booted;
	}

	/**
	 * Rule storage.
	 *
	 * @since 1.0.0
	 *
	 * @return PolicyRepository
	 */
	public function policies(): PolicyRepository {
		return $this->policies;
	}

	/**
	 * Plugin settings.
	 *
	 * @since 1.0.0
	 *
	 * @return Settings
	 */
	public function settings(): Settings {
		return $this->settings;
	}

	/**
	 * Agent lookup.
	 *
	 * @since 1.0.0
	 *
	 * @return Agents
	 */
	public function agents(): Agents {
		return $this->agents;
	}

	/**
	 * Verdict source.
	 *
	 * @since 1.0.0
	 *
	 * @return Guard
	 */
	public function guard(): Guard {
		return $this->guard;
	}

	/**
	 * Enforcement hook.
	 *
	 * @since 1.0.0
	 *
	 * @return PermissionFilter
	 */
	public function permission_filter(): PermissionFilter {
		return $this->permission_filter;
	}

	/**
	 * The guard that keeps AI from changing Guardrails itself.
	 *
	 * @since 1.0.0
	 *
	 * @return SelfProtection
	 */
	public function self_protection(): SelfProtection {
		return $this->self_protection;
	}

	/**
	 * Audit log storage.
	 *
	 * @since 1.0.0
	 *
	 * @return AuditLog
	 */
	public function audit_log(): AuditLog {
		return $this->audit_log;
	}

	/**
	 * Audit logger.
	 *
	 * @since 1.0.0
	 *
	 * @return Logger
	 */
	public function logger(): Logger {
		return $this->logger;
	}

	/**
	 * Audit log pruner.
	 *
	 * @since 1.0.0
	 *
	 * @return Pruner
	 */
	public function pruner(): Pruner {
		return $this->pruner;
	}
}
