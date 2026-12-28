<?php
/**
 * Admin screen services.
 *
 * @package AuthFlowSync_Oidc
 */

declare( strict_types=1 );

namespace AuthFlowSyncOidc\Admin;

use AuthFlowSyncOidc\Container\Container;
use AuthFlowSyncOidc\Container\ServiceProviderInterface;
use AuthFlowSyncOidc\Logging\LoggingSettings;
use AuthFlowSyncOidc\Logging\LogRepository;
use AuthFlowSyncOidc\PluginLocation;
use AuthFlowSyncOidc\View\Renderer;

/**
 * Adds the plugin's admin screens built in src/.
 *
 * @internal
 */
final class AdminServiceProvider implements ServiceProviderInterface {

	/**
	 * Set up the provider.
	 *
	 * @param string $version The plugin version, for asset URLs.
	 */
	public function __construct( private string $version ) {
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 */
	public function register( Container $container ): void {
		$container->set( PageNav::class, fn ( Container $c ) => new PageNav( $c->get( Renderer::class ), $c->get( PluginLocation::class ), $this->version ) );
		$container->set(
			LogsPage::class,
			fn ( Container $c ) => new LogsPage(
				$c->get( LogRepository::class ),
				$c->get( LoggingSettings::class ),
				$c->get( Renderer::class ),
				$c->get( PageNav::class ),
				$c->get( PluginLocation::class ),
				$this->version,
			)
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 */
	public function boot( Container $container ): void {
		if ( ! is_admin() ) {
			return;
		}

		$logsPage = $container->get( LogsPage::class );
		add_action( 'admin_menu', [ $logsPage, 'adminMenu' ] );
		add_filter( 'parent_file', [ $logsPage, 'parentFile' ] );
		add_filter( 'submenu_file', [ $logsPage, 'submenuFile' ] );
		add_filter( 'removable_query_args', [ $logsPage, 'removableQueryArgs' ] );

		// WordPress saves screen options before admin_menu, so this can't wait for the page to load.
		add_filter( 'set_screen_option_' . LogsPage::PER_PAGE_OPTION, [ $logsPage, 'saveScreenOption' ], 10, 3 );
	}
}
