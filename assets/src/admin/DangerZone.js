/**
 * The Danger Zone: actions that delete, overwrite, or don't say what they do.
 * They're off for AI by default, and turning one on takes a deliberate
 * confirmation.
 */
import {
	Button,
	CheckboxControl,
	FormToggle,
	Modal,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { abilityKind } from './labels';

/**
 * Asks for confirmation before turning on Danger Zone actions.
 *
 * @param {Object}        props           Props.
 * @param {Array<Object>} props.abilities Abilities to turn on.
 * @param {string}        props.who       Who they're turned on for, such as "Ellie" or "the Editor role".
 * @param {boolean}       props.busy      Whether a request is running.
 * @param {Function}      props.onCancel  Cancel handler.
 * @param {Function}      props.onConfirm Confirm handler.
 */
export function DangerConfirmModal( {
	abilities,
	who,
	busy,
	onCancel,
	onConfirm,
} ) {
	const [ understood, setUnderstood ] = useState( false );
	const deletes = abilities.some(
		( ability ) => 'delete' === ability.bucket && ! ability.updates
	);
	const updates =
		! deletes &&
		abilities.some(
			( ability ) => 'delete' === ability.bucket && ability.updates
		);

	let warning = __(
		'These actions don’t say whether they change or delete anything, so Abilities Manager UI treats them like deleting. Turn this on only if you know what they do.',
		'webdevstudios-abilities-manager-ui'
	);
	if ( deletes ) {
		warning = __(
			'An AI app can delete things after a vague or misunderstood request, and deleted content may not be recoverable. Turn this on only for the work that needs it, and turn it off again when it’s done.',
			'webdevstudios-abilities-manager-ui'
		);
	} else if ( updates ) {
		warning = __(
			'An AI app can overwrite what’s already there, such as settings, templates, or content, after a vague or misunderstood request, and what it replaces may not be recoverable. Turn this on only for the work that needs it, and turn it off again when it’s done.',
			'webdevstudios-abilities-manager-ui'
		);
	}

	const limits = updates
		? sprintf(
				/* translators: %s: Who the actions are for, such as "Ellie" or "the Editor role". */
				__(
					'This doesn’t change anyone’s WordPress permissions. AI working for %s can still only change what they could change themselves in WordPress.',
					'webdevstudios-abilities-manager-ui'
				),
				who
			)
		: sprintf(
				/* translators: %s: Who the actions are for, such as "Ellie" or "the Editor role". */
				__(
					'This doesn’t change anyone’s WordPress permissions. AI working for %s can still only delete what they could delete themselves in WordPress.',
					'webdevstudios-abilities-manager-ui'
				),
				who
			);

	return (
		<Modal
			title={ _n(
				'Turn on a Danger Zone action?',
				'Turn on Danger Zone actions?',
				abilities.length,
				'webdevstudios-abilities-manager-ui'
			) }
			onRequestClose={ onCancel }
			className="agent-guardrails__danger-modal"
		>
			<p>
				{ sprintf(
					/* translators: %s: Who the actions are for, such as "Ellie" or "the Editor role". */
					__(
						'AI working for %s will be able to use:',
						'webdevstudios-abilities-manager-ui'
					),
					who
				) }
			</p>
			<ul className="agent-guardrails__danger-list">
				{ abilities.map( ( ability ) => (
					<li key={ ability.name }>
						<strong>{ ability.label }</strong>{ ' ' }
						<span className="agent-guardrails__muted-text">
							{ abilityKind( ability ).label }
							{ ability.source?.name
								? ` · ${ ability.source.name }`
								: '' }
						</span>
					</li>
				) ) }
			</ul>
			<p>{ warning }</p>
			<p>{ limits }</p>
			<p className="agent-guardrails__muted-text">
				{ __(
					'This change is recorded in Activity with your name.',
					'webdevstudios-abilities-manager-ui'
				) }
			</p>
			<CheckboxControl
				__nextHasNoMarginBottom
				label={ __(
					'I understand the risk and want to turn this on.',
					'webdevstudios-abilities-manager-ui'
				) }
				checked={ understood }
				onChange={ setUnderstood }
			/>
			<div className="agent-guardrails__modal-actions">
				<Button variant="tertiary" onClick={ onCancel }>
					{ __( 'Cancel', 'webdevstudios-abilities-manager-ui' ) }
				</Button>
				<Button
					variant="primary"
					isDestructive
					isBusy={ busy }
					disabled={ ! understood || busy }
					onClick={ onConfirm }
				>
					{ __( 'Turn on', 'webdevstudios-abilities-manager-ui' ) }
				</Button>
			</div>
		</Modal>
	);
}

/**
 * The Danger Zone section of a person's access.
 *
 * @param {Object}        props           Props.
 * @param {Array<Object>} props.abilities Danger Zone abilities.
 * @param {Function}      props.isOn      Whether an ability is on: ( ability ) => boolean.
 * @param {string}        props.who       Who the section is for.
 * @param {boolean}       props.saving    Whether a request is running.
 * @param {Function}      props.onChange  Saves changes: ( abilities, on, confirmed ) => Promise.
 * @param {boolean}       props.startOpen Open it from the start.
 * @param {Function}      props.lockFor   Why an ability can't be turned on here: ( ability ) => string, '' when it can.
 * @param {string}        props.note      Extra note shown above the actions.
 */
export function DangerZoneSection( {
	abilities,
	isOn,
	who,
	saving,
	onChange,
	startOpen = false,
	lockFor = () => '',
	note = '',
} ) {
	const on = abilities.filter( isOn );
	const [ open, setOpen ] = useState( startOpen || on.length > 0 );
	const [ pending, setPending ] = useState( null );

	if ( ! abilities.length ) {
		return null;
	}

	const confirm = () =>
		Promise.resolve( onChange( pending, true, true ) ).finally( () =>
			setPending( null )
		);

	return (
		<div className="agent-guardrails__section agent-guardrails__danger-zone">
			<Button
				variant="link"
				className="agent-guardrails__group-toggle"
				aria-expanded={ open }
				onClick={ () => setOpen( ! open ) }
			>
				<span aria-hidden="true">{ open ? '▾' : '▸' }</span>{ ' ' }
				{ __( 'Danger Zone', 'webdevstudios-abilities-manager-ui' ) }
			</Button>{ ' ' }
			<span className="agent-guardrails__muted-text">
				{ on.length
					? sprintf(
							/* translators: %d: Number of actions turned on. */
							_n(
								'%d action turned on',
								'%d actions turned on',
								on.length,
								'webdevstudios-abilities-manager-ui'
							),
							on.length
						)
					: __( 'All off', 'webdevstudios-abilities-manager-ui' ) }
			</span>
			{ open && (
				<div className="agent-guardrails__section-body">
					<p>
						{ __(
							'Actions that delete, overwrite what’s there, or don’t say what they do are off for every AI app by default, administrators included. Turn one on only when the work needs it. If an action’s plugin doesn’t say what it does and you know, choose how to treat it on the Abilities tab.',
							'webdevstudios-abilities-manager-ui'
						) }
					</p>
					{ note && (
						<p className="agent-guardrails__muted-text">{ note }</p>
					) }
					{ on.length > 0 && (
						<Button
							size="compact"
							variant="secondary"
							disabled={ saving }
							onClick={ () => onChange( on, false, false ) }
						>
							{ __(
								'Turn all off',
								'webdevstudios-abilities-manager-ui'
							) }
						</Button>
					) }
					{ abilities.map( ( ability ) => {
						const checked = on.includes( ability );
						const kind = abilityKind( ability );
						const locked = lockFor( ability );

						return (
							<div
								className="agent-guardrails__ability"
								key={ ability.name }
							>
								<div className="agent-guardrails__ability-text">
									<span>
										{ ability.label }
										{ ability.source?.name && (
											<span className="agent-guardrails__muted-text">
												{ ` · ${ ability.source.name }` }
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
									// A locked action can still be turned off if a rule turned it on.
									disabled={
										saving || ( !! locked && ! checked )
									}
									aria-label={ ability.label }
									onChange={ () =>
										checked
											? onChange(
													[ ability ],
													false,
													false
												)
											: setPending( [ ability ] )
									}
								/>
							</div>
						);
					} ) }
				</div>
			) }
			{ pending && (
				<DangerConfirmModal
					abilities={ pending }
					who={ who }
					busy={ saving }
					onCancel={ () => setPending( null ) }
					onConfirm={ confirm }
				/>
			) }
		</div>
	);
}
