<?php
/**
 * Exception for an unknown service id.
 *
 * @package AuthFlowSync_Oidc
 */

declare( strict_types=1 );

namespace AuthFlowSyncOidc\Container;

/**
 * Signals a request for a service no provider registered, which is a wiring mistake in the plugin.
 *
 * @internal
 */
final class NotFoundException extends \RuntimeException {
}
