=== AuthFlow Sync for Hitobito ===
Contributors: pfadilaupen
Tags: hitobito, sso, openidconnect, login, roles
Requires at least: 6.8
Tested up to: 7.1
Stable tag: 0.2.3
Requires PHP: 8.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Log in to WordPress with a Hitobito account (MiData, jubla.db, …) and map Hitobito groups and roles onto WordPress roles.

== Description ==

AuthFlow Sync for Hitobito connects a WordPress site to a [Hitobito](https://hitobito.com) instance
using OpenID Connect, so members sign in with the account they already have. It goes
beyond plain single sign-on: a rule set decides which WordPress role somebody gets from
the Hitobito groups and role classes they hold, and that role is re-evaluated on every
login.

= What it does =

* **Login with Hitobito** — a button on the WordPress login form, or fully automatic SSO.
* **Role mapping** — match Hitobito group IDs and role classes (for example
  `Group::Pfadi::Einheitsleitung`) to WordPress roles. Comma-separated lists and `*`
  wildcards are supported. Every matching rule grants its role; the topmost matching
  rule sets the primary role. A rule mapped to "None" rejects the login.
* **Roles stay current** — a member who loses a function in Hitobito loses the matching
  WordPress role at their next login. If no rule matches any more, all WordPress roles
  are removed from the account and the login is refused.
* **Automatic configuration** — enter your Hitobito URL and the endpoints are discovered
  through `/.well-known/openid-configuration`. No hardcoded URLs, so it works with any
  instance, production or test.
* **Profile fields from Hitobito** — username, name, nickname, display name and email are
  filled from configurable format strings such as `{first_name} {last_name}`, and can be
  refreshed on every login or set only at account creation. Format strings also support
  fallbacks, so you can use another field if the first one is empty,
  e.g. {nickname}|{first_name} {last_name}.
* **Role mapping bypass** — nominate accounts (site admins, service users) that are never
  touched by automatic role mapping.
* **Levelled logging** — off, one structured entry per login, or verbose for debugging
  OAuth traffic.

= Relationship to OpenID Connect Generic =

This plugin is a fork of
[OpenID Connect Generic](https://github.com/oidc-wp/openid-connect-generic) by daggerhart
and contributors, and **this release is built on upstream version 3.11.3**.

= Status =

Version 0.2.x is a pre-release. It works, but the version number is deliberately below
1.0.0 while configuration, defaults and the settings UI are still being finished. Expect
settings to move before 1.0.0. Pin a specific version if you deploy it to production.

== Frequently Asked Questions ==

= Which Hitobito instances are supported? =

Any of them. Endpoints are discovered from the instance you point the plugin at, so
MiData, jubla.db, a Puzzle test instance or a self-hosted deployment all work the same
way.

= Which redirect URI do I register with Hitobito? =

You do not have to work it out by hand: the exact URL for your site is shown at the
bottom of **Settings > AuthFlow Sync for Hitobito**, under "Redirect URI". Copy it from there, since
it already accounts for your settings.

It normally looks like this:

`https://example.com/wp-admin/admin-ajax.php?action=authflowsync-authorize`

Your Hitobito administrator needs this URL in advance, because it has to be registered
with the OAuth application that issues your Client ID and Client Secret.

= What happens to a user whose Hitobito roles change? =

Their WordPress roles are recalculated at their next login. Losing a role in Hitobito
removes the mapped WordPress role. If none of their Hitobito roles matches a rule any
more, all of their WordPress roles are removed and the login is refused. Accounts listed
under **Role Mapping Bypass** are left alone: they keep their WordPress roles and can
always log in, while their profile fields are still updated from Hitobito.

= Can existing WordPress users be linked to Hitobito accounts? =

Yes. Enter the person's Hitobito ID on the **Users** tab and they will be recognised as
that WordPress account at their next login.

= What happens if multiple role mappings apply? =

The user gets all of the resulting roles. To see those roles in the user profile you can
use the [Multiple Roles](https://wordpress.org/plugins/multiple-roles/) plugin by
Christian Neumann. As a side note: if any one of the matching mappings resolves to the
"None" role, the login is rejected — even when other mappings would have granted a role.

= Does it send data anywhere else? =

The plugin communicates with the Hitobito instance you configure and with your own site.
If you use the integrated Role Explorer by selecting "Explore Groups", the plugin also
retrieves files from GitHub that are required for the Role Explorer. GitHub is only
contacted when this feature is used.

== Screenshots ==

1. Configure the connection to your Hitobito instance.
2. It is possible to use the plugin with a custom Hitobito URL.
3. Map Hitobito groups and roles to WordPress roles and configure user field mappings.
4. Use the integrated Group Explorer to browse available groups and roles of your Hitobito
   instance.

== Changelog ==

= 0.3.0 =
* Renamed to **AuthFlow Sync for Hitobito** (slug and text domain `authflowsync-hitobito`), as requested by the WordPress.org plugin review. The plugin is not affiliated with the Hitobito project.
* All internal names now use the `authflowsync` prefix: hooks (`authflowsync-…`), options, user meta, `AUTHFLOWSYNC_*` constants, AJAX actions and the shortcodes `[authflowsync_login_button]` and `[authflowsync_auth_url]`. Settings and user links from 0.2.x are not migrated.
* **Redirect URI changed** to `…/admin-ajax.php?action=authflowsync-authorize` (or `/authflowsync-authorize`). Register the new URL in your Hitobito OAuth application.
* "Requires at least" now names the major WordPress version (6.8).
* Every PHP file now refuses direct access.
* Admin scripts and styles are enqueued instead of printed inline.
* Admin notices only appear on the Plugins screen and the plugin's own settings page.
* Bundled firebase/php-jwt updated to 7.2.1. **Requires PHP 8.0** (the bundled libraries already needed it).
* Shortcode output (`[authflowsync_auth_url]`, `[authflowsync_login_button]`) is escaped with `esc_url()`.

= 0.2.3 =
* Text domain changed to `hitobito-auth` and heredoc removed so the plugin passes the WordPress.org upload check.

= 0.2.2 =
* Set a separate Author URI so the plugin passes the WordPress.org upload check.

= 0.2.1 =
* **Redirect URI changed** to `…/admin-ajax.php?action=hitobito-auth-authorize` (or
  `/hitobito-auth-authorize` with the alternate redirect URI). Register the new URL in your
  Hitobito OAuth application before updating. The exact URL is shown at the bottom of
  **Settings > Hitobito Auth**.
* Shortcodes renamed to `[hitobito_login_button]` and `[hitobito_auth_url]`.
* Settings from 0.2.0 are not carried over; configure the plugin again after updating.

= 0.2.0 =
* First pre-release.
* Built on upstream OpenID Connect Generic 3.11.3.
* Login with Hitobito, as a login-form button or fully automatic SSO.
* Hitobito group and role-class mapping to WordPress roles, re-evaluated on every login.
* Multiple matching mappings grant every resulting role; a mapping resolving to "None"
  rejects the login.
* Automatic configuration through `/.well-known/openid-configuration`.
* Tabbed settings (Connection, Users, Authorization, Logging) with a simple/advanced mode.
* Configurable profile field formats with pipe-separated fallbacks, and per-field control
  over whether they update on login.
* Role mapping bypass for privileged accounts.
* Levelled logging: off, basic, verbose.
* Cryptographic ID token verification via the provider's JWKS endpoint.
* Integrated Group Explorer for browsing a Hitobito instance's groups and roles.
