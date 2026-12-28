<?php
/**
 * Settings services.
 *
 * @package AuthFlowSync_Oidc
 */

declare( strict_types=1 );

namespace AuthFlowSyncOidc\Settings;

use AuthFlowSyncOidc\Container\Container;
use AuthFlowSyncOidc\Container\ServiceProviderInterface;

/**
 * Gives src/ services the plugin's current settings.
 *
 * @internal
 */
final class SettingsServiceProvider implements ServiceProviderInterface {

	/**
	 * Set up the provider.
	 *
	 * @param \Closure $settings Returns the plugin's current settings object.
	 *
	 * @phpstan-param \Closure(): \AuthFlowSync_Oidc_Option_Settings $settings
	 */
	public function __construct( private \Closure $settings ) {
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 */
	public function register( Container $container ): void {
		$container->set( SettingsReaderInterface::class, fn () => new LegacySettingsReader( $this->settings ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 */
	public function boot( Container $container ): void {
	}
}
