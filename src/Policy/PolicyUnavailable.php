<?php
/**
 * Thrown when stored policies cannot be trusted.
 *
 * @package AgentGuardrails
 */

namespace WebDevStudios\AgentGuardrails\Policy;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * The stored policy is malformed or from an unknown schema. Callers must deny.
 *
 * @since 1.0.0
 */
final class PolicyUnavailable extends RuntimeException {}
