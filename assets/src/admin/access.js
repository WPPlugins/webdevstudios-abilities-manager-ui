/**
 * Shared logic for working out what someone's AI can do. Mirrors the PHP engine
 * and presets, so the screen can show access without extra requests.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * Buckets each site default allows. Matches Baseline::allows(). Guesses from a
 * name (likely_read, likely_change) are never in here.
 */
const BASELINE_ALLOWS = {
	'read-only': [ 'read' ],
	recommended: [ 'read', 'change' ],
	off: [],
};

/**
 * How strict each default is. Matches Baseline::rank().
 */
const BASELINE_RANK = { recommended: 0, 'read-only': 1, off: 2 };

/**
 * Whether a role can only read in WordPress: no permission beyond `read`.
 * Matches RolePermissions::only_reads().
 *
 * @param {Object} state Screen state.
 * @param {string} slug  Role slug.
 * @return {boolean} Only reads.
 */
export function roleOnlyReads( state, slug ) {
	return !! state.roles?.find( ( role ) => role.slug === slug )?.only_reads;
}

/**
 * Whether every one of these roles can only read in WordPress.
 *
 * @param {Object}   state Screen state.
 * @param {string[]} roles Role slugs.
 * @return {boolean} Only reads.
 */
export function onlyReads( state, roles = [] ) {
	return (
		roles.length > 0 &&
		roles.every( ( slug ) => roleOnlyReads( state, slug ) )
	);
}

/**
 * A level as it applies to one role: a role that can only read never goes
 * above Read only. Matches Settings::within_role().
 *
 * @param {Object} state Screen state.
 * @param {string} slug  Role slug.
 * @param {string} level Level key.
 * @return {string} Level key.
 */
export function withinRole( state, slug, level ) {
	return 'recommended' === level && roleOnlyReads( state, slug )
		? 'read-only'
		: level;
}

/**
 * Whether WordPress lets a role use an ability, as far as Guardrails can tell:
 * false when the ability lists the permissions it needs and the role lacks
 * one, or when its own permission check refuses the role. That check can
 * still say no for a reason Guardrails can't see, such as the post it's given.
 *
 * @param {Object} ability Ability.
 * @param {string} slug    Role slug.
 * @return {boolean} Can use it.
 */
export function roleCanUse( ability, slug ) {
	return ! Array.isArray( ability.roles ) || ability.roles.includes( slug );
}

/**
 * Why AI working for someone with these roles can't be given an action, or ''
 * when it can. An action is locked when WordPress would refuse it anyway:
 *
 * - It lists WordPress permissions none of the roles have, or its own
 *   permission check refuses every one of the roles.
 * - It deletes, and every one of the roles can only read in WordPress.
 *
 * Actions that let any signed-in person in stay unlocked. Matches
 * RolePermissions::locked_for_role().
 *
 * @param {Object}   state     Screen state.
 * @param {Object}   ability   Ability.
 * @param {string[]} roles     Role slugs.
 * @param {boolean}  forPerson Word it for one person rather than a role.
 * @return {string} Reason, or empty when it isn't locked.
 */
export function lockReason( state, ability, roles = [], forPerson = false ) {
	if ( ability.gateway || ! roles.length ) {
		return '';
	}

	if (
		Array.isArray( ability.roles ) &&
		! roles.some( ( slug ) => ability.roles.includes( slug ) )
	) {
		const needs = ( ability.required_capabilities || [] ).join( ', ' );

		return forPerson
			? sprintf(
					/* translators: %s: WordPress permission names, such as "manage_options". */
					__(
						'Locked: WordPress won’t let their role use it (needs %s).',
						'webdevstudios-abilities-manager-ui'
					),
					needs
				)
			: sprintf(
					/* translators: %s: WordPress permission names, such as "manage_options". */
					__(
						'Locked: WordPress won’t let this role use it (needs %s).',
						'webdevstudios-abilities-manager-ui'
					),
					needs
				);
	}

	if ( 'delete' === ability.bucket && onlyReads( state, roles ) ) {
		return forPerson
			? __(
					'Locked: their role can only read in WordPress, so it can’t delete.',
					'webdevstudios-abilities-manager-ui'
				)
			: __(
					'Locked: this role can only read in WordPress, so it can’t delete.',
					'webdevstudios-abilities-manager-ui'
				);
	}

	return '';
}

/**
 * The default for AI working for someone with these roles: each role's own
 * default or the site's, and the strictest when there are several. A role
 * that can only read leaves "Make changes" to the person's other roles, and
 * gives Read only when it's their only kind of role. Matches
 * Settings::baseline_for().
 *
 * @param {Object}   state Screen state.
 * @param {string[]} roles Role slugs.
 * @return {string} Default key.
 */
