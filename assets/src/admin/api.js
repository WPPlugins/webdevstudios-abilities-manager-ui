/**
 * Calls to the Abilities Manager UI REST API. The core apiFetch nonce middleware
 * authenticates every request.
 */
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';

const config = window.agentGuardrailsAdmin || {};
const base = `/${ config.restNamespace || 'agent-guardrails/v1' }`;

/**
 * Abilities seen while rendering the admin page, including ones registered only there.
 *
 * @type {Array<Object>}
 */
export const adminAbilities = config.adminAbilities || [];

export const getState = () => apiFetch( { path: `${ base }/state` } );

export const saveRules = ( changes, confirmDanger = false ) =>
	apiFetch( {
		path: `${ base }/rules`,
		method: 'POST',
		data: { changes, confirm_danger: confirmDanger },
	} );

export const saveClassification = ( ability, bucket, confirm = false ) =>
	apiFetch( {
		path: `${ base }/classifications`,
		method: 'POST',
		data: { ability, bucket, confirm },
	} );

export const saveReviews = ( abilities, state ) =>
	apiFetch( {
		path: `${ base }/reviews`,
		method: 'POST',
		data: { abilities, state },
	} );

export const saveRoleDefault = ( role, baseline ) =>
	apiFetch( {
		path: `${ base }/role-defaults`,
		method: 'POST',
		data: { role, baseline },
	} );

export const saveSetup = ( baseline ) =>
	apiFetch( {
		path: `${ base }/setup`,
		method: 'POST',
		data: { baseline },
	} );

export const saveEmergencyStop = ( enabled ) =>
	apiFetch( {
		path: `${ base }/settings`,
		method: 'POST',
		data: { emergency_stop: enabled },
	} );

export const getEffective = ( userId ) =>
	apiFetch( {
		path: addQueryArgs( `${ base }/effective`, { user_id: userId } ),
	} );

export const getLog = ( filters ) =>
	apiFetch( { path: addQueryArgs( `${ base }/log`, filters ) } );

/**
 * Merges the REST and admin-page ability lists by name.
 *
 * @param {Array<Object>} restAbilities Abilities seen during a REST request.
 * @return {Array<Object>} Every ability seen in either context.
 */
export function mergeAbilities( restAbilities ) {
	const byName = new Map();

	[ ...restAbilities, ...adminAbilities ].forEach( ( ability ) => {
		if ( ! byName.has( ability.name ) ) {
			byName.set( ability.name, ability );
		}
	} );

	return [ ...byName.values() ].sort(
		( a, b ) =>
			a.category.localeCompare( b.category ) ||
			a.name.localeCompare( b.name )
	);
}

export const createAgent = ( data ) =>
	apiFetch( { path: `${ base }/agents`, method: 'POST', data } );

export const deleteAgent = ( id ) =>
	apiFetch( { path: `${ base }/agents/${ id }`, method: 'DELETE' } );

export const applyPreset = ( id, preset ) =>
	apiFetch( {
		path: `${ base }/agents/${ id }/preset`,
		method: 'POST',
		data: { preset },
	} );

export const disconnectAgent = ( id ) =>
	apiFetch( {
		path: `${ base }/agents/${ id }/connections`,
		method: 'DELETE',
	} );

export const searchUsers = ( search ) =>
	apiFetch( { path: addQueryArgs( `${ base }/users`, { search } ) } );
