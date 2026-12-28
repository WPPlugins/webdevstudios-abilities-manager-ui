/**
 * Small shared pieces of the screen's visual language: the brand mark, the
 * access level badge, and the Read / Change / Delete indicator.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { isGuess } from './labels';

/**
 * What each site default or access level lets AI do.
 */
const CAPS = {
	off: { read: false, change: false, delete: false },
	none: { read: false, change: false, delete: false },
	'read-only': { read: true, change: false, delete: false },
	'look-up': { read: true, change: false, delete: false },
	recommended: { read: true, change: true, delete: false },
	'no-delete': { read: true, change: true, delete: false },
};

/**
 * Visual tone for each level, shared by badges and indicators.
 */
const TONES = {
	off: 'off',
	none: 'off',
	'read-only': 'read',
	'look-up': 'read',
	recommended: 'change',
	'no-delete': 'change',
};

/**
 * Tone for a level key.
 *
 * @param {string} level Default or access level key.
 * @return {string} Tone.
 */
export const toneFor = ( level ) => TONES[ level ] || 'custom';

/**
 * Shield mark used in the header.
 */
export function BrandMark() {
	return (
		<svg
			className="agent-guardrails__mark"
			viewBox="0 0 32 32"
			width="32"
			height="32"
			aria-hidden="true"
			focusable="false"
		>
			<path
				d="M16 2.5 4.5 6.8v8.4c0 7.2 4.9 12.4 11.5 14.3 6.6-1.9 11.5-7.1 11.5-14.3V6.8L16 2.5Z"
				fill="currentColor"
			/>
			<path
				d="M9.5 14.5h13M9.5 19h13"
				stroke="#fff"
				strokeWidth="2.2"
				strokeLinecap="round"
			/>
			<path
				d="M12 12v9.5M20 12v9.5"
				stroke="#fff"
				strokeWidth="2.2"
				strokeLinecap="round"
			/>
		</svg>
	);
}

/**
 * Pill naming an access level, colored by what it allows.
 *
 * @param {Object} props          Props.
 * @param {string} props.level    Default or access level key, for the color.
 * @param {string} props.children Label.
 */
export function LevelBadge( { level, children } ) {
	return (
		<span
			className={ `agent-guardrails__level-badge is-${ toneFor(
				level
			) }` }
		>
			{ children }
		</span>
	);
}

/**
 * Read / Change / Delete, each shown as on or off, so nobody has to open
 * details to learn what a level means.
 *
 * @param {Object}  props       Props.
 * @param {string}  props.level Default or access level key.
 * @param {Object}  props.caps  Explicit capabilities, instead of a level.
 * @param {boolean} props.small Compact version, for tables.
 */
export function Capabilities( { level, caps, small = false } ) {
	const value = caps || CAPS[ level ];

	if ( ! value ) {
		return null;
	}

	const items = [
		{
			key: 'read',
			icon: 'visibility',
			label: __( 'Read', 'webdevstudios-abilities-manager-ui' ),
		},
		{
			key: 'change',
			icon: 'edit',
			label: __( 'Change', 'webdevstudios-abilities-manager-ui' ),
		},
		{
			key: 'delete',
			icon: 'trash',
			label: __( 'Delete', 'webdevstudios-abilities-manager-ui' ),
		},
	];

	return (
		<ul className={ `agent-guardrails__caps${ small ? ' is-small' : '' }` }>
			{ items.map( ( item ) => (
				<li
					key={ item.key }
					className={ `is-${ item.key } ${
						value[ item.key ] ? 'is-on' : 'is-off'
					}` }
				>
					<span
						className={ `dashicons dashicons-${ item.icon }` }
						aria-hidden="true"
					/>
					<span>{ item.label }</span>
					<span className="screen-reader-text">
						{ value[ item.key ]
							? __(
									'allowed',
									'webdevstudios-abilities-manager-ui'
								)
							: __(
									'not allowed',
									'webdevstudios-abilities-manager-ui'
								) }
					</span>
				</li>
			) ) }
		</ul>
	);
}

/**
 * How a request from an AI app is checked: Guardrails first, then WordPress's
 * own permissions. Makes clear Guardrails only ever narrows access.
 */