export function baselineFor( state, roles = [] ) {
	const own = state.role_baselines || {};

	if ( ! roles.length ) {
		return state.baseline;
	}

	const defaults = roles
		.map( ( role ) => [ role, own[ role ] || state.baseline ] )
		.filter(
			( [ role, level ] ) =>
				! ( 'recommended' === level && roleOnlyReads( state, role ) )
		)
		.map( ( [ , level ] ) => level );

	if ( ! defaults.length ) {
		return 'read-only';
	}

	return defaults.reduce( ( strictest, item ) =>
		( BASELINE_RANK[ item ] ?? 1 ) > ( BASELINE_RANK[ strictest ] ?? 1 )
			? item
			: strictest
	);
}

/**
 * Whether an ability is on for AI when no rule mentions it: gateways always
 * are, new and kept-off abilities aren't, and the site's default decides the
 * rest. Matches the engine.
 *
 * @param {Object} ability  Ability.
 * @param {string} baseline Site default for AI.
 * @return {boolean} On by default.
 */
export function allowedByDefault( ability, baseline = 'read-only' ) {
	if ( ability.gateway ) {
		return true;
	}

	if ( [ 'new', 'off' ].includes( ability.review ) ) {
		return false;
	}

	const allows =
		BASELINE_ALLOWS[ baseline ] || BASELINE_ALLOWS[ 'read-only' ];

	return allows.includes( ability.bucket );
}

/**
 * Who Guardrails lets use an ability through AI: roles (by rule or the site's
 * default) and people with a rule of their own. Roles that lack a WordPress
 * permission the ability lists, or that its own permission check refuses, are
 * left out, because WordPress refuses them whatever Guardrails allows.
 *
 * @param {Object} state   Screen state.
 * @param {Object} ability Ability.
 * @return {{roles: string[], people: string[]}} Names.
 */
export function whoCanUse( state, ability ) {
	const rules = state.rules?.[ ability.name ] || {};

	const roles = state.roles
		.filter( ( role ) => {
			if ( ! roleCanUse( ability, role.slug ) ) {
				return false;
			}

			const rule = rules.roles?.[ role.slug ];

			return rule
				? 'allow' === rule
				: allowedByDefault(
						ability,
						baselineFor( state, [ role.slug ] )
					);
		} )
		.map( ( role ) => role.name );

	const people = state.people
		.filter( ( person ) => 'allow' === rules.users?.[ person.id ] )
		.map( ( person ) => person.name );

	return { roles, people };
}

/**
 * Whether an ability belongs in the Danger Zone: it deletes, or doesn't say
 * what it does. Matches DangerZone::is_risky().
 *
 * @param {Object} ability Ability.
 * @return {boolean} Risky.
 */
export function isRisky( ability ) {
	return (
		! ability.gateway && [ 'delete', 'unknown' ].includes( ability.bucket )
	);
}

/**
 * Whether this person's AI could use an ability without a rule of their own:
 * the strictest role rule decides, or the site's default when there is none.
 *
 * @param {Object} rules    Rules by ability.
 * @param {Object} person   Person.
 * @param {Object} ability  Ability.
 * @param {string} baseline Site default for AI.
 * @return {boolean} Allowed by roles or the default.
 */
export function allowedByRoles( rules, person, ability, baseline ) {
	const fromRoles = person.roles
		.map( ( role ) => rules[ ability.name ]?.roles?.[ role ] )
		.filter( Boolean );

	if ( ! fromRoles.length ) {
		return allowedByDefault( ability, baseline );
	}

	return fromRoles.every( ( effect ) => 'allow' === effect );
}

/**
 * Whether this person's AI may use an ability, ignoring emergency stop.
 * Their own rule wins, then the strictest role rule, then the site's default.
 *
 * @param {Object} rules    Rules by ability.
 * @param {Object} person   Person.
 * @param {Object} ability  Ability.
 * @param {string} baseline Site default for AI.
 * @return {boolean} Allowed.
 */
export function isAllowed( rules, person, ability, baseline ) {
	const own = rules[ ability.name ]?.users?.[ person.id ];

	return own
		? 'allow' === own
		: allowedByRoles( rules, person, ability, baseline );
}

/**
 * Names a preset allows, matching Presets::abilities_for() without gateways.
 *
 * @param {string}        preset    Preset key.
 * @param {Array<Object>} abilities Abilities.
 * @return {Set<string>} Names.
 */
