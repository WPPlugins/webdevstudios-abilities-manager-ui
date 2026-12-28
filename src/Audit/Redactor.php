<?php
/**
 * Turns ability input into a short, safe summary.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Audit;

defined( 'ABSPATH' ) || exit;

/**
 * Hides values under sensitive-looking keys and bounds the size of everything else.
 *
 * Only keys are checked. A secret pasted into a free-text field is not detected,
 * which is one reason the summary is capped and the full input is never stored.
 *
 * @since 1.0.0
 */
final class Redactor {

	/**
	 * Maximum summary length in bytes, matching the column.
	 */
	public const MAX_BYTES = 512;

	/**
	 * Replacement for hidden values.
	 */
	public const REDACTED = '[redacted]';

	/**
	 * Longest string value kept, in characters.
	 */
	private const MAX_STRING = 80;

	/**
	 * Most items kept per array.
	 */
	private const MAX_ITEMS = 20;

	/**
	 * Deepest nesting kept.
	 */
	private const MAX_DEPTH = 3;

	/**
	 * Keys whose values are hidden. Matches "authorization" but not "author".
	 */
	private const SENSITIVE_KEY = '/(passw|passphrase|pwd|secret|token|api[_-]?key|private[_-]?key|authoriz|auth(?!or)|cookie|session|credential|nonce|signature|card[_-]?number|cvv|ssn)/i';

	/**
	 * Summarizes input as JSON of at most MAX_BYTES.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $input Ability input.
	 * @return string
	 */
	public function summarize( mixed $input ): string {
		if ( null === $input ) {
			return '';
		}

		$json = json_encode( $this->clean( $input, 0 ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Runs on the hot path; input is already bounded.

		if ( false === $json ) {
			return '';
		}

		if ( strlen( $json ) <= self::MAX_BYTES ) {
			return $json;
		}

		return mb_strcut( $json, 0, self::MAX_BYTES - 3, 'UTF-8' ) . '...';
	}

	/**
	 * Recursively hides and trims values.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Value.
	 * @param int   $depth Current depth.
	 * @return mixed
	 */
	private function clean( mixed $value, int $depth ): mixed {
		if ( is_array( $value ) || is_object( $value ) ) {
			if ( $depth >= self::MAX_DEPTH ) {
				return '[...]';
			}

			$clean = [];
			$count = 0;

			foreach ( (array) $value as $key => $item ) {
				if ( ++$count > self::MAX_ITEMS ) {
					$clean['...'] = 'more items';
					break;
				}

				$clean[ $key ] = is_string( $key ) && preg_match( self::SENSITIVE_KEY, $key )
					? self::REDACTED
					: $this->clean( $item, $depth + 1 );
			}

			return $clean;
		}

		if ( is_string( $value ) ) {
			return mb_strlen( $value ) > self::MAX_STRING ? mb_substr( $value, 0, self::MAX_STRING ) . '...' : $value;
		}

		return is_scalar( $value ) || null === $value ? $value : '[' . gettype( $value ) . ']';
	}
}
