/**
 * "Treat as": how to treat an ability whose plugin doesn't say what it does,
 * or says it's safer than its name or WordPress permissions suggest.
 */
import { Button, Modal, SelectControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { saveClassification } from './api';

/**
 * A "Treat as" menu. Treating an ability as a look-up asks first, because the
 * site's default may then turn it on for AI.
 *
 * @param {Object}   props         Props.
 * @param {Object}   props.ability Ability; only shown when ability.can_sort.
 * @param {Function} props.onSaved Called with { ability, bucket, sorted_by }.
 * @param {Function} props.onError Called with an error message.
 */
export default function TreatAs( { ability, onSaved, onError } ) {
	const [ saving, setSaving ] = useState( false );
	const [ confirming, setConfirming ] = useState( false );

	if ( ! ability.can_sort ) {
		return null;
	}

	const save = ( bucket, confirm = false ) => {
		setSaving( true );
		return saveClassification( ability.name, bucket || null, confirm )
			.then( onSaved )
			.catch( ( err ) => onError( err.message ) )
			.finally( () => {
				setSaving( false );
				setConfirming( false );
			} );
	};

	return (
		<>
			<SelectControl
				__nextHasNoMarginBottom
				className="agent-guardrails__sort"
				label={ __(
					'What does it really do?',
					'webdevstudios-abilities-manager-ui'
				) }
				help={
					ability.conflict
						? __(
								'Its plugin says it’s safer than its name or WordPress permissions suggest. Your answer decides which levels include it and whether it sits in the Danger Zone. It doesn’t turn it on or off by itself.',
								'webdevstudios-abilities-manager-ui'
							)
						: __(
								'Its plugin doesn’t say. Your answer decides which levels include it and whether it sits in the Danger Zone. It doesn’t turn it on or off by itself.',
								'webdevstudios-abilities-manager-ui'
							)
				}
				value={ 'admin' === ability.sorted_by ? ability.bucket : '' }
				disabled={ saving }
				options={ [
					{
						label: ability.conflict
							? __(
									'Not sure: use the stricter one',
									'webdevstudios-abilities-manager-ui'
								)
							: __(
									'Not sure: use the guess',
									'webdevstudios-abilities-manager-ui'
								),
						value: '',
					},
					{
						label: __(
							'Only reads (views or searches)',
							'webdevstudios-abilities-manager-ui'
						),
						value: 'read',
					},
					{
						label: __(
							'Changes things (creates or edits)',
							'webdevstudios-abilities-manager-ui'
						),
						value: 'change',
					},
					{
						label: __(
							'Deletes things',
							'webdevstudios-abilities-manager-ui'
						),
						value: 'delete',
					},
				] }
				onChange={ ( value ) =>
					'read' === value ? setConfirming( true ) : save( value )
				}
			/>
			{ confirming && (
				<Modal
					title={ __(
						'Treat this as read only?',
						'webdevstudios-abilities-manager-ui'
					) }
					onRequestClose={ () => setConfirming( false ) }
					className="agent-guardrails__danger-modal"
				>
					<p>
						{ sprintf(
							/* translators: %s: Action name. */
							__(
								'“%s” will be handled like any other action that only reads. Every role whose level is Read only or Make changes, never delete will let AI use it, unless that role or a person’s own setting turns it off.',
								'webdevstudios-abilities-manager-ui'
							),
							ability.label
						) }
					</p>
					<p>
						{ ability.conflict
							? __(
									'Its plugin says it’s safer than its name or the WordPress permissions it needs suggest. Only do this if you know it just reads. This choice is recorded in Activity with your name.',
									'webdevstudios-abilities-manager-ui'
								)
							: __(
									'Its plugin doesn’t say whether it changes anything. Only do this if you know it just reads. This choice is recorded in Activity with your name.',
									'webdevstudios-abilities-manager-ui'
								) }
					</p>
					<div className="agent-guardrails__modal-actions">
						<Button
							variant="tertiary"
							onClick={ () => setConfirming( false ) }
						>
							{ __(
								'Cancel',
								'webdevstudios-abilities-manager-ui'
							) }
						</Button>
						<Button
							variant="primary"
							isBusy={ saving }
							disabled={ saving }
							onClick={ () => save( 'read', true ) }
						>
							{ __(
								'Treat as read only',
								'webdevstudios-abilities-manager-ui'
							) }
						</Button>
					</div>
				</Modal>
			) }
		</>
	);
}
