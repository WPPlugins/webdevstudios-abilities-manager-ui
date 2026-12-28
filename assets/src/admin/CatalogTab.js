/**
 * Every ability registered on the site, grouped by plugin: what each does and
 * who AI can use it for. Informational: who can use an ability is set on roles
 * and people. The only actions here are approving new abilities and saying
 * what an ability does when its plugin doesn't.
 */
import {
	Button,
	Dropdown,
	SearchControl,
	SelectControl,
} from '@wordpress/components';
import { dateI18n, getSettings } from '@wordpress/date';
import { useMemo, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import TreatAs from './TreatAs';
import {
	allowedByDefault,
	baselineFor,
	isRisky,
	roleCanUse,
	whoCanUse,
} from './access';
import { saveReviews } from './api';
import { abilityKind } from './labels';

const RECENT_DAYS = 30;

/**
 * Where an ability's type comes from, in plain words.
 *
 * @param {Object} ability Ability.
 * @return {{icon: string, tone: string, text: string}} Source.
 */
function typeSource( ability ) {
	if ( ability.conflict && 'admin' !== ability.sorted_by ) {
		return {
			icon: 'warning',
			tone: 'warning',
			text:
				'capabilities' === ability.sorted_by
					? __(
							'Its plugin says it’s safer, but the WordPress permissions it needs say otherwise. Using the stricter one.',
							'webdevstudios-abilities-manager-ui'
						)
					: __(
							'Its plugin says it’s safer, but its name says otherwise. Using the stricter one.',
							'webdevstudios-abilities-manager-ui'
						),
		};
	}

	switch ( ability.sorted_by ) {
		case 'annotations':
			return {
				icon: 'yes-alt',
				tone: 'ok',
				text: __(
					'Its plugin says so',
					'webdevstudios-abilities-manager-ui'
				),
			};
		case 'admin':
			return {
				icon: 'admin-users',
				tone: 'info',
				text: __(
					'Set by a site admin',
					'webdevstudios-abilities-manager-ui'
				),
			};
		case 'capabilities':
			return {
				icon: 'lightbulb',
				tone: 'warning',
				text: __(
					'Based on the WordPress permissions it needs. Its plugin doesn’t say.',
					'webdevstudios-abilities-manager-ui'
				),
			};
		case 'name':
			return {
				icon: 'lightbulb',
				tone: 'warning',
				text: __(
					'Guessed from its name. Its plugin doesn’t say.',
					'webdevstudios-abilities-manager-ui'
				),
			};
		default:
			return {
				icon: 'warning',
				tone: 'warning',
				text: __(
					'Its plugin doesn’t say what it does.',
					'webdevstudios-abilities-manager-ui'
				),
			};
	}
}

/**
 * Whether Guardrails isn't sure what an ability does.
 *
 * @param {Object} ability Ability.
 * @return {boolean} Unsure.
 */
const isUnsure = ( ability ) =>
	[ 'name', 'capabilities', 'none' ].includes( ability.sorted_by ) ||
	( 'unknown' === ability.bucket && 'admin' !== ability.sorted_by );

/**
 * Short list of names, with "+N more".
 *
 * @param {string[]} names Names.
 * @param {number}   max   How many to show.
 * @return {string} Text.
 */
function shortList( names, max = 3 ) {
	if ( names.length <= max ) {
		return names.join( ', ' );
	}

	return sprintf(
		/* translators: 1: Names. 2: How many more. */
		__( '%1$s +%2$d more', 'webdevstudios-abilities-manager-ui' ),
		names.slice( 0, max ).join( ', ' ),
		names.length - max
	);
}

/**
 * Who AI can use an ability for, right now.
 *
 * @param {Object} props         Props.
 * @param {Object} props.state   Screen state.
 * @param {Object} props.ability Ability.
 */
function WhoCell( { state, ability } ) {
	const who = whoCanUse( state, ability );
	const everyRole =
		who.roles.length === state.roles.length && state.roles.length > 0;

	if ( ! who.roles.length && ! who.people.length ) {
		return (
			<span className="agent-guardrails__who-none">
				{ 'new' === ability.review
					? __(
							'Nobody until you review it',
							'webdevstudios-abilities-manager-ui'
						)
					: __( 'Nobody', 'webdevstudios-abilities-manager-ui' ) }
			</span>
		);
	}

	const needs = ability.required_capabilities || [];

	return (
		<div className="agent-guardrails__who-cell">
			{ who.roles.length > 0 && (
				<span
					title={
						needs.length
							? who.roles.join( ', ' )
							: sprintf(
									/* translators: %s: Role names. */
									__(
										'%s. Its own permission check in WordPress can still refuse some of them.',
										'webdevstudios-abilities-manager-ui'
									),
									who.roles.join( ', ' )
								)
					}
				>
					{ everyRole
						? __(
								'Every role',
								'webdevstudios-abilities-manager-ui'
							)
						: shortList( who.roles ) }
				</span>
			) }
			{ needs.length > 0 && (
				<span className="agent-guardrails__meta">
					{ sprintf(
						/* translators: %s: WordPress permission names, such as "manage_options". */
						__(
							'Only roles WordPress allows (needs %s)',
							'webdevstudios-abilities-manager-ui'
						),
						needs.join( ', ' )
					) }
				</span>
			) }
			{ who.people.length > 0 && (
				<span
					className="agent-guardrails__meta"
					title={ who.people.join( ', ' ) }
				>
					{ sprintf(
						/* translators: %s: People's names. */
						__(
							'Plus %s (own setting)',
							'webdevstudios-abilities-manager-ui'
						),
						shortList( who.people, 2 )
					) }
				</span>
			) }
		</div>
	);
}

/**
 * Where to change who can use an ability: a role, opened at that ability.
 *
 * @param {Object}   props            Props.
 * @param {Object}   props.state      Screen state.
 * @param {Object}   props.ability    Ability.
 * @param {Function} props.onOpenRole ( slug, label, danger ) => void.
 */
function ChangeWho( { state, ability, onOpenRole } ) {
	const rules = state.rules?.[ ability.name ]?.roles || {};
	const roles = [ ...state.roles ].sort( ( a, b ) => b.users - a.users );

	return (
		<Dropdown
			popoverProps={ { placement: 'bottom-end' } }
			renderToggle={ ( { isOpen, onToggle } ) => (
				<Button
					size="compact"
					variant="secondary"
					aria-expanded={ isOpen }
					onClick={ onToggle }
				>
					{ __(
						'Change who can use this',
						'webdevstudios-abilities-manager-ui'
					) }
				</Button>
			) }
			renderContent={ ( { onClose } ) => (
				<div className="agent-guardrails__role-menu">
					<p>
						{ __(
							'Who can use an ability is set on each role, or for one person. Pick a role to change it there.',
							'webdevstudios-abilities-manager-ui'
						) }
					</p>
					<ul>
						{ roles.map( ( role ) => {
							const rule = rules[ role.slug ];
							const allowed = roleCanUse( ability, role.slug );
							const on =
								allowed &&
								( rule
									? 'allow' === rule
									: allowedByDefault(
											ability,
											baselineFor( state, [ role.slug ] )
										) );

							return (
								<li key={ role.slug }>
									<button
										type="button"
										onClick={ () => {
											onClose();
											onOpenRole(
												role.slug,
												ability.label,
												isRisky( ability )
											);
										} }
									>
										<span>
											{ role.name }
											<span className="agent-guardrails__meta">
												{ sprintf(
													/* translators: %d: Number of users. */
													_n(
														'%d user',
														'%d users',
														role.users,
														'webdevstudios-abilities-manager-ui'
													),
													role.users
												) }
											</span>
										</span>
										<span
											className={ `agent-guardrails__onoff is-${
												on ? 'on' : 'off'
											}` }
										>
											{ on &&
												__(
													'On',
													'webdevstudios-abilities-manager-ui'
												) }
											{ ! on &&
												allowed &&
												__(
													'Off',
													'webdevstudios-abilities-manager-ui'
												) }
											{ ! allowed &&
												__(
													'WordPress won’t allow',
													'webdevstudios-abilities-manager-ui'
												) }
										</span>
									</button>
								</li>
							);
						} ) }
					</ul>
					<p className="agent-guardrails__meta">
						{ __(
							'To change it for one person, open them from Roles & People.',
							'webdevstudios-abilities-manager-ui'
						) }
					</p>
				</div>
			) }
		/>
	);
}

/**
 * Review buttons for a new ability, or the way to change who can use it.
 *
 * @param {Object}   props            Props.
 * @param {Object}   props.state      Screen state.
 * @param {Object}   props.ability    Ability.
 * @param {boolean}  props.saving     Saving.
 * @param {Function} props.review     ( abilities, state ) => void.
 * @param {Function} props.onOpenRole Opens a role at this ability.
 */
function ActionCell( { state, ability, saving, review, onOpenRole } ) {
	if ( 'new' === ability.review ) {
		return (
			<div className="agent-guardrails__default-cell">
				<span className="agent-guardrails__status-pill is-new">
					{ __(
						'New: blocked until reviewed',
						'webdevstudios-abilities-manager-ui'
					) }
				</span>
				<div className="agent-guardrails__default-actions">
					<Button
						size="compact"
						variant="primary"
						disabled={ saving }
						onClick={ () => review( [ ability ], 'default' ) }
					>
						{ __(
							'Approve',
							'webdevstudios-abilities-manager-ui'
						) }
					</Button>
					<Button
						size="compact"
						variant="tertiary"
						disabled={ saving }
						onClick={ () => review( [ ability ], 'off' ) }
					>
						{ __(
							'Keep blocked',
							'webdevstudios-abilities-manager-ui'
						) }
					</Button>
				</div>
			</div>
		);
	}

	return (
		<ChangeWho
			state={ state }
			ability={ ability }
			onOpenRole={ onOpenRole }
		/>
	);
}

export default function CatalogTab( {
	state,
	setState,
	onError,
	onOpenRole,
	onOpenPerson,
} ) {
	const listRef = useRef( null );
	const [ search, setSearch ] = useState( '' );
	const [ plugin, setPlugin ] = useState( '' );
	const [ kind, setKind ] = useState( '' );
	const [ focus, setFocus ] = useState( '' );
	const [ open, setOpen ] = useState( {} );
	const [ sorting, setSorting ] = useState( {} );
	const [ saving, setSaving ] = useState( false );

	const format = getSettings().formats.date;
	const actions = state.abilities.filter( ( ability ) => ! ability.gateway );
	const pluginName = ( ability ) =>
		ability.source?.name ||
		__( 'Unknown plugin', 'webdevstudios-abilities-manager-ui' );
	const plugins = [ ...new Set( actions.map( pluginName ) ) ].sort();
	const recentSince = Date.now() - RECENT_DAYS * 24 * 60 * 60 * 1000;
	const usedRecently = ( ability ) => {
		const last = state.last_activity?.[ ability.name ];

		return !! last && new Date( last ).getTime() >= recentSince;
	};

	// What an admin should look at, most urgent first.
	const attention = [
		{
			key: 'new',
			tone: 'warning',
			icon: 'flag',
			test: ( ability ) => 'new' === ability.review,
			title: __(
				'New, waiting for review',
				'webdevstudios-abilities-manager-ui'
			),
			text: __(
				'A plugin added these. AI can’t use them until you decide.',
				'webdevstudios-abilities-manager-ui'
			),
		},
		{
			key: 'risky',
			tone: 'danger',
			icon: 'trash',
			test: ( ability ) => {
				const who = whoCanUse( state, ability );

				return (
					isRisky( ability ) &&
					( who.roles.length > 0 || who.people.length > 0 )
				);
			},
			title: __(
				'Can delete, and AI can use it',
				'webdevstudios-abilities-manager-ui'
			),
			text: __(
				'Turned on for a role or person in the Danger Zone. Check it’s still needed.',
				'webdevstudios-abilities-manager-ui'
			),
		},
		{
			key: 'unsure',
			tone: 'info',
			icon: 'editor-help',
			test: isUnsure,
			title: __(
				'Not confirmed by its plugin',
				'webdevstudios-abilities-manager-ui'
			),
			text: __(
				'Abilities Manager UI guessed what these do from their names or the WordPress permissions they need, went with a stricter guess than their plugin’s own description, or treats them like Delete. Confirm what they really do.',
				'webdevstudios-abilities-manager-ui'
			),
		},
		{
			key: 'used',
			tone: 'neutral',
			icon: 'chart-bar',
			test: usedRecently,
			title: sprintf(
				/* translators: %d: Number of days. */
				__(
					'Used by AI in the last %d days',
					'webdevstudios-abilities-manager-ui'
				),
				RECENT_DAYS
			),
			text: __(
				'What AI apps actually do on this site.',
				'webdevstudios-abilities-manager-ui'
			),
		},
	].map( ( item ) => ( {
		...item,
		count: actions.filter( item.test ).length,
	} ) );
	const focusTest = attention.find( ( item ) => item.key === focus )?.test;
	const checks = attention.filter( ( item ) => 'risky' !== item.key );
	const riskyOn = attention.find( ( item ) => 'risky' === item.key );

	// What the abilities do, for the breakdown bar.
	const breakdown = [
		{
			key: 'readonly',
			tone: 'read',
			label: __( 'Read', 'webdevstudios-abilities-manager-ui' ),
		},
		{
			key: 'writes',
			tone: 'change',
			label: __( 'Change', 'webdevstudios-abilities-manager-ui' ),
		},
		{
			key: 'updates',
			tone: 'update',
			label: __( 'Update', 'webdevstudios-abilities-manager-ui' ),
		},
		{
			key: 'destructive',
			tone: 'delete',
			label: __( 'Delete', 'webdevstudios-abilities-manager-ui' ),
		},
		{
			key: 'unknown',
			tone: 'unknown',
			label: __( 'Don’t say', 'webdevstudios-abilities-manager-ui' ),
		},
	].map( ( item ) => ( {
		...item,
		count: actions.filter(
			( ability ) => abilityKind( ability ).key === item.key
		).length,
	} ) );

	// Who AI can delete for: roles and people with a Danger Zone action on.
	const risky = actions.filter( isRisky );
	const deleteRoles = [ ...state.roles ]
		.sort( ( a, b ) => b.users - a.users )
		.map( ( role ) => ( {
			key: `role-${ role.slug }`,
			name: role.name,
			meta: sprintf(
				/* translators: %d: Number of users. */
				_n(
					'Role · %d user',
					'Role · %d users',
					role.users,
					'webdevstudios-abilities-manager-ui'
				),
				role.users
			),
			open: () => onOpenRole( role.slug, '', true ),
			abilities: risky.filter( ( ability ) => {
				const rule =
					state.rules?.[ ability.name ]?.roles?.[ role.slug ];

				return rule
					? 'allow' === rule
					: allowedByDefault(
							ability,
							baselineFor( state, [ role.slug ] )
						);
			} ),
		} ) );
	const deletePeople = state.people.map( ( person ) => ( {
		key: `person-${ person.id }`,
		name: person.name,
		meta: __( 'Person, own setting', 'webdevstudios-abilities-manager-ui' ),
		open: () => onOpenPerson( person.id ),
		abilities: risky.filter(
			( ability ) =>
				'allow' === state.rules?.[ ability.name ]?.users?.[ person.id ]
		),
	} ) );
	const canDelete = [ ...deleteRoles, ...deletePeople ].filter(
		( item ) => item.abilities.length
	);
	const deleteRoleCount = deleteRoles.filter(
		( item ) => item.abilities.length
	).length;
	const deletePeopleCount = canDelete.length - deleteRoleCount;
	const roleText = sprintf(
		/* translators: %d: Number of roles. Title case, used in a headline. */
		_n(
			'%d Role',
			'%d Roles',
			deleteRoleCount,
			'webdevstudios-abilities-manager-ui'
		),
		deleteRoleCount
	);
	const peopleText = sprintf(
		/* translators: %d: Number of people. Title case, used in a headline. */
		_n(
			'%d Person',
			'%d People',
			deletePeopleCount,
			'webdevstudios-abilities-manager-ui'
		),
		deletePeopleCount
	);
	let deleteWho = roleText;
	if ( deleteRoleCount && deletePeopleCount ) {
		deleteWho = sprintf(
			/* translators: 1: "2 Roles". 2: "1 Person". */
			__( '%1$s and %2$s', 'webdevstudios-abilities-manager-ui' ),
			roleText,
			peopleText
		);
	} else if ( deletePeopleCount ) {
		deleteWho = peopleText;
	}
	const deleteHeadline = sprintf(
		/* translators: %s: Who, such as "1 Role and 2 People". */
		__( 'AI Can Delete for %s', 'webdevstudios-abilities-manager-ui' ),
		deleteWho
	);

	const show = ( apply ) => {
		apply();
		window.requestAnimationFrame( () =>
			listRef.current?.scrollIntoView( {
				behavior: 'smooth',
				block: 'start',
			} )
		);
	};

	const filtering = !! ( search.trim() || plugin || kind || focus );

	const groups = useMemo( () => {
		const term = search.trim().toLowerCase();
		const byPlugin = {};

		actions
			.filter(
				( ability ) =>
					( ! plugin || pluginName( ability ) === plugin ) &&
					( ! kind ||
						( 'danger' === kind
							? isRisky( ability )
							: abilityKind( ability ).key === kind ) ) &&
					( ! focusTest || focusTest( ability ) ) &&
					( ! term ||
						`${ ability.label } ${ ability.description } ${ ability.name }`
							.toLowerCase()
							.includes( term ) )
			)
			.forEach( ( ability ) => {
				const name = pluginName( ability );
				byPlugin[ name ] = byPlugin[ name ] || [];
				byPlugin[ name ].push( ability );
			} );

		// New ones first within each plugin, then by label.
		return Object.keys( byPlugin )
			.sort(
				( a, b ) =>
					( 'WordPress' === b ) - ( 'WordPress' === a ) ||
					a.localeCompare( b )
			)
			.map( ( name ) => ( {
				name,
				abilities: byPlugin[ name ].sort(
					( a, b ) =>
						( 'new' === b.review ) - ( 'new' === a.review ) ||
						a.label.localeCompare( b.label )
				),
			} ) );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ state.abilities, state.rules, search, plugin, kind, focus ] );

	const review = ( abilities, reviewState ) => {
		setSaving( true );
		saveReviews(
			abilities.map( ( ability ) => ability.name ),
			reviewState
		)
			.then( ( data ) =>
				setState( ( prev ) => ( {
					...prev,
					rules: data.rules || prev.rules,
					abilities: prev.abilities.map( ( item ) =>
						data.review[ item.name ]
							? { ...item, review: data.review[ item.name ] }
							: item
					),
				} ) )
			)
			.catch( ( err ) => onError( err.message ) )
			.finally( () => setSaving( false ) );
	};

	const sorted = ( data ) =>
		setState( ( prev ) => ( {
			...prev,
			abilities: prev.abilities.map( ( item ) =>
				item.name === data.ability
					? {
							...item,
							bucket: data.bucket,
							sorted_by: data.sorted_by,
							conflict: data.conflict,
						}
					: item
			),
		} ) );

	const waiting = actions.filter( ( ability ) => 'new' === ability.review );

	return (
		<div className="agent-guardrails__catalog">
			<section className="agent-guardrails__panel">
				<div className="agent-guardrails__panel-head">
					<div>
						<h2>
							{ __(
								'Sitewide Abilities',
								'webdevstudios-abilities-manager-ui'
							) }
						</h2>
						<p>
							{ __(
								'Plugins add abilities: single actions like “Create a post” or “List orders”. AI apps can only do what’s listed here. This page shows what each one does and who AI can use it for. To change who can use one, edit a role or a person.',
								'webdevstudios-abilities-manager-ui'
							) }
						</p>
					</div>
				</div>

				<div className="agent-guardrails__board">
					<div className="agent-guardrails__board-totals">
						<p className="agent-guardrails__eyebrow">
							{ __(
								'All abilities',
								'webdevstudios-abilities-manager-ui'
							) }
						</p>
						<div className="agent-guardrails__board-number">
							<span className="agent-guardrails__board-big">
								{ actions.length }
							</span>
							<span>
								{ sprintf(
									/* translators: %d: Number of plugins. */
									_n(
										'from %d plugin',
										'from %d plugins',
										plugins.length,
										'webdevstudios-abilities-manager-ui'
									),
									plugins.length
								) }
							</span>
						</div>

						<div
							className="agent-guardrails__breakdown-bar"
							aria-hidden="true"
						>
							{ breakdown
								.filter( ( item ) => item.count )
								.map( ( item ) => (
									<span
										key={ item.key }
										className={ `is-${ item.tone }` }
										style={ {
											flexGrow: item.count,
										} }
									/>
								) ) }
						</div>

						<p className="agent-guardrails__board-label">
							{ __(
								'What they do',
								'webdevstudios-abilities-manager-ui'
							) }
						</p>
						<ul className="agent-guardrails__breakdown">
							{ breakdown.map( ( item ) => (
								<li key={ item.key }>
									<button
										type="button"
										className={ `is-${ item.tone }${
											kind === item.key
												? ' is-selected'
												: ''
										}` }
										aria-pressed={ kind === item.key }
										disabled={ ! item.count }
										onClick={ () =>
											show( () => {
												setFocus( '' );
												setKind(
													kind === item.key
														? ''
														: item.key
												);
											} )
										}
									>
										<span className="agent-guardrails__swatch" />
										<span className="agent-guardrails__breakdown-count">
											{ item.count }
										</span>
										<span>{ item.label }</span>
									</button>
								</li>
							) ) }
						</ul>
						{ breakdown[ 3 ].count > 0 && (
							<p className="agent-guardrails__meta">
								{ __(
									'“Don’t say” means the plugin doesn’t say what it does, so Abilities Manager UI treats it like Delete.',
									'webdevstudios-abilities-manager-ui'
								) }
							</p>
						) }
					</div>

					<div
						className={ `agent-guardrails__board-delete${
							canDelete.length ? ' is-on' : ' is-clear'
						}` }
					>
						<div className="agent-guardrails__board-delete-head">
							<span
								className={ `dashicons dashicons-${
									canDelete.length ? 'trash' : 'yes-alt'
								}` }
								aria-hidden="true"
							/>
							<div>
								<p className="agent-guardrails__eyebrow">
									{ __(
										'Who AI can delete for',
										'webdevstudios-abilities-manager-ui'
									) }
								</p>
								<h3>
									{ canDelete.length
										? deleteHeadline
										: __(
												'AI Can’t Delete Anything',
												'webdevstudios-abilities-manager-ui'
											) }
								</h3>
								<p>
									{ canDelete.length
										? __(
												'These have Danger Zone actions turned on: abilities that delete, or don’t say what they do. Check each is still needed.',
												'webdevstudios-abilities-manager-ui'
											)
										: __(
												'Every action that deletes, or doesn’t say what it does, is off for every role and person.',
												'webdevstudios-abilities-manager-ui'
											) }
								</p>
							</div>
						</div>

						{ canDelete.length > 0 && (
							<ul className="agent-guardrails__delete-list">
								{ canDelete.map( ( item ) => (
									<li key={ item.key }>
										<div>
											<strong>{ item.name }</strong>
											<span className="agent-guardrails__meta">
												{ item.meta }
											</span>
										</div>
										<div className="agent-guardrails__delete-abilities">
											<span className="agent-guardrails__delete-count">
												{ sprintf(
													/* translators: %d: Number of abilities. */
													_n(
														'%d ability',
														'%d abilities',
														item.abilities.length,
														'webdevstudios-abilities-manager-ui'
													),
													item.abilities.length
												) }
											</span>
											<span className="agent-guardrails__meta">
												{ shortList(
													item.abilities.map(
														( ability ) =>
															ability.label
													),
													2
												) }
											</span>
										</div>
										<Button
											size="compact"
											variant="secondary"
											onClick={ item.open }
										>
											{ __(
												'Review',
												'webdevstudios-abilities-manager-ui'
											) }
										</Button>
									</li>
								) ) }
							</ul>
						) }

						{ riskyOn.count > 0 && (
							<Button
								variant="link"
								onClick={ () =>
									show( () => {
										setKind( '' );
										setFocus(
											'risky' === focus ? '' : 'risky'
										);
									} )
								}
							>
								{ 'risky' === focus
									? __(
											'Show all abilities',
											'webdevstudios-abilities-manager-ui'
										)
									: sprintf(
											/* translators: %d: Number of abilities. */
											_n(
												'Show the %d ability in the list',
												'Show the %d abilities in the list',
												riskyOn.count,
												'webdevstudios-abilities-manager-ui'
											),
											riskyOn.count
										) }
							</Button>
						) }
					</div>
				</div>

				<div className="agent-guardrails__board-checks">
					{ checks.map( ( item ) => (
						<button
							type="button"
							key={ item.key }
							aria-pressed={ focus === item.key }
							disabled={ ! item.count }
							className={ `agent-guardrails__check is-${
								item.tone
							}${ focus === item.key ? ' is-selected' : '' }${
								item.count ? '' : ' is-empty'
							}` }
							onClick={ () =>
								show( () => {
									setKind( '' );
									setFocus(
										focus === item.key ? '' : item.key
									);
								} )
							}
						>
							<span
								className={ `dashicons dashicons-${ item.icon }` }
								aria-hidden="true"
							/>
							<span className="agent-guardrails__check-count">
								{ item.count }
							</span>
							<span className="agent-guardrails__check-text">
								<strong>{ item.title }</strong>
								<span>{ item.text }</span>
							</span>
							{ item.count > 0 && (
								<span className="agent-guardrails__check-link">
									{ focus === item.key
										? __(
												'Showing',
												'webdevstudios-abilities-manager-ui'
											)
										: __(
												'Show',
												'webdevstudios-abilities-manager-ui'
											) }
								</span>
							) }
						</button>
					) ) }
				</div>
			</section>

			{ waiting.length > 0 && (
				<div className="agent-guardrails__callout is-warning">
					<span
						className="dashicons dashicons-flag"
						aria-hidden="true"
					/>
					<div>
						<strong>
							{ sprintf(
								/* translators: %d: Number of abilities. */
								_n(
									'%d new ability is waiting for review',
									'%d new abilities are waiting for review',
									waiting.length,
									'webdevstudios-abilities-manager-ui'
								),
								waiting.length
							) }
						</strong>
						<p>
							{ __(
								'“Approve” lets each role’s and person’s settings decide, like every other ability. “Keep blocked” turns it off on every role, where you can change it later.',
								'webdevstudios-abilities-manager-ui'
							) }
						</p>
					</div>
					<Button
						variant="primary"
						disabled={ saving }
						onClick={ () => review( waiting, 'default' ) }
					>
						{ __(
							'Approve all new',
							'webdevstudios-abilities-manager-ui'
						) }
					</Button>
				</div>
			) }

			<div
				ref={ listRef }
				className="agent-guardrails__toolbar agent-guardrails__filters"
			>
				<SearchControl
					__nextHasNoMarginBottom
					label={ __(
						'Search abilities',
						'webdevstudios-abilities-manager-ui'
					) }
					value={ search }
					onChange={ setSearch }
				/>
				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __(
						'Plugin',
						'webdevstudios-abilities-manager-ui'
					) }
					value={ plugin }
					options={ [
						{
							label: __(
								'All plugins',
								'webdevstudios-abilities-manager-ui'
							),
							value: '',
						},
						...plugins.map( ( name ) => ( {
							label: name,
							value: name,
						} ) ),
					] }
					onChange={ setPlugin }
				/>
				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __(
						'What it does',
						'webdevstudios-abilities-manager-ui'
					) }
					value={ kind }
					options={ [
						{
							label: __(
								'Anything',
								'webdevstudios-abilities-manager-ui'
							),
							value: '',
						},
						{
							label: __(
								'Reads',
								'webdevstudios-abilities-manager-ui'
							),
							value: 'readonly',
						},
						{
							label: __(
								'Changes',
								'webdevstudios-abilities-manager-ui'
							),
							value: 'writes',
						},
						{
							label: __(
								'Updates (Danger Zone)',
								'webdevstudios-abilities-manager-ui'
							),
							value: 'updates',
						},
						{
							label: __(
								'Deletes',
								'webdevstudios-abilities-manager-ui'
							),
							value: 'destructive',
						},
						{
							label: __(
								'Doesn’t say (treated like Delete)',
								'webdevstudios-abilities-manager-ui'
							),
							value: 'unknown',
						},
						{
							label: __(
								'Deletes, or doesn’t say',
								'webdevstudios-abilities-manager-ui'
							),
							value: 'danger',
						},
					] }
					onChange={ setKind }
				/>
				{ filtering && (
					<Button
						variant="tertiary"
						onClick={ () => {
							setSearch( '' );
							setPlugin( '' );
							setKind( '' );
							setFocus( '' );
						} }
					>
						{ __(
							'Clear filters',
							'webdevstudios-abilities-manager-ui'
						) }
					</Button>
				) }
			</div>

			{ ! groups.length && (
				<p className="agent-guardrails__empty-state">
					{ __(
						'No abilities match these filters.',
						'webdevstudios-abilities-manager-ui'
					) }
				</p>
			) }

			{ groups.map( ( group ) => {
				const fresh = group.abilities.filter(
					( ability ) => 'new' === ability.review
				);
				const kinds = group.abilities.reduce( ( acc, ability ) => {
					const key = isRisky( ability )
						? 'destructive'
						: abilityKind( ability ).key;
					acc[ key ] = ( acc[ key ] || 0 ) + 1;
					return acc;
				}, {} );
				const flagged = group.abilities.some(
					( ability ) =>
						'new' === ability.review || isUnsure( ability )
				);
				const expanded = open[ group.name ] ?? ( filtering || flagged );

				return (
					<section
						className="agent-guardrails__panel agent-guardrails__catalog-group"
						key={ group.name }
					>
						<div className="agent-guardrails__plugin-head">
							<button
								type="button"
								className="agent-guardrails__plugin-toggle"
								aria-expanded={ expanded }
								onClick={ () =>
									setOpen( {
										...open,
										[ group.name ]: ! expanded,
									} )
								}
							>
								<span
									className={ `dashicons dashicons-arrow-${
										expanded ? 'down' : 'right'
									}-alt2` }
									aria-hidden="true"
								/>
								<span className="agent-guardrails__plugin-icon">
									<span
										className={ `dashicons dashicons-${
											'WordPress' === group.name
												? 'wordpress'
												: 'admin-plugins'
										}` }
										aria-hidden="true"
									/>
								</span>
								<span className="agent-guardrails__plugin-name">
									<strong>{ group.name }</strong>
									<span className="agent-guardrails__meta">
										{ sprintf(
											/* translators: %d: Number of abilities. */
											_n(
												'%d ability',
												'%d abilities',
												group.abilities.length,
												'webdevstudios-abilities-manager-ui'
											),
											group.abilities.length
										) }
									</span>
								</span>
							</button>
							<span className="agent-guardrails__plugin-kinds">
								{ kinds.readonly > 0 && (
									<span className="agent-guardrails__badge is-readonly">
										{ sprintf(
											/* translators: %d: Number. */
											__(
												'%d read',
												'webdevstudios-abilities-manager-ui'
											),
											kinds.readonly
										) }
									</span>
								) }
								{ kinds.writes > 0 && (
									<span className="agent-guardrails__badge is-writes">
										{ sprintf(
											/* translators: %d: Number. */
											__(
												'%d change',
												'webdevstudios-abilities-manager-ui'
											),
											kinds.writes
										) }
									</span>
								) }
								{ kinds.destructive > 0 && (
									<span className="agent-guardrails__badge is-destructive">
										{ sprintf(
											/* translators: %d: Number. */
											__(
												'%d Danger Zone',
												'webdevstudios-abilities-manager-ui'
											),
											kinds.destructive
										) }
									</span>
								) }
								{ fresh.length > 0 && (
									<span className="agent-guardrails__badge is-new">
										{ sprintf(
											/* translators: %d: Number. */
											__(
												'%d new',
												'webdevstudios-abilities-manager-ui'
											),
											fresh.length
										) }
									</span>
								) }
							</span>
							{ fresh.length > 0 && (
								<Button
									size="compact"
									variant="secondary"
									disabled={ saving }
									onClick={ () => review( fresh, 'default' ) }
								>
									{ sprintf(
										/* translators: %d: Number of new abilities. */
										__(
											'Approve %d new',
											'webdevstudios-abilities-manager-ui'
										),
										fresh.length
									) }
								</Button>
							) }
						</div>
						{ expanded && (
							<table className="agent-guardrails__grid agent-guardrails__ability-table">
								<thead>
									<tr>
										<th>
											{ __(
												'Ability',
												'webdevstudios-abilities-manager-ui'
											) }
										</th>
										<th>
											{ __(
												'What it does',
												'webdevstudios-abilities-manager-ui'
											) }
										</th>
										<th>
											{ __(
												'AI can use it for',
												'webdevstudios-abilities-manager-ui'
											) }
										</th>
										<th>
											<span className="screen-reader-text">
												{ __(
													'Actions',
													'webdevstudios-abilities-manager-ui'
												) }
											</span>
										</th>
									</tr>
								</thead>
								<tbody>
									{ group.abilities.map( ( ability ) => {
										const type = abilityKind( ability );
										const source = typeSource( ability );
										const last =
											state.last_activity?.[
												ability.name
											];
										const showSort =
											ability.can_sort &&
											( sorting[ ability.name ] ||
												'admin' === ability.sorted_by );

										return (
											<tr
												key={ ability.name }
												className={
													'new' === ability.review
														? 'is-new'
														: undefined
												}
											>
												<td>
													<strong className="agent-guardrails__row-title is-inline">
														{ ability.label }
													</strong>
													<span className="agent-guardrails__description">
														{ ability.description }
													</span>
													<span className="agent-guardrails__ability-meta">
														<code>
															{ ability.name }
														</code>
														<span>
															{ last
																? sprintf(
																		/* translators: %s: Date. */
																		__(
																			'Last used by AI %s',
																			'webdevstudios-abilities-manager-ui'
																		),
																		dateI18n(
																			format,
																			last
																		)
																	)
																: __(
																		'Never used by AI',
																		'webdevstudios-abilities-manager-ui'
																	) }
														</span>
													</span>
												</td>
												<td>
													<div className="agent-guardrails__type-cell">
														<span
															className={ `agent-guardrails__badge is-${ type.key }` }
														>
															{ type.label }
														</span>
														<span
															className={ `agent-guardrails__type-source is-${ source.tone }` }
														>
															<span
																className={ `dashicons dashicons-${ source.icon }` }
																aria-hidden="true"
															/>
															{ source.text }
														</span>
														{ ability.can_sort &&
															! showSort && (
																<button
																	type="button"
																	className="agent-guardrails__text-button"
																	onClick={ () =>
																		setSorting(
																			{
																				...sorting,
																				[ ability.name ]: true,
																			}
																		)
																	}
																>
																	{ __(
																		'I know what it does',
																		'webdevstudios-abilities-manager-ui'
																	) }
																</button>
															) }
														{ showSort && (
															<TreatAs
																ability={
																	ability
																}
																onSaved={
																	sorted
																}
																onError={
																	onError
																}
															/>
														) }
													</div>
												</td>
												<td>
													<WhoCell
														state={ state }
														ability={ ability }
													/>
												</td>
												<td className="agent-guardrails__default-col">
													<ActionCell
														state={ state }
														ability={ ability }
														saving={ saving }
														review={ review }
														onOpenRole={
															onOpenRole
														}
													/>
												</td>
											</tr>
										);
									} ) }
								</tbody>
							</table>
						) }
					</section>
				);
			} ) }
		</div>
	);
}
