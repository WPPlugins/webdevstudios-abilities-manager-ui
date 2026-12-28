/**
 * The status overview above the tabs: how AI reaches the site, what AI can do
 * by default, and how many accounts AI is working as.
 */
import { Button } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { LevelBadge } from './ui';

const STORAGE_KEY = 'agentGuardrailsOverviewCollapsed';

/**
 * Whether this browser last left the overview collapsed.
 *
 * @return {boolean} Collapsed.
 */
function storedCollapsed() {
	try {
		return '1' === window.localStorage.getItem( STORAGE_KEY );
	} catch {
		return false;
	}
}

/**
 * Remembers the overview's collapsed state in this browser.
 *
 * @param {boolean} collapsed Collapsed.
 */
function storeCollapsed( collapsed ) {
	try {
		window.localStorage.setItem( STORAGE_KEY, collapsed ? '1' : '0' );
	} catch {}
}

const ACCESS = [
	{
		key: 'read',
		label: __( 'Read', 'webdevstudios-abilities-manager-ui' ),
		on: __(
			'View and search content',
			'webdevstudios-abilities-manager-ui'
		),
		off: __( 'Not allowed', 'webdevstudios-abilities-manager-ui' ),
	},
	{
		key: 'change',
		label: __( 'Change', 'webdevstudios-abilities-manager-ui' ),
		on: __(
			'Create and edit content',
			'webdevstudios-abilities-manager-ui'
		),
		off: __( 'Not allowed', 'webdevstudios-abilities-manager-ui' ),
	},
	{
		key: 'delete',
		label: __( 'Delete', 'webdevstudios-abilities-manager-ui' ),
		on: __( 'Remove content', 'webdevstudios-abilities-manager-ui' ),
		off: __(
			'Off unless a role turns it on',
			'webdevstudios-abilities-manager-ui'
		),
	},
];

const CAN = {
	off: { read: false, change: false, delete: false },
	'read-only': { read: true, change: false, delete: false },
	recommended: { read: true, change: true, delete: false },
};

const LEVEL_TONE = { off: 'off', 'read-only': 'read', recommended: 'change' };
const LEVEL_ICON = {
	off: 'hidden',
	'read-only': 'visibility',
	recommended: 'edit',
};

const COVERAGE = {
	full: {
		icon: 'yes-alt',
		label: __( 'Fully protected', 'webdevstudios-abilities-manager-ui' ),
	},
	partial: {
		icon: 'warning',
		label: __( 'Partly protected', 'webdevstudios-abilities-manager-ui' ),
	},
	limited: {
		icon: 'warning',
		label: __( 'Limited protection', 'webdevstudios-abilities-manager-ui' ),
	},
};

/**
 * How AI apps reach this site, and how much of that Guardrails checks.
 *
 * @param {Object} props            Props.
 * @param {Object} props.connection Connection info from the API.
 */
function ConnectionPanel( { connection } ) {
	const detected = connection.detected;
	const worst = detected.some( ( item ) => 'full' !== item.coverage )
		? 'partial'
		: 'full';

	if ( ! detected.length ) {
		return (
			<section className="agent-guardrails__status is-warning">
				<span
					className="agent-guardrails__status-icon dashicons dashicons-warning"
					aria-hidden="true"
				/>
				<div className="agent-guardrails__status-body">
					<p className="agent-guardrails__eyebrow">
						{ __(
							'AI connection',
							'webdevstudios-abilities-manager-ui'
						) }
					</p>
					<h2>
						{ __(
							'No AI Connection Found',
							'webdevstudios-abilities-manager-ui'
						) }
					</h2>
					<p>
						{ __(
							'AI apps like Claude or ChatGPT need a connector plugin to reach WordPress. Install one and Abilities Manager UI will check every action they try.',
							'webdevstudios-abilities-manager-ui'
						) }
					</p>
					{ connection.install_url && (
						<Button
							variant="primary"
							href={ connection.install_url }
						>
							{ __(
								'Install MCP Adapter',
								'webdevstudios-abilities-manager-ui'
							) }
						</Button>
					) }
				</div>
			</section>
		);
	}

	return (
		<section className={ `agent-guardrails__status is-${ worst }` }>
			<span
				className={ `agent-guardrails__status-icon dashicons dashicons-${
					'full' === worst ? 'shield' : 'warning'
				}` }
				aria-hidden="true"
			/>
			<div className="agent-guardrails__status-body">
				<p className="agent-guardrails__eyebrow">
					{ __(
						'AI connection',
						'webdevstudios-abilities-manager-ui'
					) }
				</p>
				<h2>
					{ 'full' === worst
						? __(
								'Fully Protected',
								'webdevstudios-abilities-manager-ui'
							)
						: __(
								'Partly Protected',
								'webdevstudios-abilities-manager-ui'
							) }
				</h2>
				<p>
					{ __(
						'AI apps reach WordPress through a connector plugin. Before an AI app uses an ability, Abilities Manager UI checks it against the rules on this page.',
						'webdevstudios-abilities-manager-ui'
					) }
				</p>
				<ul className="agent-guardrails__connectors">
					{ detected.map( ( item ) => {
						const hasNote = 'full' !== item.coverage || item.advice;

						return (
							<li
								key={ item.key }
								className={ hasNote ? 'has-note' : undefined }
							>
								<strong>{ item.name }</strong>
								<span
									className={ `agent-guardrails__coverage is-${ item.coverage }` }
								>
									<span
										className={ `dashicons dashicons-${
											COVERAGE[ item.coverage ]?.icon ||
											'warning'
										}` }
										aria-hidden="true"
									/>
									{ COVERAGE[ item.coverage ]?.label }
								</span>
								{ hasNote && (
									<span className="agent-guardrails__connector-note">
										{ item.summary } { item.advice }
									</span>
								) }
							</li>
						);
					} ) }
				</ul>
			</div>
		</section>
	);
}

