/**
 * The screen: emergency stop, setup, and the Roles & People, Abilities, and Activity Log tabs.
 */
import {
	Button,
	Modal,
	Notice,
	Spinner,
	TabPanel,
} from '@wordpress/components';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import CatalogTab from './CatalogTab';
import PeopleTab from './PeopleTab';
import LogTab from './LogTab';
import Overview from './Overview';
import Setup from './Setup';
import { BrandMark } from './ui';
import { Footer, ServicesCard } from './Branding';
import { getState, mergeAbilities, saveEmergencyStop } from './api';

// The open tab lives in ?tab=, so every tab has a link of its own. The first
// tab is the default and needs none. Keep in step with Page::TABS in PHP.
const TAB_NAMES = [ 'agents', 'abilities', 'log' ];
const DEFAULT_TAB = TAB_NAMES[ 0 ];
const PAGE_SLUG = 'agent-guardrails';
const SUBMENU = `#toplevel_page_${ PAGE_SLUG } .wp-submenu`;

/**
 * The tab a URL asks for, or null when the URL isn't this screen.
 *
 * @param {string} href URL.
 * @return {string|null} Tab name.
 */
function tabFromUrl( href ) {
	const url = new URL( href, window.location.href );

	if ( PAGE_SLUG !== url.searchParams.get( 'page' ) ) {
		return null;
	}

	const tab = url.searchParams.get( 'tab' );
	return TAB_NAMES.includes( tab ) ? tab : DEFAULT_TAB;
}

/**
 * This page's URL with a tab open.
 *
 * @param {string} tab Tab name.
 * @return {string} URL.
 */
function urlForTab( tab ) {
	const url = new URL( window.location.href );

	if ( DEFAULT_TAB === tab ) {
		url.searchParams.delete( 'tab' );
	} else {
		url.searchParams.set( 'tab', tab );
	}

	return url.href;
}

/**
 * Marks the tab's item current in the admin menu, as WordPress does on load.
 *
 * @param {string} tab Tab name.
 */
function markSubmenu( tab ) {
	document.querySelectorAll( `${ SUBMENU } li` ).forEach( ( item ) => {
		const link = item.querySelector( 'a' );

		if ( ! link ) {
			return;
		}

		const current = tabFromUrl( link.href ) === tab;
		item.classList.toggle( 'current', current );
		link.classList.toggle( 'current', current );

		if ( current ) {
			link.setAttribute( 'aria-current', 'page' );
		} else {
			link.removeAttribute( 'aria-current' );
		}
	} );
}

const initialTab = tabFromUrl( window.location.href ) || DEFAULT_TAB;

