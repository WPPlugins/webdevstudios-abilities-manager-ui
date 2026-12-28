<?php
/**
 * Lists every registered ability in the shape the admin screen uses.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Discovery;

use WebDevStudios\AgentGuardrails\Gateways;
use WebDevStudios\AgentGuardrails\Policy\Bucket;
use WebDevStudios\AgentGuardrails\Policy\Classifier;
use WebDevStudios\AgentGuardrails\Policy\PermissionProbe;
use WebDevStudios\AgentGuardrails\Policy\RolePermissions;
use WP_Ability;

defined( 'ABSPATH' ) || exit;

/**
 * Describes abilities and categories, including annotations and source.
 *
 * Annotations are reported as true, false, or null. Null means the ability
 * does not say, and the screen must show it as unknown, never as safe.
 *
 * @since 1.0.0
 */
final class Inventory {

	/**
	 * Creates the inventory.
	 *
	 * @since 1.0.0
	 *
	 * @param SourceTracker $sources Source lookup.
	 */
	public function __construct( private readonly SourceTracker $sources ) {}

	/**
	 * Every registered ability, sorted by category then name.
	 *
	 * The Guardrails screens also ask each ability's own permission check which
	 * roles it lets in. That runs the check, so it's only done when asked for.
	 *
	 * @since 1.0.0
	 *
	 * @param bool $check_roles Whether to ask abilities that don't list permissions which roles they let in.
	 * @return array<int, array<string, mixed>>
	 */
	public function abilities( bool $check_roles = false ): array {
		$choices   = Classifier::choices();
		$abilities = array_map( fn( WP_Ability $ability ) => $this->describe( $ability, $choices, $check_roles ), array_values( wp_get_abilities() ) );

		usort( $abilities, static fn( $a, $b ) => [ $a['category'], $a['name'] ] <=> [ $b['category'], $b['name'] ] );

		return $abilities;
	}

	/**
	 * Every registered category, keyed by slug.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, array{slug: string, label: string, description: string}>
	 */
	public function categories(): array {
		$categories = [];

		foreach ( wp_get_ability_categories() as $category ) {
			$categories[ $category->get_slug() ] = [
				'slug'        => $category->get_slug(),
				'label'       => $category->get_label(),
				'description' => $category->get_description(),
			];
		}

		ksort( $categories );

		return $categories;
	}

	/**
	 * One ability as an array.
	 *
	 * @since 1.0.0
	 *
	 * @param WP_Ability            $ability     Ability.
	 * @param array<string, string> $choices     Admins' "Treat as" choices, by ability name.
	 * @param bool                  $check_roles Whether to ask its permission check which roles it lets in.
	 * @return array<string, mixed>
	 */
	private function describe( WP_Ability $ability, array $choices = [], bool $check_roles = false ): array {
		$annotations  = (array) $ability->get_meta_item( 'annotations', [] );
		$readonly     = self::flag( $annotations['readonly'] ?? null );
		$destructive  = self::flag( $annotations['destructive'] ?? null );
		$capabilities = Classifier::required_capabilities( $ability );
		$sorted       = Classifier::classify( $ability->get_name(), $readonly, $destructive, $choices[ $ability->get_name() ] ?? null, $capabilities );
		$gateway      = Gateways::is_gateway( $ability->get_name() );
		$roles        = $capabilities ? RolePermissions::roles_with( $capabilities ) : null;

		// Nothing listed, so go by the ability's own permission check. Gateways never lock.
		$checked = ! $capabilities && $check_roles && ! $gateway ? PermissionProbe::roles( $ability ) : null;

		if ( $checked ) {
			$capabilities = $checked['needs'];
			$roles        = $checked['roles'];
		}

		return [
			'name'                  => $ability->get_name(),
			'label'                 => $ability->get_label(),
			'description'           => $ability->get_description(),
			'category'              => $ability->get_category(),
			'readonly'              => $readonly,
			'destructive'           => $destructive,
			'bucket'                => $sorted['bucket']->value,
			// Where the bucket came from: annotations, admin, capabilities, name, or none.
			'sorted_by'             => $sorted['source'],
			// The annotations say it's safer than its required permissions or name do, so the stricter guess won.
			'conflict'              => $sorted['conflict'],
			// A Danger Zone ability whose plugin marks it destructive but whose name says it updates.
			'updates'               => Classifier::is_update( $ability->get_name(), $readonly, $destructive ),
			// Admins can choose "Treat as" when the plugin's annotations don't say, or conflict.
			'can_sort'              => Bucket::Unknown === Bucket::from_annotations( $readonly, $destructive ) || $sorted['conflict'],
			// WordPress permissions every call needs: the ones it lists (WordPress 7.2+), or the ones its permission check asks about.
			// And the roles WordPress lets in; null when there's nothing to tell.
			'required_capabilities' => $capabilities,
			'roles'                 => $roles,
			'idempotent'            => self::flag( $annotations['idempotent'] ?? null ),
			'source'                => $this->sources->source( $ability->get_name() ),
			'gateway'               => $gateway,
		];
	}

	/**
	 * Normalizes an annotation to true, false, or null.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Annotation value.
	 * @return bool|null
	 */
	private static function flag( mixed $value ): ?bool {
		return null === $value ? null : (bool) $value;
	}
}