export function HowItWorks() {
	const steps = [
		{
			key: 'ask',
			icon: 'format-chat',
			title: __( 'An AI app asks', 'webdevstudios-abilities-manager-ui' ),
			text: __(
				'For example, to delete a post for Ellie.',
				'webdevstudios-abilities-manager-ui'
			),
		},
		{
			key: 'guardrails',
			icon: 'shield',
			title: __(
				'Abilities Manager UI checks',
				'webdevstudios-abilities-manager-ui'
			),
			text: __(
				'Is AI allowed to do this for Ellie? Set on this page.',
				'webdevstudios-abilities-manager-ui'
			),
		},
		{
			key: 'wordpress',
			icon: 'wordpress',
			title: __(
				'WordPress checks',
				'webdevstudios-abilities-manager-ui'
			),
			text: __(
				'Can Ellie do this in WordPress? That’s set by Ellie’s role, and Abilities Manager UI never changes it.',
				'webdevstudios-abilities-manager-ui'
			),
		},
		{
			key: 'done',
			icon: 'yes',
			title: __(
				'Only then it happens',
				'webdevstudios-abilities-manager-ui'
			),
			text: __(
				'If either check says no, nothing happens.',
				'webdevstudios-abilities-manager-ui'
			),
		},
	];

	return (
		<section
			className="agent-guardrails__how"
			aria-labelledby="agent-guardrails-how-title"
		>
			<div className="agent-guardrails__how-text">
				<h2 id="agent-guardrails-how-title">
					{ __(
						'Abilities Manager UI Only Limits AI, Never Adds Permissions',
						'webdevstudios-abilities-manager-ui'
					) }
				</h2>
				<p>
					{ __(
						'Every AI action has to pass two checks. Allowing something here doesn’t give anyone a new WordPress permission: turning on Delete for Subscribers won’t let a Subscriber’s AI delete anything, because Subscribers can’t delete in WordPress.',
						'webdevstudios-abilities-manager-ui'
					) }
				</p>
			</div>
			<ol className="agent-guardrails__how-steps">
				{ steps.map( ( step ) => (
					<li key={ step.key } className={ `is-${ step.key }` }>
						<span
							className={ `dashicons dashicons-${ step.icon }` }
							aria-hidden="true"
						/>
						<strong>{ step.title }</strong>
						<span>{ step.text }</span>
					</li>
				) ) }
			</ol>
		</section>
	);
}

/**
 * One-line reminder that allowing something here can't exceed WordPress.
 *
 * @param {Object} props          Props.
 * @param {string} props.children Text.
 */
export function LimitNote( { children } ) {
	return (
		<p className="agent-guardrails__limit-note">
			<span className="dashicons dashicons-lock" aria-hidden="true" />
			<span>{ children }</span>
		</p>
	);
}

/**
 * The three access levels, in the words used everywhere. Keys are the site
 * default keys; people's presets map onto them with PRESET_FOR_LEVEL.
 */
export const LEVELS = [
	{
		key: 'off',
		label: __( 'All off', 'webdevstudios-abilities-manager-ui' ),
		description: __(
			'AI can’t use any ability.',
			'webdevstudios-abilities-manager-ui'
		),
	},
	{
		key: 'read-only',
		label: __( 'Read only', 'webdevstudios-abilities-manager-ui' ),
		description: __(
			'AI can view and search content, like listing posts or opening an order. It can’t change anything.',
			'webdevstudios-abilities-manager-ui'
		),
	},
	{
		key: 'recommended',
		label: __(
			'Make changes, never delete',
			'webdevstudios-abilities-manager-ui'
		),
		description: __(
			'AI can view, create, and edit content. Deleting stays off.',
			'webdevstudios-abilities-manager-ui'
		),
		recommended: true,
	},
];

/**
 * A person's preset for each level, and back.
 */
export const PRESET_FOR_LEVEL = {
	off: 'nothing',
	'read-only': 'look-up',
	recommended: 'no-delete',
};

export const LEVEL_FOR_PRESET = {
	none: 'off',
	nothing: 'off',
	'look-up': 'read-only',
	'no-delete': 'recommended',
};

/**
 * Pick one of three levels. The level that would apply anyway (the site
 * default for a role, the role's level for a person) is tagged, and choosing
 * it means "follow", so there's never a duplicate option.
 *
 * @param {Object}   props               Props.
 * @param {string}   props.selected      Selected level key, or '' for none (custom).
 * @param {string}   props.inherited     Level that applies when following.
 * @param {boolean}  props.following     Whether it currently follows.
 * @param {string}   props.inheritedName Where it comes from, such as "Site default".
 * @param {string}   props.followText    Line shown while following.
 * @param {string}   props.ownText       Line shown when set here.
 * @param {string}   props.followLabel   Button to go back to following.
 * @param {boolean}  props.disabled      Saving.
 * @param {Function} props.onChoose      ( key ) => void, for a level other than the inherited one.
 * @param {Function} props.onFollow      Go back to following.
 * @param {Object}   props.extra         Actions on beyond the selected level: { count, risky }.
 * @param {Object}   props.unavailable   Levels that can't be picked, keyed by level, with the reason.
 */