function presetNames( preset, abilities ) {
	return new Set(
		abilities
			.filter(
				( ability ) =>
					! ability.gateway &&
					( ( 'look-up' === preset && 'read' === ability.bucket ) ||
						( 'no-delete' === preset &&
							[ 'read', 'change' ].includes( ability.bucket ) ) )
			)
			.map( ( ability ) => ability.name )
	);
}

/**
 * Actions that are on beyond what a level covers, so a card that says "never
 * delete" can admit when a rule turns a delete on.
 *
 * @param {string}        level     Level key: 'off', 'read-only', or 'recommended'.
 * @param {Array<Object>} abilities Abilities.
 * @param {Function}      isOn      ( ability ) => boolean.
 * @return {{count: number, risky: number}} Extra actions, and how many are in the Danger Zone.
 */
export function beyondLevel( level, abilities, isOn ) {
	const preset = { 'read-only': 'look-up', recommended: 'no-delete' }[
		level
	];
	const inLevel = presetNames( preset, abilities );
	const extra = abilities.filter(
		( ability ) =>
			! ability.gateway &&
			! inLevel.has( ability.name ) &&
			isOn( ability )
	);

	return { count: extra.length, risky: extra.filter( isRisky ).length };
}

/**
 * Which access level someone's current rules match.
 *
 * @param {Object}        rules     Rules by ability.
 * @param {Object}        person    Person.
 * @param {Array<Object>} abilities Abilities.
 * @param {string}        baseline  Site default for AI.
 * @return {string} 'role' (no rules of their own), 'none', 'look-up', 'no-delete', or 'custom'.
 */
export function accessLevel( rules, person, abilities, baseline ) {
	// No rules of their own: they're on the site's default, whatever it covers.
	const hasOwnRules = abilities.some(
		( ability ) => rules[ ability.name ]?.users?.[ person.id ]
	);

	if ( ! hasOwnRules ) {
		return 'role';
	}

	const allowed = new Set(
		abilities
			.filter(
				( ability ) =>
					! ability.gateway &&
					isAllowed( rules, person, ability, baseline )
			)
			.map( ( ability ) => ability.name )
	);

	if ( ! allowed.size ) {
		return 'none';
	}

	const same = ( set ) =>
		set.size === allowed.size &&
		[ ...set ].every( ( n ) => allowed.has( n ) );

	if ( same( presetNames( 'look-up', abilities ) ) ) {
		return 'look-up';
	}

	if ( same( presetNames( 'no-delete', abilities ) ) ) {
		return 'no-delete';
	}

	return 'custom';
}

/**
 * Label and style for an access level chip.
 *
 * @param {string} level       Access level.
 * @param {Object} person      Person.
 * @param {number} count       Allowed actions, for custom.
 * @param {string} roleDefault Label of the default that applies, for 'role'.
 * @param {number} risky       Danger Zone actions the role turns on beyond its default, for 'role'.
 * @return {{label: string, tone: string}} Chip.
 */
export function levelChip( level, person, count, roleDefault = '', risky = 0 ) {
	if ( 'role' === level ) {
		const label = roleDefault
			? sprintf(
					/* translators: %s: The default, such as "Read only". */
					__(
						'Follows role: %s',
						'webdevstudios-abilities-manager-ui'
					),
					roleDefault
				)
			: __( 'Follows role', 'webdevstudios-abilities-manager-ui' );

		return risky > 0
			? {
					label: sprintf(
						/* translators: 1: Chip label, such as "Follows role: Read only". 2: Number of actions. */
						_n(
							'%1$s, +%2$d that deletes',
							'%1$s, +%2$d that delete',
							risky,
							'webdevstudios-abilities-manager-ui'
						),
						label,
						risky
					),
					tone: 'warning',
				}
			: { label, tone: 'muted' };
	}

	if ( 'none' === level ) {
		return {
			label: __( 'Everything off', 'webdevstudios-abilities-manager-ui' ),
			tone: person.connections > 0 ? 'warning' : 'muted',
		};
	}

	if ( 'look-up' === level ) {
		return {
			label: __( 'Read only', 'webdevstudios-abilities-manager-ui' ),
			tone: 'ok',
		};
	}

	if ( 'no-delete' === level ) {
		return {
			label: __(
				'Make changes, never delete',
				'webdevstudios-abilities-manager-ui'
			),
			tone: 'info',
		};
	}

	return {
		label: sprintf(
			/* translators: %d: Number of actions. */
			_n(
				'Custom: %d action',
				'Custom: %d actions',
				count,
				'webdevstudios-abilities-manager-ui'
			),
			count
		),
		tone: 'muted',
	};
}