/**
 * Status overview.
 *
 * @param {Object}   props              Props.
 * @param {Object}   props.state        Screen state.
 * @param {boolean}  props.compact      Always one line, for editor screens. Otherwise
 *                                      the person can collapse it, and it stays so.
 * @param {Function} props.onChange     Opens setup to change the site default.
 * @param {Function} props.onShowPeople Opens the Roles & People tab.
 */
export default function Overview( {
	state,
	compact = false,
	onChange,
	onShowPeople,
} ) {
	const site = state.baselines.find(
		( item ) => item.key === state.baseline
	);
	const connected = state.people.filter( ( person ) => person.connections );
	const apps = connected.reduce(
		( total, person ) => total + person.connections,
		0
	);
	const [ collapsed, setCollapsed ] = useState( storedCollapsed );
	const toggle = ( value ) => {
		setCollapsed( value );
		storeCollapsed( value );
	};

	if ( compact || collapsed ) {
		const detected = state.connection.detected;
		const full =
			detected.length > 0 &&
			detected.every( ( item ) => 'full' === item.coverage );
		const names = detected.map( ( item ) => item.name ).join( ', ' );

		return (
			<div className="agent-guardrails__statusbar">
				<span
					className={ `agent-guardrails__statusbar-item is-${
						full ? 'ok' : 'warning'
					}` }
				>
					<span
						className={ `dashicons dashicons-${
							full ? 'shield' : 'warning'
						}` }
						aria-hidden="true"
					/>
					{ detected.length > 0 &&
						full &&
						sprintf(
							/* translators: %s: Connector names, such as "MCP Adapter". */
							__(
								'%s: fully protected',
								'webdevstudios-abilities-manager-ui'
							),
							names
						) }
					{ detected.length > 0 &&
						! full &&
						sprintf(
							/* translators: %s: Connector names, such as "MCP Adapter". */
							__(
								'%s: partly protected',
								'webdevstudios-abilities-manager-ui'
							),
							names
						) }
					{ ! detected.length &&
						__(
							'No AI connection found',
							'webdevstudios-abilities-manager-ui'
						) }
				</span>
				<span className="agent-guardrails__statusbar-item">
					{ __(
						'Site default:',
						'webdevstudios-abilities-manager-ui'
					) }{ ' ' }
					<LevelBadge level={ state.baseline }>
						{ site?.short || state.baseline }
					</LevelBadge>
				</span>
				<span className="agent-guardrails__statusbar-item">
					{ sprintf(
						/* translators: %d: Number of AI apps. */
						_n(
							'%d AI app connected',
							'%d AI apps connected',
							apps,
							'webdevstudios-abilities-manager-ui'
						),
						apps
					) }
				</span>
				{ ! compact && (
					<Button
						className="agent-guardrails__statusbar-toggle"
						size="small"
						variant="tertiary"
						icon="arrow-down-alt2"
						onClick={ () => toggle( false ) }
					>
						{ __(
							'Expand summary',
							'webdevstudios-abilities-manager-ui'
						) }
					</Button>
				) }
			</div>
		);
	}

	const roleCount = state.roles.length;
	const followers = state.roles.filter(
		( role ) => ! state.role_baselines?.[ role.slug ]
	).length;
	const people = [ ...connected ].sort(
		( a, b ) =>
			b.connections - a.connections || a.name.localeCompare( b.name )
	);

	return (
		<section className="agent-guardrails__overview-wrap">
			<div className="agent-guardrails__overview-bar">
				<h2 className="agent-guardrails__eyebrow">
					{ __( 'Summary', 'webdevstudios-abilities-manager-ui' ) }
				</h2>
				<Button
					size="small"
					variant="tertiary"
					icon="arrow-up-alt2"
					onClick={ () => toggle( true ) }
				>
					{ __(
						'Collapse summary',
						'webdevstudios-abilities-manager-ui'
					) }
				</Button>
			</div>

			<div className="agent-guardrails__overview">
				<ConnectionPanel connection={ state.connection } />

				<section className="agent-guardrails__tile">
					<div className="agent-guardrails__tile-head">
						<p className="agent-guardrails__eyebrow">
							{ state.setup_done
								? __(
										'Site default for AI',
										'webdevstudios-abilities-manager-ui'
									)
								: __(
										'Site default (setup not finished)',
										'webdevstudios-abilities-manager-ui'
									) }
						</p>
						{ 'recommended' === state.baseline && (
							<span className="agent-guardrails__recommended">
								{ __(
									'Recommended',
									'webdevstudios-abilities-manager-ui'
								) }
							</span>
						) }
					</div>

					<div
						className={ `agent-guardrails__level-head is-${
							LEVEL_TONE[ state.baseline ] || 'off'
						}` }
					>
						<span
							className={ `dashicons dashicons-${
								LEVEL_ICON[ state.baseline ] || 'hidden'
							}` }
							aria-hidden="true"
						/>
						<h3>
							{ site?.short || site?.label || state.baseline }
						</h3>
					</div>

					<ul className="agent-guardrails__access-list">
						{ ACCESS.map( ( item ) => {
							const on = !! CAN[ state.baseline ]?.[ item.key ];

							return (
								<li
									key={ item.key }
									className={ on ? 'is-on' : 'is-off' }
								>
									<span
										className={ `dashicons dashicons-${
											on ? 'yes' : 'no-alt'
										}` }
										aria-hidden="true"
									/>
									<strong>{ item.label }</strong>
									<span>{ on ? item.on : item.off }</span>
								</li>
							);
						} ) }
					</ul>

					<div className="agent-guardrails__tile-foot">
						<span className="agent-guardrails__meta">
							{ sprintf(
								/* translators: 1: Roles using the default. 2: All roles. */
								__(
									'Used by %1$d of %2$d roles',
									'webdevstudios-abilities-manager-ui'
								),
								followers,
								roleCount
							) }
						</span>
						<Button
							size="compact"
							variant="secondary"
							onClick={ onChange }
						>
							{ state.setup_done
								? __(
										'Change',
										'webdevstudios-abilities-manager-ui'
									)
								: __(
										'Finish setup',
										'webdevstudios-abilities-manager-ui'
									) }
						</Button>
					</div>
				</section>

				<section className="agent-guardrails__tile">
					<div className="agent-guardrails__tile-head">
						<p className="agent-guardrails__eyebrow">
							{ __(
								'AI apps connected',
								'webdevstudios-abilities-manager-ui'
							) }
						</p>
					</div>

					<div className="agent-guardrails__apps-total">
						<span className="agent-guardrails__apps-big">
							{ apps }
						</span>
						<span>
							{ apps
								? sprintf(
										/* translators: %d: Number of accounts. */
										_n(
											'across %d account',
											'across %d accounts',
											connected.length,
											'webdevstudios-abilities-manager-ui'
										),
										connected.length
									)
								: __(
										'none yet',
										'webdevstudios-abilities-manager-ui'
									) }
						</span>
					</div>

					{ people.length > 0 ? (
						<ul className="agent-guardrails__apps-list">
							{ people.slice( 0, 3 ).map( ( person ) => (
								<li key={ person.id }>
									<span
										className={ `agent-guardrails__avatar is-small${
											person.is_agent ? ' is-agent' : ''
										}` }
										aria-hidden="true"
									>
										{ person.is_agent ? (
											<span className="dashicons dashicons-admin-generic" />
										) : (
											( person.name || '?' )
												.charAt( 0 )
												.toUpperCase()
										) }
									</span>
									<span className="agent-guardrails__apps-name">
										{ person.is_current
											? sprintf(
													/* translators: %s: Your display name. */
													__(
														'You (%s)',
														'webdevstudios-abilities-manager-ui'
													),
													person.name
												)
											: person.name }
									</span>
									<span className="agent-guardrails__meta">
										{ sprintf(
											/* translators: %d: Number of AI apps. */
											_n(
												'%d app',
												'%d apps',
												person.connections,
												'webdevstudios-abilities-manager-ui'
											),
											person.connections
										) }
									</span>
								</li>
							) ) }
							{ people.length > 3 && (
								<li className="agent-guardrails__meta">
									{ sprintf(
										/* translators: %d: Number of accounts. */
										__(
											'+%d more',
											'webdevstudios-abilities-manager-ui'
										),
										people.length - 3
									) }
								</li>
							) }
						</ul>
					) : (
						<p className="agent-guardrails__tile-note">
							{ __(
								'When someone connects an AI app, it shows up here with the account it works as.',
								'webdevstudios-abilities-manager-ui'
							) }
						</p>
					) }

					<div className="agent-guardrails__tile-foot">
						<span />
						<Button
							size="compact"
							variant="secondary"
							onClick={ onShowPeople }
						>
							{ __(
								'See people',
								'webdevstudios-abilities-manager-ui'
							) }
						</Button>
					</div>
				</section>
			</div>
		</section>
	);
}
