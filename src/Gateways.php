<?php
/**
 * Abilities that only pass calls through to other abilities.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails;

defined( 'ABSPATH' ) || exit;

/**
 * A gateway is the doorway an AI app uses to reach other abilities, such as
 * MCP Adapter's execute-ability tool. Allowing a gateway grants nothing by
 * itself: the ability it runs still faces its own permission check and
 * Guardrails' rules. So the screen treats gateways as the agent's connection,
 * presets include them, and allowed gateway calls are left out of the log.
 *
 * @since 1.0.0
 */
final class Gateways {

	/**
	 * Gateway names for this request.
	 *
	 * @var array<string, true>|null
	 */
	private static ?array $names = null;

	/**
	 * Names of gateway abilities.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public static function names(): array {
		if ( null === self::$names ) {
			/**
			 * Filters which abilities are gateways: doorways that run other abilities,
			 * which Guardrails still checks one by one.
			 *
			 * Only add an ability here if every ability it runs goes through
			 * WP_Ability::execute() or WP_Ability::check_permissions().
			 *
			 * @since 1.0.0
			 *
			 * @param string[] $names Ability names.
			 */
			$names = (array) apply_filters( 'agent_guardrails_filter_gateway_abilities', Connections::gateways() );

			self::$names = array_fill_keys( array_map( 'strval', $names ), true );
		}

		return array_keys( self::$names );
	}

	/**
	 * Whether an ability is a gateway.
	 *
	 * @since 1.0.0
	 *
	 * @param string $ability Ability name.
	 * @return bool
	 */
	public static function is_gateway( string $ability ): bool {
		if ( null === self::$names ) {
			self::names();
		}

		return isset( self::$names[ $ability ] );
	}

	/**
	 * Forgets the cached list so the filter runs again. For tests.
	 *
	 * @since 1.0.0
	 */
	public static function reset(): void {
		self::$names = null;
		Connections::reset();
	}
}