export function LevelPicker( {
	selected,
	inherited,
	following,
	inheritedName,
	followText,
	ownText,
	followLabel,
	disabled,
	onChoose,
	onFollow,
	extra = null,
	unavailable = {},
} ) {
	const extraCount = selected && extra ? extra.count : 0;
	const extraRisky = extraCount ? extra.risky : 0;
	let extraText = '';

	if ( extraRisky ) {
		extraText = sprintf(
			/* translators: 1: Number of actions on beyond the level. 2: How many of them are in the Danger Zone. */
			_n(
				'%1$d more action is also on, %2$d of them in the Danger Zone.',
				'%1$d more actions are also on, %2$d of them in the Danger Zone.',
				extraCount,
				'webdevstudios-abilities-manager-ui'
			),
			extraCount,
			extraRisky
		);
	} else if ( extraCount ) {
		extraText = sprintf(
			/* translators: %d: Number of actions on beyond the level. */
			_n(
				'%d more action is also on.',
				'%d more actions are also on.',
				extraCount,
				'webdevstudios-abilities-manager-ui'
			),
			extraCount
		);
	}

	return (
		<div className="agent-guardrails__picker">
			<div
				className="agent-guardrails__picker-options"
				role="radiogroup"
				aria-label={ __(
					'What AI can do',
					'webdevstudios-abilities-manager-ui'
				) }
			>
				{ LEVELS.map( ( item ) => {
					const isSelected = selected === item.key;
					const reason = unavailable[ item.key ] || '';

					return (
						<button
							key={ item.key }
							type="button"
							role="radio"
							aria-checked={ isSelected }
							disabled={ disabled || !! reason }
							className={ `agent-guardrails__option is-${ toneFor(
								item.key
							) }${ isSelected ? ' is-selected' : '' }${
								reason ? ' is-unavailable' : ''
							}` }
							onClick={ () =>
								item.key === inherited
									? onFollow()
									: onChoose( item.key )
							}
						>
							<span className="agent-guardrails__option-head">
								<span
									className="agent-guardrails__radio"
									aria-hidden="true"
								/>
								<span className="agent-guardrails__option-title">
									{ item.label }
								</span>
							</span>
							<span className="agent-guardrails__option-tags">
								{ item.key === inherited && (
									<span className="agent-guardrails__tag is-inherited">
										{ inheritedName }
									</span>
								) }
								{ isSelected && extraCount > 0 && (
									<span
										className={ `agent-guardrails__tag ${
											extraRisky
												? 'is-danger'
												: 'is-warning'
										}` }
									>
										{ extraRisky
											? sprintf(
													/* translators: %d: Number of actions. */
													_n(
														'+%d that deletes',
														'+%d that delete',
														extraRisky,
														'webdevstudios-abilities-manager-ui'
													),
													extraRisky
												)
											: sprintf(
													/* translators: %d: Number of actions. */
													_n(
														'+%d action',
														'+%d actions',
														extraCount,
														'webdevstudios-abilities-manager-ui'
													),
													extraCount
												) }
									</span>
								) }
								{ item.recommended && ! reason && (
									<span className="agent-guardrails__tag">
										{ __(
											'Recommended',
											'webdevstudios-abilities-manager-ui'
										) }
									</span>
								) }
							</span>
							<span className="agent-guardrails__option-text">
								{ reason || item.description }
							</span>
							{ ! reason && (
								<Capabilities level={ item.key } small />
							) }
						</button>
					);
				} ) }
			</div>
			<p
				className={ `agent-guardrails__picker-status${
					following ? ' is-following' : ''
				}` }
			>
				<span
					className={ `dashicons dashicons-${
						following ? 'admin-links' : 'edit'
					}` }
					aria-hidden="true"
				/>
				<span>
					{ following ? followText : ownText }
					{ extraText && (
						<strong
							className={ `agent-guardrails__picker-extra${
								extraRisky ? ' is-danger' : ''
							}` }
						>
							{ ` ${ extraText }` }
						</strong>
					) }
				</span>
				{ ! following && (
					<button
						type="button"
						className="agent-guardrails__text-button"
						disabled={ disabled }
						onClick={ onFollow }
					>
						{ followLabel }
					</button>
				) }
			</p>
		</div>
	);
}

/**
 * The top of a role or person editor, saying plainly which one it is.
 *
 * @param {Object} props          Props.
 * @param {string} props.kind     'role', 'person', or 'agent'.
 * @param {string} props.name     Role or person name.
 * @param {string} props.subtitle What this screen controls.
 * @param {Array}  props.meta     Short facts shown after the kind.
 */
