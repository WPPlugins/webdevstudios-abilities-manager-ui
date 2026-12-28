/**
 * Human-readable labels for values the API returns.
 */
import { __ } from '@wordpress/i18n';

export const REASONS = {
	emergency_stop: __( 'All AI paused', 'webdevstudios-abilities-manager-ui' ),
	user_rule: __( 'Their AI access', 'webdevstudios-abilities-manager-ui' ),
	role_rule: __( 'Role limit', 'webdevstudios-abilities-manager-ui' ),
	agent_default: __( 'Off by default', 'webdevstudios-abilities-manager-ui' ),
	read_default: __( 'On by default', 'webdevstudios-abilities-manager-ui' ),
	no_rule: __( 'No rule', 'webdevstudios-abilities-manager-ui' ),
	policy_unavailable: __(
		'Rules unreadable, denied',
		'webdevstudios-abilities-manager-ui'
	),
	filtered: __( 'Extension rule', 'webdevstudios-abilities-manager-ui' ),
	ability_denied: __(
		'WordPress said no',
		'webdevstudios-abilities-manager-ui'
	),
	danger_on: __(
		'Danger Zone: turned on',
		'webdevstudios-abilities-manager-ui'
	),
	danger_off: __(
		'Danger Zone: turned off',
		'webdevstudios-abilities-manager-ui'
	),
	sorted: __( 'Action type chosen', 'webdevstudios-abilities-manager-ui' ),
	baseline: __(
		'Site default changed',
		'webdevstudios-abilities-manager-ui'
	),
	unreviewed: __(
		'New, not reviewed yet',
		'webdevstudios-abilities-manager-ui'
	),
	kept_off: __( 'Kept off for AI', 'webdevstudios-abilities-manager-ui' ),
	reviewed: __( 'Reviewed', 'webdevstudios-abilities-manager-ui' ),
};

export const OUTCOMES = {
	denied: __( 'Denied', 'webdevstudios-abilities-manager-ui' ),
	allowed: __( 'Allowed', 'webdevstudios-abilities-manager-ui' ),
	succeeded: __( 'Succeeded', 'webdevstudios-abilities-manager-ui' ),
	failed: __( 'Failed', 'webdevstudios-abilities-manager-ui' ),
	changed: __( 'Permission changed', 'webdevstudios-abilities-manager-ui' ),
};

export const CHANNELS = {
	mcp: 'MCP',
	rest: 'REST',
	cli: 'WP-CLI',
	cron: 'Cron',
	admin: __( 'Admin', 'webdevstudios-abilities-manager-ui' ),
	other: __( 'Other', 'webdevstudios-abilities-manager-ui' ),
};

/**
 * Why an ability is in its bucket, when it isn't the plugin's own annotations.
 *
 * @param {Object} ability Ability from the API.
 * @return {string} Note, or empty.
 */
export function sortedNote( ability ) {
	if ( ability.conflict ) {
		return 'admin' === ability.sorted_by
			? __(
					'Its plugin says it’s safer than its name or WordPress permissions suggest, so a site admin chose how to treat it.',
					'webdevstudios-abilities-manager-ui'
				)
			: __(
					'Its plugin says it’s safer than its name or WordPress permissions suggest. Abilities Manager UI goes with the stricter one until a site admin reviews it.',
					'webdevstudios-abilities-manager-ui'
				);
	}

	if ( 'capabilities' === ability.sorted_by ) {
		return __(
			'Its plugin doesn’t say what it does, so Abilities Manager UI went by the WordPress permissions it needs. A guess never turns anything on by itself.',
			'webdevstudios-abilities-manager-ui'
		);
	}

	if ( 'name' === ability.sorted_by ) {
		return __(
			'Its plugin doesn’t say what it does, so Abilities Manager UI guessed from its name. A guess never turns anything on by itself.',
			'webdevstudios-abilities-manager-ui'
		);
	}

	if ( 'admin' === ability.sorted_by ) {
		return __(
			'Its plugin doesn’t say what it does, so a site admin chose how to treat it.',
			'webdevstudios-abilities-manager-ui'
		);
	}

	return '';
}

/**
 * Whether an ability's type is only a guess from its name or WordPress
 * permissions. No default, preset,
 * or "Set all" turns a guess on. Matches Bucket::is_guess().
 *
 * @param {Object} ability Ability from the API.
 * @return {boolean} Guessed.
 */
export const isGuess = ( ability ) =>
	[ 'likely_read', 'likely_change' ].includes( ability.bucket );

/**
 * Describes what an ability does, and whether that's a guess.
 *
 * @param {Object} ability Ability from the API.
 * @return {{key: string, label: string, note: string}} Kind.
 */
export function abilityKind( ability ) {
	const note = sortedNote( ability );

	switch ( ability.bucket ) {
		case 'read':
			return {
				key: 'readonly',
				label: __( 'Reads', 'webdevstudios-abilities-manager-ui' ),
				note,
			};
		case 'likely_read':
			return {
				key: 'readonly',
				label: __(
					'Probably reads',
					'webdevstudios-abilities-manager-ui'
				),
				note,
			};
		case 'likely_change':
			return {
				key: 'writes',
				label: __(
					'Probably changes',
					'webdevstudios-abilities-manager-ui'
				),
				note,
			};
		case 'change':
			return {
				key: 'writes',
				label: __( 'Changes', 'webdevstudios-abilities-manager-ui' ),
				note,
			};
		case 'delete':
			// Its plugin marks it destructive, but its name says it updates. Still Danger Zone.
			if ( ability.updates ) {
				return {
					key: 'updates',
					label: __(
						'Updates',
						'webdevstudios-abilities-manager-ui'
					),
					note: __(
						'Its plugin says this can overwrite what’s already there, so it’s in the Danger Zone with actions that delete.',
						'webdevstudios-abilities-manager-ui'
					),
				};
			}

			return {
				key: 'destructive',
				label: [ 'name', 'capabilities' ].includes( ability.sorted_by )
					? __(
							'Probably deletes',
							'webdevstudios-abilities-manager-ui'
						)
					: __( 'Deletes', 'webdevstudios-abilities-manager-ui' ),
				note,
			};
		default:
			return {
				key: 'unknown',
				label: __(
					'Doesn’t say, treated like delete',
					'webdevstudios-abilities-manager-ui'
				),
				note,
			};
	}
}
