<?php
/**
 * Tests for the settings service provider.
 *
 * @package AuthFlowSync_Oidc
 */

declare( strict_types=1 );

namespace AuthFlowSyncOidc\Tests\Settings;

use AuthFlowSync_Oidc;
use AuthFlowSync_Oidc_Option_Logger;
use AuthFlowSync_Oidc_Option_Settings;
use AuthFlowSyncOidc\Container\Container;
use AuthFlowSyncOidc\Settings\SettingsReaderInterface;
use AuthFlowSyncOidc\Settings\SettingsServiceProvider;
use WP_UnitTestCase;

/**
 * Settings service provider test case.
 */
class SettingsServiceProviderTest extends WP_UnitTestCase {

	/**
	 * The provider registers a reader over the settings object its closure returns.
	 */
	public function test_registers_reader_over_given_settings(): void {
		$settings = new AuthFlowSync_Oidc_Option_Settings( [ 'example_text' => 'value' ] );
		$container = new Container();
		$provider = new SettingsServiceProvider( fn () => $settings );

		$provider->register( $container );
		$provider->boot( $container );

		$reader = $container->get( SettingsReaderInterface::class );
		$this->assertInstanceOf( SettingsReaderInterface::class, $reader );
		$this->assertSame( 'value', $reader->get( 'example_text' ) );
	}

	/**
	 * The plugin's container reads the running instance's settings, including a replacement the settings filter returned in init().
	 */
	public function test_plugin_reader_returns_what_the_settings_filter_returned(): void {
		$replacement = new AuthFlowSync_Oidc_Option_Settings( [ 'example_text' => 'filtered' ] );
		$callback = fn () => $replacement;
		$instance = new \ReflectionProperty( AuthFlowSync_Oidc::class, '_instance' );
		$instance->setAccessible( true );
		$original = $instance->getValue();
		add_filter( 'authflowsync-settings', $callback );

		try {
			$plugin = new AuthFlowSync_Oidc(
				new AuthFlowSync_Oidc_Option_Settings( [ 'example_text' => 'original' ] ),
				new AuthFlowSync_Oidc_Option_Logger( null, null, null, true )
			);
			$reader = AuthFlowSync_Oidc::container()->get( SettingsReaderInterface::class );

			$this->assertSame( 'original', $reader->get( 'example_text' ) );

			$plugin->init();

			$this->assertSame( 'filtered', $reader->get( 'example_text' ) );
		} finally {
			remove_filter( 'authflowsync-settings', $callback );
			$instance->setValue( null, $original );
		}
	}
}
