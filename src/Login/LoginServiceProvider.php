<?php
/**
 * Login services.
 *
 * @package AuthFlowSync_Oidc
 */

declare( strict_types=1 );

namespace AuthFlowSyncOidc\Login;

use AuthFlowSyncOidc\Container\Container;
use AuthFlowSyncOidc\Container\ServiceProviderInterface;
use AuthFlowSyncOidc\Settings\SettingsReaderInterface;

/**
 * Gives src/ services the login button's settings.
 *
 * @internal
 */
final class LoginServiceProvider implements ServiceProviderInterface {

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 */
	public function register( Container $container ): void {
		$container->set( LoginButtonSettings::class, fn ( Container $c ) => new LoginButtonSettings( $c->get( SettingsReaderInterface::class ) ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 */
	public function boot( Container $container ): void {
	}
}
