/**
 * Dialogs for adding, connecting, and removing people and agents.
 */
import {
	Button,
	Modal,
	Notice,
	RadioControl,
	TextControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { createAgent, deleteAgent, searchUsers } from './api';

/**
 * Preset options for a RadioControl.
 *
 * @param {Array<Object>} presets Presets from the API.
 * @return {Array<Object>} Options.
 */
const presetOptions = ( presets ) =>
	presets.map( ( preset ) => ( {
		value: preset.key,
		label: preset.label,
		description: preset.description,
	} ) );

/**
 * Cancel and confirm buttons.
 *
 * @param {Object}   props           Props.
 * @param {Function} props.onCancel  Cancel handler.
 * @param {Function} props.onConfirm Confirm handler.
 * @param {string}   props.label     Confirm label.
 * @param {boolean}  props.busy      Whether a request is running.
 * @param {boolean}  props.danger    Whether the action is destructive.
 */
function Actions( { onCancel, onConfirm, label, busy, danger = false } ) {
	return (
		<div className="agent-guardrails__modal-actions">
			<Button variant="tertiary" onClick={ onCancel }>
				{ __( 'Cancel', 'webdevstudios-abilities-manager-ui' ) }
			</Button>
			<Button
				variant="primary"
				isDestructive={ danger }
				isBusy={ busy }
				disabled={ busy }
				onClick={ onConfirm }
			>
				{ label }
			</Button>
		</div>
	);
}

export function SetUpAccessModal( { state, onClose, onCreated } ) {
	const me = state.people.find( ( person ) => person.is_current );
	const mine = me?.configured ? null : me?.id;
	const [ mode, setMode ] = useState( 'person' );
	const isAgent = 'agent' === mode;
	const [ search, setSearch ] = useState( '' );
	const [ results, setResults ] = useState( [] );
	const [ userId, setUserId ] = useState( mine );
	const [ preset, setPreset ] = useState( state.presets[ 0 ]?.key );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		const term = search.trim();

		if ( ! term ) {
			setResults( [] );
			return undefined;
		}

		const timer = setTimeout(
			() =>
				searchUsers( term )
					.then( setResults )
					.catch( ( err ) => setError( err.message ) ),
			300
		);

		return () => clearTimeout( timer );
	}, [ search ] );

	// Your own account can't be an agent account, so it's only offered as a person.
	const choices = [
		...( me && ! isAgent
			? [
					{
						value: String( me.id ),
						label: sprintf(
							/* translators: %s: Your display name. */
							__(
								'You (%s)',
								'webdevstudios-abilities-manager-ui'
							),
							me.name
						),
					},
				]
			: [] ),
		...results
			.filter( ( user ) => user.id !== me?.id )
			.map( ( user ) => ( {
				value: String( user.id ),
				label: `${ user.name } (${ user.login }), ${ user.role_name }`,
			} ) ),
	];

	const submit = () => {
		if ( ! userId ) {
			setError(
				isAgent
					? __(
							'Choose an account.',
							'webdevstudios-abilities-manager-ui'
						)
					: __(
							'Choose a person.',
							'webdevstudios-abilities-manager-ui'
						)
			);
			return;
		}

		setBusy( true );
		setError( '' );
		createAgent( { user: String( userId ), agent: isAgent, preset } )
			.then( ( data ) => onCreated( data.id ) )
			.catch( ( err ) => {
				setError( err.message );
				setBusy( false );
			} );
	};

	return (
		<Modal
			className="agent-guardrails-modal"
			title={ __(
				'Add a person or agent',
				'webdevstudios-abilities-manager-ui'
			) }
			onRequestClose={ onClose }
			size="medium"
		>
			<p className="agent-guardrails__modal-intro">
				{ __(
					'Everyone’s AI follows their role by default. Add someone here to give them their own AI settings, or mark an existing account as an AI agent. Nobody’s own WordPress access changes.',
					'webdevstudios-abilities-manager-ui'
				) }
			</p>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			<RadioControl
				label={ __(
					'Whose AI is it?',
					'webdevstudios-abilities-manager-ui'
				) }
				selected={ mode }
				options={ [
					{
						value: 'person',
						label: __(
							'A person on this site',
							'webdevstudios-abilities-manager-ui'
						),
						description: __(
							'For someone who connects AI apps to their own account, including you. Their own work in WordPress isn’t affected.',
							'webdevstudios-abilities-manager-ui'
						),
					},
					{
						value: 'agent',
						label: __(
							'A dedicated agent account',
							'webdevstudios-abilities-manager-ui'
						),
						description: __(
							'An existing account used only by an AI app, for shared or automated agents. Everything it does counts as AI.',
							'webdevstudios-abilities-manager-ui'
						),
					},
				] }
				onChange={ ( value ) => {
					setMode( value );
					setUserId( 'agent' === value ? null : mine );
					setError( '' );
				} }
			/>
			{ isAgent && (
				<p className="agent-guardrails__muted-text">
					{ __(
						'Abilities Manager UI doesn’t create accounts. Add the account in WordPress first, with a role below Administrator, then choose it here.',
						'webdevstudios-abilities-manager-ui'
					) }
					{ state.add_user_url && (
						<>
							{ ' ' }
							<a
								href={ state.add_user_url }
								target="_blank"
								rel="noopener noreferrer"
							>
								{ __(
									'Add a user in WordPress',
									'webdevstudios-abilities-manager-ui'
								) }
							</a>
						</>
					) }
				</p>
			) }
			<TextControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={
					isAgent
						? __(
								'Find the account',
								'webdevstudios-abilities-manager-ui'
							)
						: __(
								'Find someone else',
								'webdevstudios-abilities-manager-ui'
							)
				}
				placeholder={ __(
					'Name, username, or email',
					'webdevstudios-abilities-manager-ui'
				) }
				value={ search }
				onChange={ setSearch }
			/>
			<RadioControl
				label={
					isAgent
						? __( 'Account', 'webdevstudios-abilities-manager-ui' )
						: __( 'Person', 'webdevstudios-abilities-manager-ui' )
				}
				selected={ userId ? String( userId ) : '' }
				options={ choices }
				onChange={ ( value ) => {
					setUserId( Number( value ) );
					setError( '' );
				} }
			/>
			<RadioControl
				label={ __(
					'What can the AI do to start?',
					'webdevstudios-abilities-manager-ui'
				) }
				selected={ preset }
				options={ presetOptions( state.presets ) }
				onChange={ setPreset }
			/>
			<Actions
				onCancel={ onClose }
				onConfirm={ submit }
				busy={ busy }
				label={ __( 'Add', 'webdevstudios-abilities-manager-ui' ) }
			/>
		</Modal>
	);
}

