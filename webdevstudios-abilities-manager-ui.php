<?php
/**
 * Plugin Name:       WebDevStudios Abilities Manager UI
 * Plugin URI:        https://pluginize.com/plugins/webdevstudios-abilities-manager-ui/
 * Description:       Control which abilities AI apps can use on your site. Read only by default, deleting stays off until you allow it, and every ability call is logged.
 * Version:           1.0.0
 * Requires at least: 7.1
 * Requires PHP:      8.1
 * Author:            WebDevStudios
 * Author URI:        https://webdevstudios.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       webdevstudios-abilities-manager-ui
 * Domain Path:       /languages
 *
 * @package AgentGuardrails
 */

/*
 * This file must stay parseable on old PHP versions so the requirements notice
 * can show. Keep PHP 8 syntax in src/, which only loads after the checks pass.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Another copy of the plugin is already loaded.
if ( defined( 'AGENT_GUARDRAILS_VERSION' ) ) {
	return;
}

define( 'AGENT_GUARDRAILS_VERSION', '1.0.0' );
define( 'AGENT_GUARDRAILS_FILE', __FILE__ );
define( 'AGENT_GUARDRAILS_PATH', plugin_dir_path( __FILE__ ) );
define( 'AGENT_GUARDRAILS_URL', plugin_dir_url( __FILE__ ) );
define( 'AGENT_GUARDRAILS_BASENAME', plugin_basename( __FILE__ ) );
define( 'AGENT_GUARDRAILS_MIN_PHP', '8.1' );
define( 'AGENT_GUARDRAILS_MIN_WP', '7.1' );

/**
 * Lists the unmet requirements.
 *
 * WordPress already refuses to activate the plugin when the header requirements
 * fail. This covers a host that downgrades PHP or WordPress after activation.
 *
 * @since 1.0.0
 *
 * @return string[] Unmet requirement keys: 'php', 'wp'.
 */
function agent_guardrails_unmet_requirements() {
	global $wp_version;

	$unmet = [];

	if ( version_compare( PHP_VERSION, AGENT_GUARDRAILS_MIN_PHP, '<' ) ) {
		$unmet[] = 'php';
	}

	if ( ! function_exists( 'wp_get_abilities' ) || version_compare( $wp_version, AGENT_GUARDRAILS_MIN_WP, '<' ) ) {
		$unmet[] = 'wp';
	}

	return $unmet;
}

/**
 * Explains why the plugin is not running and how to fix it.
 *
 * The notice goes away on its own once the requirements are met.
 *
 * @since 1.0.0
 */
function agent_guardrails_requirements_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	$messages = [];

	foreach ( agent_guardrails_unmet_requirements() as $requirement ) {
		if ( 'php' === $requirement ) {
			$messages[] = sprintf(
				/* translators: 1: Required PHP version. 2: Current PHP version. */
				__( 'Abilities Manager UI needs PHP %1$s or newer. This site runs PHP %2$s. Ask your host to upgrade PHP.', 'webdevstudios-abilities-manager-ui' ),
				AGENT_GUARDRAILS_MIN_PHP,
				PHP_VERSION
			);
		}

		if ( 'wp' === $requirement ) {
			$messages[] = sprintf(
				/* translators: %s: Required WordPress version. */
				__( 'Abilities Manager UI needs WordPress %s or newer. Update WordPress to turn it on.', 'webdevstudios-abilities-manager-ui' ),
				AGENT_GUARDRAILS_MIN_WP
			);
		}
	}

	foreach ( $messages as $message ) {
		printf(
			'<div class="notice notice-error"><p>%1$s %2$s</p></div>',
			esc_html( $message ),
			esc_html__( 'Until then, agent permissions are not being enforced.', 'webdevstudios-abilities-manager-ui' )
		);
	}
}

if ( agent_guardrails_unmet_requirements() ) {
	add_action( 'admin_notices', 'agent_guardrails_requirements_notice' );
	return;
}

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'WebDevStudios\\AgentGuardrails\\';

		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$relative = str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) );
		$file     = AGENT_GUARDRAILS_PATH . 'src/' . $relative . '.php';

		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

/**
 * Returns the plugin instance. Add-ons use this to reach plugin services.
 *
 * @since 1.0.0
 *
 * @return WebDevStudios\AgentGuardrails\Plugin
 */
function agent_guardrails() {
	static $plugin = null;

	if ( null === $plugin ) {
		$plugin = new WebDevStudios\AgentGuardrails\Plugin();
	}

	return $plugin;
}

register_activation_hook( AGENT_GUARDRAILS_FILE, [ WebDevStudios\AgentGuardrails\Installer::class, 'activate' ] );
register_deactivation_hook( AGENT_GUARDRAILS_FILE, [ WebDevStudios\AgentGuardrails\Installer::class, 'deactivate' ] );

add_action( 'plugins_loaded', [ agent_guardrails(), 'boot' ] );

// Development-only test abilities. The dev/ folder is not included in release builds.
if ( defined( 'AGENT_GUARDRAILS_LOAD_SAMPLES' ) && AGENT_GUARDRAILS_LOAD_SAMPLES && is_readable( AGENT_GUARDRAILS_PATH . 'dev/sample-abilities.php' ) ) {
	require_once AGENT_GUARDRAILS_PATH . 'dev/sample-abilities.php';
}