export function EditorHeader( { kind, name, subtitle, meta = [] } ) {
	const kinds = {
		role: __( 'Editing a role', 'webdevstudios-abilities-manager-ui' ),
		person: __(
			'Editing one person',
			'webdevstudios-abilities-manager-ui'
		),
		agent: __(
			'Editing an agent account',
			'webdevstudios-abilities-manager-ui'
		),
	};

	return (
		<div className={ `agent-guardrails__editor-head is-${ kind }` }>
			<span className="agent-guardrails__editor-icon" aria-hidden="true">
				{ 'person' === kind ? (
					( name || '?' ).charAt( 0 ).toUpperCase()
				) : (
					<span
						className={ `dashicons dashicons-${
							'role' === kind ? 'groups' : 'admin-generic'
						}` }
					/>
				) }
			</span>
			<div>
				<p className="agent-guardrails__editor-kind">
					<span className="agent-guardrails__kind-pill">
						{ kinds[ kind ] }
					</span>
					{ meta.filter( Boolean ).map( ( item ) => (
						<span key={ item } className="agent-guardrails__meta">
							{ item }
						</span>
					) ) }
				</p>
				<h2>{ name }</h2>
				<p className="agent-guardrails__editor-sub">{ subtitle }</p>
			</div>
		</div>
	);
}

/**
 * Sets every action from one plugin at once, and shows where it stands.
 *
 * Actions sorted by a guess from their name are left out: "Set all" never turns
 * one on, so callers must skip them too (see isGuess). Off still turns them off.
 *
 * @param {Object}        props           Props.
 * @param {Array<Object>} props.abilities The plugin's actions (no Danger Zone ones).
 * @param {Function}      props.isOn      ( ability ) => boolean.
 * @param {boolean}       props.disabled  Saving.
 * @param {Function}      props.onSet     ( 'off' | 'read' | 'change' ) => void.
 * @param {boolean}       props.readsOnly The role can only read in WordPress, so "Read and change" isn't offered.
 */
export function PluginLevel( {
	abilities,
	isOn,
	disabled,
	onSet,
	readsOnly = false,
} ) {
	const guesses = abilities.filter( isGuess );
	const sure = abilities.filter( ( ability ) => ! isGuess( ability ) );
	const isRead = ( ability ) => 'read' === ability.bucket;
	const reads = sure.filter( isRead );
	const others = sure.filter( ( ability ) => ! isRead( ability ) );
	const allOn = ( list ) => list.every( isOn );
	const allOff = ( list ) => ! list.some( isOn );

	let current = 'mixed';
	if ( allOff( abilities ) ) {
		current = 'off';
	} else if ( ! sure.length || ! allOff( guesses ) ) {
		current = 'mixed';
	} else if ( allOn( sure ) ) {
		current = 'change';
	} else if ( allOn( reads ) && allOff( others ) ) {
		current = 'read';
	}

	const options = [
		{
			key: 'off',
			label: __( 'Off', 'webdevstudios-abilities-manager-ui' ),
		},
		{
			key: 'read',
			label: __( 'Read only', 'webdevstudios-abilities-manager-ui' ),
		},
		{
			key: 'change',
			label: __(
				'Read and change',
				'webdevstudios-abilities-manager-ui'
			),
		},
	].filter(
		// A plugin with only one kind of action doesn't need both.
		( option ) =>
			'off' === option.key ||
			( 'read' === option.key && reads.length && others.length ) ||
			( 'change' === option.key &&
				( readsOnly
					? ! others.length && reads.length
					: others.length || reads.length ) )
	);

	return (
		<div className="agent-guardrails__plugin-level">
			<span className="agent-guardrails__plugin-level-label">
				{ 'mixed' === current
					? __(
							'Mixed. Set all:',
							'webdevstudios-abilities-manager-ui'
						)
					: __( 'Set all:', 'webdevstudios-abilities-manager-ui' ) }
			</span>
			<div className="agent-guardrails__segmented" role="group">
				{ options.map( ( option ) => (
					<button
						key={ option.key }
						type="button"
						aria-pressed={ current === option.key }
						disabled={ disabled }
						className={ current === option.key ? 'is-active' : '' }
						onClick={ () => onSet( option.key ) }
					>
						{ ! others.length && 'change' === option.key
							? __( 'Read', 'webdevstudios-abilities-manager-ui' )
							: option.label }
					</button>
				) ) }
			</div>
			{ guesses.length > 0 && (
				<span className="agent-guardrails__muted-text">
					{ __(
						'Guessed actions aren’t included. Switch those on one at a time.',
						'webdevstudios-abilities-manager-ui'
					) }
				</span>
			) }
		</div>
	);
}
