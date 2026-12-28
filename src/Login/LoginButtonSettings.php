<?php
/**
 * Login button settings.
 *
 * @package AuthFlowSync_Oidc
 */

declare( strict_types=1 );

namespace AuthFlowSyncOidc\Login;

use AuthFlowSyncOidc\Settings\SettingsReaderInterface;

/**
 * The login button's settings, with their defaults, so callers never handle raw setting keys.
 *
 * @internal
 */
final class LoginButtonSettings {

	/**
	 * Set up the settings.
	 *
	 * @param SettingsReaderInterface $settings The plugin's settings.
	 */
	public function __construct( private SettingsReaderInterface $settings ) {
	}

	/**
	 * The admin's button text, or the default text when it is blank.
	 */
	public function buttonText(): string {
		$text = (string) $this->settings->get( 'login_button_text' );

		return empty( trim( $text ) ) ? __( 'Login with OpenID Connect', 'authflowsync-hitobito' ) : $text;
	}

	/**
	 * The URL of the button's icon, or an empty string for no icon.
	 */
	public function iconUrl(): string {
		return (string) $this->settings->get( 'login_button_icon' );
	}
}