/**
 * What removing does, by kind of account.
 *
 * @param {Object} person Person or agent.
 * @return {string} Explanation.
 */
function removeText( person ) {
	if ( person.is_agent ) {
		return __(
			'The account stays, but it’s no longer a dedicated agent. Its AI access rules are removed, so any AI app it connects is blocked until you set it up again.',
			'webdevstudios-abilities-manager-ui'
		);
	}

	return sprintf(
		/* translators: %s: Person's name. */
		__(
			'This removes the rules for %s’s AI apps, so they’re blocked from every ability again. Their own work in WordPress isn’t affected.',
			'webdevstudios-abilities-manager-ui'
		),
		person.name
	);
}

export function RemoveAgentModal( { agent, onClose, onDone } ) {
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );

	return (
		<Modal
			className="agent-guardrails-modal"
			title={
				agent.is_agent
					? sprintf(
							/* translators: %s: Agent name. */
							__(
								'Remove %s?',
								'webdevstudios-abilities-manager-ui'
							),
							agent.name
						)
					: sprintf(
							/* translators: %s: Person's name. */
							__(
								'Remove AI access for %s?',
								'webdevstudios-abilities-manager-ui'
							),
							agent.name
						)
			}
			onRequestClose={ onClose }
			size="medium"
		>
			<p>{ removeText( agent ) }</p>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			<Actions
				onCancel={ onClose }
				busy={ busy }
				danger
				label={
					agent.is_agent
						? __(
								'Remove agent',
								'webdevstudios-abilities-manager-ui'
							)
						: __(
								'Remove AI access',
								'webdevstudios-abilities-manager-ui'
							)
				}
				onConfirm={ () => {
					setBusy( true );
					deleteAgent( agent.id )
						.then( onDone )
						.catch( ( err ) => {
							setError( err.message );
							setBusy( false );
						} );
				} }
			/>
		</Modal>
	);
}

/**
 * A copyable code block.
 *
 * @param {Object} props       Props.
 * @param {string} props.title Heading.
 * @param {string} props.code  Code.
 * @param {string} props.help  Text under the heading.
 */
