<?php
/**
 * Removes Abilities Manager UI data when the plugin is deleted.
 *
 * To keep the data, including the audit log, add this to wp-config.php:
 * define( 'AGENT_GUARDRAILS_KEEP_DATA', true );
 *
 * @package AgentGuardrails
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( defined( 'AGENT_GUARDRAILS_KEEP_DATA' ) && AGENT_GUARDRAILS_KEEP_DATA ) {
	return;
}

/**
 * Deletes plugin data for the current site.
 *
 * @since 1.0.0
 */
function agent_guardrails_uninstall_site() {
	global $wpdb;

	$options = [
		'agent_guardrails_db_version',
		'agent_guardrails_policies',
		'agent_guardrails_settings',
		'agent_guardrails_classifications',
		'agent_guardrails_ability_index',
		'agent_guardrails_abilities_seen',
		'agent_guardrails_rescan',
		'agent_guardrails_catalog_seeded',
	];

	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// The table name is built from the trusted prefix and a fixed string.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}agent_guardrails_audit_log" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

	wp_clear_scheduled_hook( 'agent_guardrails_prune_audit_log' );
	remove_role( 'agent_guardrails_agent' );
}

// User meta is shared by every site in a network, so delete it once.
delete_metadata( 'user', 0, 'agent_guardrails_agent', '', true );
delete_metadata( 'user', 0, 'agent_guardrails_created', '', true );
delete_metadata( 'user', 0, 'agent_guardrails_hide_services', '', true );
delete_metadata( 'user', 0, 'agent_guardrails_dismissed_notices', '', true );

if ( is_multisite() ) {
	$agent_guardrails_site_ids = get_sites(
		[
			'fields' => 'ids',
			'number' => 0,
		]
	);

	foreach ( $agent_guardrails_site_ids as $agent_guardrails_site_id ) {
		switch_to_blog( $agent_guardrails_site_id );
		agent_guardrails_uninstall_site();
		restore_current_blog();
	}
} else {
	agent_guardrails_uninstall_site();
}
