/**
 * WebDevStudios branding: the footer bar and the AI services card.
 * Plain links only; nothing loads from or reports to another site.
 */
import apiFetch from '@wordpress/api-fetch';
import { Button } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

const branding = window.agentGuardrailsAdmin?.branding || {};
const links = branding.links || {};

function External( { href, className, children } ) {
	return (
		<a
			href={ href }
			className={ className }
			target="_blank"
			rel="noopener noreferrer"
		>
			{ children }
			<span className="screen-reader-text">
				{ __(
					'(opens in a new tab)',
					'webdevstudios-abilities-manager-ui'
				) }
			</span>
		</a>
	);
}

/**
 * A pitch for WebDevStudios' AI work. Each person can hide it for good.
 */
export function ServicesCard() {
	const [ hidden, setHidden ] = useState( !! branding.hideServices );

	if ( hidden || ! links.cardServices ) {
		return null;
	}

	const hide = () => {
		setHidden( true );
		// If saving fails it only comes back on the next visit, so stay quiet.
		apiFetch( {
			path: '/wp/v2/users/me',
			method: 'POST',
			data: { meta: { agent_guardrails_hide_services: true } },
		} ).catch( () => {} );
	};

	return (
		<aside
			className="agent-guardrails__services"
			aria-label={ __(
				'WebDevStudios services',
				'webdevstudios-abilities-manager-ui'
			) }
		>
			<div className="agent-guardrails__services-body">
				<div className="agent-guardrails__services-brand">
					{ branding.logo && (
						<a
							href={ links.cardWds }
							className="agent-guardrails__services-logo"
							target="_blank"
							rel="noopener noreferrer"
						>
							<img
								src={ branding.logo }
								alt={ __(
									'WebDevStudios (opens in a new tab)',
									'webdevstudios-abilities-manager-ui'
								) }
								width="87"
								height="22"
							/>
						</a>
					) }
					<p className="agent-guardrails__eyebrow">
						{ __(
							'From the team behind Abilities Manager UI',
							'webdevstudios-abilities-manager-ui'
						) }
					</p>
				</div>
				<h2>
					{ __(
						'Bringing AI agents into WordPress?',
						'webdevstudios-abilities-manager-ui'
					) }
				</h2>
				<p>
					{ __(
						'WebDevStudios builds MCP integrations, custom abilities, and AI workflows for WordPress, with the same care for safety that went into this plugin.',
						'webdevstudios-abilities-manager-ui'
					) }
				</p>
			</div>
			<div className="agent-guardrails__services-actions">
				<Button
					variant="primary"
					href={ links.cardServices }
					target="_blank"
					rel="noopener noreferrer"
				>
					{ __(
						'Talk to us about AI',
						'webdevstudios-abilities-manager-ui'
					) }
				</Button>
				<External
					href={ links.cardWds }
					className="agent-guardrails__services-link"
				>
					{ __(
						'About WebDevStudios',
						'webdevstudios-abilities-manager-ui'
					) }
				</External>
			</div>
			<Button
				className="agent-guardrails__services-hide"
				icon="no-alt"
				size="small"
				label={ __(
					'Hide this',
					'webdevstudios-abilities-manager-ui'
				) }
				onClick={ hide }
			/>
		</aside>
	);
}

/**
 * "Built by WebDevStudios" plus help links, under the app.
 */
export function Footer() {
	if ( ! links.wds ) {
		return null;
	}

	return (
		<footer className="agent-guardrails__footer">
			<div className="agent-guardrails__footer-brand">
				<span>
					{ __( 'Built by', 'webdevstudios-abilities-manager-ui' ) }
				</span>
				<External
					href={ links.wds }
					className="agent-guardrails__footer-wds"
				>
					WebDevStudios
				</External>
				{ branding.version && (
					<span className="agent-guardrails__footer-version">
						{ sprintf(
							/* translators: %s: Plugin version. */
							__(
								'Version %s',
								'webdevstudios-abilities-manager-ui'
							),
							branding.version
						) }
					</span>
				) }
			</div>
			<nav
				className="agent-guardrails__footer-links"
				aria-label={ __(
					'Help and support',
					'webdevstudios-abilities-manager-ui'
				) }
			>
				<External href={ links.docs }>
					{ __( 'Docs', 'webdevstudios-abilities-manager-ui' ) }
				</External>
				<External href={ links.support }>
					{ __( 'Support', 'webdevstudios-abilities-manager-ui' ) }
				</External>
				<External href={ links.review }>
					{ __(
						'Rate on WordPress.org',
						'webdevstudios-abilities-manager-ui'
					) }
				</External>
				<External
					href={ links.footerHelp }
					className="agent-guardrails__footer-cta"
				>
					{ __(
						'Need help with AI on WordPress? Talk to WDS',
						'webdevstudios-abilities-manager-ui'
					) }
					<span aria-hidden="true"> →</span>
				</External>
			</nav>
		</footer>
	);
}