function CopyBlock( { title, code, help } ) {
	const [ copied, setCopied ] = useState( false );

	return (
		<div className="agent-guardrails__copy">
			<div className="agent-guardrails__copy-head">
				<strong>{ title }</strong>
				<Button
					size="compact"
					variant="secondary"
					onClick={ () =>
						window.navigator.clipboard
							.writeText( code )
							.then( () => setCopied( true ) )
					}
				>
					{ copied
						? __( 'Copied', 'webdevstudios-abilities-manager-ui' )
						: __( 'Copy', 'webdevstudios-abilities-manager-ui' ) }
				</Button>
			</div>
			{ help && <p className="agent-guardrails__muted-text">{ help }</p> }
			<pre>{ code }</pre>
		</div>
	);
}

export function ConnectModal( { state, agent, onClose } ) {
	const { connection } = state;
	const serverKey = `wordpress-${ agent.login }`;

	const desktopConfig = JSON.stringify(
		{
			mcpServers: {
				[ serverKey ]: {
					command: 'npx',
					args: [ '-y', '@automattic/mcp-wordpress-remote@latest' ],
					env: {
						WP_API_URL: connection.endpoint,
						WP_API_USERNAME: agent.login,
						WP_API_PASSWORD: 'YOUR-APPLICATION-PASSWORD',
					},
				},
			},
		},
		null,
		2
	);

	const cliConfig = JSON.stringify(
		{
			mcpServers: {
				[ serverKey ]: {
					command: 'wp',
					args: [
						`--path=${ connection.wp_path }`,
						'mcp-adapter',
						'serve',
						'--server=mcp-adapter-default-server',
						`--user=${ agent.login }`,
					],
				},
			},
		},
		null,
		2
	);

	return (
		<Modal
			className="agent-guardrails-modal"
			title={ sprintf(
				/* translators: %s: Agent name. */
				__(
					'Connect an AI app to %s',
					'webdevstudios-abilities-manager-ui'
				),
				agent.name
			) }
			onRequestClose={ onClose }
			size="large"
		>
			{ ! connection.mcp_adapter && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'The MCP Adapter plugin isn’t active. AI apps connect through it, so install and activate it first.',
						'webdevstudios-abilities-manager-ui'
					) }
				</Notice>
			) }

			{ connection.app_passwords ? (
				<>
					<p>
						{ __(
							'AI apps sign in with an Application Password. Create one for this account in WordPress, then use it in the app’s settings. Abilities Manager UI never creates or sees the password.',
							'webdevstudios-abilities-manager-ui'
						) }
					</p>
					{ agent.profile_url && (
						<p>
							<Button
								variant="secondary"
								href={ agent.profile_url }
								target="_blank"
								rel="noopener noreferrer"
							>
								{ __(
									'Open Application Passwords in WordPress',
									'webdevstudios-abilities-manager-ui'
								) }
							</Button>
						</p>
					) }
					<CopyBlock
						title={ __(
							'Claude Desktop, Cursor, or VS Code',
							'webdevstudios-abilities-manager-ui'
						) }
						help={ __(
							'Add this to the app’s MCP settings file, replace YOUR-APPLICATION-PASSWORD with the password WordPress shows you, then restart the app. Needs Node.js on your computer.',
							'webdevstudios-abilities-manager-ui'
						) }
						code={ desktopConfig }
					/>
				</>
			) : (
				<Notice status="info" isDismissible={ false }>
					{ __(
						'Application Passwords are turned off on this site. WordPress only allows them over HTTPS or on local development sites, so desktop and HTTP apps can’t connect yet.',
						'webdevstudios-abilities-manager-ui'
					) }
				</Notice>
			) }

			{ connection.is_local && (
				<CopyBlock
					title={ __(
						'On this computer with WP-CLI',
						'webdevstudios-abilities-manager-ui'
					) }
					help={ __(
						'For a local site only. The app starts WordPress directly as this agent, with no password.',
						'webdevstudios-abilities-manager-ui'
					) }
					code={ cliConfig }
				/>
			) }

			<div className="agent-guardrails__modal-actions">
				<Button variant="primary" onClick={ onClose }>
					{ __( 'Done', 'webdevstudios-abilities-manager-ui' ) }
				</Button>
			</div>
		</Modal>
	);
}
