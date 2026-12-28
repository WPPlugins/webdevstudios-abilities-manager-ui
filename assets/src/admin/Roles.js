/**
 * Roles first: a card per role with its default for AI, and a role screen for
 * the details. Role settings apply only to AI, never to people's own work.
 */
import {
	Button,
	FormToggle,
	SearchControl,
	SelectControl,
} from '@wordpress/components';
import { useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { DangerZoneSection } from './DangerZone';
import {
	accessLevel,
	allowedByDefault,
	baselineFor,
	beyondLevel,
	isAllowed,
	isRisky,
	levelChip,
	lockReason,
	roleOnlyReads,
	withinRole,
} from './access';
import { saveRoleDefault, saveRules } from './api';
import { abilityKind, isGuess } from './labels';
import {
	Capabilities,
	EditorHeader,
	LevelPicker,
	LimitNote,
	PluginLevel,
} from './ui';

/**
 * The three levels a role can have. The site default's level is marked, and
 * picking it makes the role follow the site default. A role that can only
 * read in WordPress can't have "Make changes, never delete".
 *
 * @param {Object}  state     Screen state.
 * @param {boolean} readsOnly The role can only read in WordPress.
 * @return {Array<Object>} Options.
 */
function levelOptions( state, readsOnly = false ) {
	const order = [ 'off', 'read-only', 'recommended' ];

	return [ ...state.baselines ]
		.sort( ( x, y ) => order.indexOf( x.key ) - order.indexOf( y.key ) )
		.map( ( item ) => {
			const name = item.short || item.label;
			const unavailable = readsOnly && 'recommended' === item.key;
			let label = name;

			if ( unavailable ) {
				label = sprintf(
					/* translators: %s: Level name, such as "Make changes, never delete". */
					__(
						'%s (this role can only read)',
						'webdevstudios-abilities-manager-ui'
					),
					name
				);
			} else if ( item.key === state.baseline ) {
				label = sprintf(
					/* translators: %s: Level name, such as "Read only". */
					__(
						'%s (site default)',
						'webdevstudios-abilities-manager-ui'
					),
					name
				);
			}

			return { value: item.key, label, disabled: unavailable };
		} );
}

/**
 * Why a role that can only read in WordPress can't have "Make changes".
 *
 * @param {string} name Role name.
 * @return {string} Reason.
 */
function onlyReadsReason( name ) {
	return sprintf(
		/* translators: %s: Role name. */
		__(
			'Not available: the %s role can only read in WordPress, so WordPress would refuse any change its AI asks for.',
			'webdevstudios-abilities-manager-ui'
		),
		name
	);
}

/**
 * Saves a role's default and updates the screen.
 *
 * @param {string}   role     Role slug.
 * @param {string}   baseline Default key, or '' to follow the site's.
 * @param {Function} setState State setter.
 * @param {Function} onError  Error handler.
 * @return {Promise} Request.
 */
function setRoleDefault( role, baseline, setState, onError ) {
	return saveRoleDefault( role, baseline || null )
		.then( ( data ) =>
			setState( ( prev ) => ( {
				...prev,
				role_baselines: data.role_baselines,
			} ) )
		)
		.catch( ( err ) => onError( err.message ) );
}

/**
 * Number of abilities with a rule for a role.
 *
 * @param {Object} rules Rules by ability.
 * @param {string} role  Role slug.
 * @return {number} Count.
 */
function roleRuleCount( rules, role ) {
	return Object.values( rules ).filter( ( rule ) => rule.roles?.[ role ] )
		.length;
}

/**
 * A card per role with its user count and default for AI.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.state    Screen state.
 * @param {Function} props.setState State setter.
 * @param {Function} props.onOpen   Opens a role: ( slug ) => void.
 * @param {Function} props.onError  Error handler.
 */
export function RoleCards( { state, setState, onOpen, onError } ) {
	const [ showEmpty, setShowEmpty ] = useState( false );
	const [ saving, setSaving ] = useState( '' );
	const rules = state.rules || {};

	const roles = [ ...state.roles ].sort( ( a, b ) => b.users - a.users );
	const used = roles.filter( ( role ) => role.users > 0 );
	const empty = roles.filter( ( role ) => ! role.users );
	const shown = showEmpty ? roles : used;

	return (
		<section className="agent-guardrails__panel">
			<div className="agent-guardrails__panel-head">
				<div>
					<h2>
						{ __(
							'AI Capabilities, By Role',
							'webdevstudios-abilities-manager-ui'
						) }
					</h2>
					<p>
						{ __(
							'An AI app works as the person who connected it, so it follows that person’s role. Pick a level for each role, or customize it action by action. A role’s AI can only do what that role can already do in WordPress.',
							'webdevstudios-abilities-manager-ui'
						) }
					</p>
				</div>
			</div>
			<table className="agent-guardrails__grid agent-guardrails__role-table">
				<thead>
					<tr>
						<th>
							{ __(
								'Role',
								'webdevstudios-abilities-manager-ui'
							) }
						</th>
						<th>
							{ __(
								'AI is allowed to',
								'webdevstudios-abilities-manager-ui'
							) }
						</th>
						<th>
							{ __(
								'What that allows',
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
					{ shown.map( ( role ) => {
						const withApps = state.people.filter(
							( person ) =>
								person.roles.includes( role.slug ) &&
								person.connections > 0
						).length;
						const custom = roleRuleCount( rules, role.slug );
						const own = state.role_baselines?.[ role.slug ] || '';
						const readsOnly = roleOnlyReads( state, role.slug );
						const level = withinRole(
							state,
							role.slug,
							own || state.baseline
						);
						const roleBase = baselineFor( state, [ role.slug ] );
						const deletes = beyondLevel(
							roleBase,
							state.abilities,
							( ability ) =>
								isAllowed(
									rules,
									{ id: 0, roles: [ role.slug ] },
									ability,
									roleBase
								)
						).risky;

						return (
							<tr key={ role.slug }>
								<td>
									<strong className="agent-guardrails__row-title">
										{ role.name }
									</strong>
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
										{ readsOnly && (
											<span className="agent-guardrails__meta-note">
												{ __(
													'Can only read in WordPress',
													'webdevstudios-abilities-manager-ui'
												) }
											</span>
										) }
										{ withApps > 0 && (
											<span className="agent-guardrails__meta-highlight">
												{ sprintf(
													/* translators: %d: Number of people. */
													_n(
														'%d using AI',
														'%d using AI',
														withApps,
														'webdevstudios-abilities-manager-ui'
													),
													withApps
												) }
											</span>
										) }
									</span>
								</td>
								<td className="agent-guardrails__role-level">
									<SelectControl
										__nextHasNoMarginBottom
										__next40pxDefaultSize
										hideLabelFromVision
										label={ sprintf(
											/* translators: %s: Role name. */
											__(
												'What AI can do for the %s role',
												'webdevstudios-abilities-manager-ui'
											),
											role.name
										) }
										value={ level }
										options={ levelOptions(
											state,
											readsOnly
										) }
										disabled={ saving === role.slug }
										onChange={ ( value ) => {
											setSaving( role.slug );
											setRoleDefault(
												role.slug,
												value === state.baseline
													? ''
													: value,
												setState,
												onError
											).finally( () => setSaving( '' ) );
										} }
									/>
								</td>
								<td>
									<Capabilities level={ level } small />
									{ custom > 0 && (
										<span className="agent-guardrails__meta">
											{ sprintf(
												/* translators: %d: Number of actions. */
												_n(
													'Plus %d action customized',
													'Plus %d actions customized',
													custom,
													'webdevstudios-abilities-manager-ui'
												),
												custom
											) }
										</span>
									) }
									{ deletes > 0 && (
										<span className="agent-guardrails__meta is-danger">
											{ sprintf(
												/* translators: %d: Number of actions. */
												_n(
													'Including %d that deletes',
													'Including %d that delete',
													deletes,
													'webdevstudios-abilities-manager-ui'
												),
												deletes
											) }
										</span>
									) }
								</td>
								<td className="agent-guardrails__row-action">
									<Button
										variant="tertiary"
										size="compact"
										onClick={ () => onOpen( role.slug ) }
									>
										{ __(
											'Customize',
											'webdevstudios-abilities-manager-ui'
										) }
										<span className="screen-reader-text">
											{ ` ${ role.name }` }
										</span>
									</Button>
								</td>
							</tr>
						);
					} ) }
				</tbody>
			</table>
			{ empty.length > 0 && (
				<Button
					variant="link"
					className="agent-guardrails__panel-more"
					onClick={ () => setShowEmpty( ! showEmpty ) }
				>
					{ showEmpty
						? __(
								'Hide roles with no users',
								'webdevstudios-abilities-manager-ui'
							)
						: sprintf(
								/* translators: %d: Number of roles. */
								_n(
									'Show %d role with no users',
									'Show %d roles with no users',
									empty.length,
									'webdevstudios-abilities-manager-ui'
								),
								empty.length
							) }
				</Button>
			) }
		</section>
	);
}

/**
 * One role: its default, individual actions, Danger Zone, and its people.
 *
 * @param {Object}   props               Props.
 * @param {Object}   props.state         Screen state.
 * @param {Function} props.setState      State setter.
 * @param {string}   props.slug          Role slug.
 * @param {Function} props.onBack        Back handler.
 * @param {Function} props.onOpenPerson  Opens a person: ( id ) => void.
 * @param {Function} props.onError       Error handler.
 * @param {string}   props.initialSearch Search to start with, from the Abilities tab.
 * @param {boolean}  props.initialDanger Open the Danger Zone from the start.
 */
export function RoleView( {
	state,
	setState,
	slug,
	onBack,
	onOpenPerson,
	onError,
	initialSearch = '',
	initialDanger = false,
} ) {
	const [ search, setSearch ] = useState( initialSearch );
	const [ open, setOpen ] = useState( {} );
	const [ saving, setSaving ] = useState( false );

	const role = state.roles.find( ( item ) => item.slug === slug );
	const rules = state.rules || {};
	const base = baselineFor( state, [ slug ] );
	const own = state.role_baselines?.[ slug ] || '';
	const readsOnly = roleOnlyReads( state, slug );
	// The site default is "Make changes", but this role can only read.
	const heldBack = readsOnly && ! own && 'recommended' === state.baseline;
	const baseLabel =
		state.baselines.find( ( item ) => item.key === base )?.short || base;
	const ruleFor = ( ability ) => rules[ ability.name ]?.roles?.[ slug ];
	// Why WordPress would refuse this role an action, or '' when it wouldn't.
	const lockOf = ( ability ) => lockReason( state, ability, [ slug ] );
	// A locked action shows as off unless a rule turned it on, so it can be turned off again.
	const isOn = ( ability ) => {
		const rule = ruleFor( ability );

		if ( rule ) {
			return 'allow' === rule;
		}

		return ! lockOf( ability ) && allowedByDefault( ability, base );
	};

	const actions = state.abilities.filter( ( ability ) => ! ability.gateway );
	const safe = actions.filter( ( ability ) => ! isRisky( ability ) );

	const groups = useMemo( () => {
		const term = search.trim().toLowerCase();
		const byPlugin = {};

		safe.filter(
			( ability ) =>
				! term ||
				`${ ability.label } ${ ability.description } ${ ability.name }`
					.toLowerCase()
					.includes( term )
		).forEach( ( ability ) => {
			const name =
				ability.source?.name ||
				__( 'Other', 'webdevstudios-abilities-manager-ui' );
			byPlugin[ name ] = byPlugin[ name ] || [];
			byPlugin[ name ].push( ability );
		} );

		return Object.keys( byPlugin )
			.sort(
				( a, b ) =>
					( 'WordPress' === b ) - ( 'WordPress' === a ) ||
					a.localeCompare( b )
			)
			.map( ( name ) => ( { name, abilities: byPlugin[ name ] } ) );
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ state.abilities, search ] );

	if ( ! role ) {
		return null;
	}

	const risky = actions.filter( isRisky );

	const who = sprintf(
		/* translators: %s: Role name. */
		__( 'the %s role', 'webdevstudios-abilities-manager-ui' ),
		role.name
	);

	const save = ( changes, confirmed = false ) => {
		if ( ! changes.length ) {
			return Promise.resolve();
		}

		setSaving( true );
		return saveRules(
			changes.map( ( change ) => ( {
				...change,
				type: 'roles',
				target: slug,
			} ) ),
			confirmed
		)
			.then( ( data ) =>
				setState( ( prev ) => ( { ...prev, rules: data.rules } ) )
			)
			.catch( ( err ) => onError( err.message ) )
			.finally( () => setSaving( false ) );
	};

	// Keep rules minimal: a rule only where the role's default says otherwise.
	// Locked actions are never turned on, so "Set all" skips them.
	const set = ( abilities, on, confirmed = false ) =>
		save(
			abilities
				.filter( ( ability ) => ! on || ! lockOf( ability ) )
				.map( ( ability ) => {
					const fallback = allowedByDefault( ability, base );
					let effect = null;

					if ( on && ! fallback ) {
						effect = 'allow';
					} else if ( ! on && fallback ) {
						effect = 'block';
					}

					return { ability: ability.name, effect };
				} ),
			confirmed
		);

	const people = state.people.filter( ( person ) =>
		person.roles.includes( slug )
	);

	const chooseDefault = ( value ) => {
		setSaving( true );
		setRoleDefault( slug, value, setState, onError ).finally( () =>
			setSaving( false )
		);
	};

	return (
		<div className="agent-guardrails__role">
			<Button
				variant="tertiary"
				icon="arrow-left-alt2"
				className="agent-guardrails__back"
				onClick={ onBack }
			>
				{ __( 'Roles & People', 'webdevstudios-abilities-manager-ui' ) }
			</Button>

			<EditorHeader
				kind="role"
				name={ sprintf(
					/* translators: %s: Role name. */
					__( '%s role', 'webdevstudios-abilities-manager-ui' ),
					role.name
				) }
				meta={ [
					sprintf(
						/* translators: %d: Number of users. */
						_n(
							'%d user',
							'%d users',
							role.users,
							'webdevstudios-abilities-manager-ui'
						),
						role.users
					),
				] }
				subtitle={ sprintf(
					/* translators: %s: Role name. */
					__(
						'What AI apps can do when they work for anyone with the %s role. A person’s own settings win over these.',
						'webdevstudios-abilities-manager-ui'
					),
					role.name
				) }
			/>

			<LimitNote>
				{ sprintf(
					/* translators: %s: Role name. */
					__(
						'These settings only limit AI. They don’t change what the %s role can do in WordPress, so allowing an action here does nothing if the role can’t already do it.',
						'webdevstudios-abilities-manager-ui'
					),
					role.name
				) }
				{ readsOnly &&
					` ${ sprintf(
						/* translators: %s: Role name. */
						__(
							'The %s role can only read in WordPress, so its AI can’t go above Read only. If a plugin lets any signed-in person use an action that changes something, you can switch that one action on below.',
							'webdevstudios-abilities-manager-ui'
						),
						role.name
					) }` }
			</LimitNote>

			<h3>
				{ __( 'What AI can do', 'webdevstudios-abilities-manager-ui' ) }
			</h3>
			<LevelPicker
				selected={ withinRole( state, slug, own || state.baseline ) }
				inherited={ state.baseline }
				following={ ! own }
				inheritedName={ __(
					'Site default',
					'webdevstudios-abilities-manager-ui'
				) }
				followText={
					heldBack
						? __(
								'Following the site default, Make changes, never delete. This role can only read in WordPress, so its AI stays at Read only.',
								'webdevstudios-abilities-manager-ui'
							)
						: __(
								'Following the site default. If you change the site default, this role changes with it.',
								'webdevstudios-abilities-manager-ui'
							)
				}
				unavailable={
					readsOnly
						? { recommended: onlyReadsReason( role.name ) }
						: {}
				}
				ownText={ __(
					'Set just for this role. Changing the site default won’t affect it.',
					'webdevstudios-abilities-manager-ui'
				) }
				followLabel={ __(
					'Use the site default instead',
					'webdevstudios-abilities-manager-ui'
				) }
				disabled={ saving }
				onChoose={ ( key ) => chooseDefault( key ) }
				onFollow={ () => chooseDefault( '' ) }
				extra={ beyondLevel( base, state.abilities, isOn ) }
			/>

			<h3>
				{ __(
					'Fine-tune by plugin',
					'webdevstudios-abilities-manager-ui'
				) }
			</h3>
			<p className="agent-guardrails__muted-text">
				{ sprintf(
					/* translators: %s: The role's level, such as "Read only". */
					__(
						'Each plugin adds its own actions for AI. Everything starts from the level above (%s). Set a whole plugin at once, or open it to switch single actions on or off for this role.',
						'webdevstudios-abilities-manager-ui'
					),
					baseLabel
				) }
			</p>
			<SearchControl
				__nextHasNoMarginBottom
				label={ __(
					'Search actions',
					'webdevstudios-abilities-manager-ui'
				) }
				value={ search }
				onChange={ setSearch }
			/>
			{ groups.map( ( group ) => {
				const on = group.abilities.filter( isOn );
				// "Set all" never turns on an action sorted by a guess from its name.
				const sure = group.abilities.filter(
					( ability ) => ! isGuess( ability )
				);
				const lookUps = sure.filter(
					( ability ) => 'read' === ability.bucket
				);
				const custom = group.abilities.filter( ruleFor );
				const expanded = !! search.trim() || !! open[ group.name ];

				return (
					<div className="agent-guardrails__group" key={ group.name }>
						<div className="agent-guardrails__group-head">
							<Button
								variant="link"
								className="agent-guardrails__group-toggle"
								aria-expanded={ expanded }
								onClick={ () =>
									setOpen( {
										...open,
										[ group.name ]: ! expanded,
									} )
								}
							>
								<span aria-hidden="true">
									{ expanded ? '▾' : '▸' }
								</span>{ ' ' }
								{ group.name }
							</Button>
							<span className="agent-guardrails__muted-text">
								{ sprintf(
									/* translators: 1: Allowed count. 2: Total count. */
									__(
										'%1$d of %2$d allowed',
										'webdevstudios-abilities-manager-ui'
									),
									on.length,
									group.abilities.length
								) }
							</span>
							<PluginLevel
								abilities={ group.abilities }
								isOn={ isOn }
								disabled={ saving }
								readsOnly={ readsOnly }
								onSet={ ( key ) => {
									if ( 'read' === key ) {
										set(
											group.abilities.filter(
												( ability ) =>
													! lookUps.includes(
														ability
													)
											),
											false
										).then( () => set( lookUps, true ) );
										return;
									}

									if ( 'change' === key ) {
										set( sure, true );
										return;
									}

									set( group.abilities, false );
								} }
							/>
							{ custom.length > 0 && (
								<Button
									size="compact"
									variant="tertiary"
									disabled={ saving }
									onClick={ () =>
										save(
											custom.map( ( ability ) => ( {
												ability: ability.name,
												effect: null,
											} ) )
										)
									}
								>
									{ __(
										'Reset to role level',
										'webdevstudios-abilities-manager-ui'
									) }
								</Button>
							) }
						</div>
						{ expanded &&
							group.abilities.map( ( ability ) => {
								const kind = abilityKind( ability );
								const checked = isOn( ability );
								const locked = lockOf( ability );

								return (
									<div
										className="agent-guardrails__ability"
										key={ ability.name }
									>
										<div className="agent-guardrails__ability-text">
											<span>
												{ ability.label }
												{ ruleFor( ability ) && (
													<span className="agent-guardrails__muted-text">
														{ ` · ${ __(
															'set for this role',
															'webdevstudios-abilities-manager-ui'
														) }` }
													</span>
												) }
											</span>
											<span
												className="agent-guardrails__description"
												title={ `${ ability.description } (${ ability.name })` }
											>
												{ ability.description }
											</span>
											{ locked && (
												<span className="agent-guardrails__lock-reason">
													{ locked }
												</span>
											) }
										</div>
										<span
											className={ `agent-guardrails__badge is-${ kind.key }` }
											title={ kind.note || undefined }
										>
											{ kind.label }
										</span>
										<FormToggle
											checked={ checked }
											disabled={
												saving ||
												( !! locked && ! checked )
											}
											aria-label={ ability.label }
											onChange={ () =>
												set( [ ability ], ! checked )
											}
										/>
									</div>
								);
							} ) }
					</div>
				);
			} ) }

			<DangerZoneSection
				startOpen={ initialDanger }
				abilities={ risky }
				isOn={ isOn }
				who={ who }
				saving={ saving }
				onChange={ set }
				lockFor={ lockOf }
				note={
					readsOnly
						? sprintf(
								/* translators: %s: Role name. */
								__(
									'The %s role can only read in WordPress, so actions that delete are locked. Actions that don’t say what they do stay available, but they only work if their plugin lets any signed-in person use them.',
									'webdevstudios-abilities-manager-ui'
								),
								role.name
							)
						: ''
				}
			/>

			<div className="agent-guardrails__section">
				<h3>
					{ __(
						'People in this role',
						'webdevstudios-abilities-manager-ui'
					) }
				</h3>
				{ people.length ? (
					<table className="agent-guardrails__grid agent-guardrails__inset-table">
						<tbody>
							{ people.map( ( person ) => {
								const personBase = baselineFor(
									state,
									person.roles
								);
								const level = accessLevel(
									rules,
									person,
									state.abilities,
									personBase
								);
								const count = actions.filter( ( ability ) =>
									isAllowed(
										rules,
										person,
										ability,
										personBase
									)
								).length;
								const chip = levelChip(
									level,
									person,
									count,
									baseLabel,
									'role' === level
										? beyondLevel(
												personBase,
												state.abilities,
												( ability ) =>
													isAllowed(
														rules,
														person,
														ability,
														personBase
													)
											).risky
										: 0
								);

								return (
									<tr key={ person.id }>
										<td>
											<strong>{ person.name }</strong>
											{ person.connections > 0 && (
												<span className="agent-guardrails__muted-text">
													{ ` · ${ sprintf(
														/* translators: %d: Number of AI apps. */
														_n(
															'%d AI app',
															'%d AI apps',
															person.connections,
															'webdevstudios-abilities-manager-ui'
														),
														person.connections
													) }` }
												</span>
											) }
										</td>
										<td>
											<span
												className={ `agent-guardrails__chip is-${ chip.tone }` }
											>
												{ chip.label }
											</span>
										</td>
										<td className="agent-guardrails__row-action">
											<Button
												size="compact"
												variant="secondary"
												onClick={ () =>
													onOpenPerson( person.id )
												}
											>
												{ __(
													'Edit',
													'webdevstudios-abilities-manager-ui'
												) }
											</Button>
										</td>
									</tr>
								);
							} ) }
						</tbody>
					</table>
				) : (
					<p className="agent-guardrails__muted-text">
						{ __(
							'Nobody in this role has an AI app connected or settings of their own.',
							'webdevstudios-abilities-manager-ui'
						) }
					</p>
				) }
				{ role.users > people.length && (
					<p className="agent-guardrails__muted-text">
						{ sprintf(
							/* translators: %d: Number of users. */
							_n(
								'%d other user in this role follows the role’s settings.',
								'%d other users in this role follow the role’s settings.',
								role.users - people.length,
								'webdevstudios-abilities-manager-ui'
							),
							role.users - people.length
						) }
					</p>
				) }
			</div>
		</div>
	);
}
