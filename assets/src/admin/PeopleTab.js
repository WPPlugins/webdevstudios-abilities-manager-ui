/**
 * Roles & People: what's connected, each role's default for AI, and each
 * person's access at a glance. Choosing a role or a person opens its details.
 */
import { Button, Notice } from '@wordpress/components';
import { dateI18n, getSettings } from '@wordpress/date';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { SetUpAccessModal } from './AgentDialogs';
import PersonView from './PersonView';
import { RoleCards, RoleView } from './Roles';
import {
	accessLevel,
	baselineFor,
	beyondLevel,
	isAllowed,
	levelChip,
} from './access';
import { HowItWorks, LevelBadge } from './ui';

export default function PeopleTab( {
	state,
	setState,
	reload,
	onError,
	onEditing,
	jump,
	onJumpUsed,
} ) {
	const [ personId, setPersonId ] = useState( jump?.person || null );
	const [ adding, setAdding ] = useState( false );
	// The Abilities tab can open a role, searched to one ability.
	const [ roleSlug, setRoleSlug ] = useState( jump?.role || null );

	const rules = state.rules || {};
	const person = state.people.find( ( item ) => item.id === personId );
	const editing = !! ( person || roleSlug );

	// Lets the screen shrink the status overview while a role or person is open.
	useEffect( () => {
		onEditing?.( editing );
		window.scrollTo( 0, 0 );
	}, [ editing, onEditing ] );

	useEffect( () => () => onEditing?.( false ), [ onEditing ] );

	// A jump from the Abilities tab opens its role once, not on every return.
	useEffect( () => {
		if ( jump?.role || jump?.person ) {
			onJumpUsed?.();
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	if ( person ) {
		return (
			<PersonView
				key={ person.id }
				state={ state }
				setState={ setState }
				person={ person }
				reload={ reload }
				onBack={ () => setPersonId( null ) }
				onError={ onError }
				initialDanger={ jump?.person === person.id && jump.danger }
			/>
		);
	}

	if ( roleSlug ) {
		return (
			<RoleView
				key={ roleSlug }
				initialSearch={ jump?.role === roleSlug ? jump.search : '' }
				initialDanger={ jump?.role === roleSlug && jump.danger }
				state={ state }
				setState={ setState }
				slug={ roleSlug }
				onBack={ () => setRoleSlug( null ) }
				onOpenPerson={ setPersonId }
				onError={ onError }
			/>
		);
	}

	const format = getSettings().formats.date;
	const actions = state.abilities.filter( ( ability ) => ! ability.gateway );
	const baselineLabel = ( key ) =>
		state.baselines.find( ( item ) => item.key === key )?.short || key;
	const rows = state.people.map( ( item ) => {
		const base = baselineFor( state, item.roles );
		const level = accessLevel( rules, item, state.abilities, base );
		const count = actions.filter( ( ability ) =>
			isAllowed( rules, item, ability, base )
		).length;

		return {
			item,
			level,
			base,
			chip: levelChip(
				level,
				item,
				count,
				baselineLabel( base ),
				'role' === level
					? beyondLevel( base, state.abilities, ( ability ) =>
							isAllowed( rules, item, ability, base )
						).risky
					: 0
			),
		};
	} );
	const waiting = rows.filter(
		( row ) => 'none' === row.level && row.item.connections > 0
	);
	// Nobody has connected an AI app or set anything for a person yet.
	const fresh = ! rows.some(
		( row ) => row.item.connections > 0 || 'role' !== row.level
	);

	return (
		<div className="agent-guardrails__people">
			{ waiting.length > 0 && (
				<Notice status="warning" isDismissible={ false }>
					{ waiting.length === 1
						? sprintf(
								/* translators: %s: Person's name. */
								__(
									'%s has an AI app connected, but everything is turned off for it.',
									'webdevstudios-abilities-manager-ui'
								),
								waiting[ 0 ].item.name
							)
						: sprintf(
								/* translators: %d: Number of people. */
								__(
									'%d people have AI apps connected, but everything is turned off for them.',
									'webdevstudios-abilities-manager-ui'
								),
								waiting.length
							) }
				</Notice>
			) }

			{ fresh && (
				<div className="agent-guardrails__start">
					<h2>
						{ __(
							'Get started',
							'webdevstudios-abilities-manager-ui'
						) }
					</h2>
					<ol>
						<li>
							{ state.connection.detected.length
								? __(
										'Your site has an AI connection, so AI apps can reach it.',
										'webdevstudios-abilities-manager-ui'
									)
								: __(
										'Install an AI connection plugin, such as MCP Adapter.',
										'webdevstudios-abilities-manager-ui'
									) }
						</li>
						<li>
							{ __(
								'Choose who uses AI: you, a teammate, or a dedicated agent account for an automated tool.',
								'webdevstudios-abilities-manager-ui'
							) }
						</li>
						<li>
							{ __(
								'AI follows the site’s default until you allow more or less for a role or a person.',
								'webdevstudios-abilities-manager-ui'
							) }
						</li>
					</ol>
					<Button
						variant="primary"
						onClick={ () => setAdding( true ) }
					>
						{ __(
							'Add a person or agent',
							'webdevstudios-abilities-manager-ui'
						) }
					</Button>
				</div>
			) }

			<HowItWorks />

			<RoleCards
				state={ state }
				setState={ setState }
				onOpen={ setRoleSlug }
				onError={ onError }
			/>

			<section className="agent-guardrails__panel">
				<div className="agent-guardrails__panel-head">
					<div>
						<h2>
							{ __(
								'AI Capabilities, By User',
								'webdevstudios-abilities-manager-ui'
							) }
						</h2>
						<p>
							{ __(
								'An AI app never has an account of its own: it signs in as a WordPress user and can only do what that user is allowed to. Listed here are you, anyone who has connected an AI app, dedicated agent accounts, and anyone with their own AI settings. Everyone else simply follows their role.',
								'webdevstudios-abilities-manager-ui'
							) }
						</p>
					</div>
				</div>

				<table className="agent-guardrails__grid agent-guardrails__people-table">
					<thead>
						<tr>
							<th>
								{ __(
									'Account',
									'webdevstudios-abilities-manager-ui'
								) }
							</th>
							<th>
								{ __(
									'What AI can do as them',
									'webdevstudios-abilities-manager-ui'
								) }
							</th>
							<th>
								{ __(
									'Connected AI apps',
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
						{ rows.map( ( { item, level, chip, base } ) => (
							<tr key={ item.id }>
								<td>
									<span className="agent-guardrails__person-cell">
										<span
											className={ `agent-guardrails__avatar${
												item.is_agent ? ' is-agent' : ''
											}` }
											aria-hidden="true"
										>
											{ item.is_agent ? (
												<span className="dashicons dashicons-admin-generic" />
											) : (
												( item.name || '?' )
													.charAt( 0 )
													.toUpperCase()
											) }
										</span>
										<span>
											<strong className="agent-guardrails__row-title">
												{ item.is_current
													? sprintf(
															/* translators: %s: Your display name. */
															__(
																'You (%s)',
																'webdevstudios-abilities-manager-ui'
															),
															item.name
														)
													: item.name }
											</strong>
											<span className="agent-guardrails__meta">
												{ item.is_agent
													? __(
															'Dedicated agent account',
															'webdevstudios-abilities-manager-ui'
														)
													: item.role_name }
											</span>
										</span>
									</span>
								</td>
								<td>
									<LevelBadge
										level={
											'role' === level ? base : level
										}
									>
										{ chip.label }
									</LevelBadge>
								</td>
								<td>
									{ item.connections > 0 ? (
										<>
											<span className="agent-guardrails__apps">
												<span
													className="agent-guardrails__dot is-on"
													aria-hidden="true"
												/>
												{ sprintf(
													/* translators: %d: Number of apps. */
													_n(
														'%d app',
														'%d apps',
														item.connections,
														'webdevstudios-abilities-manager-ui'
													),
													item.connections
												) }
											</span>
											<span className="agent-guardrails__meta">
												{ item.last_used
													? sprintf(
															/* translators: %s: Date. */
															__(
																'Last used %s',
																'webdevstudios-abilities-manager-ui'
															),
															dateI18n(
																format,
																item.last_used
															)
														)
													: __(
															'Never used',
															'webdevstudios-abilities-manager-ui'
														) }
											</span>
										</>
									) : (
										<span className="agent-guardrails__meta">
											{ __(
												'None connected',
												'webdevstudios-abilities-manager-ui'
											) }
										</span>
									) }
								</td>
								<td className="agent-guardrails__row-action">
									<Button
										variant={
											'none' === level
												? 'primary'
												: 'tertiary'
										}
										size="compact"
										onClick={ () => setPersonId( item.id ) }
									>
										{ 'none' === level
											? __(
													'Set up',
													'webdevstudios-abilities-manager-ui'
												)
											: __(
													'Edit',
													'webdevstudios-abilities-manager-ui'
												) }
									</Button>
								</td>
							</tr>
						) ) }
					</tbody>
				</table>

				{ ! fresh && (
					<div className="agent-guardrails__add">
						<span
							className="agent-guardrails__add-icon dashicons dashicons-plus-alt2"
							aria-hidden="true"
						/>
						<div>
							<strong>
								{ __(
									'Need different rules for one person or tool?',
									'webdevstudios-abilities-manager-ui'
								) }
							</strong>
							<p>
								{ __(
									'Give a teammate their own AI settings instead of their role’s, or create a separate account just for an automated AI agent, so its actions are easy to spot in the activity log.',
									'webdevstudios-abilities-manager-ui'
								) }
							</p>
						</div>
						<Button
							variant="secondary"
							onClick={ () => setAdding( true ) }
						>
							{ __(
								'Add a person or agent',
								'webdevstudios-abilities-manager-ui'
							) }
						</Button>
					</div>
				) }
			</section>

			{ adding && (
				<SetUpAccessModal
					state={ state }
					onClose={ () => setAdding( false ) }
					onCreated={ ( id ) =>
						reload().then( () => {
							setAdding( false );
							setPersonId( id );
						} )
					}
				/>
			) }
		</div>
	);
}
