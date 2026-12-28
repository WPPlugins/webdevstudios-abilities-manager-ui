/**
 * Recent agent activity and denials, newest first, paged by ID.
 */
import { Button, SelectControl, Spinner } from '@wordpress/components';
import { dateI18n, getSettings } from '@wordpress/date';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { getLog } from './api';
import { CHANNELS, OUTCOMES, REASONS } from './labels';

const PAGE = 50;

/**
 * The name shown for a user, including one whose account was deleted.
 *
 * @param {number} id   User ID.
 * @param {string} name Display name, empty when the account is gone.
 * @return {string} Name.
 */
const userName = ( id, name ) =>
	name ||
	sprintf(
		/* translators: %d: User ID. */
		__( 'Deleted user #%d', 'webdevstudios-abilities-manager-ui' ),
		id
	);

export default function LogTab( { state, onError } ) {
	const [ filters, setFilters ] = useState( { user_id: 0, outcome: '' } );
	const [ entries, setEntries ] = useState( [] );
	const [ before, setBefore ] = useState( null );
	const [ users, setUsers ] = useState( [] );
	const [ loading, setLoading ] = useState( true );

	const load = useCallback(
		( beforeId = 0 ) => {
			setLoading( true );
			getLog( { ...filters, before_id: beforeId, limit: PAGE } )
				.then( ( data ) => {
					setEntries( ( prev ) =>
						beforeId ? [ ...prev, ...data.entries ] : data.entries
					);
					setBefore( data.before_id );
					setUsers( data.users || [] );
				} )
				.catch( ( err ) => onError( err.message ) )
				.finally( () => setLoading( false ) );
		},
		[ filters, onError ]
	);

	useEffect( () => load(), [ load ] );

	const format = getSettings().formats.datetime;
	const labels = Object.fromEntries(
		state.abilities.map( ( ability ) => [ ability.name, ability.label ] )
	);

	// Everyone with entries, whether or not they are on Roles & People. Someone with none would only filter to an empty log.
	const who = users.map( ( user ) => [
		user.id,
		userName( user.id, user.name ),
	] );

	return (
		<section className="agent-guardrails__panel agent-guardrails__log">
			<div className="agent-guardrails__panel-head">
				<div>
					<h2>
						{ __(
							'Activity Log',
							'webdevstudios-abilities-manager-ui'
						) }
					</h2>
					<p>
						{ __(
							'Every action an AI app tried, whether Abilities Manager UI allowed or blocked it, plus every change to AI permissions. Entries are kept for 30 days.',
							'webdevstudios-abilities-manager-ui'
						) }
					</p>
				</div>
			</div>
			<div className="agent-guardrails__toolbar agent-guardrails__filters is-inset">
				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __( 'Who', 'webdevstudios-abilities-manager-ui' ) }
					value={ String( filters.user_id ) }
					options={ [
						{
							label: __(
								'Anyone',
								'webdevstudios-abilities-manager-ui'
							),
							value: '0',
						},
						...who
							.sort( ( a, b ) => a[ 1 ].localeCompare( b[ 1 ] ) )
							.map( ( [ id, name ] ) => ( {
								label: name,
								value: String( id ),
							} ) ),
					] }
					onChange={ ( value ) =>
						setFilters( { ...filters, user_id: Number( value ) } )
					}
				/>
				<SelectControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __(
						'Outcome',
						'webdevstudios-abilities-manager-ui'
					) }
					value={ filters.outcome }
					options={ [
						{
							label: __(
								'Any outcome',
								'webdevstudios-abilities-manager-ui'
							),
							value: '',
						},
						...Object.entries( OUTCOMES ).map(
							( [ value, label ] ) => ( {
								label,
								value,
							} )
						),
					] }
					onChange={ ( value ) =>
						setFilters( { ...filters, outcome: value } )
					}
				/>
				<Button
					__next40pxDefaultSize
					variant="secondary"
					onClick={ () => load() }
					disabled={ loading }
				>
					{ __( 'Refresh', 'webdevstudios-abilities-manager-ui' ) }
				</Button>
			</div>

			<div className="agent-guardrails__table-scroll">
				<table className="agent-guardrails__grid agent-guardrails__log-table">
					<thead>
						<tr>
							<th>
								{ __(
									'When',
									'webdevstudios-abilities-manager-ui'
								) }
							</th>
							<th>
								{ __(
									'Who',
									'webdevstudios-abilities-manager-ui'
								) }
							</th>
							<th>
								{ __(
									'Ability',
									'webdevstudios-abilities-manager-ui'
								) }
							</th>
							<th>
								{ __(
									'Outcome',
									'webdevstudios-abilities-manager-ui'
								) }
							</th>
							<th>
								{ __(
									'Why',
									'webdevstudios-abilities-manager-ui'
								) }
							</th>
							<th>
								{ __(
									'Via',
									'webdevstudios-abilities-manager-ui'
								) }
							</th>
							<th>
								{ __(
									'Input',
									'webdevstudios-abilities-manager-ui'
								) }
							</th>
						</tr>
					</thead>
					<tbody>
						{ entries.map( ( entry ) => (
							<tr key={ entry.id }>
								<td className="agent-guardrails__log-when">
									{ dateI18n( format, entry.created_at ) }
								</td>
								<td>
									{ entry.user_id
										? userName(
												entry.user_id,
												entry.user_name
											)
										: __(
												'Logged out',
												'webdevstudios-abilities-manager-ui'
											) }
									{ entry.is_agent && (
										<span className="agent-guardrails__badge is-agent">
											{ __(
												'AI',
												'webdevstudios-abilities-manager-ui'
											) }
										</span>
									) }
								</td>
								<td>
									{ labels[ entry.ability ] && (
										<span className="agent-guardrails__log-ability">
											{ labels[ entry.ability ] }
										</span>
									) }
									{ entry.ability && (
										<code className="agent-guardrails__name">
											{ entry.ability }
										</code>
									) }
								</td>
								<td>
									<span
										className={ `agent-guardrails__outcome is-${ entry.outcome }` }
									>
										<span
											className="agent-guardrails__dot"
											aria-hidden="true"
										/>
										{ OUTCOMES[ entry.outcome ] ||
											entry.outcome }
									</span>
								</td>
								<td>
									{ REASONS[ entry.reason ] || entry.reason }
									{ entry.detail &&
									'role_rule' === entry.reason
										? ` (${ entry.detail })`
										: '' }
									{ entry.target_label
										? ` (${ entry.target_label })`
										: '' }
								</td>
								<td>
									<span className="agent-guardrails__channel">
										{ CHANNELS[ entry.channel ] ||
											entry.channel }
									</span>
								</td>
								<td>
									{ entry.input_summary && (
										<code className="agent-guardrails__input">
											{ entry.input_summary }
										</code>
									) }
								</td>
							</tr>
						) ) }
						{ ! loading && ! entries.length && (
							<tr>
								<td
									colSpan="7"
									className="agent-guardrails__empty-state"
								>
									{ __(
										'No activity yet. When an AI app tries something on this site, it shows up here.',
										'webdevstudios-abilities-manager-ui'
									) }
								</td>
							</tr>
						) }
					</tbody>
				</table>
			</div>

			<div className="agent-guardrails__more">
				{ loading && <Spinner /> }
				{ ! loading && before && (
					<Button
						variant="secondary"
						onClick={ () => load( before ) }
					>
						{ __(
							'Load older entries',
							'webdevstudios-abilities-manager-ui'
						) }
					</Button>
				) }
			</div>
		</section>
	);
}
