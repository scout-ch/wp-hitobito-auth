<?php
/**
 * View services.
 *
 * @package AuthFlowSync_Oidc
 */

declare( strict_types=1 );

namespace AuthFlowSyncOidc\View;

use AuthFlowSyncOidc\Container\Container;
use AuthFlowSyncOidc\Container\ServiceProviderInterface;
use AuthFlowSyncOidc\PluginLocation;

/**
 * Gives src/ services the renderer for the plugin's templates.
 *
 * @internal
 */
final class ViewServiceProvider implements ServiceProviderInterface {

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 */
	public function register( Container $container ): void {
		$container->set( Renderer::class, fn ( Container $c ) => new Renderer( $c->get( PluginLocation::class )->path( 'templates' ) ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 */
	public function boot( Container $container ): void {
	}
}
