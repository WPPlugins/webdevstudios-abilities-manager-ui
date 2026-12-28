/**
 * One person's (or dedicated agent's) AI access: an access level first, then
 * individual actions for Custom, then connection details.
 * @param {boolean} props.initialDanger Open the Danger Zone, after a jump.
 */
import { Button, FormToggle, SearchControl } from '@wordpress/components';
import { dateI18n, getSettings } from '@wordpress/date';
import { useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { ConnectModal, RemoveAgentModal } from './AgentDialogs';
import { DangerZoneSection } from './DangerZone';
import {
	EditorHeader,
	LEVEL_FOR_PRESET,
	LevelPicker,
	LimitNote,
	PluginLevel,
	PRESET_FOR_LEVEL,
} from './ui';
import {
	accessLevel,
	allowedByRoles,
	baselineFor,
	beyondLevel,
	isAllowed,
	isRisky,
	lockReason,
	onlyReads,
} from './access';
import { applyPreset, disconnectAgent, saveRules } from './api';
import { abilityKind, isGuess } from './labels';

export default function PersonView( {
	state,
	setState,
	person,
	reload,
	onBack,
	onError,
	initialDanger = false,
} ) {
	const rules = state.rules || {};
	// The default from their role, or the site's.
	const base = baselineFor( state, person.roles );
	// Every role this person has can only read in WordPress, such as Subscriber.
	const readsOnly = onlyReads( state, person.roles );
	const level = accessLevel( rules, person, state.abilities, base );
	const [ showCustom, setShowCustom ] = useState( 'custom' === level );
	const [ showConnection, setShowConnection ] = useState(
		person.connections === 0
	);
	const [ search, setSearch ] = useState( '' );
	const [ open, setOpen ] = useState( {} );
	const [ saving, setSaving ] = useState( false );
	const [ dialog, setDialog ] = useState( null );

	const actions = state.abilities.filter( ( ability ) => ! ability.gateway );
	const safeActions = actions.filter( ( ability ) => ! isRisky( ability ) );
	const riskyActions = actions.filter( isRisky );
	const gateways = state.abilities.filter( ( ability ) => ability.gateway );
	const connected =
		gateways.length > 0 &&
		gateways.every( ( ability ) =>
			isAllowed( rules, person, ability, base )
		);

	const groups = useMemo( () => {
		const term = search.trim().toLowerCase();
		const byPlugin = {};

		safeActions
			.filter(
				( ability ) =>
					! term ||
					`${ ability.label } ${ ability.description } ${ ability.name } ${ ability.source.name }`
						.toLowerCase()
						.includes( term )
			)
			.forEach( ( ability ) => {
				const name =
					ability.source.name ||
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
	}, [ safeActions, search ] );

	const set = ( changes, confirmed = false ) => {
		setSaving( true );
		return saveRules( changes, confirmed )
			.then( ( data ) =>
				setState( ( prev ) => ( { ...prev, rules: data.rules } ) )
			)
			.catch( ( err ) => onError( err.message ) )
			.finally( () => setSaving( false ) );
	};

	// Turning off removes the person's own rule, or blocks when a role rule or the read-only default would still allow it.
	const offEffect = ( ability ) =>
		allowedByRoles( rules, person, ability, base ) ? 'block' : null;

	// Why WordPress would refuse this person's AI an action, or '' when it wouldn't.
	const lockOf = ( ability ) =>
		lockReason( state, ability, person.roles, true );
	// A locked action shows as off unless their own rule turned it on, so it can be turned off again.
	const isOnFor = ( ability ) =>
		lockOf( ability )
			? 'allow' === rules[ ability.name ]?.users?.[ person.id ]
			: isAllowed( rules, person, ability, base );

	// Locked actions are never turned on, so "Set all" skips them.
	const change = ( abilities, on, confirmed = false ) =>
		set(
			abilities
				.filter(
					( ability ) =>
						ability.gateway || ! on || ! lockOf( ability )
				)
				.map( ( ability ) => ( {
					ability: ability.name,
					type: 'users',
					target: person.id,
					effect: on ? 'allow' : offEffect( ability ),
				} ) ),
			confirmed
		);

	// Remove every rule of their own, in batches the API accepts.
	const followRole = () => {
		const changes = Object.keys( rules )
			.filter( ( name ) => rules[ name ]?.users?.[ person.id ] )
			.map( ( name ) => ( {
				ability: name,
				type: 'users',
				target: person.id,
				effect: null,
			} ) );
		const batches = [];

		for ( let i = 0; i < changes.length; i += 500 ) {
			batches.push( changes.slice( i, i + 500 ) );
		}

		return batches.reduce(
			( chain, batch ) => chain.then( () => saveRules( batch ) ),
			Promise.resolve()
		);
	};

	const chooseLevel = ( key ) => {
		if ( 'custom' === key ) {
			setShowCustom( true );
			return;
		}

		if ( 'role' === key ) {
			setSaving( true );
			followRole()
				.then( reload )
				.then( () => setShowCustom( false ) )
				.catch( ( err ) => onError( err.message ) )
				.finally( () => setSaving( false ) );
			return;
		}

		setSaving( true );
		applyPreset( person.id, key )
			.then( reload )
			.then( () => setShowCustom( false ) )
			.catch( ( err ) => onError( err.message ) )
			.finally( () => setSaving( false ) );
	};

	// What their AI can really use: locked actions WordPress would refuse aren't counted.
	const allowed = actions.filter( isOnFor );
	const counts = allowed.reduce( ( acc, ability ) => {
		const key = abilityKind( ability ).key;
		acc[ key ] = ( acc[ key ] || 0 ) + 1;
		return acc;
	}, {} );

	let scope;
	if ( person.is_agent ) {
		scope = __(
			'An account just for an AI agent, so these settings cover everything it does on this site. They win over its role’s settings.',
			'webdevstudios-abilities-manager-ui'
		);
	} else if ( person.is_current ) {
		scope = __(
			'What your AI apps can do. These settings apply to you only, and win over your role’s settings.',
			'webdevstudios-abilities-manager-ui'
		);
	} else {
		scope = sprintf(
			/* translators: %1$s: Person's name. */
			__(
				'What AI apps can do when they work for %1$s. These settings apply to %1$s only, and win over their role’s settings.',
				'webdevstudios-abilities-manager-ui'
			),
			person.name
		);
	}

	const inheritedName = person.role_name
		? sprintf(
				/* translators: %s: Role name. */
				__( '%s role', 'webdevstudios-abilities-manager-ui' ),
				person.role_name
			)
		: __( 'Site default', 'webdevstudios-abilities-manager-ui' );
	const followSource = person.role_name
		? sprintf(
				/* translators: %s: Role name. */
				__( 'the %s role', 'webdevstudios-abilities-manager-ui' ),
				person.role_name
			)
		: __( 'the site default', 'webdevstudios-abilities-manager-ui' );

	const format = getSettings().formats.datetime;
	const canConnectHere = person.is_agent || person.is_current;
	const gatewayName =
		state.connection.detected.find( ( item ) => 'mcp-adapter' === item.key )
			?.name || __( 'MCP', 'webdevstudios-abilities-manager-ui' );

	return (
		<div className="agent-guardrails__person">
			<Button
				variant="tertiary"
				icon="arrow-left-alt2"
				className="agent-guardrails__back"
				onClick={ onBack }
			>
				{ __( 'Roles & People', 'webdevstudios-abilities-manager-ui' ) }
			</Button>

			<EditorHeader
				kind={ person.is_agent ? 'agent' : 'person' }
				name={
					person.is_current
						? sprintf(
								/* translators: %s: Your display name. */
								__(
									'You (%s)',
									'webdevstudios-abilities-manager-ui'
								),
								person.name
							)
						: person.name
				}
				meta={ [
					person.role_name &&
						sprintf(
							/* translators: %s: WordPress role. */
							__(
								'%s role',
								'webdevstudios-abilities-manager-ui'
							),
							person.role_name
						),
					person.connections > 0 &&
						sprintf(
							/* translators: %d: Number of AI apps. */
							_n(
								'%d AI app connected',
								'%d AI apps connected',
								person.connections,
								'webdevstudios-abilities-manager-ui'
							),
							person.connections
						),
				] }
				subtitle={ scope }
			/>

			<LimitNote>
				{ person.role_name
					? sprintf(
							/* translators: 1: Person's name. 2: WordPress role. */
							__(
								'These settings only limit AI. They don’t change what %1$s can do in WordPress: their AI can never do more than their %2$s role allows, whatever you turn on here.',
								'webdevstudios-abilities-manager-ui'
							),
							person.name,
							person.role_name
						)
					: sprintf(
							/* translators: %s: Person's name. */
							__(
								'These settings only limit AI. They don’t change what %s can do in WordPress: their AI can never do more than their WordPress role allows, whatever you turn on here.',
								'webdevstudios-abilities-manager-ui'
							),
							person.name
						) }
			</LimitNote>

			{ state.emergency_stop && (
				<p className="agent-guardrails__paused">
					{ __(
						'Paused: no AI can use an ability until you resume it.',
						'webdevstudios-abilities-manager-ui'
					) }
				</p>
			) }

			<h3 className="agent-guardrails__editor-section">
				{ __( 'What AI can do', 'webdevstudios-abilities-manager-ui' ) }
			</h3>
			<LevelPicker
				selected={
					'role' === level ? base : LEVEL_FOR_PRESET[ level ] || ''
				}
				inherited={ base }
				following={ 'role' === level }
				inheritedName={ inheritedName }
				followText={ sprintf(
					/* translators: %s: Where the level comes from, such as "the Editor role". */
					__(
						'Following %s. If that changes, this person’s AI changes with it.',
						'webdevstudios-abilities-manager-ui'
					),
					followSource
				) }
				ownText={
					'custom' === level
						? sprintf(
								/* translators: %d: Number of actions. */
								_n(
									'Custom: %d action chosen one by one below.',
									'Custom: %d actions chosen one by one below.',
									allowed.length,
									'webdevstudios-abilities-manager-ui'
								),
								allowed.length
							)
						: sprintf(
								/* translators: %s: Person's name. */
								__(
									'Set just for %s. Changes to their role won’t affect it.',
									'webdevstudios-abilities-manager-ui'
								),
								person.name
							)
				}
				followLabel={ sprintf(
					/* translators: %s: Where the level comes from, such as "the Editor role". */
					__(
						'Follow %s instead',
						'webdevstudios-abilities-manager-ui'
					),
					followSource
				) }
				disabled={ saving }
				onChoose={ ( key ) => chooseLevel( PRESET_FOR_LEVEL[ key ] ) }
				onFollow={ () => chooseLevel( 'role' ) }
				unavailable={
					readsOnly
						? {
								recommended: sprintf(
									/* translators: %s: Person's name. */
									__(
										'Not available: %s’s role can only read in WordPress, so WordPress would refuse any change their AI asks for.',
										'webdevstudios-abilities-manager-ui'
									),
									person.name
								),
							}
						: {}
				}
				extra={
					'role' === level
						? beyondLevel( base, state.abilities, ( ability ) =>
								isAllowed( rules, person, ability, base )
							)
						: null
				}
			/>

			<div className="agent-guardrails__summary-box">
				{ ! allowed.length && (
					<p>
						{ __(
							'Everything is off. Pick a level above.',
							'webdevstudios-abilities-manager-ui'
						) }
					</p>
				) }
				{ [
					[
						'readonly',
						__( 'Can read', 'webdevstudios-abilities-manager-ui' ),
					],
					[
						'writes',
						__(
							'Can make changes',
							'webdevstudios-abilities-manager-ui'
						),
					],
					[
						'unknown',
						__(
							'Can use actions that don’t say what they do',
							'webdevstudios-abilities-manager-ui'
						),
					],
					[
						'updates',
						__(
							'Can overwrite what’s there',
							'webdevstudios-abilities-manager-ui'
						),
					],
					[
						'destructive',
						__(
							'Can delete',
							'webdevstudios-abilities-manager-ui'
						),
					],
				]
					.filter( ( [ key ] ) => counts[ key ] )
					.map( ( [ key, text ] ) => (
						<p
							key={ key }
							className={
								[
									'destructive',
									'updates',
									'unknown',
								].includes( key )
									? 'is-danger'
									: 'is-ok'
							}
						>
							{ `${ text }: ${ sprintf(
								/* translators: %d: Number of actions. */
								_n(
									'%d action',
									'%d actions',
									counts[ key ],
									'webdevstudios-abilities-manager-ui'
								),
								counts[ key ]
							) }` }
						</p>
					) ) }
				{ allowed.length > 0 &&
					! counts.destructive &&
					! counts.updates &&
					! counts.unknown && (
						<p className="is-ok">
							{ __(
								'Can’t delete anything',
								'webdevstudios-abilities-manager-ui'
							) }
						</p>
					) }
			</div>

			<h3 className="agent-guardrails__editor-section">
				{ __(
					'Fine-tune by plugin',
					'webdevstudios-abilities-manager-ui'
				) }
			</h3>
			<p className="agent-guardrails__muted-text">
				{ __(
					'Each plugin adds its own actions for AI. Set a whole plugin at once, or open it to switch single actions on or off for this person only.',
					'webdevstudios-abilities-manager-ui'
				) }
			</p>
			{ ! showCustom && 'custom' !== level && (
				<Button
					variant="secondary"
					className="agent-guardrails__show-plugins"
					onClick={ () => setShowCustom( true ) }
				>
					{ __(
						'Show plugins and actions',
						'webdevstudios-abilities-manager-ui'
					) }
				</Button>
			) }

			{ ( showCustom || 'custom' === level ) && (
				<div className="agent-guardrails__custom">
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
						const on = group.abilities.filter( isOnFor );
						// "Set all" never turns on an action sorted by a guess from its name.
						const sure = group.abilities.filter(
							( ability ) => ! isGuess( ability )
						);
						const reads = sure.filter(
							( ability ) => 'read' === ability.bucket
						);
						const expanded =
							!! search.trim() || !! open[ group.name ];

						return (
							<div
								className="agent-guardrails__group"
								key={ group.name }
							>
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
										readsOnly={ readsOnly }
										abilities={ group.abilities }
										isOn={ ( ability ) =>
											on.includes( ability )
										}
										disabled={ saving }
										onSet={ ( key ) => {
											if ( 'read' === key ) {
												change(
													group.abilities.filter(
														( ability ) =>
															! reads.includes(
																ability
															)
													),
													false
												).then( () =>
													change( reads, true )
												);
												return;
											}

											if ( 'change' === key ) {
												change( sure, true );
												return;
											}

											change( group.abilities, false );
										} }
									/>
								</div>
								{ expanded &&
									group.abilities.map( ( ability ) => {
										const kind = abilityKind( ability );
										const checked = on.includes( ability );
										const locked = lockOf( ability );

										return (
											<div
												className="agent-guardrails__ability"
												key={ ability.name }
											>
												<div className="agent-guardrails__ability-text">
													<span>
														{ ability.label }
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
													title={
														kind.note || undefined
													}
												>
													{ kind.label }
												</span>
												<FormToggle
													checked={ checked }
													disabled={
														saving ||
														( !! locked &&
															! checked )
													}
													aria-label={ ability.label }
													onChange={ () =>
														change(
															[ ability ],
															! checked
														)
													}
												/>
											</div>
										);
									} ) }
							</div>
						);
					} ) }
				</div>
			) }

			<DangerZoneSection
				abilities={ riskyActions }
				isOn={ isOnFor }
				who={ person.name }
				saving={ saving }
				onChange={ change }
				startOpen={ initialDanger }
				lockFor={ lockOf }
				note={
					readsOnly
						? sprintf(
								/* translators: %s: Person's name. */
								__(
									'%s’s role can only read in WordPress, so actions that delete are locked. Actions that don’t say what they do stay available, but they only work if their plugin lets any signed-in person use them.',
									'webdevstudios-abilities-manager-ui'
								),
								person.name
							)
						: ''
				}
			/>

			<div className="agent-guardrails__section">
				<Button
					variant="link"
					className="agent-guardrails__group-toggle"
					aria-expanded={ showConnection }
					onClick={ () => setShowConnection( ! showConnection ) }
				>
					<span aria-hidden="true">
						{ showConnection ? '▾' : '▸' }
					</span>{ ' ' }
					{ __(
						'Connecting AI apps',
						'webdevstudios-abilities-manager-ui'
					) }
				</Button>
				{ showConnection && (
					<div className="agent-guardrails__section-body">
						<p>
							{ person.connections > 0
								? sprintf(
										/* translators: 1: Number of app passwords. 2: Date. */
										_n(
											'%1$d app password, last used %2$s.',
											'%1$d app passwords, last used %2$s.',
											person.connections,
											'webdevstudios-abilities-manager-ui'
										),
										person.connections,
										person.last_used
											? dateI18n(
													format,
													person.last_used
												)
											: __(
													'never',
													'webdevstudios-abilities-manager-ui'
												)
									)
								: __(
										'No AI app is connected yet. AI apps sign in with an app password (WordPress calls it an Application Password).',
										'webdevstudios-abilities-manager-ui'
									) }
						</p>
						<div className="agent-guardrails__card-actions">
							{ canConnectHere ? (
								<Button
									variant="primary"
									onClick={ () => setDialog( 'connect' ) }
								>
									{ __(
										'Connect an AI app',
										'webdevstudios-abilities-manager-ui'
									) }
								</Button>
							) : (
								<Button
									variant="secondary"
									href={ person.profile_url }
								>
									{ sprintf(
										/* translators: %s: Person's name. */
										__(
											'Open %s’s app passwords',
											'webdevstudios-abilities-manager-ui'
										),
										person.name
									) }
								</Button>
							) }
							{ person.is_agent && person.connections > 0 && (
								<Button
									variant="secondary"
									onClick={ () =>
										disconnectAgent( person.id )
											.then( reload )
											.catch( ( err ) =>
												onError( err.message )
											)
									}
								>
									{ __(
										'Disconnect all apps',
										'webdevstudios-abilities-manager-ui'
									) }
								</Button>
							) }
						</div>
						{ ! canConnectHere && (
							<p className="agent-guardrails__muted-text">
								{ sprintf(
									/* translators: %s: Person's name. */
									__(
										'%s creates app passwords on their own profile, because the password belongs to them.',
										'webdevstudios-abilities-manager-ui'
									),
									person.name
								) }
							</p>
						) }
						{ gateways.length > 0 && (
							<div className="agent-guardrails__connection">
								<FormToggle
									id="agent-guardrails-connection"
									checked={ connected }
									disabled={ saving }
									onChange={ () =>
										change( gateways, ! connected )
									}
								/>
								<label htmlFor="agent-guardrails-connection">
									<strong>
										{ sprintf(
											/* translators: %s: Connection name, such as MCP Adapter. */
											__(
												'Can connect through %s',
												'webdevstudios-abilities-manager-ui'
											),
											gatewayName
										) }
									</strong>
									<span className="agent-guardrails__muted-text">
										{ __(
											'Turn this off to cut AI apps off completely, whatever is allowed above.',
											'webdevstudios-abilities-manager-ui'
										) }
									</span>
								</label>
							</div>
						) }
					</div>
				) }
			</div>

			{ ( person.is_agent || person.configured ) && (
				<Button
					variant="tertiary"
					isDestructive
					onClick={ () => setDialog( 'remove' ) }
				>
					{ person.is_agent
						? __(
								'Remove this agent',
								'webdevstudios-abilities-manager-ui'
							)
						: __(
								'Remove AI access',
								'webdevstudios-abilities-manager-ui'
							) }
				</Button>
			) }

			{ 'connect' === dialog && (
				<ConnectModal
					state={ state }
					agent={ person }
					onClose={ () => {
						setDialog( null );
						reload();
					} }
				/>
			) }
			{ 'remove' === dialog && (
				<RemoveAgentModal
					agent={ person }
					onClose={ () => setDialog( null ) }
					onDone={ () => {
						setDialog( null );
						reload().then( onBack );
					} }
				/>
			) }
		</div>
	);
}
