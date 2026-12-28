/**
 * Setup: choose what AI may do on the site when no rule says otherwise.
 *
 * First run asks whether AI is already in use, to suggest a default that won't
 * break existing work. Later visits go straight to the choice.
 */
import { Button, Modal, Notice, RadioControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { saveSetup } from './api';

/**
 * The setup dialog.
 *
 * @param {Object}   props         Props.
 * @param {Object}   props.state   Screen state.
 * @param {Function} props.onSaved Called with the saved { baseline, setup_done }.
 * @param {Function} props.onClose Close handler.
 */
export default function Setup( { state, onSaved, onClose } ) {
	const firstRun = ! state.setup_done;
	const connected = state.people.filter(
		( person ) => person.connections > 0
	).length;

	const [ step, setStep ] = useState( firstRun ? 'site' : 'default' );
	const [ site, setSite ] = useState( connected > 0 ? 'existing' : 'new' );
	const [ baseline, setBaseline ] = useState( state.baseline );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );

	const next = () => {
		// AI already at work: don't take away changes it relies on. New site: start read only.
		setBaseline( 'existing' === site ? 'recommended' : 'read-only' );
		setStep( 'default' );
	};

	const save = () => {
		setBusy( true );
		setError( '' );
		saveSetup( baseline )
			.then( onSaved )
			.catch( ( err ) => {
				setError( err.message );
				setBusy( false );
			} );
	};

	const suggested =
		firstRun && ( 'existing' === site ? 'recommended' : 'read-only' );

	return (
		<Modal
			title={
				firstRun
					? __(
							'Set up Abilities Manager UI',
							'webdevstudios-abilities-manager-ui'
						)
					: __(
							'Default for AI',
							'webdevstudios-abilities-manager-ui'
						)
			}
			onRequestClose={ onClose }
			className="agent-guardrails__setup"
		>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }

			{ 'site' === step && (
				<>
					<p>
						{ __(
							'Abilities Manager UI decides which abilities AI apps can use on this site. Right now AI can only use abilities that read. First, is AI already in use here?',
							'webdevstudios-abilities-manager-ui'
						) }
					</p>
					{ connected > 0 && (
						<p className="agent-guardrails__muted-text">
							{ sprintf(
								/* translators: %d: Number of people. */
								_n(
									'%d person here already has an AI app connected.',
									'%d people here already have AI apps connected.',
									connected,
									'webdevstudios-abilities-manager-ui'
								),
								connected
							) }
						</p>
					) }
					<RadioControl
						selected={ site }
						onChange={ setSite }
						options={ [
							{
								value: 'new',
								label: __(
									'Not yet, or only for testing',
									'webdevstudios-abilities-manager-ui'
								),
								description: __(
									'Start locked down and open things up as you need them.',
									'webdevstudios-abilities-manager-ui'
								),
							},
							{
								value: 'existing',
								label: __(
									'Yes, people already use AI to work on this site',
									'webdevstudios-abilities-manager-ui'
								),
								description: __(
									'Keep their AI working, without letting it delete anything.',
									'webdevstudios-abilities-manager-ui'
								),
							},
						] }
					/>
					<div className="agent-guardrails__modal-actions">
						<Button variant="tertiary" onClick={ onClose }>
							{ __(
								'Decide later',
								'webdevstudios-abilities-manager-ui'
							) }
						</Button>
						<Button variant="primary" onClick={ next }>
							{ __(
								'Next',
								'webdevstudios-abilities-manager-ui'
							) }
						</Button>
					</div>
				</>
			) }

			{ 'default' === step && (
				<>
					<p>
						{ __(
							'What can AI do when you haven’t set anything for a role or a person? You can change this any time, and allow more or less for any role or person.',
							'webdevstudios-abilities-manager-ui'
						) }
					</p>
					<RadioControl
						selected={ baseline }
						onChange={ setBaseline }
						options={ state.baselines.map( ( item ) => ( {
							value: item.key,
							label:
								suggested === item.key
									? sprintf(
											/* translators: %s: Option name. */
											__(
												'%s (suggested)',
												'webdevstudios-abilities-manager-ui'
											),
											item.label
										)
									: item.label,
							description: item.description,
						} ) ) }
					/>
					<p className="agent-guardrails__muted-text">
						{ __(
							'Deleting stays off for everyone, administrators included. Turn it on for a role or a person in the Danger Zone when the work needs it. Either way, AI can never do more than the person it works for.',
							'webdevstudios-abilities-manager-ui'
						) }
					</p>
					<div className="agent-guardrails__modal-actions">
						{ firstRun ? (
							<Button
								variant="tertiary"
								onClick={ () => setStep( 'site' ) }
							>
								{ __(
									'Back',
									'webdevstudios-abilities-manager-ui'
								) }
							</Button>
						) : (
							<Button variant="tertiary" onClick={ onClose }>
								{ __(
									'Cancel',
									'webdevstudios-abilities-manager-ui'
								) }
							</Button>
						) }
						<Button
							variant="primary"
							isBusy={ busy }
							disabled={ busy }
							onClick={ save }
						>
							{ firstRun
								? __(
										'Save and finish',
										'webdevstudios-abilities-manager-ui'
									)
								: __(
										'Save',
										'webdevstudios-abilities-manager-ui'
									) }
						</Button>
					</div>
				</>
			) }
		</Modal>
	);
}