export default function App() {
	const [ state, setState ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ confirmingStop, setConfirmingStop ] = useState( false );
	const [ savingStop, setSavingStop ] = useState( false );
	const [ tab, setTab ] = useState( initialTab );
	// Bumped to reopen the tabs on `tab` when it changes outside them (the
	// admin menu, Back, Forward), since TabPanel only reads it when it mounts.
	const [ tabsKey, setTabsKey ] = useState( 0 );
	const firstSync = useRef( true );
	// Set when the Abilities tab opens a role: { role, search, danger, n }.
	const [ jump, setJump ] = useState( null );
	// A role or person is open on Roles & People, so the overview shrinks.
	const [ editing, setEditing ] = useState( false );
	// Null until state loads; then open on its own until setup is done.
	const [ showSetup, setShowSetup ] = useState( null );

	const load = useCallback( () => {
		setError( '' );
		return getState()
			.then( ( data ) =>
				setState( {
					...data,
					abilities: mergeAbilities( data.abilities ),
				} )
			)
			.catch( ( err ) => setError( err.message ) );
	}, [] );

	useEffect( () => {
		load();
	}, [ load ] );

	// Open a tab from outside the tab bar.
	const goToTab = useCallback( ( name ) => {
		setTab( name );
		setTabsKey( ( n ) => n + 1 );
	}, [] );

	// Keep the URL and the admin menu on the open tab. Each switch is a history
	// entry, so Back returns to the previous tab; the first sync only tidies
	// the URL, such as dropping an unknown ?tab=.
	useEffect( () => {
		const href = urlForTab( tab );

		if ( href !== window.location.href ) {
			const method = firstSync.current ? 'replaceState' : 'pushState';
			window.history[ method ]( { tab }, '', href );
		}

		firstSync.current = false;
		markSubmenu( tab );
	}, [ tab ] );

	useEffect( () => {
		const onPopState = () =>
			goToTab( tabFromUrl( window.location.href ) || DEFAULT_TAB );

		// The admin menu's tab links switch tabs here instead of reloading the
		// page. Clicks that open a new tab or window are left to the browser.
		const onClick = ( event ) => {
			const link = event.target.closest( `${ SUBMENU } a` );

			if (
				! link ||
				event.defaultPrevented ||
				0 !== event.button ||
				event.metaKey ||
				event.ctrlKey ||
				event.shiftKey ||
				event.altKey
			) {
				return;
			}

			const name = tabFromUrl( link.href );

			if ( name ) {
				event.preventDefault();
				goToTab( name );
			}
		};

		window.addEventListener( 'popstate', onPopState );
		document.addEventListener( 'click', onClick );

		return () => {
			window.removeEventListener( 'popstate', onPopState );
			document.removeEventListener( 'click', onClick );
		};
	}, [ goToTab ] );

	useEffect( () => {
		if ( state && null === showSetup ) {
			setShowSetup( ! state.setup_done );
		}
	}, [ state, showSetup ] );

	const waitingCount = state
		? state.abilities.filter(
				( ability ) => ! ability.gateway && 'new' === ability.review
			).length
		: 0;

	const setStop = ( enabled ) => {
		setSavingStop( true );
		saveEmergencyStop( enabled )
			.then( ( data ) =>
				setState( ( prev ) => ( {
					...prev,
					emergency_stop: data.emergency_stop,
				} ) )
			)
			.catch( ( err ) => setError( err.message ) )
			.finally( () => {
				setSavingStop( false );
				setConfirmingStop( false );
			} );
	};

	return (
		<div className="agent-guardrails">
			<div className="agent-guardrails__header">
				<div className="agent-guardrails__brand">
					<BrandMark />
					<div>
						<h1>
							{ __(
								'Abilities Manager UI',
								'webdevstudios-abilities-manager-ui'
							) }
						</h1>
						<p>
							{ __(
								'Choose which abilities AI apps can use on this site. Abilities Manager UI only limits AI: it never changes anyone’s WordPress permissions.',
								'webdevstudios-abilities-manager-ui'
							) }
						</p>
					</div>
				</div>
				{ state && ! state.emergency_stop && (
					<Button
						variant="secondary"
						isDestructive
						icon="controls-pause"
						className="agent-guardrails__pause"
						onClick={ () => setConfirmingStop( true ) }
					>
						{ __(
							'Pause all AI',
							'webdevstudios-abilities-manager-ui'
						) }
					</Button>
				) }
			</div>
			<hr className="wp-header-end" />

			{ state?.emergency_stop && (
				<Notice status="error" isDismissible={ false }>
					<strong>
						{ __(
							'All AI is paused.',
							'webdevstudios-abilities-manager-ui'
						) }
					</strong>{ ' ' }
					{ __(
						'No AI app can use an ability until you resume it. Requests an AI app sends straight to the WordPress REST API aren’t covered.',
						'webdevstudios-abilities-manager-ui'
					) }{ ' ' }
					<Button
						variant="link"
						onClick={ () => setStop( false ) }
						disabled={ savingStop }
					>
						{ __( 'Resume', 'webdevstudios-abilities-manager-ui' ) }
					</Button>
				</Notice>
			) }

			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }

			{ state && (
				<Overview
					state={ state }
					compact={ editing }
					onChange={ () => setShowSetup( true ) }
					onShowPeople={ () => {
						setTab( 'agents' );
						setJump( { n: Date.now() } );
					} }
				/>
			) }

			{ state && showSetup && (
				<Setup
					state={ state }
					onClose={ () => setShowSetup( false ) }
					onSaved={ ( data ) => {
						setState( ( prev ) => ( { ...prev, ...data } ) );
						setShowSetup( false );
					} }
				/>
			) }

			{ ! state && ! error && <Spinner /> }

			{ state && (
				<TabPanel
					key={ `${ jump?.n || 0 }-${ tabsKey }` }
					className="agent-guardrails__tabs"
					initialTabName={ tab }
					onSelect={ setTab }
					tabs={ [
						{
							name: 'agents',
							title: __(
								'Roles & People',
								'webdevstudios-abilities-manager-ui'
							),
						},
						{
							name: 'abilities',
							title: waitingCount
								? sprintf(
										/* translators: %d: Number of new abilities. */
										__(
											'Abilities · %d new',
											'webdevstudios-abilities-manager-ui'
										),
										waitingCount
									)
								: __(
										'Abilities',
										'webdevstudios-abilities-manager-ui'
									),
						},
						{
							name: 'log',
							title: __(
								'Activity Log',
								'webdevstudios-abilities-manager-ui'
							),
						},
					] }
				>
					{ ( current ) => {
						if ( 'agents' === current.name ) {
							return (
								<PeopleTab
									state={ state }
									setState={ setState }
									reload={ load }
									onError={ setError }
									onEditing={ setEditing }
									jump={ jump }
									onJumpUsed={ () =>
										setJump( ( prev ) =>
											prev
												? {
														...prev,
														role: null,
														person: null,
													}
												: prev
										)
									}
								/>
							);
						}

						if ( 'abilities' === current.name ) {
							return (
								<CatalogTab
									state={ state }
									setState={ setState }
									onError={ setError }
									onOpenRole={ ( role, ability, danger ) => {
										setTab( 'agents' );
										setJump( {
											role,
											search: ability,
											danger,
											n: Date.now(),
										} );
									} }
									onOpenPerson={ ( person ) => {
										setTab( 'agents' );
										setJump( {
											person,
											danger: true,
											n: Date.now(),
										} );
									} }
								/>
							);
						}

						return <LogTab state={ state } onError={ setError } />;
					} }
				</TabPanel>
			) }

			{ state && ! editing && <ServicesCard /> }
			{ state && <Footer /> }

			{ confirmingStop && (
				<Modal
					title={ __(
						'Turn on emergency stop?',
						'webdevstudios-abilities-manager-ui'
					) }
					onRequestClose={ () => setConfirmingStop( false ) }
					size="medium"
				>
					<p>
						{ __(
							'Every ability will be blocked for every AI app until you resume it. Requests an AI app sends straight to the WordPress REST API aren’t covered: to stop those, revoke the app’s sign-in, such as its Application Password. People working in WordPress themselves aren’t affected.',
							'webdevstudios-abilities-manager-ui'
						) }
					</p>
					<div className="agent-guardrails__modal-actions">
						<Button
							variant="tertiary"
							onClick={ () => setConfirmingStop( false ) }
						>
							{ __(
								'Cancel',
								'webdevstudios-abilities-manager-ui'
							) }
						</Button>
						<Button
							variant="primary"
							isDestructive
							isBusy={ savingStop }
							disabled={ savingStop }
							onClick={ () => setStop( true ) }
						>
							{ __(
								'Pause all AI',
								'webdevstudios-abilities-manager-ui'
							) }
						</Button>
					</div>
				</Modal>
			) }
		</div>
	);
}
